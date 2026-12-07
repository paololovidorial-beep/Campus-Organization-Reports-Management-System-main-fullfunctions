<?php

namespace Tests\Feature;

use App\Models\ActivityReport;
use App\Models\ActivityReportPhoto;
use App\Models\ActivityRequest;
use App\Models\Gpoa;
use App\Models\GpoaActivity;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\User;
use App\Models\WorkflowSubmission;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesGpoaReviewAssignments;
use Tests\TestCase;

class ActivityReportWorkflowTest extends TestCase
{
    use RefreshDatabase;
    use CreatesGpoaReviewAssignments;

    public function test_accomplishment_report_moves_through_adviser_dean_and_osdw_acceptance(): void
    {
        Storage::fake('private');
        [$secretary, $reviewers, $activityRequest] = $this->createActivityContext();

        $this->actingAs($secretary)
            ->post(route('activity-reports.store', $activityRequest), $this->reportPayload([
                'photos' => [UploadedFile::fake()->image('forum.jpg')],
            ]))
            ->assertRedirect(route('activity-requests.show', $activityRequest));

        $report = ActivityReport::query()->firstOrFail();
        $submission = $report->currentWorkflowSubmission;
        $this->assertSame('pending', $report->status);
        $this->assertSame(WorkflowSubmission::STAGE_ADVISER, $submission->review_stage);
        $this->assertSame('Community Forum', data_get($submission->snapshot, 'activity_title'));
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $reviewers['adviser']->id,
            'type' => 'activity_report_review_requested',
        ]);
        $this->assertCount(1, $report->photos);
        $this->assertNotNull($report->photos->first()->sha256);
        Storage::disk('private')->assertExists($report->photos->first()->path);

        $this->actingAs($reviewers['adviser'])
            ->get(route('activity-reports.review.index'))
            ->assertOk()
            ->assertSee('Community Forum');
        $this->get(route('activity-requests.show', $activityRequest))
            ->assertOk()
            ->assertSee('Accomplishment report review')
            ->assertSee('Endorse to next reviewer');
        $this->post(route('activity-reports.review', $report), ['decision' => 'endorse'])
            ->assertRedirect(route('activity-requests.show', $activityRequest));

        $this->assertSame(WorkflowSubmission::STAGE_DEAN, $submission->fresh()->review_stage);
        $this->assertSame('under_review', $report->fresh()->status);
        $this->actingAs($reviewers['adviser'])
            ->post(route('activity-reports.review', $report), ['decision' => 'endorse'])
            ->assertForbidden();

        $this->actingAs($reviewers['dean'])
            ->post(route('activity-reports.review', $report), ['decision' => 'endorse'])
            ->assertRedirect();
        $this->assertSame(WorkflowSubmission::STAGE_OSDW_HEAD, $submission->fresh()->review_stage);

        $this->actingAs($reviewers['admin'])
            ->post(route('activity-reports.review', $report), ['decision' => 'approve'])
            ->assertRedirect();

        $this->assertSame('approved', $report->fresh()->status);
        $this->assertSame(WorkflowSubmission::STATUS_APPROVED, $submission->fresh()->status);
        $this->assertNotNull($submission->fresh()->approved_at);
        $this->assertSame('Completed', $activityRequest->gpoaActivity->fresh()->monitoringStatus()['status']);
        $this->assertDatabaseHas('workflow_events', [
            'workflow_submission_id' => $submission->id,
            'event_type' => 'activity_report.final_approved',
            'user_id' => $reviewers['admin']->id,
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $secretary->id,
            'type' => 'activity_report_approved',
        ]);
        $this->actingAs($secretary)
            ->get(route('activity-reports.create', $activityRequest))
            ->assertStatus(409);
    }

    public function test_returned_report_can_be_resubmitted_as_a_new_immutable_version(): void
    {
        Storage::fake('private');
        [$secretary, $reviewers, $activityRequest] = $this->createActivityContext();
        $this->actingAs($secretary)->post(route('activity-reports.store', $activityRequest), $this->reportPayload());
        $report = ActivityReport::query()->firstOrFail();
        $firstSubmission = $report->currentWorkflowSubmission;
        $firstPath = data_get($firstSubmission->snapshot, 'report.narrative_report');

        $this->actingAs($reviewers['adviser'])
            ->post(route('activity-reports.review', $report), [
                'decision' => 'return',
                'remarks' => 'Please include a clearer participant count.',
            ])
            ->assertRedirect();
        $this->assertSame('needs_revision', $report->fresh()->status);

        $this->actingAs($secretary)
            ->get(route('activity-reports.create', $activityRequest))
            ->assertOk()
            ->assertSee('Please include a clearer participant count.');

        $this->post(route('activity-reports.store', $activityRequest), $this->reportPayload([
            'narrative_content' => 'The revised report includes a clear participant count.',
        ]))->assertSessionHasNoErrors();

        $report->refresh();
        $secondSubmission = $report->currentWorkflowSubmission;
        $this->assertSame(2, $secondSubmission->version);
        $this->assertSame(WorkflowSubmission::STATUS_RETURNED, $firstSubmission->fresh()->status);
        $this->assertFalse($firstSubmission->fresh()->is_current);
        $this->assertSame('The activity took place with student participation.', data_get($firstSubmission->snapshot, 'report.narrative_content.body'));
        $this->assertSame('The revised report includes a clear participant count.', data_get($secondSubmission->snapshot, 'report.narrative_content.body'));
        Storage::disk('private')->assertExists($firstPath);
    }

    public function test_review_queue_and_actions_are_limited_to_assigned_organizations_and_stage(): void
    {
        [$secretary, $reviewers, $activityRequest] = $this->createActivityContext();
        $this->actingAs($secretary)->post(route('activity-reports.store', $activityRequest), $this->reportPayload());
        $report = ActivityReport::query()->firstOrFail();

        $otherOrganization = Organization::create([
            'name' => 'Other Organization',
            'type' => 'Major Student Organization',
            'college' => 'Other College',
            'is_active' => true,
        ]);
        $otherAdviser = User::factory()->create(['role' => User::ROLE_ADVISER]);
        OrganizationAssignment::create([
            'organization_id' => $otherOrganization->id,
            'user_id' => $otherAdviser->id,
            'role' => OrganizationAssignment::ROLE_ADVISER,
            'school_year' => '2026-2027',
        ]);

        $this->actingAs($otherAdviser)
            ->get(route('activity-reports.review.index'))
            ->assertOk()
            ->assertDontSee('Community Forum');
        $this->post(route('activity-reports.review', $report), ['decision' => 'endorse'])
            ->assertForbidden();
        $this->actingAs($reviewers['dean'])
            ->post(route('activity-reports.review', $report), ['decision' => 'endorse'])
            ->assertForbidden();
    }

    public function test_only_the_assigned_secretary_can_submit_an_accomplishment_report(): void
    {
        [$secretary, $reviewers, $activityRequest] = $this->createActivityContext();

        $this->actingAs($reviewers['adviser'])
            ->get(route('activity-reports.create', $activityRequest))
            ->assertForbidden();
        $this->post(route('activity-reports.store', $activityRequest), $this->reportPayload())
            ->assertForbidden();

        $this->actingAs($reviewers['admin'])
            ->get(route('activity-reports.create', $activityRequest))
            ->assertForbidden();
        $this->post(route('activity-reports.store', $activityRequest), $this->reportPayload())
            ->assertForbidden();

        $this->assertDatabaseCount('activity_reports', 0);
    }

    public function test_osdw_cannot_accept_a_report_marked_invalid_by_document_validation(): void
    {
        [$secretary, $reviewers, $activityRequest] = $this->createActivityContext();
        $this->actingAs($secretary)->post(route('activity-reports.store', $activityRequest), $this->reportPayload());
        $report = ActivityReport::query()->firstOrFail();
        $report->update(['validation_status' => 'invalid']);

        $this->actingAs($reviewers['adviser'])
            ->post(route('activity-reports.review', $report), ['decision' => 'endorse']);
        $this->actingAs($reviewers['dean'])
            ->post(route('activity-reports.review', $report), ['decision' => 'endorse']);
        $this->actingAs($reviewers['admin'])
            ->from(route('activity-requests.show', $activityRequest))
            ->post(route('activity-reports.review', $report), ['decision' => 'approve'])
            ->assertRedirect(route('activity-requests.show', $activityRequest))
            ->assertSessionHasErrors('activity_report');

        $this->assertSame('under_review', $report->fresh()->status);
    }

    public function test_osdw_can_reject_a_report_with_required_remarks(): void
    {
        [$secretary, $reviewers, $activityRequest] = $this->createActivityContext();
        $this->actingAs($secretary)->post(route('activity-reports.store', $activityRequest), $this->reportPayload());
        $report = ActivityReport::query()->firstOrFail();

        $this->actingAs($reviewers['adviser'])
            ->post(route('activity-reports.review', $report), ['decision' => 'endorse']);
        $this->actingAs($reviewers['dean'])
            ->post(route('activity-reports.review', $report), ['decision' => 'endorse']);
        $this->actingAs($reviewers['admin'])
            ->post(route('activity-reports.review', $report), [
                'decision' => 'reject',
                'remarks' => 'The submitted evidence does not substantiate the reported outcomes.',
            ])
            ->assertRedirect();

        $this->assertSame('rejected', $report->fresh()->status);
        $this->assertSame(WorkflowSubmission::STATUS_REJECTED, $report->currentWorkflowSubmission->status);
        $this->assertDatabaseHas('workflow_events', [
            'workflow_submission_id' => $report->currentWorkflowSubmission->id,
            'event_type' => 'activity_report.final_rejected',
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $secretary->id,
            'type' => 'activity_report_rejected',
        ]);

        $this->actingAs($secretary)
            ->get(route('activity-reports.create', $activityRequest))
            ->assertOk()
            ->assertSee('The submitted evidence does not substantiate the reported outcomes.');
        $this->post(route('activity-reports.store', $activityRequest), $this->reportPayload([
            'narrative_content' => 'The revised evidence now supports the reported outcomes.',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('pending', $report->fresh()->status);
        $this->assertSame(2, $report->fresh()->currentWorkflowSubmission->version);
    }

    public function test_corrupt_activity_photo_is_rejected_before_report_submission(): void
    {
        Storage::fake('private');
        [$secretary, , $activityRequest] = $this->createActivityContext();

        $this->actingAs($secretary)
            ->post(route('activity-reports.store', $activityRequest), $this->reportPayload([
                'photos' => [UploadedFile::fake()->createWithContent('invalid.jpg', 'not an image')],
            ]))
            ->assertSessionHasErrors('photos.0');

        $this->assertDatabaseCount('activity_reports', 0);
        Storage::disk('private')->assertDirectoryEmpty('activity-documents/activity-photos');
    }

    private function createActivityContext(): array
    {
        $secretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'org_name' => 'Report Lifecycle Organization',
        ]);
        $reviewers = $this->assignGpoaReviewers($secretary);
        $gpoa = Gpoa::create([
            'user_id' => $secretary->id,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'college' => 'Test College',
            'status' => 'approved',
        ]);
        $activity = GpoaActivity::create([
            'gpoa_id' => $gpoa->id,
            'title' => 'Community Forum',
            'date' => today()->subDays(2)->toDateString(),
            'venue' => 'Main Hall',
            'category' => 'Academic',
        ]);
        $activityRequest = ActivityRequest::create([
            'user_id' => $secretary->id,
            'gpoa_id' => $gpoa->id,
            'gpoa_activity_id' => $activity->id,
            'title' => $activity->title,
            'date' => $activity->date,
            'venue' => $activity->venue,
            'category' => $activity->category,
            'communication_letter' => 'letters/valid.pdf',
            'validation_status' => 'valid',
            'status' => ActivityRequest::STATUS_APPROVED,
        ]);
        $activity->update(['activity_request_id' => $activityRequest->id]);

        return [$secretary, $reviewers, $activityRequest];
    }

    private function reportPayload(array $overrides = []): array
    {
        return array_merge([
            'narrative_source' => 'generated',
            'narrative_content' => 'The activity took place with student participation.',
            'signed_by_secretary' => '1',
            'signed_by_organization_head' => '1',
            'signed_by_adviser' => '1',
            'signed_by_dean_president' => '1',
        ], $overrides);
    }
}

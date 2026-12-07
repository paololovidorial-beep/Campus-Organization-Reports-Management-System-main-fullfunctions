<?php

namespace Tests\Feature;

use App\Models\ActivityRequest;
use App\Models\Gpoa;
use App\Models\GpoaActivity;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\User;
use App\Models\WorkflowSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesGpoaReviewAssignments;
use Tests\TestCase;

class ActivityRequestWorkflowTest extends TestCase
{
    use RefreshDatabase;
    use CreatesGpoaReviewAssignments;

    public function test_activity_request_moves_through_adviser_dean_and_osdw_final_approval(): void
    {
        [$secretary, $reviewers, $activity] = $this->createActivityContext();

        $this->actingAs($secretary)
            ->post(route('activity-requests.store'), $this->payload($activity))
            ->assertRedirect();

        $request = ActivityRequest::query()->firstOrFail();
        $submission = $request->currentWorkflowSubmission;
        $this->assertSame(ActivityRequest::STATUS_PENDING, $request->status);
        $this->assertSame(WorkflowSubmission::STAGE_ADVISER, $submission->review_stage);
        $this->assertSame(WorkflowSubmission::STATUS_SUBMITTED, $submission->status);
        $this->assertSame('Leadership Forum', data_get($submission->snapshot, 'activity_request.title'));

        $this->actingAs($reviewers['adviser'])
            ->get(route('activity-requests.review.index'))
            ->assertOk()
            ->assertSee('Leadership Forum');
        $this->actingAs($reviewers['adviser'])
            ->post(route('activity-requests.review', $request), ['decision' => 'endorse'])
            ->assertRedirect();

        $request->refresh();
        $this->assertSame(WorkflowSubmission::STAGE_DEAN, $request->currentWorkflowSubmission->review_stage);
        $this->actingAs($reviewers['dean'])
            ->post(route('activity-requests.review', $request), ['decision' => 'endorse'])
            ->assertRedirect();
        $request->refresh();
        $this->assertSame(WorkflowSubmission::STAGE_OSDW_HEAD, $request->currentWorkflowSubmission->review_stage);

        $this->actingAs($reviewers['admin'])
            ->post(route('activity-requests.review', $request), ['decision' => 'approve'])
            ->assertRedirect();

        $request->refresh();
        $this->assertSame(ActivityRequest::STATUS_APPROVED, $request->fresh()->status);
        $this->assertSame(WorkflowSubmission::STATUS_APPROVED, $request->currentWorkflowSubmission->status);
        $this->assertNotNull($request->currentWorkflowSubmission->approved_at);
        $this->assertDatabaseHas('workflow_events', [
            'workflow_submission_id' => $submission->id,
            'event_type' => 'activity_request.final_approved',
            'user_id' => $reviewers['admin']->id,
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $secretary->id,
            'type' => 'activity_request_approved',
        ]);
    }

    public function test_returned_activity_request_can_be_edited_and_resubmitted_as_a_new_immutable_version(): void
    {
        [$secretary, $reviewers, $activity] = $this->createActivityContext();
        $this->actingAs($secretary)->post(route('activity-requests.store'), $this->payload($activity));
        $request = ActivityRequest::query()->firstOrFail();
        $firstSubmission = $request->currentWorkflowSubmission;

        $this->actingAs($reviewers['adviser'])
            ->post(route('activity-requests.review', $request), [
                'decision' => 'return',
                'remarks' => 'Add the expected participant count.',
            ])
            ->assertRedirect();

        $this->assertSame(ActivityRequest::STATUS_RETURNED, $request->fresh()->status);
        $this->actingAs($secretary)
            ->get(route('activity-requests.edit', $request))
            ->assertOk()
            ->assertSee('Add the expected participant count.');

        $payload = $this->payload($activity);
        $payload['title'] = 'Leadership Forum Revised';
        $this->put(route('activity-requests.update', $request), $payload)
            ->assertSessionHasNoErrors();

        $request = $request->fresh();
        $firstSubmission = $firstSubmission->fresh();
        $secondSubmission = $request->currentWorkflowSubmission;
        $this->assertSame('Leadership Forum Revised', $request->title);
        $this->assertSame(WorkflowSubmission::STATUS_RETURNED, $firstSubmission->status);
        $this->assertFalse($firstSubmission->is_current);
        $this->assertSame(2, $secondSubmission->version);
        $this->assertSame(WorkflowSubmission::STAGE_ADVISER, $secondSubmission->review_stage);
        $this->assertSame('Leadership Forum', data_get($firstSubmission->snapshot, 'activity_request.title'));
        $this->assertSame('Leadership Forum Revised', data_get($secondSubmission->snapshot, 'activity_request.title'));
    }

    public function test_review_actions_and_queue_are_limited_to_the_assigned_organization_and_stage(): void
    {
        [$secretary, $reviewers, $activity] = $this->createActivityContext();
        $this->actingAs($secretary)->post(route('activity-requests.store'), $this->payload($activity));
        $request = ActivityRequest::query()->firstOrFail();

        $otherOrganization = Organization::create([
            'name' => 'Another Organization',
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
            ->get(route('activity-requests.review.index'))
            ->assertOk()
            ->assertDontSee('Leadership Forum');
        $this->post(route('activity-requests.review', $request), ['decision' => 'endorse'])
            ->assertForbidden();
        $this->actingAs($reviewers['dean'])
            ->post(route('activity-requests.review', $request), ['decision' => 'endorse'])
            ->assertForbidden();
    }

    public function test_secretary_can_cancel_an_unapproved_request_and_release_its_planned_activity(): void
    {
        [$secretary, , $activity] = $this->createActivityContext();
        $this->actingAs($secretary)->post(route('activity-requests.store'), $this->payload($activity));
        $request = ActivityRequest::query()->firstOrFail();

        $this->post(route('activity-requests.cancel', $request))
            ->assertRedirect(route('activity-monitor.index'));

        $this->assertSame(ActivityRequest::STATUS_CANCELLED, $request->fresh()->status);
        $this->assertSame(WorkflowSubmission::STATUS_CANCELLED, $request->currentWorkflowSubmission->status);
        $this->assertNull($activity->fresh()->activity_request_id);
        $this->assertDatabaseHas('workflow_events', [
            'workflow_submission_id' => $request->currentWorkflowSubmission->id,
            'event_type' => 'activity_request.cancelled',
        ]);
    }

    private function createActivityContext(): array
    {
        $secretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'org_name' => 'Lifecycle Organization',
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
            'title' => 'Planned Forum',
            'date' => today()->addDays(30)->toDateString(),
            'venue' => 'Main Hall',
            'category' => 'Symposium',
            'sdgs' => [4],
        ]);

        return [$secretary, $reviewers, $activity];
    }

    private function payload(GpoaActivity $activity): array
    {
        return [
            'gpoa_id' => $activity->gpoa_id,
            'gpoa_activity_id' => $activity->id,
            'title' => 'Leadership Forum',
            'category' => 'Symposium',
            'sdgs' => [4],
            'objectives' => 'Develop student leadership skills.',
            'expected_outcome' => 'Students demonstrate stronger leadership.',
            'plan_key_strategy' => 'Facilitated workshops.',
            'date' => today()->addDays(30)->toDateString(),
            'venue' => 'Main Hall',
            'target_participants' => 'Student leaders',
            'person_in_charge' => 'Organization officers',
            'facilities_materials' => 'Sound system',
            'estimated_budget' => 2500,
            'source_of_funds' => 'Organization Funds',
        ];
    }
}

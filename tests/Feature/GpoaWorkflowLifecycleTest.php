<?php

namespace Tests\Feature;

use App\Models\Gpoa;
use App\Models\OrganizationAssignment;
use App\Models\OrganizationWorkflow;
use App\Models\User;
use App\Models\WorkflowSubmission;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesGpoaReviewAssignments;
use Tests\TestCase;

class GpoaWorkflowLifecycleTest extends TestCase
{
    use RefreshDatabase;
    use CreatesGpoaReviewAssignments;

    public function test_secretary_can_save_an_incomplete_draft_without_submitting_it(): void
    {
        $secretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'term' => '1st Term',
            'school_year' => '2026-2027',
        ]);

        $this->actingAs($secretary)
            ->post(route('gpoa.store'), [
                'intent' => 'save_draft',
                'term' => '1st Term',
                'school_year' => '2026-2027',
            ])
            ->assertRedirect();

        $gpoa = Gpoa::query()->firstOrFail();
        $this->assertSame('draft', $gpoa->status);
        $this->assertDatabaseCount('workflow_submissions', 0);

        $this->put(route('gpoa.update', $gpoa), [
            'intent' => 'save_draft',
            'planned_activities' => [[
                'title' => 'Partially planned activity',
            ]],
        ])->assertRedirect(route('gpoa.edit', $gpoa));

        $this->assertDatabaseHas('gpoa_activities', [
            'gpoa_id' => $gpoa->id,
            'title' => 'Partially planned activity',
            'date' => null,
        ]);
        $this->assertSame('draft', $gpoa->fresh()->status);
    }

    public function test_submission_requires_review_assignments_and_keeps_work_as_a_draft(): void
    {
        Storage::fake('private');
        $secretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'org_name' => 'Lifecycle Organization',
        ]);

        $this->actingAs($secretary)
            ->from(route('gpoa.create'))
            ->post(route('gpoa.store'), $this->submissionPayload())
            ->assertRedirect(route('gpoa.edit', Gpoa::query()->first()))
            ->assertSessionHasErrors('gpoa');

        $this->assertSame('draft', Gpoa::query()->firstOrFail()->status);
        $this->assertDatabaseCount('workflow_submissions', 0);
    }

    public function test_current_secretary_can_continue_the_assigned_organizations_existing_draft(): void
    {
        Storage::fake('private');
        $previousSecretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'org_name' => 'Lifecycle Organization',
        ]);
        $reviewers = $this->assignGpoaReviewers($previousSecretary);
        $this->actingAs($previousSecretary)->post(route('gpoa.store'), [
            'intent' => 'save_draft',
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'colleges' => 'Test College',
            'prepared_by' => 'Previous Secretary',
        ])->assertRedirect();
        $gpoa = Gpoa::query()->firstOrFail();

        $organization = $reviewers['organization'];
        $organization->assignments()
            ->where('role', OrganizationAssignment::ROLE_SECRETARY)
            ->current()
            ->firstOrFail()
            ->update([
                'ended_at' => now(),
                'current_assignment_key' => null,
                'current_user_role_key' => null,
            ]);
        $currentSecretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'organization_id' => $organization->id,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'org_name' => 'Lifecycle Organization',
        ]);
        OrganizationAssignment::create([
            'organization_id' => $organization->id,
            'user_id' => $currentSecretary->id,
            'role' => OrganizationAssignment::ROLE_SECRETARY,
            'school_year' => '2026-2027',
            'current_assignment_key' => $organization->id . ':' . OrganizationAssignment::ROLE_SECRETARY,
            'current_user_role_key' => $currentSecretary->id . ':' . OrganizationAssignment::ROLE_SECRETARY,
        ]);

        $this->actingAs($currentSecretary)->get(route('gpoa.create'))
            ->assertRedirect(route('gpoa.index'));
        $this->get(route('gpoa.edit', $gpoa))->assertOk();
        $payload = $this->submissionPayload();
        $payload['prepared_by'] = 'Current Secretary';
        $this->put(route('gpoa.update', $gpoa), $payload)->assertSessionHasNoErrors();

        $this->assertSame('submitted', $gpoa->fresh()->status);
        $this->assertSame($previousSecretary->id, $gpoa->fresh()->user_id);
        $this->assertDatabaseHas('workflow_events', [
            'workflow_submission_id' => $gpoa->currentWorkflowSubmission->id,
            'user_id' => $currentSecretary->id,
            'event_type' => 'gpoa.submitted',
        ]);
    }

    public function test_gpoa_moves_through_adviser_dean_and_osdw_with_versioned_resubmission(): void
    {
        Storage::fake('private');
        $secretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'org_name' => 'Lifecycle Organization',
        ]);
        $reviewers = $this->assignGpoaReviewers($secretary);

        $this->actingAs($secretary)->post(route('gpoa.store'), $this->submissionPayload())
            ->assertSessionHasNoErrors();

        $gpoa = Gpoa::query()->firstOrFail();
        $versionOne = $gpoa->currentWorkflowSubmission;
        $this->assertSame('submitted', $gpoa->status);
        $this->assertSame(WorkflowSubmission::STAGE_ADVISER, $versionOne->review_stage);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $reviewers['adviser']->id,
            'type' => 'gpoa_review_requested',
        ]);
        $this->assertDatabaseHas('workflow_events', [
            'workflow_submission_id' => $versionOne->id,
            'event_type' => 'gpoa.submitted',
        ]);

        $this->actingAs($reviewers['dean'])
            ->post(route('gpoa.review', $gpoa), ['decision' => 'endorse'])
            ->assertForbidden();

        $this->actingAs($reviewers['adviser'])
            ->get(route('gpoa.review.index'))
            ->assertOk()
            ->assertSee('Lifecycle Organization');
        $this->actingAs($reviewers['adviser'])
            ->post(route('gpoa.review', $gpoa), [
                'decision' => 'endorse',
                'remarks' => 'Adviser review complete.',
            ])
            ->assertRedirect(route('gpoa.show', $gpoa));

        $versionOne->refresh();
        $this->assertSame(WorkflowSubmission::STAGE_DEAN, $versionOne->review_stage);
        $this->actingAs($reviewers['dean'])
            ->post(route('gpoa.review', $gpoa), [
                'decision' => 'return',
                'remarks' => 'Clarify the expected outcome before approval.',
            ])
            ->assertRedirect(route('gpoa.show', $gpoa));

        $versionOne->refresh();
        $this->assertSame(WorkflowSubmission::STATUS_RETURNED, $versionOne->status);
        $this->assertSame('Clarify the expected outcome before approval.', $versionOne->approval_remarks);
        $this->assertSame('returned', $gpoa->fresh()->status);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $secretary->id,
            'type' => 'gpoa_revision_requested',
        ]);

        $activity = $gpoa->activities()->firstOrFail();
        $resubmission = $this->submissionPayload(false);
        $resubmission['intent'] = 'submit';
        $resubmission['planned_activities'][0]['id'] = $activity->id;
        $resubmission['planned_activities'][0]['title'] = 'Updated annual leadership workshop';

        $this->actingAs($secretary)
            ->put(route('gpoa.update', $gpoa), $resubmission)
            ->assertRedirect(route('gpoa.show', $gpoa));

        $versionOne->refresh();
        $versionTwo = $gpoa->fresh()->currentWorkflowSubmission;
        $this->assertFalse($versionOne->is_current);
        $this->assertSame(2, $versionTwo->version);
        $this->assertSame('Annual leadership workshop', $versionOne->snapshot['activities'][0]['title']);
        $this->assertSame('Updated annual leadership workshop', $versionTwo->snapshot['activities'][0]['title']);

        $this->actingAs($reviewers['adviser'])
            ->post(route('gpoa.review', $gpoa), ['decision' => 'endorse'])
            ->assertRedirect();
        $this->actingAs($reviewers['dean'])
            ->post(route('gpoa.review', $gpoa), ['decision' => 'endorse'])
            ->assertRedirect();
        $this->actingAs($reviewers['admin'])
            ->post(route('gpoa.review', $gpoa), [
                'decision' => 'approve',
                'remarks' => 'Approved for the academic year.',
            ])
            ->assertRedirect();

        $versionTwo->refresh();
        $this->assertSame(WorkflowSubmission::STATUS_APPROVED, $versionTwo->status);
        $this->assertNull($versionTwo->review_stage);
        $this->assertSame('approved', $gpoa->fresh()->status);
        $this->assertNotNull($gpoa->fresh()->approved_at);
        $this->assertSame(OrganizationWorkflow::STAGE_GPOA_APPROVED, $versionTwo->workflow->current_stage);
        $this->assertDatabaseHas('workflow_events', [
            'workflow_submission_id' => $versionTwo->id,
            'event_type' => 'gpoa.final_approved',
        ]);
        $this->actingAs($secretary)->get(route('gpoa.edit', $gpoa))->assertForbidden();

        $this->actingAs($secretary)
            ->get(route('gpoa.show', $gpoa))
            ->assertOk()
            ->assertSee('Submission and Review History')
            ->assertSee('Clarify the expected outcome before approval.')
            ->assertSee(route('gpoa.versions.document', [$gpoa, $versionOne]));
        $this->get(route('gpoa.versions.document', [$gpoa, $versionOne]))->assertOk();
        $this->expectException(\LogicException::class);
        $versionTwo->update(['snapshot' => []]);
    }

    public function test_reviewers_and_version_documents_are_scoped_to_their_organization(): void
    {
        Storage::fake('private');
        $secretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'org_name' => 'Lifecycle Organization',
        ]);
        $reviewers = $this->assignGpoaReviewers($secretary);
        $outsider = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'org_name' => 'Other Organization',
        ]);
        $otherReviewers = $this->assignGpoaReviewers($outsider);

        $this->actingAs($secretary)->post(route('gpoa.store'), $this->submissionPayload())
            ->assertSessionHasNoErrors();
        $gpoa = Gpoa::query()->firstOrFail();
        $submission = $gpoa->currentWorkflowSubmission;

        $this->actingAs($otherReviewers['adviser'])
            ->post(route('gpoa.review', $gpoa), ['decision' => 'endorse'])
            ->assertForbidden();
        $this->actingAs($outsider)
            ->get(route('gpoa.versions.document', [$gpoa, $submission]))
            ->assertForbidden();

        Storage::disk('private')->assertExists($submission->file_path);
    }

    public function test_osdw_head_can_reject_with_remarks_and_the_decision_locks_the_gpoa(): void
    {
        Storage::fake('private');
        $secretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'org_name' => 'Lifecycle Organization',
        ]);
        $reviewers = $this->assignGpoaReviewers($secretary);
        $this->actingAs($secretary)->post(route('gpoa.store'), $this->submissionPayload())
            ->assertSessionHasNoErrors();

        $gpoa = Gpoa::query()->firstOrFail();
        $this->actingAs($reviewers['adviser'])
            ->post(route('gpoa.review', $gpoa), ['decision' => 'endorse'])
            ->assertRedirect();
        $this->actingAs($reviewers['dean'])
            ->post(route('gpoa.review', $gpoa), ['decision' => 'endorse'])
            ->assertRedirect();
        $this->actingAs($reviewers['admin'])
            ->post(route('gpoa.review', $gpoa), [
                'decision' => 'reject',
                'remarks' => 'The proposed activities do not meet the institution requirements.',
            ])
            ->assertRedirect();

        $this->assertSame('rejected', $gpoa->fresh()->status);
        $this->assertSame(
            'The proposed activities do not meet the institution requirements.',
            $gpoa->currentWorkflowSubmission->fresh()->reject_reason
        );
        $this->actingAs($secretary)->get(route('gpoa.edit', $gpoa))->assertForbidden();
    }

    private function submissionPayload(bool $includeFile = true): array
    {
        $payload = [
            'intent' => 'submit',
            'colleges' => 'Test College',
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'prepared_by' => 'Organization Secretary',
            'approved_confirmation' => '1',
            'verify' => '1',
            'planned_activities' => [[
                'title' => 'Annual leadership workshop',
                'time_frame' => 'exact_date',
                'date' => today()->addDays(30)->toDateString(),
                'venue' => 'Main Hall',
                'category' => 'Symposium',
                'objectives' => 'Develop leadership skills.',
                'expected_outcome' => 'Student leaders gain practical experience.',
                'plan_key_strategy' => 'Facilitated workshop and discussion.',
                'target_participants' => 'Organization officers',
                'person_in_charge' => 'Organization Adviser',
                'estimated_budget' => 2500,
                'source_of_funds' => 'Student organization funds',
                'sdgs' => [4, 8],
            ]],
        ];

        if ($includeFile) {
            $payload['document_path'] = UploadedFile::fake()->createWithContent(
                'approved-gpoa.pdf',
                Pdf::loadHTML('<p>Lifecycle Organization Date: October 28, 2026 Approved by: Adviser</p>')->output()
            );
        }

        return $payload;
    }
}

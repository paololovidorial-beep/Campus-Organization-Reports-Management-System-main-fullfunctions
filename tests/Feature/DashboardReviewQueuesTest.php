<?php

namespace Tests\Feature;

use App\Models\Gpoa;
use App\Models\Organization;
use App\Models\OrganizationWorkflow;
use App\Models\User;
use App\Models\WorkflowSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesGpoaReviewAssignments;
use Tests\TestCase;

class DashboardReviewQueuesTest extends TestCase
{
    use RefreshDatabase;
    use CreatesGpoaReviewAssignments;

    public function test_adviser_dashboard_shows_only_assigned_organizations_and_their_review_queue(): void
    {
        $secretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'org_name' => 'Assigned Organization',
        ]);
        $assignments = $this->assignGpoaReviewers($secretary);
        $this->createGpoaWithReviewStage($secretary, WorkflowSubmission::STAGE_ADVISER);

        $otherSecretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'org_name' => 'Other Organization',
        ]);
        $otherOrganization = Organization::create([
            'name' => 'Other Organization',
            'college' => 'Other College',
            'is_active' => true,
        ]);
        $otherSecretary->update(['organization_id' => $otherOrganization->id]);
        $this->createGpoaWithReviewStage($otherSecretary, WorkflowSubmission::STAGE_ADVISER);

        $response = $this->actingAs($assignments['adviser'])->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Adviser Dashboard')
            ->assertSee('Assigned Organization')
            ->assertDontSee('Other Organization')
            ->assertSee(route('gpoa.review.index'), false)
            ->assertSee('Awaiting your review');
    }

    public function test_dean_dashboard_counts_gpoas_at_the_deans_review_stage(): void
    {
        $secretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'org_name' => 'Dean Assigned Organization',
        ]);
        $assignments = $this->assignGpoaReviewers($secretary);
        $this->createGpoaWithReviewStage($secretary, WorkflowSubmission::STAGE_DEAN);

        $this->actingAs($assignments['dean'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dean Dashboard')
            ->assertSee('Dean Assigned Organization')
            ->assertSee(route('gpoa.review.index'), false);
    }

    private function createGpoaWithReviewStage(User $secretary, string $stage): Gpoa
    {
        $gpoa = Gpoa::create([
            'user_id' => $secretary->id,
            'term' => $secretary->term,
            'school_year' => $secretary->school_year,
            'college' => 'Test College',
            'status' => 'submitted',
        ]);
        $workflow = OrganizationWorkflow::create([
            'user_id' => $secretary->id,
            'term' => $secretary->term,
            'school_year' => $secretary->school_year,
            'current_stage' => 'gpoa_submitted',
        ]);
        WorkflowSubmission::create([
            'organization_workflow_id' => $workflow->id,
            'document_type' => OrganizationWorkflow::DOC_GPOA,
            'gpoa_id' => $gpoa->id,
            'version' => 1,
            'status' => WorkflowSubmission::STATUS_SUBMITTED,
            'review_stage' => $stage,
            'is_current' => true,
            'submitted_at' => now(),
        ]);

        return $gpoa;
    }
}

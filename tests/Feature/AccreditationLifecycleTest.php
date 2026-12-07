<?php

namespace Tests\Feature;

use App\Models\AccreditationCycle;
use App\Models\AccreditationCriterion;
use App\Models\AccreditationSubmission;
use App\Models\College;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\Concerns\CreatesGpoaReviewAssignments;
use Tests\TestCase;

class AccreditationLifecycleTest extends TestCase
{
    use RefreshDatabase;
    use CreatesGpoaReviewAssignments;

    public function test_accreditation_runs_through_review_and_computes_a_weighted_final_result(): void
    {
        Storage::fake('private');
        $secretary = $this->createSecretary();
        $reviewers = $this->assignGpoaReviewers($secretary);
        $cycle = $this->createCycle();
        $required = $this->createCriterion($cycle, 'Constitution and bylaws', 70, true);
        $optional = $this->createCriterion($cycle, 'Membership records', 30, false);

        $this->actingAs($secretary)
            ->get(route('accreditation.index'))
            ->assertOk()
            ->assertSee('Annual Accreditation');
        $this->actingAs($secretary)
            ->get(route('accreditation.prepare', [$cycle, 'organization_id' => $reviewers['organization']->id]))
            ->assertOk()
            ->assertSee('Constitution and bylaws');

        $this->post(route('accreditation.drafts.store', $cycle), [
            'organization_id' => $reviewers['organization']->id,
            'requirements' => [
                $required->id => ['notes' => 'Current signed constitution.'],
                $optional->id => ['notes' => ''],
            ],
        ])->assertRedirect();
        $submission = AccreditationSubmission::query()->firstOrFail();
        $this->assertSame(AccreditationSubmission::STATUS_DRAFT, $submission->status);

        $this->post(route('accreditation.submit', $submission))
            ->assertSessionHasErrors('requirements');

        $this->post(route('accreditation.drafts.store', $cycle), [
            'organization_id' => $reviewers['organization']->id,
            'requirements' => [
                $required->id => [
                    'notes' => 'Current signed constitution.',
                    'evidence' => $this->validPdf('constitution.pdf'),
                ],
                $optional->id => ['notes' => 'Records are being updated.'],
            ],
        ])->assertRedirect();

        $submission->refresh()->load('items');
        $requiredItem = $submission->items->firstWhere('accreditation_criterion_id', $required->id);
        $optionalItem = $submission->items->firstWhere('accreditation_criterion_id', $optional->id);
        $this->assertNotNull($requiredItem->evidence_path);
        Storage::disk('private')->assertExists($requiredItem->evidence_path);

        $this->post(route('accreditation.submit', $submission))
            ->assertRedirect(route('accreditation.show', $submission));
        $submission->refresh();
        $this->assertSame(AccreditationSubmission::STATUS_SUBMITTED, $submission->status);
        $this->assertSame(AccreditationSubmission::STAGE_ADVISER, $submission->review_stage);

        $this->actingAs($reviewers['dean'])
            ->post(route('accreditation.review', $submission), ['decision' => 'endorse'])
            ->assertForbidden();
        $this->actingAs($reviewers['adviser'])
            ->get(route('accreditation.show', $submission))
            ->assertOk()
            ->assertSee('Review this submission');
        $this->actingAs($reviewers['adviser'])
            ->get(route('accreditation.review.index'))
            ->assertOk()
            ->assertSee($reviewers['organization']->name);
        $this->post(route('accreditation.review', $submission), [
            'decision' => 'endorse',
            'remarks' => 'Evidence is complete.',
        ])->assertRedirect();
        $submission->refresh();
        $this->assertSame(AccreditationSubmission::STAGE_DEAN, $submission->review_stage);

        $this->actingAs($reviewers['dean'])
            ->post(route('accreditation.review', $submission), [
                'decision' => 'endorse',
                'scores' => [
                    $requiredItem->id => 80,
                    $optionalItem->id => 80,
                ],
            ])->assertRedirect();
        $submission->refresh();
        $this->assertSame(AccreditationSubmission::STAGE_OSDW_HEAD, $submission->review_stage);
            $this->assertSame('80.00', $requiredItem->fresh()->college_score);
            $this->assertNull($requiredItem->fresh()->score);

        $this->actingAs($reviewers['admin'])
            ->get(route('accreditation.show', $submission))
            ->assertOk()
            ->assertSee('Finalize evaluation');
        $this->post(route('accreditation.review', $submission), [
                'decision' => 'finalize',
                'scores' => [
                    $requiredItem->id => 90,
                    $optionalItem->id => 80,
                ],
                'remarks' => 'Final institutional evaluation.',
            ])
            ->assertRedirect();

        $submission->refresh();
        $this->assertSame(AccreditationSubmission::STATUS_APPROVED, $submission->status);
        $this->assertSame('accredited', $submission->outcome);
        $this->assertSame('87.00', $submission->score);
        $this->assertSame('80.00', $requiredItem->fresh()->college_score);
        $this->assertSame('90.00', $requiredItem->fresh()->score);
        $this->assertDatabaseHas('accreditation_events', [
            'accreditation_submission_id' => $submission->id,
            'action' => 'finalized',
            'to_status' => AccreditationSubmission::STATUS_APPROVED,
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $secretary->id,
            'type' => 'accreditation_finalized',
        ]);

        $this->actingAs($secretary)
            ->get(route('accreditation.evidence', [$submission, $requiredItem]))
            ->assertOk();
    }

    public function test_returned_submission_can_be_resubmitted_as_a_new_immutable_version(): void
    {
        Storage::fake('private');
        $secretary = $this->createSecretary();
        $reviewers = $this->assignGpoaReviewers($secretary);
        $cycle = $this->createCycle();
        $criterion = $this->createCriterion($cycle, 'Annual report', 100, true);

        $this->actingAs($secretary)->post(route('accreditation.drafts.store', $cycle), [
            'organization_id' => $reviewers['organization']->id,
            'requirements' => [
                $criterion->id => [
                    'notes' => 'First version',
                    'evidence' => $this->validPdf('annual-report.pdf'),
                ],
            ],
        ])->assertRedirect();
        $firstVersion = AccreditationSubmission::query()->firstOrFail();
        $firstItem = $firstVersion->items()->firstOrFail();

        $this->post(route('accreditation.submit', $firstVersion))->assertRedirect();
        $this->actingAs($reviewers['adviser'])->post(route('accreditation.review', $firstVersion), [
            'decision' => 'endorse',
        ])->assertRedirect();
        $this->actingAs($reviewers['dean'])->post(route('accreditation.review', $firstVersion), [
            'decision' => 'endorse',
            'scores' => [$firstItem->id => 75],
        ])->assertRedirect();
        $this->actingAs($reviewers['admin'])->post(route('accreditation.review', $firstVersion), [
            'decision' => 'return',
            'remarks' => 'Please update the annual evidence.',
        ])->assertRedirect();

        $this->actingAs($secretary)->post(route('accreditation.drafts.store', $cycle), [
            'organization_id' => $reviewers['organization']->id,
            'requirements' => [
                $criterion->id => ['notes' => 'Updated reporting year: 2026.'],
            ],
        ])->assertRedirect();

        $secondVersion = AccreditationSubmission::query()->where('version', 2)->firstOrFail();
        $this->assertSame(AccreditationSubmission::STATUS_RETURNED, $firstVersion->fresh()->status);
        $this->assertFalse($firstVersion->fresh()->is_current);
        $this->assertSame(AccreditationSubmission::STATUS_DRAFT, $secondVersion->status);
        $this->assertSame($firstItem->evidence_path, $secondVersion->items()->firstOrFail()->evidence_path);
        $this->assertSame('First version', $firstVersion->items()->firstOrFail()->organization_notes);
        $this->assertSame('75.00', $firstVersion->items()->firstOrFail()->college_score);
        $this->assertNull($secondVersion->items()->firstOrFail()->college_score);

        $this->expectException(LogicException::class);
        $firstVersion->update(['snapshot' => ['requirements' => []]]);
    }

    public function test_submission_records_and_evidence_are_scoped_to_the_assigned_organization(): void
    {
        Storage::fake('private');
        $secretary = $this->createSecretary('First Organization');
        $reviewers = $this->assignGpoaReviewers($secretary);
        $cycle = $this->createCycle();
        $criterion = $this->createCriterion($cycle, 'Constitution', 100, true);
        $this->actingAs($secretary)->post(route('accreditation.drafts.store', $cycle), [
            'organization_id' => $reviewers['organization']->id,
            'requirements' => [$criterion->id => ['notes' => 'Initial draft']],
        ])->assertRedirect();
        $submission = AccreditationSubmission::query()->firstOrFail();
        $item = $submission->items()->firstOrFail();
        $path = 'accreditation/evidence/' . $reviewers['organization']->id . '/private.pdf';
        Storage::disk('private')->put($path, 'private evidence');
        $item->update(['evidence_path' => $path]);

        $otherOrganization = Organization::create([
            'name' => 'Other Organization',
            'type' => 'Student Organization',
            'college' => $reviewers['college']->name,
            'college_id' => $reviewers['college']->id,
            'is_active' => true,
        ]);
        $otherSecretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'organization_id' => $otherOrganization->id,
            'org_name' => $otherOrganization->name,
        ]);
        OrganizationAssignment::create([
            'organization_id' => $otherOrganization->id,
            'user_id' => $otherSecretary->id,
            'role' => OrganizationAssignment::ROLE_SECRETARY,
            'current_assignment_key' => $otherOrganization->id . ':' . OrganizationAssignment::ROLE_SECRETARY,
            'current_user_role_key' => $otherSecretary->id . ':' . OrganizationAssignment::ROLE_SECRETARY,
        ]);

        $this->actingAs($otherSecretary)->get(route('accreditation.show', $submission))->assertForbidden();
        $this->get(route('accreditation.evidence', [$submission, $item]))->assertForbidden();
        $this->post(route('accreditation.drafts.store', $cycle), [
            'organization_id' => $reviewers['organization']->id,
            'requirements' => [$criterion->id => ['notes' => 'Unauthorized update']],
        ])->assertForbidden();
        $this->assertSame('Initial draft', $submission->items()->firstOrFail()->organization_notes);
    }

    public function test_submitted_evidence_cannot_be_changed_or_deleted_through_stale_models(): void
    {
        $secretary = $this->createSecretary();
        $reviewers = $this->assignGpoaReviewers($secretary);
        $cycle = $this->createCycle();
        $criterion = $this->createCriterion($cycle, 'Optional evidence', 100, false);

        $this->actingAs($secretary)->post(route('accreditation.drafts.store', $cycle), [
            'organization_id' => $reviewers['organization']->id,
            'requirements' => [$criterion->id => ['notes' => 'Draft note']],
        ])->assertRedirect();
        $submission = AccreditationSubmission::query()->firstOrFail();
        $staleItem = $submission->items()->firstOrFail();
        $this->post(route('accreditation.submit', $submission))->assertRedirect();

        try {
            $staleItem->update(['evidence_path' => 'accreditation/evidence/forged.pdf']);
            $this->fail('A stale evidence model must not change a submitted file reference.');
        } catch (LogicException) {
            $this->assertDatabaseHas('accreditation_items', [
                'id' => $staleItem->id,
                'evidence_path' => null,
            ]);
        }

        try {
            $staleItem->delete();
            $this->fail('A stale evidence model must not delete submitted evidence.');
        } catch (LogicException) {
            $this->assertDatabaseHas('accreditation_items', ['id' => $staleItem->id]);
        }
    }

    public function test_admin_configures_cycles_and_criteria_lock_after_a_draft_exists(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $secretary = $this->createSecretary();
        $reviewers = $this->assignGpoaReviewers($secretary);

        $this->actingAs($secretary)->get(route('admin.accreditation.index'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.accreditation.cycles.store'), [
            'name' => 'Organization Accreditation',
            'school_year' => '2026-2027',
            'opens_at' => now()->toDateString(),
            'deadline_at' => now()->addDays(14)->toDateString(),
            'accredited_score' => 85,
            'conditional_score' => 70,
        ])->assertRedirect();
        $cycle = AccreditationCycle::query()->firstOrFail();
        $this->post(route('admin.accreditation.criteria.store', $cycle), [
            'name' => 'Organization Constitution',
            'description' => 'Current approved governing document.',
            'weight' => 100,
            'max_score' => 100,
            'is_required' => 1,
            'is_active' => 1,
        ])->assertRedirect();
        $criterion = AccreditationCriterion::query()->firstOrFail();
        $this->actingAs($admin)->get(route('admin.accreditation.index'))
            ->assertOk()
            ->assertSee('Organization Accreditation');
        $this->patch(route('admin.accreditation.cycles.update', $cycle), [
            'name' => $cycle->name,
            'school_year' => $cycle->school_year,
            'opens_at' => now()->toDateString(),
            'deadline_at' => now()->addDays(14)->toDateString(),
            'status' => 'open',
            'accredited_score' => 85,
            'conditional_score' => 70,
        ])->assertRedirect();
        $this->assertSame(AccreditationCycle::STATUS_OPEN, $cycle->fresh()->status);

        $this->actingAs($secretary)->post(route('accreditation.drafts.store', $cycle), [
            'organization_id' => $reviewers['organization']->id,
            'requirements' => [$criterion->id => ['notes' => 'Draft']],
        ])->assertRedirect();

        $this->actingAs($admin)->patch(route('admin.accreditation.criteria.update', $criterion), [
            'name' => 'Changed after use',
            'weight' => 100,
            'max_score' => 100,
            'is_required' => 1,
            'is_active' => 1,
        ])->assertStatus(409);

        $this->get(route('accreditation.reports', ['cycle_id' => $cycle->id]))
            ->assertOk()
            ->assertSee('First Organization');

        $otherCollege = College::create(['name' => 'Other College', 'is_active' => true]);
        Organization::create([
            'name' => 'Organization Outside Assigned College',
            'type' => 'Student Organization',
            'college' => $otherCollege->name,
            'college_id' => $otherCollege->id,
            'is_active' => true,
        ]);
        $this->actingAs($reviewers['dean'])
            ->get(route('accreditation.reports', ['cycle_id' => $cycle->id]))
            ->assertOk()
            ->assertSee('First Organization')
            ->assertDontSee('Organization Outside Assigned College');
    }

    private function createSecretary(string $organizationName = 'First Organization'): User
    {
        return User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'org_name' => $organizationName,
        ]);
    }

    private function createCycle(): AccreditationCycle
    {
        return AccreditationCycle::create([
            'name' => 'Annual Accreditation',
            'school_year' => '2026-2027',
            'opens_at' => now()->toDateString(),
            'deadline_at' => now()->addDays(14)->toDateString(),
            'status' => AccreditationCycle::STATUS_OPEN,
            'accredited_score' => 85,
            'conditional_score' => 70,
        ]);
    }

    private function createCriterion(
        AccreditationCycle $cycle,
        string $name,
        float $weight,
        bool $required
    ): AccreditationCriterion {
        return $cycle->criteria()->create([
            'name' => $name,
            'description' => 'Evidence for ' . strtolower($name) . '.',
            'weight' => $weight,
            'max_score' => 100,
            'is_required' => $required,
            'is_active' => true,
        ]);
    }

    private function validPdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\nxref\n0 1\n0000000000 65535 f \ntrailer\n<< /Root 1 0 R >>\nstartxref\n9\n%%EOF\n"
        );
    }
}

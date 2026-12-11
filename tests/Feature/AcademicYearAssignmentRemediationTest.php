<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\College;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcademicYearAssignmentRemediationTest extends TestCase
{
    use RefreshDatabase;

    public function test_assignment_to_active_academic_year_is_allowed(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'account_status' => 'active']);
        $organization = Organization::create(['name' => 'Test Organization', 'is_active' => true]);
        $adviser = User::factory()->create(['role' => User::ROLE_ADVISER, 'account_status' => 'active']);
        $secretary = User::factory()->create(['role' => User::ROLE_SECRETARY, 'account_status' => 'active']);
        AcademicYear::create(['name' => '2026-2027', 'is_active' => true]);

        $this->actingAs($admin)->post(route('admin.assignments.organization'), [
            'organization_id' => $organization->id,
            'adviser_user_id' => $adviser->id,
            'secretary_user_id' => $secretary->id,
            'school_year' => '2026-2027',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('organization_assignments', [
            'organization_id' => $organization->id,
            'school_year' => '2026-2027',
        ]);
    }

    public function test_assignment_to_closed_academic_year_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'account_status' => 'active']);
        $organization = Organization::create(['name' => 'Test Organization', 'is_active' => true]);
        $adviser = User::factory()->create(['role' => User::ROLE_ADVISER, 'account_status' => 'active']);
        $secretary = User::factory()->create(['role' => User::ROLE_SECRETARY, 'account_status' => 'active']);
        AcademicYear::create(['name' => '2026-2027', 'is_active' => false]);

        $this->actingAs($admin)->post(route('admin.assignments.organization'), [
            'organization_id' => $organization->id,
            'adviser_user_id' => $adviser->id,
            'secretary_user_id' => $secretary->id,
            'school_year' => '2026-2027',
        ])->assertSessionHasErrors('school_year');

        $this->assertDatabaseMissing('organization_assignments', ['organization_id' => $organization->id]);
    }

    public function test_assignment_is_rejected_when_no_active_academic_year_exists(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'account_status' => 'active']);
        $organization = Organization::create(['name' => 'Test Organization', 'is_active' => true]);
        $adviser = User::factory()->create(['role' => User::ROLE_ADVISER, 'account_status' => 'active']);
        $secretary = User::factory()->create(['role' => User::ROLE_SECRETARY, 'account_status' => 'active']);

        $this->actingAs($admin)->post(route('admin.assignments.organization'), [
            'organization_id' => $organization->id,
            'adviser_user_id' => $adviser->id,
            'secretary_user_id' => $secretary->id,
            'school_year' => '2026-2027',
        ])->assertSessionHasErrors('school_year');
    }

    public function test_account_creation_rejects_closed_academic_year(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'account_status' => 'active']);
        $organization = Organization::create(['name' => 'CSC', 'is_active' => true]);
        AcademicYear::create(['name' => '2026-2027', 'is_active' => false]);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Pending Adviser',
            'email' => 'pending-adviser@example.com',
            'role' => User::ROLE_ADVISER,
            'organization_id' => $organization->id,
            'school_year' => '2026-2027',
        ])->assertSessionHasErrors('school_year');

        $this->assertDatabaseMissing('users', ['email' => 'pending-adviser@example.com']);
    }

    public function test_account_edit_rejects_closed_academic_year(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'account_status' => 'active']);
        $college = College::create(['name' => 'Test College', 'is_active' => true]);
        $dean = User::factory()->create(['role' => User::ROLE_DEAN, 'account_status' => 'active']);
        AcademicYear::create(['name' => '2026-2027', 'is_active' => false]);

        $this->actingAs($admin)->patch(route('admin.users.update', $dean), [
            'name' => $dean->name,
            'email' => $dean->email,
            'role' => User::ROLE_DEAN,
            'college_id' => $college->id,
            'school_year' => '2026-2027',
        ])->assertSessionHasErrors('school_year');

        $this->assertSame('active', $dean->fresh()->account_status);
    }

    public function test_non_admin_cannot_access_assignment_management(): void
    {
        $secretary = User::factory()->create(['role' => User::ROLE_SECRETARY, 'account_status' => 'active']);

        $this->actingAs($secretary)->get(route('admin.assignments.index'))->assertForbidden();
        $this->actingAs($secretary)->get(route('admin.academic-years.index'))->assertForbidden();
    }

    public function test_assignment_history_is_preserved_when_new_assignment_is_created(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'account_status' => 'active']);
        $organization = Organization::create(['name' => 'Historical Organization', 'is_active' => true]);
        $oldAdviser = User::factory()->create(['role' => User::ROLE_ADVISER, 'account_status' => 'active']);
        $newAdviser = User::factory()->create(['role' => User::ROLE_ADVISER, 'account_status' => 'active']);
        AcademicYear::create(['name' => '2027-2028', 'is_active' => true]);

        $old = OrganizationAssignment::create([
            'organization_id' => $organization->id,
            'user_id' => $oldAdviser->id,
            'role' => OrganizationAssignment::ROLE_ADVISER,
            'school_year' => '2026-2027',
            'started_at' => now()->subYear(),
            'ended_at' => null,
            'current_assignment_key' => $organization->id.':'.OrganizationAssignment::ROLE_ADVISER,
        ]);

        $this->actingAs($admin)->post(route('admin.assignments.organization'), [
            'organization_id' => $organization->id,
            'adviser_user_id' => $newAdviser->id,
            'secretary_user_id' => User::factory()->create(['role' => User::ROLE_SECRETARY, 'account_status' => 'active'])->id,
            'school_year' => '2027-2028',
        ])->assertSessionHasNoErrors();

        $this->assertNotNull($old->fresh()->ended_at);
        $this->assertDatabaseHas('organization_assignments', [
            'organization_id' => $organization->id,
            'user_id' => $oldAdviser->id,
            'school_year' => '2026-2027',
        ]);
        $this->assertDatabaseHas('organization_assignments', [
            'organization_id' => $organization->id,
            'user_id' => $newAdviser->id,
            'school_year' => '2027-2028',
        ]);
    }

    public function test_public_registration_route_is_disabled_and_invitation_controller_is_used(): void
    {
        $this->get('/register')->assertNotFound();
        $this->get('/account/invitation/not-a-real-token')->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\CollegeDeanAssignment;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\User;
use App\Services\OrganizationAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationAccessServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_role_is_scoped_to_its_assigned_college_or_organization(): void
    {
        $collegeOne = $this->createCollege('College One');
        $collegeTwo = $this->createCollege('College Two');
        $organizationOne = $this->createOrganization('Organization One', $collegeOne);
        $organizationTwo = $this->createOrganization('Organization Two', $collegeOne);
        $organizationThree = $this->createOrganization('Organization Three', $collegeTwo);
        $inactiveOrganization = $this->createOrganization('Inactive Organization', $collegeTwo, false);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $dean = User::factory()->create(['role' => User::ROLE_DEAN]);
        $adviser = User::factory()->create(['role' => User::ROLE_ADVISER]);
        $secretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'organization_id' => $organizationOne->id,
        ]);
        $otherSecretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'organization_id' => $organizationTwo->id,
        ]);

        CollegeDeanAssignment::create([
            'college_id' => $collegeOne->id,
            'user_id' => $dean->id,
            'school_year' => '2026-2027',
            'started_at' => now(),
            'assigned_by' => $admin->id,
            'current_assignment_key' => (string) $collegeOne->id,
        ]);
        $this->assign($organizationOne, $adviser, OrganizationAssignment::ROLE_ADVISER);
        $this->assign($organizationOne, $secretary, OrganizationAssignment::ROLE_SECRETARY);
        $this->assign($organizationTwo, $otherSecretary, OrganizationAssignment::ROLE_SECRETARY);

        $access = app(OrganizationAccessService::class);

        $this->assertEqualsCanonicalizing(
            [$organizationOne->id, $organizationTwo->id, $organizationThree->id, $inactiveOrganization->id],
            $access->organizationIds($admin)
        );
        $this->assertEqualsCanonicalizing(
            [$organizationOne->id, $organizationTwo->id],
            $access->organizationIds($dean)
        );
        $this->assertSame([$organizationOne->id], $access->organizationIds($adviser));
        $this->assertSame([$organizationOne->id], $access->organizationIds($secretary));
        $this->assertSame([$organizationTwo->id], $access->organizationIds($otherSecretary));
    }

    private function createCollege(string $name): College
    {
        return College::create(['name' => $name, 'is_active' => true]);
    }

    private function createOrganization(string $name, College $college, bool $isActive = true): Organization
    {
        return Organization::create([
            'name' => $name,
            'type' => 'Student Organization',
            'college' => $college->name,
            'college_id' => $college->id,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'is_active' => $isActive,
        ]);
    }

    private function assign(Organization $organization, User $user, string $role): void
    {
        OrganizationAssignment::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => $role,
            'school_year' => '2026-2027',
            'started_at' => now(),
            'assigned_by' => $user->id,
            'current_assignment_key' => $organization->id . ':' . $role,
            'current_user_role_key' => $role === OrganizationAssignment::ROLE_SECRETARY
                ? $user->id . ':' . $role
                : null,
        ]);
    }
}

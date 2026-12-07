<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfficerRestoreAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_organization_user_can_restore_an_officer_in_their_own_organization(): void
    {
        $organization = $this->createOrganization('Organization One');
        $actor = User::factory()->create([
            'role' => 'user',
            'organization_id' => $organization->id,
        ]);
        $officer = User::factory()->create([
            'role' => 'user',
            'organization_id' => $organization->id,
            'officer_status' => 'archived',
            'archived_at' => now(),
        ]);

        $this->actingAs($actor)
            ->post(route('organization.officers.restore', $officer))
            ->assertRedirect();

        $this->assertDatabaseHas('users', [
            'id' => $officer->id,
            'officer_status' => 'active',
            'archived_at' => null,
            'archived_reason' => null,
        ]);
    }

    public function test_organization_user_cannot_restore_an_officer_from_another_organization(): void
    {
        $actorOrganization = $this->createOrganization('Organization One');
        $targetOrganization = $this->createOrganization('Organization Two');
        $actor = User::factory()->create([
            'role' => 'user',
            'organization_id' => $actorOrganization->id,
        ]);
        $officer = User::factory()->create([
            'role' => 'user',
            'organization_id' => $targetOrganization->id,
            'officer_status' => 'archived',
            'archived_at' => now(),
        ]);

        $this->actingAs($actor)
            ->post(route('organization.officers.restore', $officer))
            ->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $officer->id,
            'officer_status' => 'archived',
        ]);
    }

    public function test_organization_user_cannot_archive_an_officer_from_another_organization(): void
    {
        $actorOrganization = $this->createOrganization('Organization One');
        $targetOrganization = $this->createOrganization('Organization Two');
        $actor = User::factory()->create([
            'role' => 'user',
            'organization_id' => $actorOrganization->id,
        ]);
        $officer = User::factory()->create([
            'role' => 'user',
            'organization_id' => $targetOrganization->id,
        ]);

        $this->actingAs($actor)
            ->post(route('organization.officers.archive', $officer))
            ->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $officer->id,
            'officer_status' => 'active',
            'archived_at' => null,
        ]);
    }

    public function test_admin_can_restore_an_officer_from_another_organization(): void
    {
        $organization = $this->createOrganization('Organization One');
        $admin = User::factory()->create(['role' => 'admin']);
        $officer = User::factory()->create([
            'role' => 'user',
            'organization_id' => $organization->id,
            'officer_status' => 'archived',
            'archived_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.officers.restore', $officer))
            ->assertRedirect();

        $this->assertDatabaseHas('users', [
            'id' => $officer->id,
            'officer_status' => 'active',
            'archived_at' => null,
        ]);
    }

    private function createOrganization(string $name): Organization
    {
        return Organization::create([
            'name' => $name,
            'type' => 'Minor Student Organization',
            'college' => 'CICS',
            'is_active' => true,
            'term' => '1st Term',
            'school_year' => '2026-2027',
        ]);
    }
}

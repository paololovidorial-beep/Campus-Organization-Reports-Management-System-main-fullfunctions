<?php

namespace Tests\Concerns;

use App\Models\College;
use App\Models\CollegeDeanAssignment;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\User;

trait CreatesGpoaReviewAssignments
{
    protected function assignGpoaReviewers(User $secretary): array
    {
        $organization = $secretary->organization;
        if (! $organization) {
            $organization = Organization::create([
                'name' => $secretary->org_name ?: 'Test Organization',
                'type' => 'Major Student Organization',
                'college' => 'Test College',
                'is_active' => true,
            ]);
            $secretary->update(['organization_id' => $organization->id]);
        }

        $college = College::query()->firstOrCreate(
            ['name' => $organization->college ?: 'Test College'],
            ['code' => 'TST', 'is_active' => true]
        );
        $organization->update(['college_id' => $college->id]);

        $adviser = User::factory()->create(['role' => User::ROLE_ADVISER]);
        $dean = User::factory()->create(['role' => User::ROLE_DEAN]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        OrganizationAssignment::create([
            'organization_id' => $organization->id,
            'user_id' => $secretary->id,
            'role' => OrganizationAssignment::ROLE_SECRETARY,
            'school_year' => $secretary->school_year,
            'current_assignment_key' => $organization->id . ':' . OrganizationAssignment::ROLE_SECRETARY,
            'current_user_role_key' => $secretary->id . ':' . OrganizationAssignment::ROLE_SECRETARY,
        ]);
        OrganizationAssignment::create([
            'organization_id' => $organization->id,
            'user_id' => $adviser->id,
            'role' => OrganizationAssignment::ROLE_ADVISER,
            'school_year' => $secretary->school_year,
        ]);
        CollegeDeanAssignment::create([
            'college_id' => $college->id,
            'user_id' => $dean->id,
            'school_year' => $secretary->school_year,
        ]);

        return compact('organization', 'college', 'adviser', 'dean', 'admin');
    }
}

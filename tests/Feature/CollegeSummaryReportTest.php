<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\CollegeDeanAssignment;
use App\Models\Gpoa;
use App\Models\GpoaActivity;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollegeSummaryReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_dean_activity_report_and_export_are_limited_to_assigned_colleges(): void
    {
        $assignedCollege = College::create(['name' => 'Assigned College', 'is_active' => true]);
        $otherCollege = College::create(['name' => 'Other College', 'is_active' => true]);
        $dean = User::factory()->create(['role' => User::ROLE_DEAN]);
        CollegeDeanAssignment::create([
            'college_id' => $assignedCollege->id,
            'user_id' => $dean->id,
            'school_year' => '2026-2027',
            'current_assignment_key' => (string) $assignedCollege->id,
        ]);

        $assignedOrganization = $this->createOrganization('Assigned Organization', $assignedCollege);
        $otherOrganization = $this->createOrganization('Other Organization', $otherCollege);
        $assignedOwner = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'organization_id' => $assignedOrganization->id,
            'org_name' => 'Assigned Organization',
        ]);
        $otherOwner = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'organization_id' => $otherOrganization->id,
            'org_name' => 'Other Organization',
        ]);
        $this->createActivity($assignedOwner, 'Assigned activity');
        $this->createActivity($otherOwner, 'Other college activity');

        $this->actingAs($dean)
            ->get(route('reports.college-summary'))
            ->assertOk()
            ->assertSee('Assigned activity')
            ->assertDontSee('Other college activity')
            ->assertDontSee('Other Organization');

        $this->get(route('reports.college-summary.download'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('content-disposition');
    }

    public function test_adviser_cannot_open_dean_college_activity_report(): void
    {
        $adviser = User::factory()->create(['role' => User::ROLE_ADVISER]);

        $this->actingAs($adviser)
            ->get(route('reports.college-summary'))
            ->assertForbidden();

        $this->get(route('reports.college-summary.download'))
            ->assertForbidden();
    }

    private function createOrganization(string $name, College $college): Organization
    {
        return Organization::create([
            'name' => $name,
            'college' => $college->name,
            'college_id' => $college->id,
            'school_year' => '2026-2027',
            'term' => '1st Term',
            'is_active' => true,
        ]);
    }

    private function createActivity(User $owner, string $title): void
    {
        $gpoa = Gpoa::create([
            'user_id' => $owner->id,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'college' => $owner->organization->college,
            'status' => 'approved',
        ]);
        GpoaActivity::create([
            'gpoa_id' => $gpoa->id,
            'title' => $title,
            'category' => 'Community',
            'date' => '2026-10-12',
            'venue' => 'Campus Hall',
        ]);
    }
}

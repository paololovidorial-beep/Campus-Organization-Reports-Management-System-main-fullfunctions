<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\CollegeDeanAssignment;
use App\Models\AccreditationCycle;
use App\Models\DocumentDeadline;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentDeadlineReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduled_reminders_are_idempotent_and_go_only_to_relevant_assignees(): void
    {
        $college = College::create(['name' => 'Reminder College', 'is_active' => true]);
        $organization = Organization::create([
            'name' => 'Reminder Organization',
            'college' => $college->name,
            'college_id' => $college->id,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'is_active' => true,
        ]);
        $secretary = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'organization_id' => $organization->id,
        ]);
        $adviser = User::factory()->create(['role' => User::ROLE_ADVISER]);
        $dean = User::factory()->create(['role' => User::ROLE_DEAN]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $unrelatedAdviser = User::factory()->create(['role' => User::ROLE_ADVISER]);
        $unrelatedOrganization = Organization::create([
            'name' => 'Unrelated Organization',
            'term' => '1st Term',
            'school_year' => '2027-2028',
            'is_active' => true,
        ]);

        OrganizationAssignment::create([
            'organization_id' => $organization->id,
            'user_id' => $secretary->id,
            'role' => OrganizationAssignment::ROLE_SECRETARY,
            'school_year' => '2026-2027',
            'current_assignment_key' => $organization->id . ':' . OrganizationAssignment::ROLE_SECRETARY,
            'current_user_role_key' => $secretary->id . ':' . OrganizationAssignment::ROLE_SECRETARY,
        ]);
        OrganizationAssignment::create([
            'organization_id' => $organization->id,
            'user_id' => $adviser->id,
            'role' => OrganizationAssignment::ROLE_ADVISER,
            'school_year' => '2026-2027',
            'current_assignment_key' => $organization->id . ':' . OrganizationAssignment::ROLE_ADVISER,
        ]);
        OrganizationAssignment::create([
            'organization_id' => $unrelatedOrganization->id,
            'user_id' => $unrelatedAdviser->id,
            'role' => OrganizationAssignment::ROLE_ADVISER,
            'school_year' => '2027-2028',
            'current_assignment_key' => $unrelatedOrganization->id . ':' . OrganizationAssignment::ROLE_ADVISER,
        ]);
        CollegeDeanAssignment::create([
            'college_id' => $college->id,
            'user_id' => $dean->id,
            'school_year' => '2026-2027',
            'current_assignment_key' => (string) $college->id,
        ]);
        DocumentDeadline::create([
            'document_type' => DocumentDeadline::TYPE_ACTIVITY_REPORT,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'deadline_date' => today()->addDays(3),
        ]);
        AccreditationCycle::create([
            'name' => '2026-2027 Accreditation',
            'school_year' => '2026-2027',
            'deadline_at' => today()->addDays(3),
            'status' => AccreditationCycle::STATUS_OPEN,
        ]);

        $this->artisan('orgtrack:send-deadline-reminders')
            ->expectsOutput('Created 8 deadline reminder(s).')
            ->assertSuccessful();
        $this->artisan('orgtrack:send-deadline-reminders')
            ->expectsOutput('Created 0 deadline reminder(s).')
            ->assertSuccessful();

        foreach ([$secretary, $adviser, $dean, $admin] as $recipient) {
            $this->assertDatabaseHas('user_notifications', [
                'user_id' => $recipient->id,
                'type' => 'document_deadline_reminder',
            ]);
            $this->assertDatabaseHas('user_notifications', [
                'user_id' => $recipient->id,
                'type' => 'accreditation_deadline_reminder',
            ]);
        }
        $this->assertDatabaseMissing('user_notifications', [
            'user_id' => $unrelatedAdviser->id,
            'type' => 'document_deadline_reminder',
        ]);
        $this->assertDatabaseCount('user_notifications', 8);
    }
}

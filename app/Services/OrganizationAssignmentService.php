<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\College;
use App\Models\CollegeDeanAssignment;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\OrganizationCollegeAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrganizationAssignmentService
{
    public function assignOrganizationRole(
        Organization $organization,
        User $assignee,
        string $role,
        string $schoolYear,
        User $actor
    ): OrganizationAssignment {
        $this->assertActiveAcademicYear($schoolYear);

        $expectedUserRole = match ($role) {
            OrganizationAssignment::ROLE_ADVISER => User::ROLE_ADVISER,
            OrganizationAssignment::ROLE_SECRETARY => User::ROLE_SECRETARY,
            default => null,
        };

        if ($expectedUserRole === null
            || $assignee->role !== $expectedUserRole
            || $assignee->officer_status === 'archived'
            || $assignee->archived_at !== null) {
            throw ValidationException::withMessages([
                'assignment' => 'Select an account with the matching organization role.',
            ]);
        }

        if ($role === OrganizationAssignment::ROLE_SECRETARY
            && $assignee->organization_id !== null
            && (int) $assignee->organization_id !== (int) $organization->id) {
            throw ValidationException::withMessages([
                'secretary_user_id' => 'A Secretary account cannot be reassigned to a different organization. Create or select an account for this organization.',
            ]);
        }

        return DB::transaction(function () use ($organization, $assignee, $role, $schoolYear, $actor): OrganizationAssignment {
            $organization->newQuery()->whereKey($organization->id)->lockForUpdate()->first();
            $current = OrganizationAssignment::query()
                ->where('organization_id', $organization->id)
                ->where('role', $role)
                ->whereNull('ended_at')
                ->lockForUpdate()
                ->first();

            if ($current && (int) $current->user_id === (int) $assignee->id && $current->school_year === $schoolYear) {
                if ($role === OrganizationAssignment::ROLE_SECRETARY) {
                    $this->syncSecretaryAccount($organization, $assignee);
                }

                return $current;
            }

            if ($role === OrganizationAssignment::ROLE_SECRETARY) {
                OrganizationAssignment::query()
                    ->where('user_id', $assignee->id)
                    ->where('role', $role)
                    ->whereNull('ended_at')
                    ->where('organization_id', '!=', $organization->id)
                    ->lockForUpdate()
                    ->get()
                    ->each(fn (OrganizationAssignment $assignment) => $this->endOrganizationAssignment($assignment, $actor));
            }

            if ($current) {
                $this->endOrganizationAssignment($current, $actor);
            }

            $assignment = $organization->assignments()->create([
                'user_id' => $assignee->id,
                'role' => $role,
                'school_year' => $schoolYear,
                'started_at' => now(),
                'assigned_by' => $actor->id,
                'assignee_name' => $assignee->name,
                'assignee_email' => $assignee->email,
                'current_assignment_key' => $organization->id . ':' . $role,
                'current_user_role_key' => $role === OrganizationAssignment::ROLE_SECRETARY
                    ? $assignee->id . ':' . $role
                    : null,
            ]);

            if ($role === OrganizationAssignment::ROLE_SECRETARY) {
                $this->syncSecretaryAccount($organization, $assignee);
            }

            $this->logAssignment($actor, $assignment, $current);

            return $assignment;
        });
    }

    public function assignDean(College $college, User $assignee, string $schoolYear, User $actor): CollegeDeanAssignment
    {
        $this->assertActiveAcademicYear($schoolYear);

        if (! $assignee->isDean() || $assignee->officer_status === 'archived' || $assignee->archived_at !== null) {
            throw ValidationException::withMessages([
                'dean_user_id' => 'Select an account with the Dean role.',
            ]);
        }

        return DB::transaction(function () use ($college, $assignee, $schoolYear, $actor): CollegeDeanAssignment {
            $college->newQuery()->whereKey($college->id)->lockForUpdate()->first();
            $current = CollegeDeanAssignment::query()
                ->where('college_id', $college->id)
                ->whereNull('ended_at')
                ->lockForUpdate()
                ->first();

            if ($current && (int) $current->user_id === (int) $assignee->id && $current->school_year === $schoolYear) {
                return $current;
            }

            if ($current) {
                $this->endDeanAssignment($current, $actor);
            }

            $assignment = $college->deanAssignments()->create([
                'user_id' => $assignee->id,
                'school_year' => $schoolYear,
                'started_at' => now(),
                'assigned_by' => $actor->id,
                'assignee_name' => $assignee->name,
                'assignee_email' => $assignee->email,
                'current_assignment_key' => (string) $college->id,
            ]);

            activity('assignments')
                ->causedBy($actor)
                ->performedOn($assignment)
                ->withProperties([
                    'college_id' => $college->id,
                    'school_year' => $schoolYear,
                    'previous_user_id' => $current?->user_id,
                    'new_user_id' => $assignee->id,
                ])
                ->log('college.dean_assigned');

            return $assignment;
        });
    }

    public function assignOrganizationCollege(
        Organization $organization,
        College $college,
        string $schoolYear,
        User $actor
    ): void {
        $this->assertActiveAcademicYear($schoolYear);

        DB::transaction(function () use ($organization, $college, $schoolYear, $actor): void {
            $organization->newQuery()->whereKey($organization->id)->lockForUpdate()->first();
            $current = $organization->collegeAssignments()
                ->current()
                ->lockForUpdate()
                ->first();

            if ($current && (int) $current->college_id === (int) $college->id && $current->school_year === $schoolYear) {
                $organization->update([
                    'college_id' => $college->id,
                    'college' => $college->code ?: $college->name,
                ]);

                return;
            }

            if ($current) {
                $this->endOrganizationCollegeAssignment($current, $actor);
            }

            $assignment = $organization->collegeAssignments()->create([
                'college_id' => $college->id,
                'school_year' => $schoolYear,
                'started_at' => now(),
                'assigned_by' => $actor->id,
                'current_assignment_key' => (string) $organization->id,
            ]);
            $organization->update([
                'college_id' => $college->id,
                'college' => $college->code ?: $college->name,
            ]);

            activity('assignments')
                ->causedBy($actor)
                ->performedOn($assignment)
                ->withProperties([
                    'organization_id' => $organization->id,
                    'school_year' => $schoolYear,
                    'previous_college_id' => $current?->college_id,
                    'new_college_id' => $college->id,
                ])
                ->log('organization.college_changed');
        });
    }

    public function closeAssignmentsForRoleChange(User $user, string $newRole, User $actor): void
    {
        DB::transaction(function () use ($user, $newRole, $actor): void {
            $organizationAssignments = OrganizationAssignment::query()
                ->where('user_id', $user->id)
                ->whereNull('ended_at');

            if ($newRole === User::ROLE_ADVISER) {
                $organizationAssignments->where('role', '!=', OrganizationAssignment::ROLE_ADVISER);
            } elseif ($newRole === User::ROLE_SECRETARY) {
                $organizationAssignments->where('role', '!=', OrganizationAssignment::ROLE_SECRETARY);
            } else {
                $organizationAssignments->whereIn('role', [
                    OrganizationAssignment::ROLE_ADVISER,
                    OrganizationAssignment::ROLE_SECRETARY,
                ]);
            }

            $organizationAssignments->get()
                ->each(fn (OrganizationAssignment $assignment) => $this->endOrganizationAssignment($assignment, $actor));

            if ($newRole !== User::ROLE_DEAN) {
                CollegeDeanAssignment::query()
                    ->where('user_id', $user->id)
                    ->whereNull('ended_at')
                    ->get()
                    ->each(fn (CollegeDeanAssignment $assignment) => $this->endDeanAssignment($assignment, $actor));
            }
        });
    }

    private function endOrganizationAssignment(OrganizationAssignment $assignment, User $actor): void
    {
        $assignment->update([
            'ended_at' => now(),
            'ended_by' => $actor->id,
            'current_assignment_key' => null,
            'current_user_role_key' => null,
        ]);

        activity('assignments')
            ->causedBy($actor)
            ->performedOn($assignment)
            ->withProperties([
                'organization_id' => $assignment->organization_id,
                'role' => $assignment->role,
                'user_id' => $assignment->user_id,
            ])
            ->log('organization.assignment_ended');
    }

    private function endDeanAssignment(CollegeDeanAssignment $assignment, User $actor): void
    {
        $assignment->update([
            'ended_at' => now(),
            'ended_by' => $actor->id,
            'current_assignment_key' => null,
        ]);

        activity('assignments')
            ->causedBy($actor)
            ->performedOn($assignment)
            ->withProperties([
                'college_id' => $assignment->college_id,
                'user_id' => $assignment->user_id,
            ])
            ->log('college.dean_assignment_ended');
    }

    private function endOrganizationCollegeAssignment(OrganizationCollegeAssignment $assignment, User $actor): void
    {
        $assignment->update([
            'ended_at' => now(),
            'ended_by' => $actor->id,
            'current_assignment_key' => null,
        ]);
    }

    private function logAssignment(User $actor, OrganizationAssignment $assignment, ?OrganizationAssignment $previous): void
    {
        activity('assignments')
            ->causedBy($actor)
            ->performedOn($assignment)
            ->withProperties([
                'organization_id' => $assignment->organization_id,
                'role' => $assignment->role,
                'school_year' => $assignment->school_year,
                'previous_user_id' => $previous?->user_id,
                'new_user_id' => $assignment->user_id,
            ])
            ->log('organization.assignment_changed');
    }

    private function syncSecretaryAccount(Organization $organization, User $secretary): void
    {
        $secretary->forceFill([
            'organization_id' => $organization->id,
            'org_name' => $organization->name,
            'org_type' => $organization->type,
            'college' => $organization->college,
            'position' => 'Secretary',
        ])->save();
    }

    private function assertActiveAcademicYear(string $schoolYear): void
    {
        if (! AcademicYear::query()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([
                'school_year' => 'At least one active academic year is required before creating assignments.',
            ]);
        }

        if (! AcademicYear::query()->where('name', $schoolYear)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([
                'school_year' => 'The selected academic year is closed or unavailable.',
            ]);
        }
    }
}

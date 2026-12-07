<?php

namespace App\Services;

use App\Models\CollegeDeanAssignment;
use App\Models\ActivityRequest;
use App\Models\Gpoa;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class OrganizationAccessService
{
    public function organizationsFor(User $user): Builder
    {
        $query = Organization::query();

        if ($user->isAdmin()) {
            return $query;
        }

        if ($user->isDean()) {
            $assignedCollegeIds = CollegeDeanAssignment::query()
                ->current()
                ->where('user_id', $user->id)
                ->whereHas('college', fn (Builder $colleges) => $colleges->where('is_active', true))
                ->select('college_id');

            return $query->where('is_active', true)->where(function (Builder $organizations) use ($assignedCollegeIds): void {
                $organizations->whereIn('college_id', $assignedCollegeIds)
                    ->orWhereHas('collegeAssignments', fn (Builder $assignments) => $assignments
                        ->current()
                        ->whereIn('college_id', $assignedCollegeIds));
            });
        }

        if ($user->isAdviser()) {
            return $query->where('is_active', true)->whereHas('assignments', fn (Builder $assignments) => $assignments
                ->current()
                ->where('user_id', $user->id)
                ->where('role', OrganizationAssignment::ROLE_ADVISER));
        }

        if ($user->isSecretary()) {
            return $query->where('is_active', true)->where(function (Builder $organizations) use ($user): void {
                $organizations->whereHas('assignments', fn (Builder $assignments) => $assignments
                    ->current()
                    ->where('user_id', $user->id)
                    ->where('role', OrganizationAssignment::ROLE_SECRETARY));

                if ($user->organization_id !== null) {
                    $organizations->orWhere(function (Builder $legacy) use ($user): void {
                        $legacy->whereKey($user->organization_id)
                            ->whereDoesntHave('assignments', fn (Builder $assignments) => $assignments
                                ->current()
                                ->where('role', OrganizationAssignment::ROLE_SECRETARY))
                            ->whereDoesntHave('assignments', fn (Builder $assignments) => $assignments
                                ->where('user_id', $user->id)
                                ->where('role', OrganizationAssignment::ROLE_SECRETARY));
                    });
                }
            });
        }

        return $query->whereRaw('1 = 0');
    }

    public function canAccess(User $user, ?int $organizationId): bool
    {
        return $organizationId !== null
            && ($user->isAdmin() || $this->organizationsFor($user)->whereKey($organizationId)->exists());
    }

    public function organizationIds(User $user): array
    {
        return $this->organizationsFor($user)->pluck('id')->all();
    }

    public function gpoasFor(User $user): Builder
    {
        if ($user->isAdmin()) {
            return Gpoa::query();
        }

        $organizationIds = $this->organizationIds($user);
        $query = Gpoa::query();

        return $query->where(function (Builder $gpoas) use ($user, $organizationIds): void {
            if ($user->isSecretary()) {
                $gpoas->where('user_id', $user->id);
                if ($organizationIds !== []) {
                    $gpoas->orWhereHas('user', fn (Builder $owner) => $owner->whereIn('organization_id', $organizationIds));
                }

                return;
            }

            $gpoas->whereHas('user', fn (Builder $owner) => $owner->whereIn('organization_id', $organizationIds));
        });
    }

    public function activityRequestsFor(User $user): Builder
    {
        if ($user->isAdmin()) {
            return ActivityRequest::query();
        }

        $organizationIds = $this->organizationIds($user);
        $query = ActivityRequest::query();

        return $query->where(function (Builder $requests) use ($user, $organizationIds): void {
            if ($user->isSecretary()) {
                $requests->where('user_id', $user->id);
                if ($organizationIds !== []) {
                    $requests->orWhereHas('user', fn (Builder $owner) => $owner->whereIn('organization_id', $organizationIds));
                }

                return;
            }

            $requests->whereHas('user', fn (Builder $owner) => $owner->whereIn('organization_id', $organizationIds));
        });
    }

    public function requireSecretary(User $user): void
    {
        abort_unless($user->isAdmin() || $user->isSecretary(), 403);
    }

    public function requireOrganizationAccess(User $user, ?int $organizationId): void
    {
        abort_unless($this->canAccess($user, $organizationId), 403);
    }
}

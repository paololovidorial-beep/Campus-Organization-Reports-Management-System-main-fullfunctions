<?php

namespace App\Policies;

use App\Models\GpoaActivity;
use App\Models\User;
use App\Services\OrganizationAccessService;

class GpoaActivityPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, GpoaActivity $gpoaActivity): bool
    {
        return ($user->isSecretary() && $user->id === $gpoaActivity->gpoa?->user_id)
            || app(OrganizationAccessService::class)->canAccess($user, $gpoaActivity->gpoa?->user?->organization_id);
    }

    public function update(User $user, GpoaActivity $gpoaActivity): bool
    {
        return $user->isAdmin();
    }

    public function archive(User $user, GpoaActivity $gpoaActivity): bool
    {
        return $this->canManageOwnOrganizationActivity($user, $gpoaActivity);
    }

    public function restore(User $user, GpoaActivity $gpoaActivity): bool
    {
        return $this->canManageOwnOrganizationActivity($user, $gpoaActivity);
    }

    public function delete(User $user, GpoaActivity $gpoaActivity): bool
    {
        return $user->isAdmin();
    }

    private function canManageOwnOrganizationActivity(User $user, GpoaActivity $gpoaActivity): bool
    {
        $owner = $gpoaActivity->gpoa?->user;

        return $user->isAdmin()
            || ($user->isSecretary()
                && $owner?->id === $user->id
                && app(OrganizationAccessService::class)->canAccess($user, $owner->organization_id));
    }
}

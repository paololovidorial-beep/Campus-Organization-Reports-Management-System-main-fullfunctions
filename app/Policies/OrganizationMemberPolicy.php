<?php

namespace App\Policies;

use App\Models\OrganizationMember;
use App\Models\User;
use App\Services\OrganizationAccessService;

class OrganizationMemberPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isDean() || $user->isAdviser() || $user->isSecretary();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isSecretary();
    }

    public function view(User $user, OrganizationMember $member): bool
    {
        return app(OrganizationAccessService::class)->canAccess($user, $member->organization_id);
    }

    public function update(User $user, OrganizationMember $member): bool
    {
        return $user->isAdmin()
            || ($user->isSecretary() && app(OrganizationAccessService::class)->canAccess($user, $member->organization_id));
    }

    public function delete(User $user, OrganizationMember $member): bool
    {
        return $user->isAdmin()
            || ($user->isSecretary() && app(OrganizationAccessService::class)->canAccess($user, $member->organization_id));
    }
}

<?php

namespace App\Policies;

use App\Models\ActivityRequest;
use App\Models\User;
use App\Services\ActivityRequestWorkflowService;
use App\Services\OrganizationAccessService;

class ActivityRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ActivityRequest $activityRequest): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return app(OrganizationAccessService::class)->canAccess($user, $activityRequest->user?->organization_id)
            || $this->ownsUnassignedRequest($user, $activityRequest);
    }

    public function update(User $user, ActivityRequest $activityRequest): bool
    {
        return $user->isAdmin() || ($user->isSecretary()
            && (
                app(OrganizationAccessService::class)->canAccess($user, $activityRequest->user?->organization_id)
                || $this->ownsUnassignedRequest($user, $activityRequest)
            ));
    }

    public function revise(User $user, ActivityRequest $activityRequest): bool
    {
        return $user->isSecretary()
            && $activityRequest->status === ActivityRequest::STATUS_RETURNED
            && app(OrganizationAccessService::class)->canAccess($user, $activityRequest->user?->organization_id);
    }

    public function submitReport(User $user, ActivityRequest $activityRequest): bool
    {
        return $user->isSecretary()
            && (
                app(OrganizationAccessService::class)->canAccess($user, $activityRequest->user?->organization_id)
                || $this->ownsUnassignedRequest($user, $activityRequest)
            );
    }

    public function review(User $user, ActivityRequest $activityRequest): bool
    {
        return app(ActivityRequestWorkflowService::class)->canReview($user, $activityRequest);
    }

    public function cancel(User $user, ActivityRequest $activityRequest): bool
    {
        return $user->isAdmin() || (
            $user->isSecretary()
            && (
                app(OrganizationAccessService::class)->canAccess($user, $activityRequest->user?->organization_id)
                || $this->ownsUnassignedRequest($user, $activityRequest)
            )
        );
    }

    public function delete(User $user, ActivityRequest $activityRequest): bool
    {
        return $user->isAdmin();
    }

    private function ownsUnassignedRequest(User $user, ActivityRequest $activityRequest): bool
    {
        return $user->isSecretary()
            && $user->organization_id === null
            && $activityRequest->user_id === $user->id
            && $activityRequest->user?->organization_id === null;
    }
}

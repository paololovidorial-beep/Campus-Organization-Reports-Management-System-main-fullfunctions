<?php

namespace App\Policies;

use App\Models\ActivityReport;
use App\Models\WorkflowSubmission;
use App\Models\User;
use App\Services\ActivityReportWorkflowService;
use App\Services\OrganizationAccessService;

class ActivityReportPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ActivityReport $activityReport): bool
    {
        return $user->isAdmin()
            || ($user->isSecretary() && $activityReport->activityRequest?->user_id === $user->id)
            || app(OrganizationAccessService::class)->canAccess($user, $activityReport->activityRequest?->user?->organization_id);
    }

    public function update(User $user, ActivityReport $activityReport): bool
    {
        return $user->isAdmin()
            || ($user->isSecretary()
                && ($activityReport->activityRequest?->user_id === $user->id
                    || app(OrganizationAccessService::class)->canAccess($user, $activityReport->activityRequest?->user?->organization_id)));
    }

    public function review(User $user, ActivityReport $activityReport): bool
    {
        $submission = $activityReport->currentWorkflowSubmission;

        if ($submission === null) {
            return $user->isAdmin();
        }

        return app(ActivityReportWorkflowService::class)->canReview($user, $activityReport);
    }

    public function delete(User $user, ActivityReport $activityReport): bool
    {
        return $user->isAdmin();
    }
}

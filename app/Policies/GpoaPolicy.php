<?php

namespace App\Policies;

use App\Models\Gpoa;
use App\Models\WorkflowSubmission;
use App\Models\User;
use App\Services\OrganizationAccessService;

class GpoaPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Gpoa $gpoa): bool
    {
        $owner = $gpoa->user;

        return ($user->isSecretary() && $owner?->id === $user->id)
            || app(OrganizationAccessService::class)->canAccess($user, $owner?->organization_id);
    }

    public function update(User $user, Gpoa $gpoa): bool
    {
        $owner = $gpoa->user;

        if (! $user->isSecretary() || ! $owner || ! $gpoa->isEditable()) {
            return false;
        }

        return app(OrganizationAccessService::class)->canAccess($user, $owner->organization_id)
            || ($owner->id === $user->id && $owner->organization_id === null);
    }

    public function submit(User $user, Gpoa $gpoa): bool
    {
        return $this->update($user, $gpoa);
    }

    public function review(User $user, Gpoa $gpoa): bool
    {
        $submission = $gpoa->currentWorkflowSubmission;
        if (! $submission
            || ! $submission->is_current
            || ! in_array($submission->status, [
                WorkflowSubmission::STATUS_SUBMITTED,
                WorkflowSubmission::STATUS_UNDER_REVIEW,
            ], true)) {
            return false;
        }

        if ($user->isAdmin()) {
            return $submission->review_stage === WorkflowSubmission::STAGE_OSDW_HEAD;
        }

        $organizationId = $gpoa->user?->organization_id;
        if (! app(OrganizationAccessService::class)->canAccess($user, $organizationId)) {
            return false;
        }

        return ($user->isAdviser() && $submission->review_stage === WorkflowSubmission::STAGE_ADVISER)
            || ($user->isDean() && $submission->review_stage === WorkflowSubmission::STAGE_DEAN);
    }

    public function delete(User $user, Gpoa $gpoa): bool
    {
        return $user->isAdmin();
    }
}

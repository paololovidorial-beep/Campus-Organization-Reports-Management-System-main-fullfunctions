<?php

namespace App\Policies;

use App\Models\AccreditationSubmission;
use App\Models\User;
use App\Services\AccreditationWorkflowService;
use App\Services\OrganizationAccessService;

class AccreditationSubmissionPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, AccreditationSubmission $submission): bool
    {
        return app(OrganizationAccessService::class)->canAccess($user, $submission->organization_id);
    }

    public function update(User $user, AccreditationSubmission $submission): bool
    {
        return $user->isSecretary()
            && app(OrganizationAccessService::class)->canAccess($user, $submission->organization_id)
            && $submission->is_current
            && in_array($submission->status, [
                AccreditationSubmission::STATUS_DRAFT,
                AccreditationSubmission::STATUS_RETURNED,
                AccreditationSubmission::STATUS_REJECTED,
            ], true)
            && $submission->cycle?->isAcceptingSubmissions();
    }

    public function submit(User $user, AccreditationSubmission $submission): bool
    {
        return $user->isSecretary()
            && app(OrganizationAccessService::class)->canAccess($user, $submission->organization_id)
            && $submission->is_current
            && $submission->status === AccreditationSubmission::STATUS_DRAFT
            && $submission->cycle?->isAcceptingSubmissions();
    }

    public function review(User $user, AccreditationSubmission $submission): bool
    {
        return in_array($submission->status, [
            AccreditationSubmission::STATUS_SUBMITTED,
            AccreditationSubmission::STATUS_UNDER_REVIEW,
        ], true)
            && app(AccreditationWorkflowService::class)->isAssignedReviewer($submission, $user);
    }
}

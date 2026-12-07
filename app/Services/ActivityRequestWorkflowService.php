<?php

namespace App\Services;

use App\Models\ActivityRequest;
use App\Models\CollegeDeanAssignment;
use App\Models\OrganizationAssignment;
use App\Models\OrganizationWorkflow;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WorkflowEvent;
use App\Models\WorkflowSubmission;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActivityRequestWorkflowService
{
    public function submit(ActivityRequest $activityRequest, User $secretary, bool $resubmission = false): WorkflowSubmission
    {
        return DB::transaction(function () use ($activityRequest, $secretary, $resubmission): WorkflowSubmission {
            $activityRequest = ActivityRequest::query()
                ->whereKey($activityRequest->id)
                ->lockForUpdate()
                ->firstOrFail();
            $activityRequest->loadMissing(['user.organization', 'gpoa']);

            abort_unless($secretary->isSecretary(), 403);
            abort_unless(app(OrganizationAccessService::class)->canAccess(
                $secretary,
                $activityRequest->user?->organization_id
            ), 403);

            if ($resubmission) {
                abort_unless($activityRequest->status === ActivityRequest::STATUS_RETURNED, 409);
            } elseif ($activityRequest->workflowSubmissions()->exists()) {
                abort(409, 'This activity request has already been submitted.');
            }

            $organization = $activityRequest->user?->organization;
            $adviser = $organization?->currentAssignment(OrganizationAssignment::ROLE_ADVISER)?->user;
            $dean = $this->assignedDean($activityRequest);
            $admins = $this->activeOdswHeads();

            if (! $organization || ! $adviser || ! $dean || $admins->isEmpty()) {
                throw ValidationException::withMessages([
                    'activity_request' => 'This organization needs an active Adviser, an assigned college Dean, and an OSDW Head before the activity request can be submitted.',
                ]);
            }

            if (! $adviser->isAdviser() || ! $dean->isDean()
                || $this->isInactive($adviser) || $this->isInactive($dean)) {
                throw ValidationException::withMessages([
                    'activity_request' => 'The assigned Adviser or Dean account is inactive. Ask the OSDW Head to update the assignments.',
                ]);
            }

            $workflow = OrganizationWorkflow::query()->firstOrCreate([
                'user_id' => $activityRequest->user_id,
                'term' => $activityRequest->gpoa?->term ?? $secretary->term ?? '1st Term',
                'school_year' => $activityRequest->gpoa?->school_year ?? $secretary->school_year ?? (date('Y') . '-' . (date('Y') + 1)),
            ]);
            $workflow = OrganizationWorkflow::query()->whereKey($workflow->id)->lockForUpdate()->firstOrFail();

            $workflow->submissions()
                ->where('document_type', OrganizationWorkflow::DOC_ACTIVITY_REQUEST)
                ->where('activity_request_id', $activityRequest->id)
                ->where('is_current', true)
                ->lockForUpdate()
                ->get()
                ->each(fn (WorkflowSubmission $submission) => $submission->update(['is_current' => false]));

            $version = (int) $workflow->submissions()
                ->where('document_type', OrganizationWorkflow::DOC_ACTIVITY_REQUEST)
                ->where('activity_request_id', $activityRequest->id)
                ->max('version') + 1;

            $submission = WorkflowSubmission::create([
                'organization_workflow_id' => $workflow->id,
                'document_type' => OrganizationWorkflow::DOC_ACTIVITY_REQUEST,
                'activity_request_id' => $activityRequest->id,
                'version' => $version,
                'status' => WorkflowSubmission::STATUS_SUBMITTED,
                'review_stage' => WorkflowSubmission::STAGE_ADVISER,
                'submitted_at' => now(),
                'is_current' => true,
                'snapshot' => $this->snapshot($activityRequest),
            ]);

            $activityRequest->update([
                'status' => ActivityRequest::STATUS_PENDING,
                'reject_reason' => null,
            ]);

            $eventType = $resubmission ? 'activity_request.resubmitted' : 'activity_request.submitted';
            $verb = $resubmission ? 'resubmitted' : 'submitted';
            $this->recordEvent(
                $workflow,
                $submission,
                $secretary,
                $eventType,
                "Activity request version {$version} {$verb} for Adviser review.",
                ['version' => $version, 'stage' => WorkflowSubmission::STAGE_ADVISER]
            );
            $this->notify(
                $adviser,
                'activity_request_review_requested',
                'Activity Request Ready for Review',
                ($organization->name ?? $secretary->org_name ?? 'An organization') . " submitted {$activityRequest->title} for review."
            );

            return $submission;
        });
    }

    public function review(ActivityRequest $activityRequest, User $reviewer, string $decision, ?string $remarks): WorkflowSubmission
    {
        return DB::transaction(function () use ($activityRequest, $reviewer, $decision, $remarks): WorkflowSubmission {
            $activityRequest = ActivityRequest::query()
                ->whereKey($activityRequest->id)
                ->lockForUpdate()
                ->firstOrFail();
            $submission = $activityRequest->currentWorkflowSubmission()
                ->lockForUpdate()
                ->firstOrFail();
            $workflow = OrganizationWorkflow::query()
                ->whereKey($submission->organization_workflow_id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(in_array($submission->status, [
                WorkflowSubmission::STATUS_SUBMITTED,
                WorkflowSubmission::STATUS_UNDER_REVIEW,
            ], true), 409);
            abort_unless($this->isAssignedReviewer($activityRequest, $reviewer, $submission->review_stage), 403);

            $allowedDecisions = $submission->review_stage === WorkflowSubmission::STAGE_OSDW_HEAD
                ? ['approve', 'reject', 'return']
                : ['endorse', 'return'];
            if (! in_array($decision, $allowedDecisions, true)) {
                throw ValidationException::withMessages([
                    'decision' => 'That review action is not available at this stage.',
                ]);
            }

            $stage = $submission->review_stage;
            $nextStage = null;
            $status = WorkflowSubmission::STATUS_RETURNED;
            $requestStatus = ActivityRequest::STATUS_RETURNED;
            $eventType = 'activity_request.returned';
            $description = 'Activity request returned to the Secretary for revision.';
            $recipient = $this->assignedSecretary($activityRequest) ?? $activityRequest->user;
            $notification = [
                'type' => 'activity_request_revision_requested',
                'title' => 'Activity Request Returned for Revision',
                'message' => $remarks ?: 'The reviewer returned the activity request for revision.',
            ];
            $approvedAt = null;
            $rejectReason = $remarks;

            if ($decision === 'endorse' && $stage === WorkflowSubmission::STAGE_ADVISER) {
                $nextStage = WorkflowSubmission::STAGE_DEAN;
                $status = WorkflowSubmission::STATUS_UNDER_REVIEW;
                $requestStatus = ActivityRequest::STATUS_UNDER_REVIEW;
                $eventType = 'activity_request.adviser_endorsed';
                $description = 'Adviser endorsed the activity request for Dean review.';
                $recipient = $this->assignedDean($activityRequest);
                $this->assertActiveReviewer($recipient, User::ROLE_DEAN);
                $notification = [
                    'type' => 'activity_request_review_requested',
                    'title' => 'Activity Request Ready for Dean Review',
                    'message' => "{$activityRequest->title} has been endorsed by the Adviser.",
                ];
                $rejectReason = null;
            } elseif ($decision === 'endorse' && $stage === WorkflowSubmission::STAGE_DEAN) {
                $nextStage = WorkflowSubmission::STAGE_OSDW_HEAD;
                $status = WorkflowSubmission::STATUS_UNDER_REVIEW;
                $requestStatus = ActivityRequest::STATUS_UNDER_REVIEW;
                $eventType = 'activity_request.dean_endorsed';
                $description = 'Dean endorsed the activity request for final OSDW Head review.';
                $recipient = $this->activeOdswHeads();
                if ($recipient->isEmpty()) {
                    throw ValidationException::withMessages([
                        'activity_request' => 'No OSDW Head account is available to complete the final review.',
                    ]);
                }
                $notification = [
                    'type' => 'activity_request_review_requested',
                    'title' => 'Activity Request Ready for Final Review',
                    'message' => "{$activityRequest->title} has been endorsed by the Dean.",
                ];
                $rejectReason = null;
            } elseif ($decision === 'approve' && $stage === WorkflowSubmission::STAGE_OSDW_HEAD) {
                $status = WorkflowSubmission::STATUS_APPROVED;
                $requestStatus = ActivityRequest::STATUS_APPROVED;
                $eventType = 'activity_request.final_approved';
                $description = 'OSDW Head approved the activity request.';
                $recipient = $this->assignedSecretary($activityRequest) ?? $activityRequest->user;
                $notification = [
                    'type' => 'activity_request_approved',
                    'title' => 'Activity Request Approved',
                    'message' => "Your activity request, {$activityRequest->title}, has received final OSDW approval.",
                ];
                $approvedAt = now();
                $rejectReason = null;
            } elseif ($decision === 'reject' && $stage === WorkflowSubmission::STAGE_OSDW_HEAD) {
                $status = WorkflowSubmission::STATUS_REJECTED;
                $requestStatus = ActivityRequest::STATUS_REJECTED;
                $eventType = 'activity_request.final_rejected';
                $description = 'OSDW Head rejected the activity request.';
                $recipient = $this->assignedSecretary($activityRequest) ?? $activityRequest->user;
                $notification = [
                    'type' => 'activity_request_rejected',
                    'title' => 'Activity Request Rejected',
                    'message' => $remarks ?: 'The OSDW Head rejected the activity request.',
                ];
            }

            $submission->update([
                'status' => $status,
                'review_stage' => $nextStage ?? ($status === WorkflowSubmission::STATUS_RETURNED
                    ? WorkflowSubmission::STAGE_SECRETARY_REVISION
                    : null),
                'reviewed_by' => $reviewer->id,
                'approval_remarks' => $remarks,
                'reject_reason' => $decision === 'reject' ? $remarks : null,
                'approved_at' => $approvedAt,
            ]);
            $activityRequest->update([
                'status' => $requestStatus,
                'reject_reason' => in_array($decision, ['return', 'reject'], true) ? $remarks : null,
            ]);

            $this->recordEvent($workflow, $submission, $reviewer, $eventType, $description, [
                'version' => $submission->version,
                'stage' => $stage,
                'next_stage' => $nextStage,
                'decision' => $decision,
                'remarks' => $remarks,
            ]);
            $this->notifyRecipient($recipient, $notification);

            return $submission->fresh();
        });
    }

    public function cancel(ActivityRequest $activityRequest, User $actor): void
    {
        DB::transaction(function () use ($activityRequest, $actor): void {
            $activityRequest = ActivityRequest::query()
                ->whereKey($activityRequest->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($actor->isAdmin() || (
                $actor->isSecretary()
                && (
                    app(OrganizationAccessService::class)->canAccess($actor, $activityRequest->user?->organization_id)
                    || ($actor->organization_id === null
                        && $activityRequest->user_id === $actor->id
                        && $activityRequest->user?->organization_id === null)
                )
            ), 403);
            abort_if(
                $activityRequest->status === ActivityRequest::STATUS_APPROVED
                    || filled($activityRequest->communication_letter)
                    || in_array($activityRequest->status, [
                        ActivityRequest::STATUS_REJECTED,
                        ActivityRequest::STATUS_CANCELLED,
                        'archived',
                    ], true),
                422,
                'Only unapproved activity requests without a communication letter can be cancelled.'
            );

            $activityRequest->loadMissing(['user.organization', 'currentWorkflowSubmission.workflow']);
            $submission = $activityRequest->currentWorkflowSubmission;
            $workflow = $submission?->workflow;
            if ($submission && $workflow) {
                $stage = $submission->review_stage;
                $submission->update([
                    'status' => WorkflowSubmission::STATUS_CANCELLED,
                    'review_stage' => null,
                    'reviewed_by' => $actor->id,
                    'approval_remarks' => 'Cancelled by ' . $actor->name . '.',
                ]);
                $this->recordEvent(
                    $workflow,
                    $submission,
                    $actor,
                    'activity_request.cancelled',
                    'Activity request cancelled before final approval.',
                    ['version' => $submission->version]
                );
                $this->notifyRecipient(
                    $this->reviewerForStage($activityRequest, $stage),
                    [
                        'type' => 'activity_request_cancelled',
                        'title' => 'Activity Request Cancelled',
                        'message' => "{$activityRequest->title} was cancelled before final approval.",
                    ]
                );
            }

            $activityRequest->update(['status' => ActivityRequest::STATUS_CANCELLED]);
            $activityRequest->gpoaActivity()
                ->where('activity_request_id', $activityRequest->id)
                ->update(['activity_request_id' => null]);
        });
    }

    public function canReview(User $reviewer, ActivityRequest $activityRequest): bool
    {
        $submission = $activityRequest->currentWorkflowSubmission;

        return $submission !== null
            && in_array($submission->status, [
                WorkflowSubmission::STATUS_SUBMITTED,
                WorkflowSubmission::STATUS_UNDER_REVIEW,
            ], true)
            && $this->isAssignedReviewer($activityRequest, $reviewer, $submission->review_stage);
    }

    private function isAssignedReviewer(ActivityRequest $activityRequest, User $reviewer, ?string $stage): bool
    {
        $organization = $activityRequest->user?->organization;
        if (! $organization) {
            return false;
        }

        return match ($stage) {
            WorkflowSubmission::STAGE_ADVISER => $reviewer->isAdviser()
                && (int) $organization->currentAssignment(OrganizationAssignment::ROLE_ADVISER)?->user_id === (int) $reviewer->id,
            WorkflowSubmission::STAGE_DEAN => $reviewer->isDean()
                && (int) CollegeDeanAssignment::query()
                    ->current()
                    ->where('college_id', $organization->college_id)
                    ->value('user_id') === (int) $reviewer->id,
            WorkflowSubmission::STAGE_OSDW_HEAD => $reviewer->isAdmin() && ! $this->isInactive($reviewer),
            default => false,
        };
    }

    private function reviewerForStage(ActivityRequest $activityRequest, ?string $stage): User|Collection|null
    {
        return match ($stage) {
            WorkflowSubmission::STAGE_ADVISER => $activityRequest->user?->organization
                ?->currentAssignment(OrganizationAssignment::ROLE_ADVISER)?->user,
            WorkflowSubmission::STAGE_DEAN => $this->assignedDean($activityRequest),
            WorkflowSubmission::STAGE_OSDW_HEAD => $this->activeOdswHeads(),
            default => null,
        };
    }

    private function assignedDean(ActivityRequest $activityRequest): ?User
    {
        return CollegeDeanAssignment::query()
            ->current()
            ->where('college_id', $activityRequest->user?->organization?->college_id)
            ->with('user')
            ->first()?->user;
    }

    private function assignedSecretary(ActivityRequest $activityRequest): ?User
    {
        return $activityRequest->user?->organization
            ?->currentAssignment(OrganizationAssignment::ROLE_SECRETARY)?->user;
    }

    private function activeOdswHeads(): Collection
    {
        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->get()
            ->reject(fn (User $user) => $this->isInactive($user))
            ->values();
    }

    private function assertActiveReviewer(?User $user, string $role): void
    {
        if (! $user || $user->role !== $role || $this->isInactive($user)) {
            throw ValidationException::withMessages([
                'activity_request' => 'The next reviewer is unavailable. Ask the OSDW Head to update the assignments.',
            ]);
        }
    }

    private function isInactive(User $user): bool
    {
        return $user->officer_status === 'archived' || $user->archived_at !== null;
    }

    private function snapshot(ActivityRequest $activityRequest): array
    {
        $activityRequest->loadMissing('programFlows');

        return [
            'activity_request' => $activityRequest->only([
                'id', 'user_id', 'gpoa_id', 'gpoa_activity_id', 'venue_id', 'title', 'date',
                'end_date', 'start_time', 'end_time', 'venue', 'category', 'sdgs', 'objectives',
                'expected_outcome', 'plan_key_strategy', 'target_participants', 'person_in_charge',
                'facilities_materials', 'estimated_budget', 'remarks', 'source_of_funds',
                'description', 'participants_count',
            ]),
            'program_flows' => $activityRequest->programFlows->map(fn ($flow) => $flow->only([
                'time', 'flow', 'person_in_charge', 'sort_order',
            ]))->values()->all(),
        ];
    }

    private function recordEvent(
        OrganizationWorkflow $workflow,
        WorkflowSubmission $submission,
        User $actor,
        string $eventType,
        string $description,
        array $metadata
    ): void {
        WorkflowEvent::create([
            'organization_workflow_id' => $workflow->id,
            'workflow_submission_id' => $submission->id,
            'user_id' => $actor->id,
            'event_type' => $eventType,
            'description' => $description,
            'metadata' => $metadata,
        ]);
    }

    private function notifyRecipient(User|iterable|null $recipients, array $notification): void
    {
        if ($recipients instanceof User) {
            $recipients = [$recipients];
        }

        foreach ($recipients ?? [] as $recipient) {
            if (! $recipient instanceof User) {
                continue;
            }

            UserNotification::create([
                'user_id' => $recipient->id,
                ...$notification,
            ]);
        }
    }

    private function notify(User $recipient, string $type, string $title, string $message): void
    {
        $this->notifyRecipient($recipient, compact('type', 'title', 'message'));
    }
}

<?php

namespace App\Services;

use App\Models\CollegeDeanAssignment;
use App\Models\Gpoa;
use App\Models\OrganizationAssignment;
use App\Models\OrganizationWorkflow;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WorkflowEvent;
use App\Models\WorkflowSubmission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GpoaWorkflowService
{
    public function submit(Gpoa $gpoa, User $secretary): WorkflowSubmission
    {
        return DB::transaction(function () use ($gpoa, $secretary): WorkflowSubmission {
            $gpoa = Gpoa::query()->whereKey($gpoa->id)->lockForUpdate()->firstOrFail();
            abort_unless($secretary->isSecretary() && $gpoa->isEditable(), 403);
            $organization = $gpoa->user?->organization;
            $hasOrganizationAccess = $organization
                && app(OrganizationAccessService::class)->canAccess($secretary, $organization->id);
            $isUnassignedOwnerDraft = (int) $gpoa->user_id === (int) $secretary->id && ! $organization;
            abort_unless($hasOrganizationAccess || $isUnassignedOwnerDraft, 403);
            $workflow = OrganizationWorkflow::query()->firstOrCreate([
                'user_id' => $gpoa->user_id,
                'term' => $gpoa->term,
                'school_year' => $gpoa->school_year,
            ]);
            $workflow = OrganizationWorkflow::query()->whereKey($workflow->id)->lockForUpdate()->firstOrFail();

            $adviser = $organization?->currentAssignment(OrganizationAssignment::ROLE_ADVISER)?->user;
            $dean = $organization?->college_id
                ? CollegeDeanAssignment::query()
                    ->current()
                    ->where('college_id', $organization->college_id)
                    ->with('user')
                    ->first()?->user
                : null;
            $admins = $this->activeOdswHeads();

            if (! $organization || ! $adviser || ! $dean || $admins->isEmpty()) {
                throw ValidationException::withMessages([
                    'gpoa' => 'This organization needs an active Adviser, an assigned college Dean, and an OSDW Head before the GPOA can be submitted.',
                ]);
            }

            if (! $adviser->isAdviser() || ! $dean->isDean()
                || $adviser->officer_status === 'archived' || $adviser->archived_at !== null
                || $dean->officer_status === 'archived' || $dean->archived_at !== null) {
                throw ValidationException::withMessages([
                    'gpoa' => 'The assigned Adviser or Dean account is inactive. Ask the OSDW Head to update the assignments.',
                ]);
            }

            $workflow->submissions()
                ->where('document_type', OrganizationWorkflow::DOC_GPOA)
                ->where('is_current', true)
                ->lockForUpdate()
                ->get()
                ->each(fn (WorkflowSubmission $submission) => $submission->update(['is_current' => false]));

            $version = (int) $workflow->submissions()
                ->where('document_type', OrganizationWorkflow::DOC_GPOA)
                ->max('version') + 1;
            $snapshot = $this->snapshot($gpoa);

            $submission = WorkflowSubmission::create([
                'organization_workflow_id' => $workflow->id,
                'document_type' => OrganizationWorkflow::DOC_GPOA,
                'version' => $version,
                'gpoa_id' => $gpoa->id,
                'file_path' => $gpoa->document_path,
                'status' => WorkflowSubmission::STATUS_SUBMITTED,
                'review_stage' => WorkflowSubmission::STAGE_ADVISER,
                'submitted_at' => now(),
                'is_current' => true,
                'snapshot' => $snapshot,
                'validation_status' => $gpoa->validation_status,
                'validation_notes' => $gpoa->validation_notes,
                'validated_at' => $gpoa->validated_at,
            ]);

            $gpoa->update([
                'status' => 'submitted',
                'approved_by' => null,
                'approved_at' => null,
                'reject_reason' => null,
            ]);
            $workflow->update([
                'current_stage' => OrganizationWorkflow::STAGE_GPOA_ADVISER_REVIEW,
                'completion_percentage' => 0,
                'is_completed' => false,
                'is_locked' => true,
            ]);

            $this->recordEvent(
                $workflow,
                $submission,
                $secretary,
                'gpoa.submitted',
                'GPOA version ' . $version . ' submitted for Adviser review.',
                ['version' => $version, 'stage' => WorkflowSubmission::STAGE_ADVISER]
            );
            $this->notify(
                $adviser,
                'gpoa_review_requested',
                'GPOA Ready for Review',
                ($secretary->organization?->name ?? $secretary->org_name ?? $secretary->name) . " submitted a GPOA for {$gpoa->term} / SY {$gpoa->school_year}."
            );

            return $submission;
        });
    }

    public function review(Gpoa $gpoa, User $reviewer, string $decision, ?string $remarks): WorkflowSubmission
    {
        return DB::transaction(function () use ($gpoa, $reviewer, $decision, $remarks): WorkflowSubmission {
            $gpoa = Gpoa::query()->whereKey($gpoa->id)->lockForUpdate()->firstOrFail();
            $submission = $gpoa->workflowSubmissions()
                ->where('document_type', OrganizationWorkflow::DOC_GPOA)
                ->where('is_current', true)
                ->lockForUpdate()
                ->firstOrFail();
            $workflow = OrganizationWorkflow::query()
                ->whereKey($submission->organization_workflow_id)
                ->lockForUpdate()
                ->firstOrFail();

            $stage = $submission->review_stage;
            abort_unless(
                $submission->is_current
                    && in_array($submission->status, [
                        WorkflowSubmission::STATUS_SUBMITTED,
                        WorkflowSubmission::STATUS_UNDER_REVIEW,
                    ], true),
                409
            );
            abort_unless($this->isAssignedReviewer($gpoa, $reviewer, $stage), 403);

            $allowedDecisions = $stage === WorkflowSubmission::STAGE_OSDW_HEAD
                ? ['approve', 'reject', 'return']
                : ['endorse', 'return'];
            if (! in_array($decision, $allowedDecisions, true)) {
                throw ValidationException::withMessages([
                    'decision' => 'That review action is not available at this stage.',
                ]);
            }

            $nextStage = null;
            $workflowStage = OrganizationWorkflow::STAGE_GPOA_RETURNED;
            $status = WorkflowSubmission::STATUS_RETURNED;
            $gpoaStatus = 'returned';
            $completion = 0;
            $isLocked = false;
            $eventType = 'gpoa.returned';
            $description = 'GPOA returned to the Secretary for revision.';
            $notifyUser = $this->assignedSecretary($gpoa) ?? $gpoa->user;
            $notification = [
                'type' => 'gpoa_revision_requested',
                'title' => 'GPOA Returned for Revision',
                'message' => $remarks ?: 'The reviewer returned the GPOA for revision.',
            ];
            $approvedAt = null;
            $approvedBy = null;

            if ($decision === 'endorse' && $stage === WorkflowSubmission::STAGE_ADVISER) {
                $nextStage = WorkflowSubmission::STAGE_DEAN;
                $workflowStage = OrganizationWorkflow::STAGE_GPOA_DEAN_REVIEW;
                $status = WorkflowSubmission::STATUS_UNDER_REVIEW;
                $gpoaStatus = 'under_review';
                $completion = 0;
                $isLocked = true;
                $eventType = 'gpoa.adviser_endorsed';
                $description = 'Adviser endorsed the GPOA for Dean review.';
                $notifyUser = $this->assignedDean($gpoa);
                if (! $notifyUser || ! $notifyUser->isDean()
                    || $notifyUser->officer_status === 'archived'
                    || $notifyUser->archived_at !== null) {
                    throw ValidationException::withMessages([
                        'gpoa' => "No current Dean is assigned to this organization's college. Ask the OSDW Head to update the assignment.",
                    ]);
                }
                $notification = [
                    'type' => 'gpoa_review_requested',
                    'title' => 'GPOA Ready for Dean Review',
                    'message' => ($gpoa->user?->org_name ?? $gpoa->user?->name ?? 'An organization') . " has an Adviser-endorsed GPOA for {$gpoa->term} / SY {$gpoa->school_year}.",
                ];
            } elseif ($decision === 'endorse' && $stage === WorkflowSubmission::STAGE_DEAN) {
                $nextStage = WorkflowSubmission::STAGE_OSDW_HEAD;
                $workflowStage = OrganizationWorkflow::STAGE_GPOA_OSDW_REVIEW;
                $status = WorkflowSubmission::STATUS_UNDER_REVIEW;
                $gpoaStatus = 'under_review';
                $isLocked = true;
                $eventType = 'gpoa.dean_endorsed';
                $description = 'Dean endorsed the GPOA for final OSDW Head review.';
                $notifyUser = $this->activeOdswHeads();
                if ($notifyUser->isEmpty()) {
                    throw ValidationException::withMessages([
                        'gpoa' => 'No OSDW Head account is available to complete the final review.',
                    ]);
                }
                $notification = [
                    'type' => 'gpoa_review_requested',
                    'title' => 'GPOA Ready for Final Review',
                    'message' => ($gpoa->user?->org_name ?? $gpoa->user?->name ?? 'An organization') . " has a Dean-endorsed GPOA for {$gpoa->term} / SY {$gpoa->school_year}.",
                ];
            } elseif ($decision === 'approve' && $stage === WorkflowSubmission::STAGE_OSDW_HEAD) {
                $status = WorkflowSubmission::STATUS_APPROVED;
                $gpoaStatus = 'approved';
                $workflowStage = OrganizationWorkflow::STAGE_GPOA_APPROVED;
                $completion = 25;
                $isLocked = true;
                $eventType = 'gpoa.final_approved';
                $description = 'OSDW Head approved the GPOA.';
                $notifyUser = $this->assignedSecretary($gpoa) ?? $gpoa->user;
                $notification = [
                    'type' => 'gpoa_approved',
                    'title' => 'GPOA Approved',
                    'message' => "Your GPOA for {$gpoa->term} / SY {$gpoa->school_year} has received final OSDW approval.",
                ];
                $approvedAt = now();
                $approvedBy = $reviewer->id;
            } elseif ($decision === 'reject' && $stage === WorkflowSubmission::STAGE_OSDW_HEAD) {
                $status = WorkflowSubmission::STATUS_REJECTED;
                $gpoaStatus = 'rejected';
                $workflowStage = OrganizationWorkflow::STAGE_GPOA_REJECTED;
                $isLocked = true;
                $eventType = 'gpoa.final_rejected';
                $description = 'OSDW Head rejected the GPOA.';
                $notifyUser = $this->assignedSecretary($gpoa) ?? $gpoa->user;
                $notification = [
                    'type' => 'gpoa_rejected',
                    'title' => 'GPOA Rejected',
                    'message' => $remarks ?: 'The OSDW Head rejected the GPOA.',
                ];
            }

            $submission->update([
                'status' => $status,
                'review_stage' => $nextStage ?? ($status === WorkflowSubmission::STATUS_RETURNED ? WorkflowSubmission::STAGE_SECRETARY_REVISION : null),
                'reviewed_by' => $reviewer->id,
                'approval_remarks' => $remarks,
                'reject_reason' => $decision === 'reject' ? $remarks : null,
                'approved_at' => $approvedAt,
            ]);
            $gpoa->update([
                'status' => $gpoaStatus,
                'approved_by' => $approvedBy,
                'approved_at' => $approvedAt,
                'stored_at' => $approvedAt,
                'reject_reason' => in_array($decision, ['return', 'reject'], true) ? $remarks : null,
            ]);
            $workflow->update([
                'current_stage' => $workflowStage,
                'completion_percentage' => $completion,
                'is_completed' => false,
                'is_locked' => $isLocked,
            ]);

            $this->recordEvent($workflow, $submission, $reviewer, $eventType, $description, [
                'version' => $submission->version,
                'stage' => $stage,
                'next_stage' => $nextStage,
                'decision' => $decision,
                'remarks' => $remarks,
            ]);
            $this->notifyRecipient($notifyUser, $notification);

            return $submission->fresh();
        });
    }

    private function isAssignedReviewer(Gpoa $gpoa, User $reviewer, ?string $stage): bool
    {
        $organization = $gpoa->user?->organization;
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
            WorkflowSubmission::STAGE_OSDW_HEAD => $reviewer->isAdmin(),
            default => false,
        };
    }

    private function assignedDean(Gpoa $gpoa): ?User
    {
        return CollegeDeanAssignment::query()
            ->current()
            ->where('college_id', $gpoa->user?->organization?->college_id)
            ->with('user')
            ->first()?->user;
    }

    private function assignedSecretary(Gpoa $gpoa): ?User
    {
        return $gpoa->user?->organization?->currentAssignment(OrganizationAssignment::ROLE_SECRETARY)?->user;
    }

    private function activeOdswHeads(): \Illuminate\Support\Collection
    {
        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->get()
            ->reject(fn (User $user) => $user->officer_status === 'archived'
                || $user->archived_at !== null)
            ->values();
    }

    private function snapshot(Gpoa $gpoa): array
    {
        $gpoa->loadMissing('activities');
        $fields = [
            'id', 'user_id', 'term', 'school_year', 'college', 'document_path',
            'prepared_by', 'document_size', 'document_mime_type', 'document_sha256',
            'validation_status', 'validation_notes', 'validated_at',
        ];

        return [
            'gpoa' => $gpoa->only($fields),
            'activities' => $gpoa->activities->map(fn ($activity) => $activity->only([
                'id', 'title', 'time_frame', 'date', 'end_date', 'start_time', 'end_time',
                'date_is_month_only', 'venue', 'category', 'objectives', 'expected_outcome',
                'target_participants', 'estimated_budget', 'source_of_funds', 'person_in_charge',
                'sdgs', 'preceding_activity', 'plan_key_strategy', 'facilities_materials',
                'remarks', 'activity_level',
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

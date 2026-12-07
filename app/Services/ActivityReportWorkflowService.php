<?php

namespace App\Services;

use App\Models\ActivityReport;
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

class ActivityReportWorkflowService
{
    public function submit(ActivityReport $report, User $secretary, bool $resubmission = false): WorkflowSubmission
    {
        return DB::transaction(function () use ($report, $secretary, $resubmission): WorkflowSubmission {
            $report = ActivityReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            $report->loadMissing('activityRequest.user.organization', 'activityRequest.gpoa', 'photos');
            $activityRequest = $report->activityRequest;

            abort_unless($secretary->isSecretary(), 403);
            abort_unless(
                app(OrganizationAccessService::class)->canAccess($secretary, $activityRequest?->user?->organization_id)
                    || ($activityRequest?->user_id === $secretary->id && $secretary->organization_id === null),
                403
            );

            $currentSubmission = $report->currentWorkflowSubmission;
            if ($resubmission) {
                abort_unless(
                    in_array($report->status, ['needs_revision', 'rejected'], true)
                        && ($currentSubmission === null || in_array($currentSubmission->status, [
                            WorkflowSubmission::STATUS_RETURNED,
                            WorkflowSubmission::STATUS_REJECTED,
                        ], true)),
                    409
                );
            } elseif ($report->workflowSubmissions()->exists()) {
                abort(409, 'This accomplishment report has already been submitted.');
            }

            $organization = $activityRequest?->user?->organization;
            $adviser = $organization?->currentAssignment(OrganizationAssignment::ROLE_ADVISER)?->user;
            $dean = $this->assignedDean($organization?->college_id);
            $admins = $this->activeOdswHeads();

            if (! $organization || ! $adviser || ! $dean || $admins->isEmpty()) {
                throw ValidationException::withMessages([
                    'activity_report' => 'This organization needs an active Adviser, an assigned college Dean, and an OSDW Head before the accomplishment report can be submitted.',
                ]);
            }

            if (! $adviser->isAdviser() || ! $dean->isDean()
                || $this->isInactive($adviser) || $this->isInactive($dean)) {
                throw ValidationException::withMessages([
                    'activity_report' => 'The assigned Adviser or Dean account is inactive. Ask the OSDW Head to update the assignments.',
                ]);
            }

            $gpoa = $activityRequest->gpoa;
            $workflow = OrganizationWorkflow::query()->firstOrCreate([
                'user_id' => $activityRequest->user_id,
                'term' => $gpoa?->term ?? $secretary->term ?? '1st Term',
                'school_year' => $gpoa?->school_year ?? $secretary->school_year ?? (date('Y') . '-' . (date('Y') + 1)),
            ]);
            $workflow = OrganizationWorkflow::query()->whereKey($workflow->id)->lockForUpdate()->firstOrFail();

            $report->workflowSubmissions()
                ->where('is_current', true)
                ->lockForUpdate()
                ->get()
                ->each(fn (WorkflowSubmission $submission) => $submission->update(['is_current' => false]));

            $version = (int) $report->workflowSubmissions()->max('version') + 1;
            $submission = WorkflowSubmission::create([
                'organization_workflow_id' => $workflow->id,
                'document_type' => OrganizationWorkflow::DOC_ACTIVITY_REPORT,
                'activity_report_id' => $report->id,
                'version' => $version,
                'status' => WorkflowSubmission::STATUS_SUBMITTED,
                'review_stage' => WorkflowSubmission::STAGE_ADVISER,
                'submitted_at' => now(),
                'is_current' => true,
                'snapshot' => $this->snapshot($report),
            ]);

            $report->update([
                'status' => 'pending',
                'feedback' => null,
                'reviewed_at' => null,
                'reviewed_by' => null,
            ]);

            $this->recordEvent(
                $workflow,
                $submission,
                $secretary,
                $resubmission ? 'activity_report.resubmitted' : 'activity_report.submitted',
                "Accomplishment report version {$version} submitted for Adviser review.",
                ['version' => $version, 'stage' => WorkflowSubmission::STAGE_ADVISER]
            );
            $this->notify(
                $adviser,
                'activity_report_review_requested',
                'Accomplishment Report Ready for Review',
                ($organization->name ?? $secretary->org_name ?? 'An organization') . " submitted an accomplishment report for {$activityRequest->title}."
            );

            return $submission;
        });
    }

    public function review(ActivityReport $report, User $reviewer, string $decision, ?string $remarks): WorkflowSubmission
    {
        return DB::transaction(function () use ($report, $reviewer, $decision, $remarks): WorkflowSubmission {
            $report = ActivityReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            $report->loadMissing('activityRequest.user.organization');
            $submission = $report->currentWorkflowSubmission()->lockForUpdate()->firstOrFail();
            $workflow = OrganizationWorkflow::query()
                ->whereKey($submission->organization_workflow_id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(in_array($submission->status, [
                WorkflowSubmission::STATUS_SUBMITTED,
                WorkflowSubmission::STATUS_UNDER_REVIEW,
            ], true), 409);
            abort_unless($this->isAssignedReviewer($report, $reviewer, $submission->review_stage), 403);

            $allowedDecisions = $submission->review_stage === WorkflowSubmission::STAGE_OSDW_HEAD
                ? ['approve', 'reject', 'return']
                : ['endorse', 'return'];
            if (! in_array($decision, $allowedDecisions, true)) {
                throw ValidationException::withMessages([
                    'decision' => 'That review action is not available at this stage.',
                ]);
            }

            if ($decision === 'approve'
                && ($report->validation_status === 'invalid'
                    || $report->activityRequest?->validation_status === 'invalid')) {
                throw ValidationException::withMessages([
                    'activity_report' => 'This report cannot be accepted because the narrative report or communication letter failed document validation.',
                ]);
            }

            $stage = $submission->review_stage;
            $nextStage = null;
            $submissionStatus = WorkflowSubmission::STATUS_RETURNED;
            $reportStatus = 'needs_revision';
            $eventType = 'activity_report.returned';
            $description = 'Accomplishment report returned to the Secretary for revision.';
            $recipient = $this->assignedSecretary($report) ?? $report->activityRequest?->user;
            $notification = [
                'type' => 'activity_report_revision_requested',
                'title' => 'Accomplishment Report Needs Revision',
                'message' => $remarks ?: 'The reviewer returned the accomplishment report for revision.',
            ];
            $approvedAt = null;

            if ($decision === 'endorse' && $stage === WorkflowSubmission::STAGE_ADVISER) {
                $nextStage = WorkflowSubmission::STAGE_DEAN;
                $submissionStatus = WorkflowSubmission::STATUS_UNDER_REVIEW;
                $reportStatus = 'under_review';
                $eventType = 'activity_report.adviser_endorsed';
                $description = 'Adviser endorsed the accomplishment report for Dean review.';
                $recipient = $this->assignedDean($report->activityRequest?->user?->organization?->college_id);
                $this->assertActiveReviewer($recipient, User::ROLE_DEAN);
                $notification = [
                    'type' => 'activity_report_review_requested',
                    'title' => 'Accomplishment Report Ready for Dean Review',
                    'message' => "{$report->activityRequest?->title} has been endorsed by the Adviser.",
                ];
            } elseif ($decision === 'endorse' && $stage === WorkflowSubmission::STAGE_DEAN) {
                $nextStage = WorkflowSubmission::STAGE_OSDW_HEAD;
                $submissionStatus = WorkflowSubmission::STATUS_UNDER_REVIEW;
                $reportStatus = 'under_review';
                $eventType = 'activity_report.dean_endorsed';
                $description = 'Dean endorsed the accomplishment report for final OSDW Head review.';
                $recipient = $this->activeOdswHeads();
                if ($recipient->isEmpty()) {
                    throw ValidationException::withMessages([
                        'activity_report' => 'No OSDW Head account is available to complete the final review.',
                    ]);
                }
                $notification = [
                    'type' => 'activity_report_review_requested',
                    'title' => 'Accomplishment Report Ready for Final Review',
                    'message' => "{$report->activityRequest?->title} has been endorsed by the Dean.",
                ];
            } elseif ($decision === 'approve' && $stage === WorkflowSubmission::STAGE_OSDW_HEAD) {
                $submissionStatus = WorkflowSubmission::STATUS_APPROVED;
                $reportStatus = 'approved';
                $eventType = 'activity_report.final_approved';
                $description = 'OSDW Head accepted the accomplishment report.';
                $recipient = $this->assignedSecretary($report) ?? $report->activityRequest?->user;
                $notification = [
                    'type' => 'activity_report_approved',
                    'title' => 'Accomplishment Report Accepted',
                    'message' => "The accomplishment report for {$report->activityRequest?->title} has received final OSDW approval.",
                ];
                $approvedAt = now();
            } elseif ($decision === 'reject' && $stage === WorkflowSubmission::STAGE_OSDW_HEAD) {
                $submissionStatus = WorkflowSubmission::STATUS_REJECTED;
                $reportStatus = 'rejected';
                $eventType = 'activity_report.final_rejected';
                $description = 'OSDW Head rejected the accomplishment report.';
                $recipient = $this->assignedSecretary($report) ?? $report->activityRequest?->user;
                $notification = [
                    'type' => 'activity_report_rejected',
                    'title' => 'Accomplishment Report Rejected',
                    'message' => $remarks ?: 'The OSDW Head rejected the accomplishment report.',
                ];
            }

            $submission->update([
                'status' => $submissionStatus,
                'review_stage' => $nextStage ?? ($submissionStatus === WorkflowSubmission::STATUS_RETURNED
                    ? WorkflowSubmission::STAGE_SECRETARY_REVISION
                    : null),
                'reviewed_by' => $reviewer->id,
                'approval_remarks' => $remarks,
                'reject_reason' => $decision === 'reject' ? $remarks : null,
                'approved_at' => $approvedAt,
            ]);
            $report->update([
                'status' => $reportStatus,
                'feedback' => in_array($decision, ['return', 'reject'], true) ? $remarks : null,
                'reviewed_at' => now(),
                'reviewed_by' => $reviewer->id,
            ]);

            $this->recordEvent($workflow, $submission, $reviewer, $eventType, $description, [
                'version' => $submission->version,
                'stage' => $stage,
                'next_stage' => $nextStage,
                'decision' => $decision,
                'remarks' => $remarks,
            ]);
            $this->notify($recipient, $notification['type'], $notification['title'], $notification['message']);

            return $submission->fresh();
        });
    }

    public function canReview(User $reviewer, ActivityReport $report): bool
    {
        $submission = $report->currentWorkflowSubmission;

        return $submission !== null
            && in_array($submission->status, [
                WorkflowSubmission::STATUS_SUBMITTED,
                WorkflowSubmission::STATUS_UNDER_REVIEW,
            ], true)
            && $this->isAssignedReviewer($report, $reviewer, $submission->review_stage);
    }

    private function isAssignedReviewer(ActivityReport $report, User $reviewer, ?string $stage): bool
    {
        $organization = $report->activityRequest?->user?->organization;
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

    private function assignedDean(?int $collegeId): ?User
    {
        return CollegeDeanAssignment::query()
            ->current()
            ->where('college_id', $collegeId)
            ->with('user')
            ->first()?->user;
    }

    private function assignedSecretary(ActivityReport $report): ?User
    {
        return $report->activityRequest?->user?->organization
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
                'activity_report' => 'The next reviewer is unavailable. Ask the OSDW Head to update the assignments.',
            ]);
        }
    }

    private function isInactive(User $user): bool
    {
        return $user->officer_status === 'archived' || $user->archived_at !== null;
    }

    private function snapshot(ActivityReport $report): array
    {
        return [
            'activity_request_id' => $report->activity_request_id,
            'activity_title' => $report->activityRequest?->title,
            'report' => $report->only([
                'id', 'activity_request_id', 'narrative_report', 'narrative_source',
                'narrative_content', 'description', 'submitted_at',
                'signed_by_secretary', 'signed_by_organization_head', 'signed_by_advisor',
                'signed_by_dean_president', 'attendance_sheet_path', 'validation_status',
                'validation_notes', 'narrative_report_size', 'narrative_report_mime_type',
                'narrative_report_sha256', 'attendance_sheet_size', 'attendance_sheet_mime_type',
                'attendance_sheet_sha256',
            ]),
            'photos' => $report->photos->map(fn ($photo) => $photo->only([
                'id', 'path', 'caption', 'sort_order', 'file_size', 'mime_type', 'sha256',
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

    private function notify(User|Collection|null $recipient, string $type, string $title, string $message): void
    {
        collect($recipient ? ($recipient instanceof User ? [$recipient] : $recipient) : [])
            ->each(fn (User $user) => UserNotification::create([
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
            ]));
    }
}

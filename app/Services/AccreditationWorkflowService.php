<?php

namespace App\Services;

use App\Models\AccreditationCycle;
use App\Models\AccreditationEvent;
use App\Models\AccreditationItem;
use App\Models\AccreditationSubmission;
use App\Models\CollegeDeanAssignment;
use App\Models\Organization;
use App\Models\OrganizationCollegeAssignment;
use App\Models\OrganizationAssignment;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccreditationWorkflowService
{
    public function saveDraft(
        User $secretary,
        AccreditationCycle $cycle,
        int $organizationId,
        array $requirements,
        array $evidence
    ): AccreditationSubmission {
        return DB::transaction(function () use ($secretary, $cycle, $organizationId, $requirements, $evidence): AccreditationSubmission {
            $organization = $this->assignedOrganization($secretary, $organizationId);
            $cycle = AccreditationCycle::query()->whereKey($cycle->id)->lockForUpdate()->firstOrFail();
            $this->assertCycleAcceptingSubmissions($cycle);

            $current = AccreditationSubmission::query()
                ->where('accreditation_cycle_id', $cycle->id)
                ->where('organization_id', $organization->id)
                ->where('is_current', true)
                ->lockForUpdate()
                ->with('items')
                ->first();

            if ($current && ! in_array($current->status, [
                AccreditationSubmission::STATUS_DRAFT,
                AccreditationSubmission::STATUS_RETURNED,
                AccreditationSubmission::STATUS_REJECTED,
            ], true)) {
                abort(409, 'This accreditation submission is not editable.');
            }

            $sourceItems = $current?->items->keyBy('accreditation_criterion_id') ?? collect();
            $isNewVersion = $current && $current->status !== AccreditationSubmission::STATUS_DRAFT;
            if ($isNewVersion) {
                $current->update(['is_current' => false]);
            }
            $nextVersion = (int) AccreditationSubmission::query()
                ->where('accreditation_cycle_id', $cycle->id)
                ->where('organization_id', $organization->id)
                ->max('version') + 1;

            $submission = $isNewVersion
                ? AccreditationSubmission::create([
                    'accreditation_cycle_id' => $cycle->id,
                    'organization_id' => $organization->id,
                    'version' => $nextVersion,
                    'status' => AccreditationSubmission::STATUS_DRAFT,
                    'is_current' => true,
                ])
                : ($current ?? AccreditationSubmission::create([
                    'accreditation_cycle_id' => $cycle->id,
                    'organization_id' => $organization->id,
                    'version' => $nextVersion,
                    'status' => AccreditationSubmission::STATUS_DRAFT,
                    'is_current' => true,
                ]));

            $criteria = $cycle->activeCriteria()->get();
            if ($criteria->isEmpty()) {
                throw ValidationException::withMessages([
                    'accreditation' => 'This cycle has no active requirements. Contact the OSDW Head before preparing a submission.',
                ]);
            }

            foreach ($criteria as $criterion) {
                $oldItem = $sourceItems->get($criterion->id);
                $input = $requirements[$criterion->id] ?? [];
                $newEvidence = $evidence[$criterion->id] ?? null;
                $removeEvidence = filter_var($input['remove_evidence'] ?? false, FILTER_VALIDATE_BOOLEAN);

                $item = $submission->items()->firstOrNew([
                    'accreditation_criterion_id' => $criterion->id,
                ]);
                $item->fill([
                    'criterion_snapshot' => [
                        'name' => $criterion->name,
                        'description' => $criterion->description,
                        'weight' => (float) $criterion->weight,
                        'max_score' => (float) $criterion->max_score,
                        'is_required' => $criterion->is_required,
                    ],
                    'organization_notes' => $input['notes'] ?? $oldItem?->organization_notes,
                    'evidence_path' => $newEvidence['path']
                        ?? ($removeEvidence ? null : ($item->evidence_path ?: $oldItem?->evidence_path)),
                    'original_name' => $newEvidence['original_name']
                        ?? ($removeEvidence ? null : ($item->original_name ?: $oldItem?->original_name)),
                    'mime_type' => $newEvidence['mime_type']
                        ?? ($removeEvidence ? null : ($item->mime_type ?: $oldItem?->mime_type)),
                    'file_size' => $newEvidence['file_size']
                        ?? ($removeEvidence ? null : ($item->file_size ?: $oldItem?->file_size)),
                    'college_score' => null,
                    'college_evaluator_remarks' => null,
                    'college_evaluated_by' => null,
                    'score' => null,
                    'evaluator_remarks' => null,
                    'evaluated_by' => null,
                ]);
                $item->save();
            }

            $this->recordEvent(
                $submission,
                $secretary,
                $isNewVersion ? 'revision_draft_saved' : 'draft_saved',
                $current?->status,
                AccreditationSubmission::STATUS_DRAFT,
                $isNewVersion ? 'A new accreditation submission version was saved as a draft.' : 'Accreditation draft was saved.',
                $isNewVersion
                    ? ['previous_version' => $current->version, 'version' => $submission->version]
                    : ['version' => $submission->version, 'requirement_count' => $criteria->count()]
            );

            return $submission->fresh(['cycle', 'organization', 'items']);
        });
    }

    public function submit(AccreditationSubmission $submission, User $secretary): AccreditationSubmission
    {
        return DB::transaction(function () use ($submission, $secretary): AccreditationSubmission {
            $submission = AccreditationSubmission::query()
                ->whereKey($submission->id)
                ->lockForUpdate()
                ->with(['cycle', 'organization', 'items'])
                ->firstOrFail();
            $this->assertSecretaryCanAccess($secretary, $submission->organization_id);
            $this->assertCycleAcceptingSubmissions($submission->cycle);
            abort_unless($submission->is_current && $submission->status === AccreditationSubmission::STATUS_DRAFT, 409);

            $requiredItemsMissingEvidence = $submission->items->filter(
                fn (AccreditationItem $item): bool => (bool) ($item->criterion_snapshot['is_required'] ?? false)
                    && ! filled($item->evidence_path)
            );
            if ($requiredItemsMissingEvidence->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'requirements' => 'Upload evidence for every required accreditation item before submitting.',
                ]);
            }

            $this->assertReviewChainAvailable($submission->organization);
            $snapshotRequirements = $submission->items->map(fn (AccreditationItem $item): array => [
                'criterion_id' => $item->accreditation_criterion_id,
                ...$item->criterion_snapshot,
                'organization_notes' => $item->organization_notes,
                'evidence_path' => $item->evidence_path,
                'file_name' => $item->original_name,
                'mime_type' => $item->mime_type,
                'file_size' => $item->file_size,
            ])->all();
            $historicalCollege = OrganizationCollegeAssignment::query()
                ->where('organization_id', $submission->organization_id)
                ->where('school_year', $submission->cycle->school_year)
                ->with('college')
                ->orderByDesc('started_at')
                ->first();

            $fromStatus = $submission->status;
            $submission->update([
                'status' => AccreditationSubmission::STATUS_SUBMITTED,
                'review_stage' => AccreditationSubmission::STAGE_ADVISER,
                'submitted_by' => $secretary->id,
                'submitted_at' => now(),
                'feedback' => null,
                'score' => null,
                'outcome' => null,
                'snapshot' => [
                    'organization' => $submission->organization->name,
                    'college_id' => $historicalCollege?->college_id ?? $submission->organization->college_id,
                    'college_name' => $historicalCollege?->college?->name
                        ?? $submission->organization->collegeRecord?->name
                        ?? $submission->organization->college,
                    'cycle' => $submission->cycle->name,
                    'school_year' => $submission->cycle->school_year,
                    'accredited_score' => (float) $submission->cycle->accredited_score,
                    'conditional_score' => (float) $submission->cycle->conditional_score,
                    'requirements' => $snapshotRequirements,
                ],
            ]);

            $this->recordEvent(
                $submission,
                $secretary,
                'submitted',
                $fromStatus,
                AccreditationSubmission::STATUS_SUBMITTED,
                'Accreditation submission sent for Adviser review.',
                ['version' => $submission->version, 'stage' => AccreditationSubmission::STAGE_ADVISER]
            );
            $this->notify(
                $this->assignedAdviser($submission->organization),
                'accreditation_review_requested',
                'Accreditation Submission Ready for Review',
                "{$submission->organization->name} submitted accreditation evidence for {$submission->cycle->school_year}."
            );

            return $submission->fresh(['cycle', 'organization', 'items']);
        });
    }

    public function review(
        AccreditationSubmission $submission,
        User $reviewer,
        string $decision,
        ?string $remarks,
        array $scores = [],
        array $criterionRemarks = []
    ): AccreditationSubmission {
        return DB::transaction(function () use ($submission, $reviewer, $decision, $remarks, $scores, $criterionRemarks): AccreditationSubmission {
            $submission = AccreditationSubmission::query()
                ->whereKey($submission->id)
                ->lockForUpdate()
                ->with(['cycle', 'organization', 'items'])
                ->firstOrFail();

            abort_unless($submission->is_current && in_array($submission->status, [
                AccreditationSubmission::STATUS_SUBMITTED,
                AccreditationSubmission::STATUS_UNDER_REVIEW,
            ], true), 409);
            abort_unless($this->isAssignedReviewer($submission, $reviewer), 403);

            $stage = $submission->review_stage;
            $fromStatus = $submission->status;
            $isOdsw = $stage === AccreditationSubmission::STAGE_OSDW_HEAD;
            $allowed = $isOdsw ? ['finalize', 'return'] : ['endorse', 'return'];
            if (! in_array($decision, $allowed, true)) {
                throw ValidationException::withMessages([
                    'decision' => 'That review action is not available at this stage.',
                ]);
            }

            if ($stage === AccreditationSubmission::STAGE_DEAN && $decision === 'endorse') {
                $this->saveScores($submission->items, $reviewer, $scores, $criterionRemarks, true);
                $this->assertAllCriteriaScored($submission->items, 'college_score');
            }

            $toStatus = AccreditationSubmission::STATUS_RETURNED;
            $nextStage = null;
            $action = 'returned';
            $description = 'Accreditation submission returned to the Secretary for revision.';
            $recipient = $this->assignedSecretary($submission->organization);
            $notification = [
                'type' => 'accreditation_revision_requested',
                'title' => 'Accreditation Submission Returned',
                'message' => $remarks ?: 'The reviewer returned the accreditation submission for revision.',
            ];
            $score = null;
            $outcome = null;
            $finalizedAt = null;
            $finalizedBy = null;

            if ($decision === 'endorse' && $stage === AccreditationSubmission::STAGE_ADVISER) {
                $toStatus = AccreditationSubmission::STATUS_UNDER_REVIEW;
                $nextStage = AccreditationSubmission::STAGE_DEAN;
                $action = 'adviser_endorsed';
                $description = 'Adviser endorsed the submission for college-level evaluation.';
                $recipient = $this->assignedDean($submission->organization);
                $notification = [
                    'type' => 'accreditation_review_requested',
                    'title' => 'Accreditation Submission Ready for Dean Review',
                    'message' => "{$submission->organization->name} has an Adviser-endorsed accreditation submission for {$submission->cycle->school_year}.",
                ];
            } elseif ($decision === 'endorse' && $stage === AccreditationSubmission::STAGE_DEAN) {
                $toStatus = AccreditationSubmission::STATUS_UNDER_REVIEW;
                $nextStage = AccreditationSubmission::STAGE_OSDW_HEAD;
                $action = 'dean_endorsed';
                $description = 'Dean endorsed the college evaluation for final OSDW review.';
                $recipient = $this->activeOdswHeads();
                if ($recipient->isEmpty()) {
                    throw ValidationException::withMessages([
                        'accreditation' => 'No OSDW Head account is available to complete the final evaluation.',
                    ]);
                }
                $notification = [
                    'type' => 'accreditation_review_requested',
                    'title' => 'Accreditation Ready for Final Evaluation',
                    'message' => "{$submission->organization->name} has a Dean-evaluated accreditation submission.",
                ];
            } elseif ($decision === 'finalize' && $isOdsw) {
                $this->saveScores($submission->items, $reviewer, $scores, $criterionRemarks);
                $this->assertAllCriteriaScored($submission->items);
                [$score, $outcome] = $this->calculateOutcome($submission);
                $toStatus = $outcome === 'not_accredited'
                    ? AccreditationSubmission::STATUS_REJECTED
                    : AccreditationSubmission::STATUS_APPROVED;
                $action = 'finalized';
                $description = 'OSDW Head finalized the accreditation evaluation.';
                $recipient = $this->assignedSecretary($submission->organization);
                $notification = [
                    'type' => 'accreditation_finalized',
                    'title' => $outcome === 'not_accredited' ? 'Accreditation Not Granted' : 'Accreditation Evaluation Complete',
                    'message' => "Final result: " . match ($outcome) {
                        'accredited' => 'Accredited',
                        'conditional' => 'Conditionally accredited',
                        default => 'Not accredited',
                    } . ' (' . number_format($score, 2) . '%).',
                ];
                $finalizedAt = now();
                $finalizedBy = $reviewer->id;
            }

            if (! $recipient || ($recipient instanceof User && $this->isInactive($recipient))) {
                throw ValidationException::withMessages([
                    'accreditation' => 'The next reviewer or assigned Secretary is unavailable. Ask the OSDW Head to verify the current assignments.',
                ]);
            }

            $submission->update([
                'status' => $toStatus,
                'review_stage' => $nextStage,
                'feedback' => $decision === 'return' ? $remarks : null,
                'score' => $score,
                'outcome' => $outcome,
                'finalized_by' => $finalizedBy,
                'finalized_at' => $finalizedAt,
            ]);

            $this->recordEvent(
                $submission,
                $reviewer,
                $action,
                $fromStatus,
                $toStatus,
                $remarks ?: $description,
                [
                    'stage' => $stage,
                    'next_stage' => $nextStage,
                    'decision' => $decision,
                    'score' => $score,
                    'outcome' => $outcome,
                ]
            );
            $this->notify($recipient, $notification['type'], $notification['title'], $notification['message']);

            return $submission->fresh(['cycle', 'organization', 'items', 'events']);
        });
    }

    public function isAssignedReviewer(AccreditationSubmission $submission, User $user): bool
    {
        if ($this->isInactive($user)) {
            return false;
        }

        $organization = $submission->organization;

        return match ($submission->review_stage) {
            AccreditationSubmission::STAGE_ADVISER => $user->isAdviser()
                && (int) $organization->currentAssignment(OrganizationAssignment::ROLE_ADVISER)?->user_id === (int) $user->id,
            AccreditationSubmission::STAGE_DEAN => $user->isDean()
                && $organization->college_id !== null
                && CollegeDeanAssignment::query()->current()
                    ->where('college_id', $organization->college_id)
                    ->where('user_id', $user->id)
                    ->exists(),
            AccreditationSubmission::STAGE_OSDW_HEAD => $user->isAdmin(),
            default => false,
        };
    }

    public function assertCanView(User $user, AccreditationSubmission $submission): void
    {
        abort_unless(
            app(OrganizationAccessService::class)->canAccess($user, $submission->organization_id),
            403
        );
    }

    private function assignedOrganization(User $secretary, int $organizationId): Organization
    {
        $this->assertSecretaryCanAccess($secretary, $organizationId);

        return app(OrganizationAccessService::class)->organizationsFor($secretary)
            ->whereKey($organizationId)
            ->firstOrFail();
    }

    private function assertSecretaryCanAccess(User $secretary, int $organizationId): void
    {
        abort_unless(
            $secretary->isSecretary()
                && app(OrganizationAccessService::class)->canAccess($secretary, $organizationId),
            403
        );
    }

    private function assertCycleAcceptingSubmissions(AccreditationCycle $cycle): void
    {
        if (! $cycle->isAcceptingSubmissions()) {
            throw ValidationException::withMessages([
                'cycle' => 'This accreditation cycle is not currently accepting submissions.',
            ]);
        }
    }

    private function assertReviewChainAvailable(Organization $organization): void
    {
        $adviser = $this->assignedAdviser($organization);
        $dean = $this->assignedDean($organization);
        $admins = $this->activeOdswHeads();
        if (! $adviser || ! $adviser->isAdviser() || $this->isInactive($adviser)
            || ! $dean || ! $dean->isDean() || $this->isInactive($dean)
            || $admins->isEmpty()) {
            throw ValidationException::withMessages([
                'accreditation' => 'This organization needs an active Adviser, assigned college Dean, and OSDW Head before it can submit accreditation evidence.',
            ]);
        }
    }

    private function assignedAdviser(Organization $organization): ?User
    {
        return $organization->currentAssignment(OrganizationAssignment::ROLE_ADVISER)?->user;
    }

    private function assignedDean(Organization $organization): ?User
    {
        return $organization->college_id === null
            ? null
            : CollegeDeanAssignment::query()
                ->current()
                ->where('college_id', $organization->college_id)
                ->with('user')
                ->first()?->user;
    }

    private function assignedSecretary(Organization $organization): ?User
    {
        return $organization->currentAssignment(OrganizationAssignment::ROLE_SECRETARY)?->user
            ?? $organization->members()
                ->where('role', User::ROLE_SECRETARY)
                ->where(function ($query): void {
                    $query->whereNull('officer_status')->orWhere('officer_status', '!=', 'archived');
                })
                ->whereNull('archived_at')
                ->first();
    }

    private function activeOdswHeads(): Collection
    {
        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->get()
            ->reject(fn (User $user): bool => $this->isInactive($user));
    }

    private function isInactive(User $user): bool
    {
        return $user->officer_status === 'archived' || $user->archived_at !== null;
    }

    private function saveScores(
        Collection $items,
        User $reviewer,
        array $scores,
        array $remarks,
        bool $collegeEvaluation = false
    ): void
    {
        foreach ($items as $item) {
            $score = $scores[$item->id] ?? null;
            $maximum = (float) ($item->criterion_snapshot['max_score'] ?? 0);
            if (! is_numeric($score) || $maximum <= 0 || (float) $score < 0 || (float) $score > $maximum) {
                throw ValidationException::withMessages([
                    'scores' => 'Enter a score within the maximum for every accreditation criterion.',
                ]);
            }

            $item->update($collegeEvaluation
                ? [
                    'college_score' => round((float) $score, 2),
                    'college_evaluator_remarks' => $remarks[$item->id] ?? null,
                    'college_evaluated_by' => $reviewer->id,
                ]
                : [
                    'score' => round((float) $score, 2),
                    'evaluator_remarks' => $remarks[$item->id] ?? null,
                    'evaluated_by' => $reviewer->id,
                ]);
        }
    }

    private function assertAllCriteriaScored(Collection $items, string $scoreField = 'score'): void
    {
        if ($items->isEmpty() || $items->contains(fn (AccreditationItem $item): bool => $item->{$scoreField} === null)) {
            throw ValidationException::withMessages([
                'scores' => 'Score every accreditation criterion before endorsing or finalizing this evaluation.',
            ]);
        }
    }

    private function calculateOutcome(AccreditationSubmission $submission): array
    {
        $weightedTotal = 0.0;
        $totalWeight = 0.0;
        foreach ($submission->items as $item) {
            $weight = (float) ($item->criterion_snapshot['weight'] ?? 0);
            $maximum = (float) ($item->criterion_snapshot['max_score'] ?? 0);
            if ($weight <= 0 || $maximum <= 0 || $item->score === null) {
                throw ValidationException::withMessages([
                    'scores' => 'The submitted criteria do not contain a complete, valid scoring rubric.',
                ]);
            }

            $weightedTotal += ((float) $item->score / $maximum) * $weight;
            $totalWeight += $weight;
        }

        if ($totalWeight <= 0) {
            throw ValidationException::withMessages([
                'scores' => 'The accreditation rubric must have a positive total weight.',
            ]);
        }

        $score = round(($weightedTotal / $totalWeight) * 100, 2);
        $accreditedThreshold = (float) ($submission->snapshot['accredited_score'] ?? $submission->cycle->accredited_score);
        $conditionalThreshold = (float) ($submission->snapshot['conditional_score'] ?? $submission->cycle->conditional_score);
        $outcome = $score >= $accreditedThreshold
            ? 'accredited'
            : ($score >= $conditionalThreshold ? 'conditional' : 'not_accredited');

        return [$score, $outcome];
    }

    private function recordEvent(
        AccreditationSubmission $submission,
        User $user,
        string $action,
        ?string $fromStatus,
        ?string $toStatus,
        string $remarks,
        array $metadata = []
    ): void {
        AccreditationEvent::create([
            'accreditation_submission_id' => $submission->id,
            'user_id' => $user->id,
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'remarks' => $remarks,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }

    private function notify(User|Collection|null $recipient, string $type, string $title, string $message): void
    {
        if ($recipient instanceof Collection) {
            $recipient->each(fn (User $user) => $this->notify($user, $type, $title, $message));

            return;
        }

        if ($recipient) {
            UserNotification::create([
                'user_id' => $recipient->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
            ]);
        }
    }
}

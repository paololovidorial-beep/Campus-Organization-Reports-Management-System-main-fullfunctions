<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AccreditationItem extends Model
{
    protected $fillable = [
        'accreditation_submission_id', 'accreditation_criterion_id',
        'criterion_snapshot', 'organization_notes', 'evidence_path', 'original_name', 'mime_type',
        'file_size', 'college_score', 'college_evaluator_remarks', 'college_evaluated_by',
        'score', 'evaluator_remarks', 'evaluated_by',
    ];

    protected $casts = [
        'criterion_snapshot' => 'array',
        'file_size' => 'integer',
        'college_score' => 'decimal:2',
        'score' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saving(function (AccreditationItem $item): void {
            if (! $item->exists || ! $item->isDirty([
                'accreditation_criterion_id', 'criterion_snapshot', 'evidence_path',
                'original_name', 'mime_type', 'file_size',
            ])) {
                return;
            }

            if (AccreditationSubmission::query()
                ->whereKey($item->accreditation_submission_id)
                ->whereNotNull('submitted_at')
                ->exists()) {
                throw new LogicException('Evidence and requirement snapshots cannot be changed after submission.');
            }
        });

        static::deleting(function (AccreditationItem $item): void {
            if (AccreditationSubmission::query()
                ->whereKey($item->accreditation_submission_id)
                ->whereNotNull('submitted_at')
                ->exists()) {
                throw new LogicException('Submitted accreditation evidence cannot be deleted.');
            }
        });
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(AccreditationSubmission::class, 'accreditation_submission_id');
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(AccreditationCriterion::class, 'accreditation_criterion_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluated_by');
    }

    public function collegeEvaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'college_evaluated_by');
    }
}

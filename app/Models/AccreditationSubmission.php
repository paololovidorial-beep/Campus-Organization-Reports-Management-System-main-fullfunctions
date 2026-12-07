<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class AccreditationSubmission extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_UNDER_REVIEW = 'under_review';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    public const STAGE_ADVISER = 'adviser';
    public const STAGE_DEAN = 'dean';
    public const STAGE_OSDW_HEAD = 'osdw_head';

    protected $fillable = [
        'accreditation_cycle_id', 'organization_id', 'version', 'status',
        'review_stage', 'submitted_by', 'submitted_at', 'score', 'outcome',
        'feedback', 'finalized_by', 'finalized_at', 'is_current', 'snapshot',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'finalized_at' => 'datetime',
        'score' => 'decimal:2',
        'is_current' => 'boolean',
        'snapshot' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (AccreditationSubmission $submission): void {
            if (! $submission->exists || ! $submission->isDirty('snapshot')) {
                return;
            }

            $alreadySubmitted = static::query()
                    ->whereKey($submission->getKey())
                    ->whereNotNull('submitted_at')
                    ->exists();
            if ($alreadySubmitted && $submission->isDirty('snapshot')) {
                throw new LogicException('A submitted accreditation version snapshot is immutable.');
            }
        });
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(AccreditationCycle::class, 'accreditation_cycle_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(AccreditationItem::class)->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(AccreditationEvent::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_SUBMITTED => 'Submitted',
            self::STATUS_UNDER_REVIEW => 'Under review',
            self::STATUS_RETURNED => 'Returned for revision',
            self::STATUS_APPROVED => 'Finalized',
            self::STATUS_REJECTED => 'Not accredited',
            default => str($this->status)->replace('_', ' ')->title()->toString(),
        };
    }

    public function outcomeLabel(): ?string
    {
        return match ($this->outcome) {
            'accredited' => 'Accredited',
            'conditional' => 'Conditionally accredited',
            'not_accredited' => 'Not accredited',
            default => null,
        };
    }

}

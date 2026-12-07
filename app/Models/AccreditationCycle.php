<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccreditationCycle extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'name', 'school_year', 'opens_at', 'deadline_at', 'status',
        'accredited_score', 'conditional_score', 'created_by',
    ];

    protected $casts = [
        'opens_at' => 'date',
        'deadline_at' => 'date',
        'accredited_score' => 'decimal:2',
        'conditional_score' => 'decimal:2',
    ];

    public function criteria(): HasMany
    {
        return $this->hasMany(AccreditationCriterion::class)->orderBy('sort_order')->orderBy('id');
    }

    public function activeCriteria(): HasMany
    {
        return $this->criteria()->where('is_active', true);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(AccreditationSubmission::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isAcceptingSubmissions(): bool
    {
        $today = now()->toDateString();

        return $this->status === self::STATUS_OPEN
            && (! $this->opens_at || $this->opens_at->toDateString() <= $today)
            && (! $this->deadline_at || $this->deadline_at->toDateString() >= $today);
    }
}

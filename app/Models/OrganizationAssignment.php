<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrganizationAssignment extends Model
{
    public const ROLE_ADVISER = 'organization_adviser';
    public const ROLE_SECRETARY = 'organization_secretary';

    protected $fillable = [
        'organization_id',
        'user_id',
        'role',
        'school_year',
        'started_at',
        'ended_at',
        'assigned_by',
        'ended_by',
        'assignee_name',
        'assignee_email',
        'current_assignment_key',
        'current_user_role_key',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('ended_at');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }
}

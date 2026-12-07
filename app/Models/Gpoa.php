<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Gpoa extends Model
{
    protected $fillable = [
        'user_id', 'term', 'school_year', 'college', 'document_path',
        'status', 'approved_by', 'approved_at', 'stored_at', 'reject_reason', 'prepared_by',
        'validation_status', 'validation_notes', 'validated_at',
        'document_size', 'document_mime_type', 'document_sha256',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
        'stored_at'   => 'datetime',
        'validated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(GpoaActivity::class);
    }

    public function workflowSubmissions(): HasMany
    {
        return $this->hasMany(WorkflowSubmission::class);
    }

    public function currentWorkflowSubmission(): HasOne
    {
        return $this->hasOne(WorkflowSubmission::class)
            ->where('document_type', OrganizationWorkflow::DOC_GPOA)
            ->where('is_current', true);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'draft' => 'Draft',
            'submitted' => 'Awaiting Adviser Review',
            'under_review' => match ($this->currentWorkflowSubmission?->review_stage) {
                WorkflowSubmission::STAGE_DEAN => 'Awaiting Dean Review',
                WorkflowSubmission::STAGE_OSDW_HEAD => 'Awaiting OSDW Head Review',
                default => 'Under Adviser Review',
            },
            'returned' => 'Returned for Revision',
            'rejected' => 'Rejected',
            'approved' => 'Approved',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function unfinishedActivitiesCount(): int
    {
        $this->loadMissing([
            'activities' => fn ($query) => $query->withMonitoringData(),
        ]);

        return $this->activities->filter(fn (GpoaActivity $activity) => ! in_array(
            $activity->monitoringStatus()['status'],
            ['Completed', 'Archived'],
            true
        ))->count();
    }

    public function isFinished(): bool
    {
        return $this->unfinishedActivitiesCount() === 0;
    }

    public function activityRequests(): HasMany
    {
        return $this->hasMany(ActivityRequest::class);
    }

    public function scopeExcludeAdmins($query)
    {
        return $query->whereHas('user', function ($userQuery) {
            $userQuery->where('role', '!=', 'admin');
        });
    }
}

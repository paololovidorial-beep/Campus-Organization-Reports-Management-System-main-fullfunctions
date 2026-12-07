<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccreditationEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'accreditation_submission_id', 'user_id', 'action', 'from_status',
        'to_status', 'remarks', 'metadata', 'created_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];

    public function submission(): BelongsTo
    {
        return $this->belongsTo(AccreditationSubmission::class, 'accreditation_submission_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

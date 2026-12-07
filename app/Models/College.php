<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class College extends Model
{
    protected $fillable = ['name', 'code', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function organizations(): HasMany
    {
        return $this->hasMany(Organization::class);
    }

    public function deanAssignments(): HasMany
    {
        return $this->hasMany(CollegeDeanAssignment::class);
    }

    public function currentDeanAssignment(): ?CollegeDeanAssignment
    {
        return $this->deanAssignments()
            ->whereNull('ended_at')
            ->with('user')
            ->latest('started_at')
            ->first();
    }
}

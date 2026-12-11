<?php

namespace App\Rules;

use App\Models\AcademicYear;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ActiveAcademicYear implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('Select a valid academic year.');
            return;
        }

        if (! AcademicYear::query()->where('is_active', true)->exists()) {
            $fail('At least one active academic year is required before creating or editing assignments.');
            return;
        }

        if (! AcademicYear::query()->where('name', $value)->where('is_active', true)->exists()) {
            $fail('The selected academic year is closed or unavailable.');
        }
    }
}

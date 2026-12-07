<?php

namespace App\Console\Commands;

use App\Models\CollegeDeanAssignment;
use App\Models\AccreditationCycle;
use App\Models\DocumentDeadline;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\OrganizationCollegeAssignment;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class SendDocumentDeadlineReminders extends Command
{
    protected $signature = 'orgtrack:send-deadline-reminders';

    protected $description = 'Notify assigned users about configured document deadlines';

    public function handle(): int
    {
        $today = today();
        $reminderDays = [7, 3, 1, 0];
        $sent = 0;

        $deadlines = DocumentDeadline::query()
            ->whereNotNull('deadline_date')
            ->whereBetween('deadline_date', [$today->toDateString(), $today->copy()->addDays(7)->toDateString()])
            ->orderBy('deadline_date')
            ->get();

        foreach ($deadlines as $deadline) {
            $daysRemaining = (int) $today->diffInDays($deadline->deadline_date);
            if (! in_array($daysRemaining, $reminderDays, true)) {
                continue;
            }

            $title = $this->deadlineTitle($deadline, $daysRemaining);
            $message = $this->deadlineMessage($deadline, $daysRemaining);
            foreach ($this->recipientsForPeriod($deadline->school_year, $deadline->term) as $recipient) {
                $notification = $recipient->notifications()->firstOrCreate([
                    'type' => 'document_deadline_reminder',
                    'title' => $title,
                    'message' => $message,
                ]);
                if ($notification->wasRecentlyCreated) {
                    $sent++;
                }
            }
        }

        $cycles = AccreditationCycle::query()
            ->whereNotNull('deadline_at')
            ->whereBetween('deadline_at', [$today->toDateString(), $today->copy()->addDays(7)->toDateString()])
            ->orderBy('deadline_at')
            ->get();

        foreach ($cycles as $cycle) {
            $daysRemaining = (int) $today->diffInDays($cycle->deadline_at);
            if (! in_array($daysRemaining, $reminderDays, true)) {
                continue;
            }

            $timing = $daysRemaining === 0 ? 'due today' : "due in {$daysRemaining} day(s)";
            $title = "Accreditation submission {$timing}";
            $message = "The {$cycle->name} accreditation submission for SY {$cycle->school_year} {$timing} on {$cycle->deadline_at->format('F j, Y')}.";

            foreach ($this->recipientsForPeriod($cycle->school_year) as $recipient) {
                $notification = $recipient->notifications()->firstOrCreate([
                    'type' => 'accreditation_deadline_reminder',
                    'title' => $title,
                    'message' => $message,
                ]);
                if ($notification->wasRecentlyCreated) {
                    $sent++;
                }
            }
        }

        $this->info("Created {$sent} deadline reminder(s).");

        return self::SUCCESS;
    }

    private function recipientsForPeriod(string $schoolYear, ?string $term = null): Collection
    {
        $organizations = Organization::query()
            ->where('is_active', true)
            ->where(function ($query) use ($schoolYear, $term): void {
                $query->where(function ($legacy) use ($schoolYear, $term): void {
                    $legacy->where('school_year', $schoolYear)
                        ->when($term !== null, fn ($period) => $period
                            ->where(fn ($termQuery) => $termQuery->where('term', $term)->orWhereNull('term')));
                })->orWhereHas('assignments', fn ($assignments) => $assignments
                    ->current()
                    ->where(function ($year) use ($schoolYear): void {
                        $year->where('school_year', $schoolYear)->orWhereNull('school_year');
                    }))
                    ->orWhereHas('collegeAssignments', fn ($assignments) => $assignments
                        ->current()
                        ->where(function ($year) use ($schoolYear): void {
                            $year->where('school_year', $schoolYear)->orWhereNull('school_year');
                        }));
            })
            ->get(['id', 'college_id']);

        if ($organizations->isEmpty()) {
            return User::query()->where('role', User::ROLE_ADMIN)->whereNull('archived_at')->get();
        }

        $organizationIds = $organizations->modelKeys();
        $recipients = User::query()->where('role', User::ROLE_ADMIN)->whereNull('archived_at')->get();
        $assignments = OrganizationAssignment::query()
            ->current()
            ->whereIn('organization_id', $organizationIds)
            ->whereIn('role', [OrganizationAssignment::ROLE_ADVISER, OrganizationAssignment::ROLE_SECRETARY])
            ->where(function ($year) use ($schoolYear): void {
                $year->where('school_year', $schoolYear)->orWhereNull('school_year');
            })
            ->whereHas('user', fn ($user) => $user->whereNull('archived_at'))
            ->with('user')
            ->get();

        foreach ($assignments as $assignment) {
            if ($assignment->user?->role === $assignment->role) {
                $recipients->push($assignment->user);
            }
        }

        $organizationsWithCurrentSecretary = OrganizationAssignment::query()
            ->current()
            ->whereIn('organization_id', $organizationIds)
            ->where('role', OrganizationAssignment::ROLE_SECRETARY)
            ->pluck('organization_id')
            ->unique();
        $legacySecretaryOrganizationIds = $organizations
            ->pluck('id')
            ->diff($organizationsWithCurrentSecretary)
            ->values()
            ->all();
        if ($legacySecretaryOrganizationIds !== []) {
            $recipients = $recipients->merge(User::query()
                ->whereIn('organization_id', $legacySecretaryOrganizationIds)
                ->where('role', User::ROLE_SECRETARY)
                ->whereNull('archived_at')
                ->get());
        }

        $collegeIds = $organizations->pluck('college_id')->filter()->map(fn ($id): int => (int) $id);
        $collegeIds = $collegeIds->merge(OrganizationCollegeAssignment::query()
            ->current()
            ->whereIn('organization_id', $organizationIds)
            ->where(function ($year) use ($schoolYear): void {
                $year->where('school_year', $schoolYear)->orWhereNull('school_year');
            })
            ->pluck('college_id'))
            ->unique()
            ->values();

        if ($collegeIds->isNotEmpty()) {
            $deanAssignments = CollegeDeanAssignment::query()
                ->current()
                ->whereIn('college_id', $collegeIds)
                ->where(function ($year) use ($schoolYear): void {
                    $year->where('school_year', $schoolYear)->orWhereNull('school_year');
                })
                ->whereHas('user', fn ($user) => $user->whereNull('archived_at'))
                ->with('user')
                ->get();

            foreach ($deanAssignments as $assignment) {
                if ($assignment->user?->role === User::ROLE_DEAN) {
                    $recipients->push($assignment->user);
                }
            }
        }

        return $recipients->unique('id')->values();
    }

    private function deadlineTitle(DocumentDeadline $deadline, int $daysRemaining): string
    {
        $document = str($deadline->document_type)->replace('_', ' ')->title();
        $timing = $daysRemaining === 0 ? 'due today' : "due in {$daysRemaining} day(s)";

        return "{$document} {$timing}";
    }

    private function deadlineMessage(DocumentDeadline $deadline, int $daysRemaining): string
    {
        $document = str($deadline->document_type)->replace('_', ' ')->lower();
        $timing = $daysRemaining === 0 ? 'is due today' : "is due in {$daysRemaining} day(s)";

        return "The {$document} for {$deadline->term}, SY {$deadline->school_year} {$timing} on {$deadline->deadline_date->format('F j, Y')}.";
    }
}

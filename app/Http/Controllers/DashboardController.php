<?php

namespace App\Http\Controllers;

use App\Models\AccreditationSubmission;
use App\Models\DocumentDeadline;
use App\Models\Gpoa;
use App\Models\User;
use App\Models\WorkflowSubmission;
use App\Services\OrganizationAccessService;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index(OrganizationAccessService $access)
    {
        if (Auth::user()->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        $user = auth()->user();
        if ($user->isDean() || $user->isAdviser()) {
            return $this->reviewerDashboard($user, $access);
        }

        $submissionStatus = $user->gpoaSubmissionStatus();
        $term = $user->term ?? '1st Term';
        $schoolYear = $user->school_year ?? (date('Y') . '-' . (date('Y') + 1));

        $gpoa = Gpoa::where('user_id', $user->id)
            ->where('term', $term)
            ->where('school_year', $schoolYear)
            ->with([
                'activities' => fn ($query) => $query->withMonitoringData()->orderBy('date'),
            ])
            ->latest()
            ->first();

        $activities = $gpoa?->activities ?? collect();

        $counts = [
            'Pending' => 0,
            'Ongoing' => 0,
            'Completed' => 0,
            'Archived' => 0,
            'Late' => 0,
        ];

        $visibleActivities = $activities->filter(fn ($activity) => ! $activity->archived_at)->values();
        foreach ($activities as $activity) {
            $status = $activity->monitoringStatus();
            $label = $status['status'];

            if (! isset($counts[$label])) {
                $counts[$label] = 0;
            }

            $counts[$label]++;

            if ($status['late']) {
                $counts['Late']++;
            }
        }

        $completedCount = $counts['Completed'];
        $totalCount = $visibleActivities->count();
        $overallPercent = $visibleActivities->isEmpty() ? 0 : (int) round(($completedCount / $visibleActivities->count()) * 100);
        $unreadCount = $user->unreadNotificationsCount();
        $activities = $visibleActivities;
        $duplicateCurrentGpoa = $user->term && $user->school_year
            ? $user->gpoas()->where('term', $user->term)->where('school_year', $user->school_year)->exists()
            : false;
        $canSubmitGpoa = $user->isAdmin() || ($user->isSecretary() && $submissionStatus['allowed'] && ! $duplicateCurrentGpoa);
        $submissionBlockMessage = null;
        if (! $submissionStatus['allowed']) {
            $blockingGpoa = $submissionStatus['blockingGpoa'];
            $submissionBlockMessage = "Finish all activities in {$blockingGpoa->term} SY {$blockingGpoa->school_year} first. {$submissionStatus['unfinishedCount']} remaining.";
        } elseif ($duplicateCurrentGpoa) {
            $submissionBlockMessage = "A GPOA for {$user->term} / SY {$user->school_year} has already been submitted.";
        }

        return view('dashboard', compact(
            'gpoa',
            'activities',
            'counts',
            'totalCount',
            'completedCount',
            'overallPercent',
            'term',
            'schoolYear',
            'unreadCount',
            'canSubmitGpoa',
            'submissionBlockMessage'
        ));
    }

    private function reviewerDashboard(User $user, OrganizationAccessService $access)
    {
        $stage = $user->isDean()
            ? WorkflowSubmission::STAGE_DEAN
            : WorkflowSubmission::STAGE_ADVISER;
        $reviewableStatuses = [
            WorkflowSubmission::STATUS_SUBMITTED,
            WorkflowSubmission::STATUS_UNDER_REVIEW,
        ];
        $organizations = $access->organizationsFor($user)
            ->with('collegeRecord')
            ->orderBy('name')
            ->get();
        $organizationIds = $organizations->modelKeys();
        $gpoas = $access->gpoasFor($user);
        $activityRequests = $access->activityRequestsFor($user);

        $reviewCounts = [
            'gpoas' => (clone $gpoas)
                ->whereHas('currentWorkflowSubmission', fn ($query) => $query
                    ->where('review_stage', $stage)
                    ->whereIn('status', $reviewableStatuses))
                ->count(),
            'activity_requests' => (clone $activityRequests)
                ->whereHas('currentWorkflowSubmission', fn ($query) => $query
                    ->where('review_stage', $stage)
                    ->whereIn('status', $reviewableStatuses))
                ->count(),
            'activity_reports' => (clone $activityRequests)
                ->whereHas('report.currentWorkflowSubmission', fn ($query) => $query
                    ->where('review_stage', $stage)
                    ->whereIn('status', $reviewableStatuses))
                ->count(),
            'accreditation' => AccreditationSubmission::query()
                ->whereIn('organization_id', $organizationIds)
                ->where('is_current', true)
                ->where('review_stage', $stage)
                ->whereIn('status', [
                    AccreditationSubmission::STATUS_SUBMITTED,
                    AccreditationSubmission::STATUS_UNDER_REVIEW,
                ])
                ->count(),
        ];

        $periods = $gpoas->select('term', 'school_year')->distinct()->get();
        $upcomingDeadlines = DocumentDeadline::query()
            ->whereNotNull('deadline_date')
            ->whereBetween('deadline_date', [today(), today()->addDays(30)])
            ->orderBy('deadline_date')
            ->get()
            ->filter(fn (DocumentDeadline $deadline): bool => $periods->contains(
                fn ($period): bool => $period->term === $deadline->term
                    && $period->school_year === $deadline->school_year
            ))
            ->take(5)
            ->values();

        return view('dashboard.reviewer', [
            'user' => $user,
            'organizations' => $organizations,
            'reviewCounts' => $reviewCounts,
            'upcomingDeadlines' => $upcomingDeadlines,
            'unreadCount' => $user->unreadNotificationsCount(),
        ]);
    }
}

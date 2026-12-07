<?php

namespace App\Http\Controllers;

use App\Models\ActivityReport;
use App\Models\ActivityRequest;
use App\Models\AccreditationSubmission;
use App\Models\BackupSetting;
use App\Models\DocumentDeadline;
use App\Models\Gpoa;
use App\Models\GpoaActivity;
use App\Models\MonitoringResult;
use App\Models\Organization;
use App\Models\WorkflowSubmission;
use App\Exports\ActivityMonitoringExport;
use App\Services\BackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Services\AdminActivityMonitoringService;
use App\Services\OutstandingActivityReportService;
use App\Services\ActivityReportWorkflowService;
use App\Services\StoredFileMetadata;
use Maatwebsite\Excel\Facades\Excel;

class AdminController extends Controller
{
    public function monitoringDashboard(
        Request $request,
        AdminActivityMonitoringService $monitoringService,
        BackupService $backupService,
        OutstandingActivityReportService $reportService
    )
    {
        [$currentTerm, $currentSchoolYear] = auth()->user()->currentPeriod() ?? [null, null];
        $filters = [
            'term' => $request->query('term', $currentTerm),
            'school_year' => $request->query('school_year', $currentSchoolYear),
            'college' => $request->query('college', ''),
            'classification' => $request->query('classification', ''),
            'organization' => $request->query('organization', ''),
        ];
        $allActivities = $monitoringService->all();
        $visibleActivities = $allActivities->reject(fn (GpoaActivity $activity) => $activity->archived_at)->values();
        $filteredActivities = $visibleActivities->filter(function (GpoaActivity $activity) use ($filters): bool {
            $gpoa = $activity->gpoa;
            $organization = $gpoa?->user?->organization;

            return (! filled($filters['term']) || $gpoa?->term === $filters['term'])
                && (! filled($filters['school_year']) || $gpoa?->school_year === $filters['school_year'])
                && (! filled($filters['college']) || ($gpoa?->college ?? $organization?->college) === $filters['college'])
                && (! filled($filters['classification']) || $organization?->type === $filters['classification'])
                && (! filled($filters['organization']) || (string) $organization?->id === (string) $filters['organization']);
        })->values();
        $stats = $monitoringService->counts($filteredActivities);

        $organizationsQuery = Organization::query()
            ->where('is_active', true)
            ->with(['members' => fn ($query) => $query->where('role', '!=', 'admin')]);
        if (filled($filters['term'])) {
            $organizationsQuery->where('term', $filters['term']);
        }
        if (filled($filters['school_year'])) {
            $organizationsQuery->where('school_year', $filters['school_year']);
        }
        if (filled($filters['college'])) {
            $organizationsQuery->where('college', $filters['college']);
        }
        if (filled($filters['classification'])) {
            $organizationsQuery->where('type', $filters['classification']);
        }
        if (filled($filters['organization'])) {
            $organizationsQuery->whereKey($filters['organization']);
        }
        $organizations = $organizationsQuery->orderBy('name')->get();
        $organizationOptions = Organization::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $periodGpoas = Gpoa::query()->excludeAdmins()
            ->with('user:id,organization_id')
            ->when(filled($filters['term']), fn ($query) => $query->where('term', $filters['term']))
            ->when(filled($filters['school_year']), fn ($query) => $query->where('school_year', $filters['school_year']))
            ->whereHas('user.organization', function ($query) use ($filters): void {
                $query->where('is_active', true)
                    ->when(filled($filters['college']), fn ($query) => $query->where('college', $filters['college']))
                    ->when(filled($filters['classification']), fn ($query) => $query->where('type', $filters['classification']))
                    ->when(filled($filters['organization']), fn ($query) => $query->whereKey($filters['organization']));
            })
            ->get()
            ->groupBy(fn (Gpoa $gpoa) => $gpoa->user?->organization_id);
        $organizationProgressRows = $organizations->map(function (Organization $organization) use ($filteredActivities, $periodGpoas): array {
            $memberIds = $organization->members->pluck('id');
            $activities = $filteredActivities->filter(fn (GpoaActivity $activity) => $memberIds->contains($activity->gpoa?->user_id));
            $gpoaCount = $periodGpoas->get($organization->id, collect())->count();
            $total = $activities->count();
            $completed = $activities->where('monitoring_status', 'Completed')->count();

            return [
                'id' => $organization->id,
                'user_id' => $organization->members->first()?->id,
                'name' => $organization->name,
                'college' => $organization->college,
                'classification' => $organization->type,
                'gpoa_count' => $gpoaCount,
                'total' => $total,
                'completed' => $completed,
                'ongoing' => $activities->where('monitoring_status', 'Ongoing')->count(),
                'pending' => $activities->where('monitoring_status', 'Pending')->count(),
                'late' => $activities->where('monitoring_late', true)->count(),
                'percent' => $total > 0 ? round(($completed / $total) * 100, 1) : 0,
            ];
        })->values();

        $organizationCount = $organizations->count();
        $submittedGpoaCount = $periodGpoas->flatten(1)->count();

        $today = now()->startOfDay();
        $upcomingThrough = $today->copy()->addDays(7)->endOfDay();
        $outstandingReports = $reportService->forAdmin();
        $selectedOrganization = $organizations->firstWhere('id', $filters['organization']);
        $selectedMemberIds = $selectedOrganization?->members->pluck('id') ?? collect();
        $outstandingReports = $outstandingReports->filter(fn (array $row): bool => (! filled($filters['term']) || $row['term'] === $filters['term'])
            && (! filled($filters['school_year']) || $row['school_year'] === $filters['school_year'])
            && (! filled($filters['college']) || $row['college'] === $filters['college'])
            && (! filled($filters['organization']) || $selectedMemberIds->contains($row['organization_id']))
        )->values();
        $outstandingReportCount = $outstandingReports->where('report_status', '!=', 'Submitted')->count();
        $monitoringAssessments = [
            'aligned' => $filteredActivities->filter(fn (GpoaActivity $activity) => $activity->monitoringResult?->compliance_status === 'aligned')->count(),
            'partial' => $filteredActivities->filter(fn (GpoaActivity $activity) => $activity->monitoringResult?->compliance_status === 'partial')->count(),
            'not_aligned' => $filteredActivities->filter(fn (GpoaActivity $activity) => $activity->monitoringResult?->compliance_status === 'not_aligned')->count(),
        ];
        $alerts = [
            'awaitingReview' => $filteredActivities->filter(fn (GpoaActivity $activity) => $activity->narrativeStatusLabel() === 'For Review')->count(),
            'upcomingInSevenDays' => $filteredActivities->filter(function (GpoaActivity $activity) use ($today, $upcomingThrough): bool {
                return $activity->date
                    && $activity->date->greaterThanOrEqualTo($today)
                    && $activity->date->lessThanOrEqualTo($upcomingThrough)
                    && ! filled($activity->activityRequest?->communication_letter);
            })->count(),
            'late' => $stats['Late'],
            'overdueReports' => $outstandingReports->where('report_status', 'Overdue')->count(),
            'missingLetters' => $filteredActivities->filter(fn (GpoaActivity $activity) => ! filled($activity->activityRequest?->communication_letter))->count(),
            'needsRevision' => $outstandingReports->where('report_status', 'Needs revision')->count(),
            'incompleteGpoaActivities' => $filteredActivities->where('monitoring_status', 'Pending')->count(),
        ];
        $deadlines = DocumentDeadline::query()
            ->when(filled($filters['term']), fn ($query) => $query->where('term', $filters['term']))
            ->when(filled($filters['school_year']), fn ($query) => $query->where('school_year', $filters['school_year']))
            ->whereNotNull('deadline_date')
            ->orderBy('deadline_date')
            ->get()
            ->filter(fn (DocumentDeadline $deadline) => $deadline->deadline_date->betweenIncluded($today, $today->copy()->addDays(30)))
            ->values();
        $dashboardData = $monitoringService->dashboardData($filteredActivities);
        $organizationProgress = $monitoringService->organizationProgress($filteredActivities);
        $recentActivities = $filteredActivities
            ->sortByDesc(fn ($activity) => $activity->updated_at?->timestamp ?? 0)
            ->take(8)
            ->values();
        $termOptions = Gpoa::query()->excludeAdmins()->select('term')->distinct()->orderBy('term')->pluck('term');
        $schoolYearOptions = Gpoa::query()->excludeAdmins()->select('school_year')->distinct()->orderByDesc('school_year')->pluck('school_year');
        $collegeOptions = Organization::query()->where('is_active', true)->whereNotNull('college')->distinct()->orderBy('college')->pluck('college');
        $classificationOptions = Organization::query()->where('is_active', true)->whereNotNull('type')->distinct()->orderBy('type')->pluck('type');
        $stats = array_merge($stats, [
            'Organizations' => $organizationCount,
            'Submitted GPOAs' => $submittedGpoaCount,
            'Overdue Activities' => $alerts['late'],
        ]);

        $organizationIds = $organizations->modelKeys();
        $reviewableStatuses = [
            WorkflowSubmission::STATUS_SUBMITTED,
            WorkflowSubmission::STATUS_UNDER_REVIEW,
        ];
        $reviewCounts = [
            'gpoas' => Gpoa::query()
                ->whereHas('user', fn ($query) => $query->whereIn('organization_id', $organizationIds))
                ->whereHas('currentWorkflowSubmission', fn ($query) => $query
                    ->where('review_stage', WorkflowSubmission::STAGE_OSDW_HEAD)
                    ->whereIn('status', $reviewableStatuses))
                ->count(),
            'activity_requests' => ActivityRequest::query()
                ->whereHas('user', fn ($query) => $query->whereHas('organization', fn ($organizations) => $organizations->whereIn('id', $organizationIds)))
                ->whereHas('currentWorkflowSubmission', fn ($query) => $query
                    ->where('review_stage', WorkflowSubmission::STAGE_OSDW_HEAD)
                    ->whereIn('status', $reviewableStatuses))
                ->count(),
            'activity_reports' => ActivityReport::query()
                ->whereHas('activityRequest.user', fn ($query) => $query->whereHas('organization', fn ($organizations) => $organizations->whereIn('id', $organizationIds)))
                ->whereHas('currentWorkflowSubmission', fn ($query) => $query
                    ->where('review_stage', WorkflowSubmission::STAGE_OSDW_HEAD)
                    ->whereIn('status', $reviewableStatuses))
                ->count(),
            'accreditation' => AccreditationSubmission::query()
                ->whereIn('organization_id', $organizationIds)
                ->where('is_current', true)
                ->where('review_stage', AccreditationSubmission::STAGE_OSDW_HEAD)
                ->whereIn('status', [
                    AccreditationSubmission::STATUS_SUBMITTED,
                    AccreditationSubmission::STATUS_UNDER_REVIEW,
                ])
                ->count(),
        ];

        $backupSetting = BackupSetting::query()->firstOrCreate([], ['frequency' => 'manual', 'retention_count' => 5]);
        $backupWarning = $backupService->isBackupDue($backupSetting);
        $schedulerLastRunAt = Cache::get('scheduler_last_run_at');
        $nextDueAt = $backupService->nextBackupDueAt($backupSetting);

    return view('admin.monitoring-dashboard', compact('stats', 'alerts', 'recentActivities', 'dashboardData', 'organizationProgress', 'organizationProgressRows', 'organizationOptions', 'termOptions', 'schoolYearOptions', 'collegeOptions', 'classificationOptions', 'monitoringAssessments', 'filters', 'deadlines', 'backupWarning', 'nextDueAt', 'schedulerLastRunAt', 'outstandingReportCount', 'reviewCounts'));
    }

    public function outstandingReports(Request $request, OutstandingActivityReportService $reportService)
    {
        $filters = $request->validate([
            'organization' => ['nullable', 'integer', 'exists:users,id'],
            'college' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:Missing,Overdue,Needs revision,Submitted'],
            'school_year' => ['nullable', 'string', 'max:20'],
            'term' => ['nullable', 'string', 'max:50'],
            'search' => ['nullable', 'string', 'max:120'],
            'activity_date_from' => ['nullable', 'date_format:Y-m-d'],
            'activity_date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:activity_date_from'],
        ]);
        $allReports = $reportService->forAdmin();
        $reports = $allReports->filter(fn (array $row) => (! filled($filters['organization'] ?? null) || (string) $row['organization_id'] === (string) $filters['organization'])
            && (! filled($filters['college'] ?? null) || mb_strtolower((string) $row['college']) === mb_strtolower((string) $filters['college']))
            && (! filled($filters['status'] ?? null) || $row['report_status'] === $filters['status'])
            && (! filled($filters['school_year'] ?? null) || $row['school_year'] === $filters['school_year'])
            && (! filled($filters['term'] ?? null) || $row['term'] === $filters['term'])
            && (! filled($filters['search'] ?? null) || str_contains(mb_strtolower(implode(' ', [$row['organization'], $row['college'], $row['activity']->title])), mb_strtolower(trim($filters['search']))))
            && (! filled($filters['activity_date_from'] ?? null) || ($row['activity']->date?->toDateString() ?? '') >= $filters['activity_date_from'])
            && (! filled($filters['activity_date_to'] ?? null) || ($row['activity']->date?->toDateString() ?? '') <= $filters['activity_date_to']))->values();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $reports = new LengthAwarePaginator(
            $reports->forPage($page, 15)->values(),
            $reports->count(),
            15,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );
        $organizations = $allReports->unique('organization_id')->sortBy('organization')->values();
        $colleges = $allReports->pluck('college')->filter(fn ($college) => $college !== '—')->unique()->sort()->values();
        $terms = $allReports->pluck('term')->filter()->unique()->sort()->values();
        $schoolYears = $allReports->pluck('school_year')->filter()->unique()->sort()->values();
        $outstandingCount = $allReports->where('report_status', '!=', 'Submitted')->count();

        return view('admin.narrative-reports.outstanding', compact(
            'reports', 'organizations', 'colleges', 'terms', 'schoolYears', 'filters', 'outstandingCount'
        ));
    }

    public function monitor(Request $request, AdminActivityMonitoringService $monitoringService)
    {
        $allActivities = $monitoringService->all();
        $tab = $request->query('tab', 'recent') === 'todo' ? 'todo' : 'recent';
        $countRequest = $request->duplicate();
        $countRequest->query->remove('status');
        $filterBase = $monitoringService->filtered($countRequest, $allActivities);
        $recentForCounts = $filterBase->filter(fn (GpoaActivity $activity) => $activity->last_submitted_at !== null)->values();
        $archivedCountRequest = $request->duplicate();
        $archivedCountRequest->query->set('status', 'Archived');
        $archivedCount = $monitoringService->filtered($archivedCountRequest, $allActivities)
            ->filter(fn (GpoaActivity $activity) => $activity->archived_at)
            ->count();
        $statusCounts = [
            'All' => $recentForCounts->count(),
            'Pending' => $recentForCounts->where('monitoring_status', 'Pending')->count(),
            'Ongoing' => $recentForCounts->where('monitoring_status', 'Ongoing')->count(),
            'Completed' => $recentForCounts->where('monitoring_status', 'Completed')->count(),
            'Late' => $recentForCounts->where('monitoring_late', true)->count(),
            'Archived' => $archivedCount,
        ];
        $filteredActivities = $monitoringService->filtered($request, $allActivities);
        $selectedTabActivities = $tab === 'todo'
            ? $filteredActivities->filter(fn (GpoaActivity $activity) => $activity->last_submitted_at === null && ! $activity->archived_at)->sortBy(fn (GpoaActivity $activity) => $activity->date?->timestamp ?? PHP_INT_MAX)->values()
            : $filteredActivities->filter(fn (GpoaActivity $activity) => $request->query('status') === 'Archived'
                ? (bool) $activity->archived_at
                : $activity->last_submitted_at !== null)->values();
        $activities = $monitoringService->paginate($selectedTabActivities, $request);
        $documentStatuses = [];
        foreach ($activities as $activity) {
            $activityRequest = $activity->activityRequest;
            $report = $activityRequest?->report;
            $documentStatuses[$activity->id] = [
                'communication' => StoredFileMetadata::status(
                    $activityRequest?->communication_letter,
                    $activityRequest?->communication_letter_sha256
                ),
                'narrative' => StoredFileMetadata::status(
                    $report?->narrative_report,
                    $report?->narrative_report_sha256
                ),
                'attendance' => StoredFileMetadata::status(
                    $report?->attendance_sheet_path,
                    $report?->attendance_sheet_sha256
                ),
                'gpoa' => StoredFileMetadata::status(
                    $activity->gpoa?->document_path,
                    $activity->gpoa?->document_sha256
                ),
            ];
        }
        $stats = $monitoringService->counts($allActivities);
        $organizations = $allActivities->pluck('gpoa.user')->filter()->unique('id')->sortBy('org_name')->values();
        $categories = $allActivities->pluck('category')->filter()->unique()->sort()->values();
        $colleges = $allActivities->pluck('gpoa.college')->filter()->unique()->sort()->values();
        $terms = $allActivities->pluck('gpoa.term')->filter()->unique()->sort()->values();
        $schoolYears = $allActivities->pluck('gpoa.school_year')->filter()->unique()->sort()->values();
        $progressActivities = $monitoringService->filtered($request, $allActivities, false);
        $organizationProgress = $monitoringService->organizationProgress($progressActivities);

        return view('admin.activity-monitoring', compact(
            'activities', 'documentStatuses', 'stats', 'organizations', 'categories', 'colleges', 'terms', 'schoolYears', 'organizationProgress', 'tab', 'statusCounts'
        ));
    }

    public function activityStatuses(Request $request, AdminActivityMonitoringService $monitoringService)
    {
        $activities = $monitoringService->filtered($request);

        return response()->json([
            'activities' => $activities->map(fn ($activity) => [
                'id' => $activity->id,
                'status' => $activity->monitoring_status,
                'late' => $activity->monitoring_late,
            ])->values(),
        ]);
    }

    public function showRequest(Request $request, ActivityRequest $activityRequest)
    {
        abort_unless(auth()->user()?->isAdmin(), 403, 'Unauthorized access.');

        $activityRequest->load([
            'user',
            'gpoa',
            'gpoaActivity.monitoringResult.admin',
            'report.photos',
            'report.reviewer',
            'report.currentWorkflowSubmission',
            'report.workflowSubmissions.reviewer',
            'report.workflowSubmissions.events.user',
            'monitoringResult.admin',
            'programFlows',
            'workflowSubmissions.reviewer',
            'workflowSubmissions.events.user',
        ]);

        $monitoringResult = $activityRequest->monitoringResult ?? $activityRequest->gpoaActivity?->monitoringResult;
        $canReview = auth()->user()->can('review', $activityRequest);
        $canReviewReport = $activityRequest->report !== null
            && auth()->user()->can('review', $activityRequest->report);
        $canEdit = auth()->user()->can('revise', $activityRequest);
        $canCancel = auth()->user()->can('cancel', $activityRequest);
        $requestedBack = (string) $request->query('back', '');
        $backPath = parse_url($requestedBack, PHP_URL_PATH);
        $activitiesPath = parse_url(route('admin.activities'), PHP_URL_PATH);
        $backQuery = [];
        if ($backPath === $activitiesPath) {
            parse_str((string) parse_url($requestedBack, PHP_URL_QUERY), $backQuery);
        }
        $backUrl = route('admin.activities', $backQuery);

        return view('admin.activity-request-show', compact(
            'activityRequest',
            'monitoringResult',
            'backUrl',
            'canReview',
            'canReviewReport',
            'canEdit',
            'canCancel'
        ));
    }

    public function recordMonitoring(Request $request, $id)
    {
        $activity = GpoaActivity::with('activityRequest')->findOrFail($id);

        $validated = $request->validate([
            'compliance_status' => 'required|in:aligned,partial,not_aligned',
            'compliance_notes'  => 'nullable|string|max:1000',
        ]);

        $result = MonitoringResult::updateOrCreate(
            ['gpoa_activity_id' => $activity->id],
            [
                'activity_request_id' => $activity->activityRequest?->id,
                'admin_id'          => auth()->id(),
                'compliance_status' => $validated['compliance_status'],
                'compliance_notes'  => $validated['compliance_notes'],
                'recorded_at'       => now(),
            ]
        );

        activity('monitoring')
            ->performedOn($result)
            ->causedBy(auth()->user())
            ->withProperties(['gpoa_activity_id' => $activity->id])
            ->log('monitoring.remark_recorded');

        return redirect()->back()
            ->with('success', 'Monitoring remark saved.');
    }

    public function archiveActivity(GpoaActivity $gpoaActivity)
    {
        $this->authorize('archive', $gpoaActivity);

        abort_unless(! $gpoaActivity->archived_at && $gpoaActivity->monitoringStatus()['status'] === 'Completed', 422, 'Only completed activities can be archived.');

        $gpoaActivity->update(['archived_at' => now()]);

        activity('monitoring')
            ->performedOn($gpoaActivity)
            ->causedBy(auth()->user())
            ->log('monitoring.activity_archived');

        return back()->with('success', 'Activity archived.');
    }

    public function restoreActivity(GpoaActivity $gpoaActivity)
    {
        $this->authorize('restore', $gpoaActivity);
        abort_unless($gpoaActivity->archived_at, 422, 'This activity is not archived.');

        $gpoaActivity->update(['archived_at' => null]);

        activity('monitoring')
            ->performedOn($gpoaActivity)
            ->causedBy(auth()->user())
            ->log('monitoring.activity_restored');

        return back()->with('success', 'Activity restored.');
    }

    public function approveReport(ActivityReport $activityReport, ActivityReportWorkflowService $workflow)
    {
        $this->authorize('review', $activityReport);

        if ($activityReport->currentWorkflowSubmission) {
            $workflow->review($activityReport, auth()->user(), 'approve', null);

            return redirect()->back()->with('success', 'Activity report approved.');
        }

        if ($activityReport->activityRequest?->validation_status === 'invalid') {
            return redirect()->back()->with('error', 'This activity cannot be approved because its communication letter failed document validation.');
        }

        $activityReport->update([
            'status' => 'approved',
            'reviewed_at' => now(),
            'reviewed_by' => auth()->id(),
            'feedback' => null,
        ]);

        activity('activity_reports')
            ->performedOn($activityReport)
            ->causedBy(auth()->user())
            ->withProperties(['activity_request_id' => $activityReport->activity_request_id])
            ->log('activity_report.approved');

        $this->notifyReportOrganization($activityReport, 'activity_report_approved', 'Activity Report Approved', 'Your activity report has been approved.');

        return redirect()->back()->with('success', 'Activity report approved.');
    }

    public function requestReportRevision(
        Request $request,
        ActivityReport $activityReport,
        ActivityReportWorkflowService $workflow
    )
    {
        $this->authorize('review', $activityReport);
        $validated = $request->validate([
            'feedback' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'feedback.min' => 'Please explain what needs to be revised (at least 10 characters).',
        ]);

        if ($activityReport->currentWorkflowSubmission) {
            $workflow->review($activityReport, auth()->user(), 'return', $validated['feedback']);

            return redirect()->back()->with('success', 'Revision requested for the activity report.');
        }

        $activityReport->update([
            'status' => 'needs_revision',
            'feedback' => $validated['feedback'],
            'reviewed_at' => now(),
            'reviewed_by' => auth()->id(),
        ]);

        activity('activity_reports')
            ->performedOn($activityReport)
            ->causedBy(auth()->user())
            ->withProperties([
                'activity_request_id' => $activityReport->activity_request_id,
                'feedback' => $validated['feedback'],
            ])
            ->log('activity_report.revision_requested');

        $this->notifyReportOrganization($activityReport, 'activity_report_revision_requested', 'Activity Report Needs Revision', $validated['feedback']);

        return redirect()->back()->with('success', 'Revision requested for the activity report.');
    }

    public function viewReportEvidence(ActivityReport $activityReport, string $evidence)
    {
        $this->authorize('view', $activityReport);

        $filePath = match ($evidence) {
            'narrative' => $activityReport->narrative_report,
            'attendance' => $activityReport->attendance_sheet_path,
            default => null,
        };
        $disks = ['private', 'public'];

        if (preg_match('/^photo-(\d+)$/', $evidence, $matches)) {
            $filePath = $activityReport->photos()->whereKey((int) $matches[1])->value('path');
            $disks = ['public', 'private'];
        }

        abort_unless($filePath, 404, 'Evidence not found.');

        foreach ($disks as $diskName) {
            $disk = Storage::disk($diskName);
            if ($disk->exists($filePath)) {
                return $disk->response($filePath, basename($filePath), [
                    'Content-Type' => mime_content_type($disk->path($filePath)) ?: 'application/octet-stream',
                ], 'inline');
            }
        }

        abort(404, 'Evidence not found.');
    }

    private function notifyReportOrganization(ActivityReport $activityReport, string $type, string $title, string $message): void
    {
        $userId = $activityReport->activityRequest?->user_id;
        if ($userId) {
            \App\Models\UserNotification::create([
                'user_id' => $userId,
                'type' => $type,
                'title' => $title,
                'message' => $message,
            ]);
        }
    }

    public function exportActivities(Request $request, $format, AdminActivityMonitoringService $monitoringService)
    {
        if (! in_array($format, ['csv', 'xlsx'], true)) {
            abort(400, 'Unsupported export format');
        }

        $activities = $monitoringService->filtered($request);

        if ($format === 'xlsx') {
            return Excel::download(
                new ActivityMonitoringExport(
                    $activities,
                    $request->query(),
                    $monitoringService->counts($activities),
                ),
                'activities_report_' . now()->format('Ymd_His') . '.xlsx'
            );
        }

        $headers = [
            'Activity ID',
            'Activity Title',
            'Organization / Office',
            'Submitted By',
            'Activity Venue',
            'Start Date',
            'End Date',
            'Monitoring Status',
            'Late Submission',
            'Communication Letter',
            'Narrative Report',
            'Academic Term',
            'Academic Year',
        ];
        $csvStream = fopen('php://temp', 'r+');
        $sanitizeForSpreadsheet = static function ($value): string {
            $value = (string) $value;

            return $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)
                ? "'" . $value
                : $value;
        };

        fputcsv($csvStream, array_map($sanitizeForSpreadsheet, $headers), ',', '"', '');

        foreach ($activities as $activity) {
            $activityRequest = $activity->activityRequest;
            $row = [
                $activity->id,
                $activity->title ?? '',
                $activity->gpoa?->user?->org_name ?? $activity->gpoa?->user?->name ?? '',
                $activity->gpoa?->user?->name ?? '',
                $activityRequest?->venue ?? $activity->venue ?? '',
                ($activityRequest?->date ?? $activity->date)?->toDateString() ?? '',
                $activityRequest?->end_date?->toDateString() ?? '',
                $activity->monitoring_status,
                $activity->monitoring_late ? 'Yes' : 'No',
                filled($activityRequest?->communication_letter) ? 'Submitted' : 'Pending',
                filled($activityRequest?->report?->narrative_report) || filled($activityRequest?->report?->narrative_content) ? 'Submitted' : 'Pending',
                $activity->gpoa?->term ?? '',
                $activity->gpoa?->school_year ?? '',
            ];

            fputcsv($csvStream, array_map($sanitizeForSpreadsheet, $row), ',', '"', '');
        }

        rewind($csvStream);
        $csv = stream_get_contents($csvStream);
        fclose($csvStream);

        $fileName = 'activities_data_' . now()->format('Ymd_His') . '.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
        ]);
    }

    public function viewFile($activityId, $fileType)
    {
        $activity = ActivityRequest::with('report')->findOrFail($activityId);
        $this->authorize('view', $activity);

        $filePath = match ($fileType) {
            'communication' => $activity->communication_letter,
            'narrative'     => $activity->report?->narrative_report,
            'attendance'   => $activity->report?->attendance_sheet_path,
            default         => null,
        };
        abort_unless($filePath, 404, 'File not found');

        foreach (['private', 'public'] as $diskName) {
            $disk = Storage::disk($diskName);
            if ($disk->exists($filePath)) {
                $fileName = basename($filePath);
                $mimeType = mime_content_type($disk->path($filePath)) ?: 'application/octet-stream';

                return $disk->response($filePath, $fileName, [
                    'Content-Type' => $mimeType,
                    'X-Frame-Options' => 'SAMEORIGIN',
                ], 'inline');
            }
        }

        abort(404, 'File not found');
    }

    public function downloadFile($activityId, $fileType)
    {
        $activity = ActivityRequest::with('report')->findOrFail($activityId);
        $this->authorize('view', $activity);

        $filePath = match ($fileType) {
            'communication' => $activity->communication_letter,
            'narrative'     => $activity->report?->narrative_report,
            'attendance'   => $activity->report?->attendance_sheet_path,
            default         => null,
        };

        abort_unless($filePath, 404, 'File not found');

        $extension = pathinfo($filePath, PATHINFO_EXTENSION);
        $fileNamePrefix = match ($fileType) {
            'communication' => 'Communication-Letter-',
            'attendance' => 'Attendance-Sheet-',
            default => 'Narrative-Report-',
        };
        $fileName = $fileNamePrefix . $activity->id . ($extension !== '' ? '.' . $extension : '');

        foreach (['private', 'public'] as $diskName) {
            $disk = Storage::disk($diskName);
            if ($disk->exists($filePath)) {
                return response()->download($disk->path($filePath), $fileName, [
                    'Content-Type' => mime_content_type($disk->path($filePath)) ?: 'application/octet-stream',
                ]);
            }
        }

        abort(404, 'File not found');
    }

    public function viewGpoaDocument(Gpoa $gpoa)
    {
        $this->authorize('view', $gpoa);
        abort_unless($gpoa->document_path, 404, 'GPOA document not found');

        foreach (['private', 'public'] as $diskName) {
            $disk = Storage::disk($diskName);
            if ($disk->exists($gpoa->document_path)) {
                return $disk->response($gpoa->document_path, basename($gpoa->document_path), [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline',
                ]);
            }
        }

        abort(404, 'GPOA document not found');
    }
}

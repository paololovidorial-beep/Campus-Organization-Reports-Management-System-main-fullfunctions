<?php

namespace App\Http\Controllers;

use App\Models\ActivityRequest;
use App\Models\Gpoa;
use App\Models\GpoaActivity;
use App\Models\Venue;
use App\Services\ActivityRequestWorkflowService;
use App\Services\ActivityRequestEligibility;
use App\Services\OrganizationAccessService;
use App\Services\VenueAvailabilityService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ActivityRequestController extends Controller
{
    public function index()
    {
        return redirect()->route('activity-monitor.index');
    }

    public function show(ActivityRequest $activityRequest)
    {
        $this->authorize('view', $activityRequest);
        $activityRequest->load([
            'user',
            'gpoa',
            'gpoaActivity.monitoringResult.admin',
            'gpoaActivity',
            'report.photos',
            'report.reviewer',
            'report.currentWorkflowSubmission',
            'report.workflowSubmissions.reviewer',
            'report.workflowSubmissions.events.user',
            'monitoringResult.admin',
            'monitoringResult',
            'programFlows',
            'workflowSubmissions.reviewer',
            'workflowSubmissions.events.user',
            'venueRecord' => fn ($query) => $query->withCount(['scheduledRequests', 'futureReservationRequests']),
        ]);

        $gpoaActivity = $activityRequest->gpoaActivity;
        $reviewerRemarks = $activityRequest->monitoringResult ?? $gpoaActivity?->monitoringResult;
        $activityNumber = null;

        if ($gpoaActivity?->date && $gpoaActivity->gpoa) {
            $activityNumber = $gpoaActivity->gpoa->activities()
                ->orderBy('date')
                ->orderBy('id')
                ->pluck('id')
                ->search($gpoaActivity->id);
            $activityNumber = $activityNumber === false ? null : $activityNumber + 1;
        }

        $user = auth()->user();
        $canReview = $user->can('review', $activityRequest);
        $canReviewReport = $activityRequest->report !== null
            && $user->can('review', $activityRequest->report);
        $canEdit = $user->can('revise', $activityRequest);
        $canCancel = $user->can('cancel', $activityRequest);

        return view('users.activity-request-show', compact(
            'activityRequest',
            'activityNumber',
            'reviewerRemarks',
            'canReview',
            'canReviewReport',
            'canEdit',
            'canCancel'
        ));
    }

    public function downloadPdf(ActivityRequest $activityRequest)
    {
        $this->authorize('view', $activityRequest);

        $activityRequest->loadMissing(['user.organization', 'gpoa', 'gpoaActivity.gpoa', 'programFlows']);
        $organization = $activityRequest->user?->organization;
        $organizationName = $organization?->name ?? $activityRequest->user?->org_name ?? '';
        $imageDataUri = static function (array $paths): ?string {
            foreach ($paths as $path) {
                $fullPath = public_path($path);
                if (! is_file($fullPath)) {
                    continue;
                }

                $mimeType = mime_content_type($fullPath);
                $contents = file_get_contents($fullPath);
                if ($mimeType && str_starts_with($mimeType, 'image/') && $contents !== false) {
                    return 'data:' . $mimeType . ';base64,' . base64_encode($contents);
                }
            }

            return null;
        };
        $templateImages = [
            'csuLogo' => $imageDataUri(['images/pdf-template/csu-logo.png', 'images/osdw.logo.jpg']),
            'campusBuilding' => $imageDataUri([
                'images/pdf-template/campus-building.png',
                'images/pdfTemplateimg/9404d1ab-7999-4b20-ac10-da93a79681bf.jpg',
            ]),
            'footerLogos' => $imageDataUri([
                'images/pdf-template/footer-logos.png',
                'images/pdfTemplateimg/377479f2-fc78-4c12-add2-8429cf284be7.jpg',
            ]),
        ];
        $organizationCollege = $organization?->college
            ?? $activityRequest->gpoa?->college
            ?? $activityRequest->user?->college;

        return Pdf::loadView('users.activity-request-pdf', [
            'activityRequest' => $activityRequest,
            'organizationName' => $organizationName,
            'organizationCollege' => $organizationCollege,
            'templateImages' => $templateImages,
        ])
            ->setPaper('legal', 'portrait')
            ->download('activity-request-' . $activityRequest->id . '.pdf');
    }

    public function monitor(Request $request, ActivityRequestEligibility $eligibility, OrganizationAccessService $organizationAccess)
    {
        $user = auth()->user();
        $term = $user->term ?? '1st Term';
        $schoolYear = $user->school_year ?? (date('Y') . '-' . (date('Y') + 1));
        $narrativePendingRequests = $eligibility->pendingNarratives($user, $term, $schoolYear);
        $pendingNarrativeRequestIds = $narrativePendingRequests->pluck('id')->all();

        $gpoas = $organizationAccess->gpoasFor($user)
            ->where('term', $term)
            ->where('school_year', $schoolYear)
            ->with([
                'activities' => fn ($query) => $query->orderBy('date')->orderBy('id')->withMonitoringData(),
            ])
            ->get();

        $allActivities = $gpoas->flatMap(fn ($gpoa) => $gpoa->activities->values()->map(function ($activity, $index) use ($gpoa) {
            $status = $activity->monitoringStatus();
            $activityRequest = $activity->activityRequest;
            $letterSubmittedAt = filled($activityRequest?->communication_letter)
                ? ($activityRequest->communication_letter_signed_at ?? $activityRequest->updated_at)
                : null;
            $reportSubmittedAt = $activityRequest?->report?->submitted_at;
            $requestUpdatedAt = $activityRequest?->updated_at;
            $lastSubmittedAt = collect([$letterSubmittedAt, $reportSubmittedAt, $requestUpdatedAt])
                ->filter()
                ->sortByDesc(fn ($submittedAt) => $submittedAt->timestamp)
                ->first();
            $activity->monitor_status = $status['status'];
            $activity->monitor_late = $status['late'];
            $activity->last_submitted_at = $lastSubmittedAt;
            $activity->monitor_gpoa = $gpoa;
            $activity->activity_number = $index + 1;
            return $activity;
        }));

        $tab = $request->query('tab', 'submitted') === 'todo' ? 'todo' : 'submitted';
        $sort = $request->query('sort', 'latest');
        $statusFilter = (string) $request->query('status', '');
        $search = mb_strtolower(trim((string) $request->query('search', '')));
        $searchMatches = fn ($activity) => $search === '' || str_contains(mb_strtolower(implode(' ', array_filter([
            $activity->title,
            $activity->venue,
            $activity->date?->toDateString(),
        ]))), $search);
        $submittedActivities = $allActivities->filter(fn ($activity) => $activity->last_submitted_at !== null && ! $activity->archived_at && $searchMatches($activity))->values();
        $archivedActivities = $allActivities->filter(fn ($activity) => $activity->monitor_status === 'Archived' && $searchMatches($activity))->values();
        $statusCounts = [
            'All' => $submittedActivities->count(),
            'Pending' => $submittedActivities->where('monitor_status', 'Pending')->count(),
            'Ongoing' => $submittedActivities->where('monitor_status', 'Ongoing')->count(),
            'Completed' => $submittedActivities->where('monitor_status', 'Completed')->count(),
            'Late' => $submittedActivities->where('monitor_late', true)->count(),
            'Archived' => $archivedActivities->count(),
        ];
        $tabActivities = $tab === 'todo'
            ? $allActivities->filter(fn ($activity) => $activity->last_submitted_at === null && ! $activity->archived_at && $searchMatches($activity))->values()
            : ($statusFilter === 'Archived'
                ? $archivedActivities
                : $submittedActivities);

        if ($tab === 'todo') {
            $tabActivities = $tabActivities->sortBy(fn ($activity) => $activity->date?->timestamp ?? PHP_INT_MAX)->values();
        } elseif ($sort === 'activity_date') {
            $tabActivities = $tabActivities->sortByDesc(fn ($activity) => $activity->date?->timestamp ?? 0)->values();
        } else {
            $tabActivities = $tabActivities->sortByDesc(fn ($activity) => $activity->last_submitted_at?->timestamp ?? 0)->values();
        }

        if ($statusFilter !== '' && $statusFilter !== 'Archived' && $tab === 'submitted') {
            $tabActivities = $statusFilter === 'Late'
                ? $tabActivities->where('monitor_late', true)->values()
                : $tabActivities->where('monitor_status', $statusFilter)->values();
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $activities = new LengthAwarePaginator(
            $tabActivities->forPage($page, 10)->values(),
            $tabActivities->count(),
            10,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $pendingActivities = $allActivities
            ->filter(fn ($activity) => $activity->last_submitted_at === null && ! $activity->archived_at && $searchMatches($activity))
            ->values();

        $completedCount = $statusCounts['Completed'];
        $ongoingCount = $statusCounts['Ongoing'];
        $pendingCount = $statusCounts['Pending'];
        $archivedCount = $statusCounts['Archived'];
        $progressPercent = $activities->isEmpty() ? 0 : (int) round(($completedCount / $activities->count()) * 100);

        return view('users.activity-monitor', compact('activities', 'pendingActivities', 'completedCount', 'ongoingCount', 'pendingCount', 'archivedCount', 'progressPercent', 'term', 'schoolYear', 'statusFilter', 'statusCounts', 'tab', 'sort', 'search', 'narrativePendingRequests', 'pendingNarrativeRequestIds'));
    }

    public function statuses()
    {
        $requests = app(OrganizationAccessService::class)->activityRequestsFor(auth()->user())
            ->with(['gpoaActivity' => fn ($query) => $query->withMonitoringData(), 'report', 'monitoringResult'])
            ->latest()
            ->get();

        return response()->json([
            'requests' => $requests->map(fn ($request) => [
                'id' => $request->id,
                'status' => $request->gpoaActivity?->monitoringStatus()['status'] ?? 'Pending',
                'monitoring_compliance_status' => $request->monitoringResult?->compliance_status,
            ])->values(),
        ]);
    }

    public function create(
        Request $request,
        ActivityRequestEligibility $eligibility,
        OrganizationAccessService $organizationAccess
    )
    {
        $user = auth()->user();
        abort_unless($user->isAdmin() || $user->isSecretary(), 403);
        $term = $user->term ?? '1st Term';
        $schoolYear = $user->school_year ?? (date('Y') . '-' . (date('Y') + 1));
        $narrativePendingRequests = $eligibility->pendingNarratives($user, $term, $schoolYear);

        if ($request->filled('gpoa') && $request->filled('activity')) {
            $requestedActivity = GpoaActivity::with('gpoa')->find($request->query('activity'));
            if ($requestedActivity
                && (string) $requestedActivity->gpoa_id === (string) $request->query('gpoa')
                && ($user->isAdmin()
                    || $organizationAccess->canAccess($user, $requestedActivity->gpoa?->user?->organization_id)
                    || ($user->isSecretary()
                        && (int) $user->id === (int) $requestedActivity->gpoa?->user_id
                        && $requestedActivity->gpoa?->user?->organization_id === null))
                && $requestedActivity->gpoa?->status === 'approved'
                && ! $requestedActivity->activity_request_id
                && ! $requestedActivity->archived_at) {
                return redirect()->route('activity-requests.create-from-activity', $requestedActivity);
            }
        }

        $term = $user->term ?? '1st Term';
        $schoolYear = $user->school_year ?? (date('Y') . '-' . (date('Y') + 1));

        $availableGpoas = $organizationAccess->gpoasFor($user)
            ->where('term', $term)
            ->where('school_year', $schoolYear)
            ->where('status', 'approved')
            ->with('activities')
            ->orderBy('school_year', 'desc')
            ->orderByRaw("CASE WHEN term = '1st Term' THEN 0 ELSE 1 END")
            ->get();

        if ($availableGpoas->isEmpty()) {
            return redirect()->route('gpoa.create')
                ->with('error', 'Create your GPOA first, then add planned activities to begin monitoring.');
        }

        $selectedGpoaId = $request->query('gpoa') ?: $availableGpoas->first()->id;
        $gpoa = $availableGpoas->firstWhere('id', $selectedGpoaId) ?: $availableGpoas->first();
        $programFlows = collect();
        $prefill = [];
        $fromPlannedActivity = false;
        $gpoaActivity = null;
        $editingActivityRequest = null;
        $missingPrefillFields = [];
        $selectedActivityId = null;
        $requestedActivityId = $request->query('activity');
        if ($requestedActivityId !== null) {
            $plannedActivity = $gpoa->activities->firstWhere('id', $requestedActivityId);
            if ($plannedActivity && ! $plannedActivity->activityRequest()->exists()) {
                $selectedActivityId = $plannedActivity->id;
            }
        }

        $categoryCounts = ActivityRequest::where('gpoa_id', $gpoa->id)
            ->where('gpoa_id', $gpoa->id)
            ->selectRaw('category, count(*) as count')
            ->groupBy('category')
            ->pluck('count', 'category')
            ->toArray();

        $activityLimits = config('gpoa_activity_limits', []);
        $usedCount = array_sum($categoryCounts);
        $limitCount = array_sum($activityLimits);
        $atCap = $usedCount >= $limitCount;
        $activityLimitTemplate = (object) [
            'used' => $usedCount,
            'limit' => $limitCount,
        ];

        return view('users.create-request', compact(
            'availableGpoas',
            'gpoa',
            'selectedGpoaId',
            'selectedActivityId',
            'activityLimits',
            'categoryCounts',
            'usedCount',
            'limitCount',
            'atCap',
            'activityLimitTemplate',
            'narrativePendingRequests',
            'programFlows',
            'prefill',
            'fromPlannedActivity',
            'gpoaActivity',
            'editingActivityRequest',
            'missingPrefillFields'
        ));
    }

    public function createFromActivity(
        GpoaActivity $gpoaActivity,
        ActivityRequestEligibility $eligibility,
        OrganizationAccessService $organizationAccess
    )
    {
        abort_unless(auth()->user()->isAdmin() || auth()->user()->isSecretary(), 403);
        $gpoaActivity->load(['gpoa.user', 'gpoa.activities', 'activityRequest', 'activityRequest.programFlows']);
        abort_unless(
            $gpoaActivity->gpoa
                && (auth()->user()->isAdmin()
                    || $organizationAccess->canAccess(auth()->user(), $gpoaActivity->gpoa->user?->organization_id)
                    || (auth()->user()->isSecretary()
                        && (int) auth()->id() === (int) $gpoaActivity->gpoa->user_id
                        && $gpoaActivity->gpoa->user?->organization_id === null)),
            403
        );
        abort_unless($gpoaActivity->gpoa->status === 'approved', 403);

        if ($gpoaActivity->activityRequest) {
            return redirect()->route('activity-requests.show', $gpoaActivity->activityRequest)
                ->with('info', 'An activity request already exists. Continue editing its documents from the request details.');
        }

        if ($gpoaActivity->archived_at) {
            return redirect()->route('activity-monitor.index')
                ->with('error', 'Archived planned activities cannot be requested.');
        }

        $user = auth()->user();
        $term = $user->term ?? '1st Term';
        $schoolYear = $user->school_year ?? (date('Y') . '-' . (date('Y') + 1));
        $narrativePendingRequests = $eligibility->pendingNarratives($user, $term, $schoolYear);
        $gpoa = $gpoaActivity->gpoa;
        $availableGpoas = $organizationAccess->gpoasFor($user)
            ->where('status', 'approved')
            ->with('activities')
            ->orderByDesc('school_year')
            ->orderByRaw("CASE WHEN term = '1st Term' THEN 0 ELSE 1 END")
            ->get();
        $selectedGpoaId = $gpoa->id;
        $selectedActivityId = $gpoaActivity->id;
        $fromPlannedActivity = true;
        $prefill = [
            'title' => $gpoaActivity->title,
            'category' => $gpoaActivity->category,
            'sdgs' => $gpoaActivity->sdgs ?? [],
            'date' => $gpoaActivity->date
                ? ($gpoaActivity->date_is_month_only ? $gpoaActivity->date->format('Y-m-01') : $gpoaActivity->date->toDateString())
                : '',
            'end_date' => $gpoaActivity->end_date?->toDateString() ?? '',
            'start_time' => $gpoaActivity->start_time ? substr((string) $gpoaActivity->start_time, 0, 5) : '',
            'end_time' => $gpoaActivity->end_time ? substr((string) $gpoaActivity->end_time, 0, 5) : '',
            'venue' => $gpoaActivity->venue,
            'objectives' => $gpoaActivity->objectives,
            'expected_outcome' => $gpoaActivity->expected_outcome,
            'plan_key_strategy' => $gpoaActivity->plan_key_strategy,
            'target_participants' => $gpoaActivity->target_participants,
            'person_in_charge' => $gpoaActivity->person_in_charge,
            'facilities_materials' => $gpoaActivity->facilities_materials,
            'estimated_budget' => $gpoaActivity->estimated_budget,
            'source_of_funds' => $gpoaActivity->source_of_funds,
        ];
        $programFlows = collect($gpoaActivity->getAttribute('program_flows') ?? [])
            ->map(fn ($flow) => [
                'time' => data_get($flow, 'time', ''),
                'flow' => data_get($flow, 'flow', ''),
                'person_in_charge' => data_get($flow, 'person_in_charge', ''),
            ])
            ->values()
            ->all();
        $categoryCounts = ActivityRequest::where('gpoa_id', $gpoa->id)
            ->where('gpoa_id', $gpoa->id)
            ->selectRaw('category, count(*) as count')
            ->groupBy('category')
            ->pluck('count', 'category')
            ->toArray();
        $activityLimits = config('gpoa_activity_limits', []);
        $usedCount = array_sum($categoryCounts);
        $limitCount = array_sum($activityLimits);
        $atCap = $usedCount >= $limitCount;
        $activityLimitTemplate = (object) ['used' => $usedCount, 'limit' => $limitCount];

        return view('users.create-request', compact(
            'availableGpoas', 'gpoa', 'selectedGpoaId', 'selectedActivityId', 'activityLimits',
            'categoryCounts', 'usedCount', 'limitCount', 'atCap', 'activityLimitTemplate',
            'fromPlannedActivity', 'prefill', 'programFlows', 'gpoaActivity', 'narrativePendingRequests'
        ));
    }

    public function edit(ActivityRequest $activityRequest, OrganizationAccessService $organizationAccess, ActivityRequestEligibility $eligibility)
    {
        $this->authorize('revise', $activityRequest);
        $activityRequest->load(['gpoa.activities', 'gpoaActivity', 'programFlows']);
        $user = auth()->user();
        $gpoa = $organizationAccess->gpoasFor($user)
            ->whereKey($activityRequest->gpoa_id)
            ->where('status', 'approved')
            ->firstOrFail();
        $availableGpoas = $organizationAccess->gpoasFor($user)
            ->where('status', 'approved')
            ->with('activities')
            ->orderByDesc('school_year')
            ->orderByRaw("CASE WHEN term = '1st Term' THEN 0 ELSE 1 END")
            ->get();
        $selectedGpoaId = $gpoa->id;
        $selectedActivityId = $activityRequest->gpoa_activity_id;
        $activityLimits = config('gpoa_activity_limits', []);
        $categoryCounts = ActivityRequest::query()
            ->where('gpoa_id', $gpoa->id)
            ->where('id', '!=', $activityRequest->id)
            ->selectRaw('category, count(*) as count')
            ->groupBy('category')
            ->pluck('count', 'category')
            ->toArray();
        $usedCount = array_sum($categoryCounts);
        $limitCount = array_sum($activityLimits);
        $atCap = $usedCount >= $limitCount;
        $activityLimitTemplate = (object) ['used' => $usedCount, 'limit' => $limitCount];
        $narrativePendingRequests = $eligibility->pendingNarratives(
            $user,
            $gpoa->term,
            $gpoa->school_year
        );
        $prefill = [
            'title' => $activityRequest->title,
            'category' => $activityRequest->category,
            'sdgs' => $activityRequest->sdgs ?? [],
            'date' => $activityRequest->date?->toDateString(),
            'end_date' => $activityRequest->end_date?->toDateString() ?? '',
            'start_time' => $activityRequest->start_time ? substr((string) $activityRequest->start_time, 0, 5) : '',
            'end_time' => $activityRequest->end_time ? substr((string) $activityRequest->end_time, 0, 5) : '',
            'venue' => $activityRequest->venue,
            'objectives' => $activityRequest->objectives,
            'expected_outcome' => $activityRequest->expected_outcome,
            'plan_key_strategy' => $activityRequest->plan_key_strategy,
            'target_participants' => $activityRequest->target_participants,
            'person_in_charge' => $activityRequest->person_in_charge,
            'facilities_materials' => $activityRequest->facilities_materials,
            'estimated_budget' => $activityRequest->estimated_budget,
            'source_of_funds' => $activityRequest->source_of_funds,
        ];
        $programFlows = $activityRequest->programFlows->map(fn ($flow) => [
            'time' => $flow->time,
            'flow' => $flow->flow,
            'person_in_charge' => $flow->person_in_charge,
        ])->all();
        $editingActivityRequest = $activityRequest;
        $fromPlannedActivity = false;
        $gpoaActivity = $activityRequest->gpoaActivity;

        return view('users.create-request', compact(
            'availableGpoas',
            'gpoa',
            'selectedGpoaId',
            'selectedActivityId',
            'activityLimits',
            'categoryCounts',
            'usedCount',
            'limitCount',
            'atCap',
            'activityLimitTemplate',
            'narrativePendingRequests',
            'prefill',
            'programFlows',
            'editingActivityRequest',
            'fromPlannedActivity',
            'gpoaActivity'
        ));
    }

    public function update(
        Request $request,
        ActivityRequest $activityRequest,
        VenueAvailabilityService $venueAvailability,
        OrganizationAccessService $organizationAccess,
        ActivityRequestWorkflowService $workflow
    ) {
        $this->authorize('revise', $activityRequest);
        $validated = $this->validatedActivityRequest($request, $activityRequest);
        abort_unless((int) $validated['gpoa_id'] === (int) $activityRequest->gpoa_id, 403);
        $gpoa = $organizationAccess->gpoasFor($request->user())
            ->whereKey($activityRequest->gpoa_id)
            ->firstOrFail();
        if ($gpoa->status !== 'approved') {
            throw ValidationException::withMessages([
                'gpoa_id' => 'Activity requests can only be submitted under an approved GPOA.',
            ]);
        }
        $linkedActivity = $gpoa->activities()
            ->whereKey($activityRequest->gpoa_activity_id)
            ->firstOrFail();
        DB::transaction(function () use ($venueAvailability, $validated, $activityRequest, $linkedActivity, $workflow, $request, $gpoa): void {
            $this->enforceCategoryLimit($validated, $gpoa, $activityRequest->id);
            $venue = $venueAvailability->resolveVenue($validated['venue']);
            $validated['venue_id'] = $venue->id;
            Venue::query()->whereKey($venue->id)->lockForUpdate()->firstOrFail();
            $this->assertNoVenueConflict($venueAvailability, $validated, $activityRequest->id);
            $this->assertNoDuplicateActivityRequest($validated, (int) $activityRequest->gpoa_id, $activityRequest->id);

            $activityRequest->update([
                'gpoa_activity_id' => $linkedActivity->id,
                'venue_id' => $venue->id,
                'title' => $validated['title'],
                'date' => $validated['date'],
                'end_date' => $validated['end_date'] ?? null,
                'start_time' => $validated['start_time'] ?? null,
                'end_time' => $validated['end_time'] ?? null,
                'venue' => $validated['venue'],
                'category' => $validated['category'],
                'sdgs' => $validated['sdgs'],
                'objectives' => $validated['objectives'],
                'expected_outcome' => $validated['expected_outcome'],
                'plan_key_strategy' => $validated['plan_key_strategy'],
                'target_participants' => $validated['target_participants'],
                'person_in_charge' => $validated['person_in_charge'],
                'facilities_materials' => $validated['facilities_materials'],
                'estimated_budget' => $validated['estimated_budget'],
                'source_of_funds' => $validated['source_of_funds'],
            ]);
            $activityRequest->replaceProgramFlows($validated['program_flows'] ?? []);
            $this->updatePlannedActivity($linkedActivity, $validated, $activityRequest->id);
            $workflow->submit($activityRequest, $request->user(), resubmission: true);
        });

        return redirect()->route('activity-requests.show', $activityRequest)
            ->with('success', 'Activity request resubmitted for review.');
    }

    public function store(
        Request $request,
        VenueAvailabilityService $venueAvailability,
        ActivityRequestEligibility $eligibility,
        OrganizationAccessService $organizationAccess,
        ActivityRequestWorkflowService $workflow
    ) {
        $user = $request->user();
        abort_unless($user->isSecretary(), 403);
        $term = $user->term ?? '1st Term';
        $schoolYear = $user->school_year ?? (date('Y') . '-' . (date('Y') + 1));
        $narrativePendingRequests = $eligibility->pendingNarratives($user, $term, $schoolYear);
        if ($narrativePendingRequests->isNotEmpty()) {
            return redirect()->route('activity-monitor.index')->with('error', $this->narrativePendingMessage($narrativePendingRequests));
        }

        $validated = $this->validatedActivityRequest($request);
        $gpoa = $organizationAccess->gpoasFor($user)
            ->whereKey($validated['gpoa_id'])
            ->firstOrFail();
        if ($gpoa->status !== 'approved') {
            throw ValidationException::withMessages([
                'gpoa_id' => 'Activity requests can only be submitted under an approved GPOA.',
            ]);
        }
        $linkedActivity = $gpoa->activities()->whereKey($validated['gpoa_activity_id'])->firstOrFail();
        abort_if($linkedActivity->activity_request_id || $linkedActivity->archived_at, 409);
        $activityRequest = DB::transaction(function () use ($venueAvailability, $validated, $gpoa, $linkedActivity, $workflow, $user): ActivityRequest {
            $this->enforceCategoryLimit($validated, $gpoa);
            $venue = $venueAvailability->resolveVenue($validated['venue']);
            $validated['venue_id'] = $venue->id;
            Venue::query()->whereKey($venue->id)->lockForUpdate()->firstOrFail();
            $this->assertNoVenueConflict($venueAvailability, $validated);
            $this->assertNoDuplicateActivityRequest($validated, (int) $gpoa->id);

            $activityRequest = ActivityRequest::create([
                'user_id' => $gpoa->user_id,
                'gpoa_id' => $gpoa->id,
                'gpoa_activity_id' => $linkedActivity->id,
                'title' => $validated['title'],
                'date' => $validated['date'],
                'end_date' => $validated['end_date'] ?? null,
                'start_time' => $validated['start_time'] ?? null,
                'end_time' => $validated['end_time'] ?? null,
                'venue' => $validated['venue'],
                'venue_id' => $venue->id,
                'category' => $validated['category'],
                'sdgs' => $validated['sdgs'],
                'objectives' => $validated['objectives'],
                'expected_outcome' => $validated['expected_outcome'],
                'plan_key_strategy' => $validated['plan_key_strategy'],
                'target_participants' => $validated['target_participants'],
                'person_in_charge' => $validated['person_in_charge'],
                'facilities_materials' => $validated['facilities_materials'],
                'estimated_budget' => $validated['estimated_budget'],
                'source_of_funds' => $validated['source_of_funds'],
                'preceding_activity' => $linkedActivity->preceding_activity,
                'participants_count' => $linkedActivity->participants_count,
            ]);

            $activityRequest->replaceProgramFlows($validated['program_flows'] ?? []);
            $this->updatePlannedActivity($linkedActivity, $validated, $activityRequest->id);
            $workflow->submit($activityRequest, $user);

            return $activityRequest;
        });

        return redirect()->route('activity-requests.show', $activityRequest)
            ->with('success', 'Activity request submitted for review.');
    }

    public function cancel(ActivityRequest $activityRequest, ActivityRequestWorkflowService $workflow)
    {
        $this->authorize('cancel', $activityRequest);
        $workflow->cancel($activityRequest, auth()->user());

        activity('activity_requests')
            ->performedOn($activityRequest)
            ->causedBy(auth()->user())
            ->withProperties(['title' => $activityRequest->title])
            ->log('activity_request.cancelled');

        return redirect()->route('activity-monitor.index')->with('success', 'Activity request cancelled.');
    }

    private function validatedActivityRequest(Request $request, ?ActivityRequest $existing = null): array
    {
        $programFlows = collect($request->input('program_flows', []))
            ->filter(fn ($row) => is_array($row) && (
                filled($row['time'] ?? null)
                || filled($row['flow'] ?? null)
                || filled($row['person_in_charge'] ?? null)
            ))
            ->values()
            ->all();
        $request->merge(['program_flows' => $programFlows]);

        return $request->validate([
            'gpoa_id' => ['required', 'integer', 'exists:gpoas,id'],
            'gpoa_activity_id' => [
                'required',
                Rule::exists('gpoa_activities', 'id')->where(function ($query) use ($request, $existing): void {
                    $query->where('gpoa_id', $request->input('gpoa_id'))
                        ->where(function ($linked) use ($existing): void {
                            $linked->whereNull('activity_request_id');
                            if ($existing) {
                                $linked->orWhere('activity_request_id', $existing->id);
                            }
                        });
                }),
            ],
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'sdgs' => 'required|array|min:1|max:8',
            'sdgs.*' => 'integer|between:1,17',
            'objectives' => 'required|string',
            'expected_outcome' => 'required|string',
            'plan_key_strategy' => 'required|string',
            'date' => 'required|date|after_or_equal:today',
            'end_date' => 'nullable|date|after_or_equal:date',
            'start_time' => 'nullable|date_format:H:i',
            'end_time' => 'nullable|date_format:H:i|after:start_time',
            'venue' => 'required|string|max:255',
            'target_participants' => 'required|string|max:255',
            'person_in_charge' => 'required|string|max:255',
            'facilities_materials' => 'required|string|max:255',
            'estimated_budget' => 'required|numeric|min:0',
            'source_of_funds' => 'required|string|max:100',
            'program_flows' => 'nullable|array',
            'program_flows.*.time' => 'required|string|max:50',
            'program_flows.*.flow' => 'required|string|max:255',
            'program_flows.*.person_in_charge' => 'required|string|max:255',
        ], [
            'date.after_or_equal' => 'Activity date cannot be in the past.',
        ]);
    }

    private function enforceCategoryLimit(array $validated, Gpoa $gpoa, ?int $exceptId = null): void
    {
        $categoryLimit = $this->categoryRequestLimit($validated['category']);
        if ($categoryLimit === null) {
            return;
        }

        $requests = ActivityRequest::query()
            ->where('gpoa_id', $gpoa->id)
            ->where('category', $validated['category'])
            ->whereNotIn('status', [
                ActivityRequest::STATUS_REJECTED,
                ActivityRequest::STATUS_CANCELLED,
                'archived',
                'deleted',
            ]);
        if ($exceptId !== null) {
            $requests->whereKeyNot($exceptId);
        }

        if ($requests->count() >= $categoryLimit) {
            throw ValidationException::withMessages([
                'category' => "You have reached the limit of {$categoryLimit} requests for {$validated['category']} under this GPOA.",
            ]);
        }
    }

    private function assertNoDuplicateActivityRequest(array $validated, int $gpoaId, ?int $exceptId = null): void
    {
        $requests = ActivityRequest::query()
            ->where('gpoa_id', $gpoaId)
            ->where('title', $validated['title'])
            ->where('date', $validated['date'])
            ->where('venue', $validated['venue'])
            ->whereNotIn('status', [
                ActivityRequest::STATUS_REJECTED,
                ActivityRequest::STATUS_CANCELLED,
                'archived',
                'deleted',
            ]);
        if ($exceptId !== null) {
            $requests->whereKeyNot($exceptId);
        }

        if ($requests->exists()) {
            throw ValidationException::withMessages([
                'title' => 'An activity request with the same title, date, and venue already exists for this GPOA.',
            ]);
        }
    }

    private function assertNoVenueConflict(
        VenueAvailabilityService $venueAvailability,
        array $validated,
        ?int $exceptId = null
    ): void {
        $conflict = $venueAvailability->conflictingRequest($validated, $exceptId);
        if ($conflict) {
            throw ValidationException::withMessages([
                'venue' => "Another activity is already scheduled at this venue and time ({$conflict->title}). Choose a different time or venue.",
            ]);
        }
    }

    private function updatePlannedActivity(GpoaActivity $linkedActivity, array $validated, int $requestId): void
    {
        $linkedActivity->update([
            'activity_request_id' => $requestId,
            'objectives' => $validated['objectives'],
            'expected_outcome' => $validated['expected_outcome'],
            'plan_key_strategy' => $validated['plan_key_strategy'],
            'target_participants' => $validated['target_participants'],
            'person_in_charge' => $validated['person_in_charge'],
            'facilities_materials' => $validated['facilities_materials'],
            'estimated_budget' => $validated['estimated_budget'],
        ]);
    }

    private function categoryRequestLimit(string $category): ?int
    {
        $categoryKeys = [
            'Religious Activity' => 'Religious',
            'Socio-Cultural and Sports' => 'Socio-Cultural',
            'Makakalikasan (Clean and Green)' => 'Environmental',
            'Extension Services Conducted' => 'Outreach',
        ];
        $limitCategory = $categoryKeys[$category] ?? $category;
        $limit = config('gpoa_activity_limits.' . $limitCategory);

        return $limit === null ? null : (int) $limit;
    }

    private function narrativePendingMessage($narrativePendingRequests): string
    {
        $titles = $narrativePendingRequests
            ->map(fn (ActivityRequest $activityRequest) => $activityRequest->title)
            ->implode(', ');

        return "You can't request a new activity yet. Please submit the Narrative report for: {$titles}.";
    }

}

<?php

namespace App\Http\Controllers;

use App\Models\GpoaActivity;
use App\Services\AdminActivityMonitoringService;
use App\Services\OrganizationAccessService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CollegeSummaryReportController extends Controller
{
    public function index(
        Request $request,
        AdminActivityMonitoringService $monitoringService,
        OrganizationAccessService $access
    ) {
        abort_unless($request->user()->isDean(), 403);

        [$activities, $filters, $allActivities] = $this->filteredActivities($request, $monitoringService, $access);
        $counts = $monitoringService->counts($activities);
        $page = max(1, (int) $request->query('page', 1));
        $pageSize = 25;

        return view('reports.college-summary', [
            'activities' => $activities->forPage($page, $pageSize)->values(),
            'pagination' => [
                'page' => $page,
                'perPage' => $pageSize,
                'total' => $activities->count(),
            ],
            'counts' => $counts,
            'filters' => $filters,
            'terms' => $allActivities->pluck('gpoa.term')->filter()->unique()->sort()->values(),
            'schoolYears' => $allActivities->pluck('gpoa.school_year')->filter()->unique()->sortDesc()->values(),
            'categories' => $allActivities->pluck('category')->filter()->unique()->sort()->values(),
        ]);
    }

    public function download(
        Request $request,
        AdminActivityMonitoringService $monitoringService,
        OrganizationAccessService $access
    ) {
        abort_unless($request->user()->isDean(), 403);

        [$activities] = $this->filteredActivities($request, $monitoringService, $access);
        $filename = 'college-activity-report-' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($activities): void {
            $stream = fopen('php://output', 'w');
            if ($stream === false) {
                throw new \RuntimeException('Unable to open the report output stream.');
            }

            fputcsv($stream, [
                'Organization',
                'College',
                'Term',
                'Academic Year',
                'Activity',
                'Category',
                'Date',
                'Venue',
                'Status',
                'Compliance Assessment',
                'Estimated Budget',
            ]);

            foreach ($activities as $activity) {
                fputcsv($stream, $this->exportRow($activity));
            }

            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filteredActivities(
        Request $request,
        AdminActivityMonitoringService $monitoringService,
        OrganizationAccessService $access
    ): array {
        $filters = $request->validate([
            'term' => ['nullable', 'string', 'max:50'],
            'school_year' => ['nullable', 'string', 'max:20'],
            'category' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['Pending', 'Ongoing', 'Completed', 'Archived', 'Late'])],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);
        $filters = array_merge([
            'term' => '',
            'school_year' => '',
            'category' => '',
            'status' => '',
            'date_from' => '',
            'date_to' => '',
        ], $filters);

        $allActivities = $monitoringService->reportActivities($access->gpoasFor($request->user()));
        $activities = $allActivities
            ->filter(function (GpoaActivity $activity) use ($filters): bool {
                $date = $activity->date?->toDateString();
                $statusMatches = $filters['status'] === ''
                    || ($filters['status'] === 'Late'
                        ? $activity->monitoring_late
                        : $activity->monitoring_status === $filters['status']);

                return $statusMatches
                    && ($filters['term'] === '' || $activity->gpoa?->term === $filters['term'])
                    && ($filters['school_year'] === '' || $activity->gpoa?->school_year === $filters['school_year'])
                    && ($filters['category'] === '' || $activity->category === $filters['category'])
                    && ($filters['date_from'] === '' || ($date && $date >= $filters['date_from']))
                    && ($filters['date_to'] === '' || ($date && $date <= $filters['date_to']));
            })
            ->sortBy(fn (GpoaActivity $activity) => [$activity->date?->timestamp ?? 0, $activity->id])
            ->values();

        return [$activities, $filters, $allActivities];
    }

    private function exportRow(GpoaActivity $activity): array
    {
        $user = $activity->gpoa?->user;
        $organization = $user?->organization?->name ?? $user?->org_name ?? $user?->name ?? '—';
        $assessment = match ($activity->monitoringResult?->compliance_status) {
            'aligned' => 'Aligned',
            'partial' => 'Partially aligned',
            'not_aligned' => 'Not aligned',
            default => 'Not assessed',
        };

        return array_map($this->safeCsvCell(...), [
            $organization,
            $activity->gpoa?->college ?? $user?->organization?->college ?? '—',
            $activity->gpoa?->term ?? '—',
            $activity->gpoa?->school_year ?? '—',
            $activity->title,
            $activity->category ?? '—',
            $activity->date?->toDateString() ?? '—',
            $activity->venue ?? '—',
            $activity->monitoring_status,
            $assessment,
            (string) ($activity->estimated_budget ?? 0),
        ]);
    }

    private function safeCsvCell(string $value): string
    {
        return preg_match('/^\s*[=+\-@]/', $value) === 1 ? "'" . $value : $value;
    }
}

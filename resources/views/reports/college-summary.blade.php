<x-app-layout>
    <div class="mx-auto max-w-7xl space-y-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-orange-800">Dean · Assigned colleges</p>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">College activity report</h1>
                <p class="mt-1 text-sm text-slate-600">Activity progress and compliance for organizations in your college assignment scope.</p>
            </div>
            <a href="{{ route('reports.college-summary.download', request()->query()) }}" class="inline-flex min-h-11 items-center rounded-lg bg-orange-800 px-4 text-sm font-semibold text-white hover:bg-orange-900">Download CSV</a>
        </header>

        <form method="GET" action="{{ route('reports.college-summary') }}" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label for="college-report-year" class="mb-1 block text-xs font-semibold text-slate-600">Academic year</label>
                <select id="college-report-year" name="school_year" class="min-h-11 w-full rounded-lg border-slate-300 text-sm">
                    <option value="">All accessible years</option>
                    @foreach($schoolYears as $year)<option value="{{ $year }}" @selected($filters['school_year'] === $year)>{{ $year }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="college-report-term" class="mb-1 block text-xs font-semibold text-slate-600">Term</label>
                <select id="college-report-term" name="term" class="min-h-11 w-full rounded-lg border-slate-300 text-sm">
                    <option value="">All accessible terms</option>
                    @foreach($terms as $term)<option value="{{ $term }}" @selected($filters['term'] === $term)>{{ $term }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="college-report-category" class="mb-1 block text-xs font-semibold text-slate-600">Category</label>
                <select id="college-report-category" name="category" class="min-h-11 w-full rounded-lg border-slate-300 text-sm">
                    <option value="">All categories</option>
                    @foreach($categories as $category)<option value="{{ $category }}" @selected($filters['category'] === $category)>{{ $category }}</option>@endforeach
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button class="min-h-11 rounded-lg bg-orange-800 px-4 text-sm font-semibold text-white">Apply</button>
                <a href="{{ route('reports.college-summary') }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700">Reset</a>
            </div>
            <div>
                <label for="college-report-status" class="mb-1 block text-xs font-semibold text-slate-600">Status</label>
                <select id="college-report-status" name="status" class="min-h-11 w-full rounded-lg border-slate-300 text-sm">
                    <option value="">All statuses</option>
                    @foreach(['Pending', 'Ongoing', 'Completed', 'Archived', 'Late'] as $status)<option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $status }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="college-report-date-from" class="mb-1 block text-xs font-semibold text-slate-600">Activity date from</label>
                <input id="college-report-date-from" type="date" name="date_from" value="{{ $filters['date_from'] }}" class="min-h-11 w-full rounded-lg border-slate-300 text-sm">
            </div>
            <div>
                <label for="college-report-date-to" class="mb-1 block text-xs font-semibold text-slate-600">Activity date to</label>
                <input id="college-report-date-to" type="date" name="date_to" value="{{ $filters['date_to'] }}" class="min-h-11 w-full rounded-lg border-slate-300 text-sm">
            </div>
        </form>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5" aria-label="Activity summary">
            @foreach([
                ['Activities', $counts['Total']],
                ['Pending', $counts['Pending']],
                ['Ongoing', $counts['Ongoing']],
                ['Completed', $counts['Completed']],
                ['Late', $counts['Late']],
            ] as [$label, $count])
                <article class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">{{ $label }}</p>
                    <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-900">{{ $count }}</p>
                </article>
            @endforeach
        </section>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3">
                <h2 class="font-semibold text-slate-900">Organization activities</h2>
                <p class="text-xs text-slate-600">Showing {{ $activities->count() }} of {{ $pagination['total'] }} records</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-600">
                        <tr><th class="px-4 py-3">Organization</th><th class="px-4 py-3">Activity</th><th class="px-4 py-3">Period</th><th class="px-4 py-3">Date</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Assessment</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($activities as $activity)
                            @php
                                $activityUser = $activity->gpoa?->user;
                                $assessment = match ($activity->monitoringResult?->compliance_status) {
                                    'aligned' => 'Aligned',
                                    'partial' => 'Partially aligned',
                                    'not_aligned' => 'Not aligned',
                                    default => 'Not assessed',
                                };
                            @endphp
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $activityUser?->organization?->name ?? $activityUser?->org_name ?? $activityUser?->name ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $activity->title }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $activity->gpoa?->term }} / {{ $activity->gpoa?->school_year }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $activity->date?->format('M j, Y') ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $activity->monitoring_late ? 'Late' : $activity->monitoring_status }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $assessment }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-slate-600">No activities match this report.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($pagination['total'] > $pagination['perPage'])
                <nav class="flex items-center justify-between border-t border-slate-200 px-4 py-3 text-sm" aria-label="Report pagination">
                    @if($pagination['page'] > 1)
                        <a class="font-semibold text-orange-900 underline" href="{{ route('reports.college-summary', array_merge(request()->query(), ['page' => $pagination['page'] - 1])) }}">Previous</a>
                    @else
                        <span class="text-slate-400">Previous</span>
                    @endif
                    <span class="text-slate-600">Page {{ $pagination['page'] }} of {{ (int) ceil($pagination['total'] / $pagination['perPage']) }}</span>
                    @if($pagination['page'] * $pagination['perPage'] < $pagination['total'])
                        <a class="font-semibold text-orange-900 underline" href="{{ route('reports.college-summary', array_merge(request()->query(), ['page' => $pagination['page'] + 1])) }}">Next</a>
                    @else
                        <span class="text-slate-400">Next</span>
                    @endif
                </nav>
            @endif
        </section>
    </div>
</x-app-layout>

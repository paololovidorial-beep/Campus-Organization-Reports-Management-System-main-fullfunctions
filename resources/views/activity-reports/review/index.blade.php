<x-app-layout>
    @php
        $stageLabels = [
            \App\Models\WorkflowSubmission::STAGE_ADVISER => 'Adviser Review',
            \App\Models\WorkflowSubmission::STAGE_DEAN => 'Dean Review',
            \App\Models\WorkflowSubmission::STAGE_OSDW_HEAD => 'Final OSDW Review',
        ];
    @endphp

    <main class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Accomplishment Reports</p>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">{{ $stageLabels[$stage] ?? 'Review Queue' }}</h1>
                <p class="mt-1 text-sm text-slate-600">Reports awaiting your assigned stage of review.</p>
            </div>
            <a href="{{ route('activity-monitor.index') }}" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Activity monitoring</a>
        </header>

        @if(session('success'))
            <div role="status" class="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
        @endif

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            @if($activityRequests->isEmpty())
                <div class="p-8 text-center">
                    <h2 class="text-base font-semibold text-slate-800">No accomplishment reports awaiting review</h2>
                    <p class="mt-1 text-sm text-slate-500">Reports assigned to this review stage will appear here.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Activity</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Organization</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Report evidence</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Submitted</th>
                                <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($activityRequests as $activityRequest)
                                @php($report = $activityRequest->report)
                                <tr>
                                    <td class="px-4 py-3">
                                        <p class="font-semibold text-slate-900">{{ $activityRequest->title }}</p>
                                        <p class="mt-0.5 text-xs text-slate-500">{{ $activityRequest->date?->format('M d, Y') ?? '—' }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-sm text-slate-700">
                                        {{ $activityRequest->user?->organization?->name ?? $activityRequest->user?->org_name ?? 'Organization' }}
                                        <p class="mt-0.5 text-xs text-slate-500">{{ $activityRequest->user?->organization?->college ?? $activityRequest->gpoa?->college ?? '—' }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-sm text-slate-700">
                                        Narrative report
                                        <p class="mt-0.5 text-xs text-slate-500">{{ $report?->attendance_sheet_path ? 'Attendance and ' : '' }}{{ $report?->photos?->count() ?? 0 }} photo(s)</p>
                                    </td>
                                    <td class="px-4 py-3 text-sm text-slate-600">
                                        {{ $report?->currentWorkflowSubmission?->submitted_at?->format('M d, Y h:i A') ?? '—' }}
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <a href="{{ route('activity-requests.show', $activityRequest) }}" class="inline-flex rounded-md bg-sky-700 px-3 py-2 text-xs font-semibold text-white hover:bg-sky-800">Review</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-slate-200 px-4 py-3">{{ $activityRequests->links() }}</div>
            @endif
        </section>
    </main>
</x-app-layout>

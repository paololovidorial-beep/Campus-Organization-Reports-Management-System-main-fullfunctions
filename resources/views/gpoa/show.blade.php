<x-app-layout>
<div class="mb-6">
    <a href="{{ route('gpoa.index') }}" class="text-sky-600 text-sm hover:underline">← Back to My GPOA</a>
    <h2 class="text-2xl font-bold text-gray-800 mt-2">GPOA Details</h2>
    <p class="text-sm text-gray-500">{{ $gpoa->term }} / SY {{ $gpoa->school_year }}</p>
    @php
        $statusClasses = match($gpoa->status) {
            'approved' => 'bg-emerald-100 text-emerald-700',
            'returned' => 'bg-amber-100 text-amber-800',
            'rejected' => 'bg-rose-100 text-rose-700',
            'submitted', 'under_review' => 'bg-sky-100 text-sky-700',
            default => 'bg-slate-100 text-slate-600',
        };
        $currentSubmission = $gpoa->currentWorkflowSubmission;
    @endphp
    <span class="mt-3 inline-flex rounded-full px-3 py-1 text-sm font-semibold {{ $statusClasses }}">{{ $gpoa->statusLabel() }}</span>
    @can('update', $gpoa)
        <a href="{{ route('gpoa.edit', $gpoa) }}" class="ml-2 inline-flex min-h-9 items-center rounded-md border border-sky-200 px-3 text-sm font-semibold text-sky-700 hover:bg-sky-50">Edit draft</a>
    @endcan
    @if($currentSubmission?->approval_remarks)
        <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <p class="font-semibold">{{ $gpoa->status === 'returned' ? 'Reviewer feedback' : 'Latest reviewer remarks' }}</p>
            <p class="mt-1 whitespace-pre-line">{{ $currentSubmission->approval_remarks }}</p>
        </div>
    @endif
    @if($gpoa->validation_status)
        <div class="mt-3 rounded-lg border px-4 py-3 text-sm {{ $gpoa->validation_status === 'valid' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : ($gpoa->validation_status === 'needs_review' ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-rose-200 bg-rose-50 text-rose-800') }}">
            <p class="font-semibold">Document validation: {{ str_replace('_', ' ', ucfirst($gpoa->validation_status)) }}</p>
            @if($gpoa->validation_notes)<p class="mt-1 whitespace-pre-line">{{ $gpoa->validation_notes }}</p>@endif
        </div>
    @endif
</div>

<!-- GPOA Status and Summary -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    <div class="bg-white rounded-xl border p-4">
        <p class="text-xs text-gray-500 uppercase">Status</p>
        <span class="mt-1 inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $statusClasses }}">{{ $gpoa->statusLabel() }}</span>
    </div>
    <div class="bg-white rounded-xl border p-4">
        <p class="text-xs text-gray-500 uppercase">College</p>
        <p class="text-lg font-bold mt-1">{{ $gpoa->college ?? '—' }}</p>
    </div>
    <div class="bg-white rounded-xl border p-4">
        <p class="text-xs text-gray-500 uppercase">Activities</p>
        <p class="text-lg font-bold mt-1">{{ $gpoa->activities->count() }}</p>
    </div>
</div>

@if($gpoa->document_path)
<div class="mb-6">
    <a href="{{ route('gpoa.document', $gpoa) }}" data-file-viewer data-title="GPOA Document"
    class="px-4 py-2 bg-emerald-100 text-emerald-700 rounded-lg text-sm font-semibold hover:bg-emerald-200">View GPOA Document</a>
</div>
@endif

<!-- GPOA Header Information Table -->
<div class="bg-white rounded-xl shadow-sm border overflow-hidden mb-8">
    <div class="px-6 py-4 bg-gray-50 border-b">
        <h3 class="font-bold text-gray-800">GPOA Information</h3>
    </div>
    <table class="w-full text-sm">
        <tbody class="divide-y">
            <tr>
                <td class="px-6 py-3 font-semibold text-gray-700 bg-gray-50 w-1/3">Organization</td>
                <td class="px-6 py-3">{{ $gpoa->user?->organization?->name ?? $gpoa->user?->org_name ?? $gpoa->user?->name ?? '—' }}</td>
            </tr>
            <tr>
                <td class="px-6 py-3 font-semibold text-gray-700 bg-gray-50 w-1/3">College</td>
                <td class="px-6 py-3">{{ $gpoa->college ?? '—' }}</td>
            </tr>
            <tr>
                <td class="px-6 py-3 font-semibold text-gray-700 bg-gray-50 w-1/3">Term</td>
                <td class="px-6 py-3">{{ $gpoa->term ?? '—' }}</td>
            </tr>
            <tr>
                <td class="px-6 py-3 font-semibold text-gray-700 bg-gray-50 w-1/3">School Year</td>
                <td class="px-6 py-3">{{ $gpoa->school_year ?? '—' }}</td>
            </tr>
            <tr>
                <td class="px-6 py-3 font-semibold text-gray-700 bg-gray-50 w-1/3">Prepared By</td>
                <td class="px-6 py-3">{{ $gpoa->prepared_by ?? '—' }}</td>
            </tr>
        </tbody>
    </table>
</div>

<!-- GPOA Activities Table -->
<div class="bg-white rounded-xl shadow-sm border overflow-hidden mb-8">
    <div class="px-6 py-4 bg-gray-50 border-b">
        <h3 class="font-bold text-gray-800">Activities</h3>
    </div>
    <div class="hidden overflow-x-auto md:block">
    <table class="w-full text-sm min-w-[900px]">
        <thead class="bg-gray-50 border-b">
            <tr>
                <th class="text-left px-4 py-3">PROGRAM/ACTIVITIES/PROJECT</th>
                <th class="text-left px-4 py-3">SDGs ADDRESSED</th>
                <th class="text-left px-4 py-3">TIME FRAME</th>
                <th class="text-left px-4 py-3">STATUS</th>
                <th class="text-left px-4 py-3">VIEW MORE</th>
            </tr>
        </thead>
        <tbody class="divide-y">
            @forelse($gpoa->activities as $activity)
            <tr class="hover:bg-gray-50" x-data="{ expanded: false }">
                <td class="px-4 py-3 font-medium">{{ $activity->title ?? '—' }}</td>
                <td class="px-4 py-3">
                    @if($activity->sdgs)
                        <div class="flex flex-wrap gap-1">
                            @foreach($activity->sdgs as $sdg)
                                <x-sdg-badge :number="$sdg" :show-label="false" />
                            @endforeach
                        </div>
                    @else
                        —
                    @endif
                </td>
                <td class="px-4 py-3">{{ $activity->date ? $activity->date->format('M d, Y') : '—' }}</td>
                <td class="px-4 py-3">
                    @php
                        $monitoring = $activity->monitoringStatus();
                        $statusClass = match ($monitoring['status']) {
                            'Completed' => 'bg-emerald-100 text-emerald-700 border-emerald-200',
                            'Ongoing' => 'bg-amber-100 text-amber-700 border-amber-200',
                            default => 'bg-gray-100 text-gray-600 border-gray-200',
                        };
                    @endphp

                    <span class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">
                        {{ $monitoring['status'] }}
                    </span>
                    @if($monitoring['late'])
                        <span class="ml-1 inline-flex rounded-full bg-rose-100 px-2.5 py-1 text-xs font-semibold text-rose-700">Late</span>
                    @endif
                </td>
                <td class="px-4 py-3">
                    <button type="button" @click="expanded = !expanded" class="inline-flex items-center justify-center rounded-lg border border-sky-200 bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-700 hover:bg-sky-100 transition">
                        <span x-text="expanded ? 'Hide Details' : 'View More'"></span>
                    </button>

                    <div x-show="expanded" x-transition class="mt-3 rounded-lg border border-gray-200 bg-gray-50 p-3" style="display: none;">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="rounded-lg border border-gray-200 bg-white p-3">
                                <p class="text-xs uppercase tracking-wide text-gray-500 font-semibold mb-1">Objectives</p>
                                <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $activity->objectives ?? '—' }}</p>
                            </div>
                            <div class="rounded-lg border border-gray-200 bg-white p-3">
                                <p class="text-xs uppercase tracking-wide text-gray-500 font-semibold mb-1">Expected Outcome</p>
                                <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $activity->expected_outcome ?? '—' }}</p>
                            </div>
                            <div class="rounded-lg border border-gray-200 bg-white p-3">
                                <p class="text-xs uppercase tracking-wide text-gray-500 font-semibold mb-1">Target Participants</p>
                                <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $activity->target_participants ?? '—' }}</p>
                            </div>
                            <div class="rounded-lg border border-gray-200 bg-white p-3">
                                <p class="text-xs uppercase tracking-wide text-gray-500 font-semibold mb-1">Delivery Strategy</p>
                                <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $activity->plan_key_strategy ?? '—' }}</p>
                            </div>
                            <div class="rounded-lg border border-gray-200 bg-white p-3">
                                <p class="text-xs uppercase tracking-wide text-gray-500 font-semibold mb-1">Persons Involved</p>
                                <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $activity->person_in_charge ?? '—' }}</p>
                            </div>
                            <div class="rounded-lg border border-gray-200 bg-white p-3">
                                <p class="text-xs uppercase tracking-wide text-gray-500 font-semibold mb-1">Facilities / Materials</p>
                                <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $activity->facilities_materials ?? '—' }}</p>
                            </div>
                            <div class="rounded-lg border border-gray-200 bg-white p-3 md:col-span-2">
                                <p class="text-xs uppercase tracking-wide text-gray-500 font-semibold mb-1">Budget Allocation</p>
                                <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $activity->estimated_budget ? '₱' . number_format($activity->estimated_budget, 2) : '—' }}</p>
                            </div>
                        </div>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="5" class="px-4 py-6 text-center text-gray-500">No activities are recorded in this GPOA yet.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
    </div>
    <div class="space-y-3 p-3 md:hidden">
        @forelse($gpoa->activities as $activity)
            @php
                $monitoring = $activity->monitoringStatus();
                $statusClass = match ($monitoring['status']) {
                    'Completed' => 'bg-emerald-100 text-emerald-700 border-emerald-200',
                    'Ongoing' => 'bg-amber-100 text-amber-700 border-amber-200',
                    default => 'bg-gray-100 text-gray-600 border-gray-200',
                };
            @endphp
            <article class="rounded-lg border border-gray-200 bg-white p-3" x-data="{ expanded: false }">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h4 class="break-words font-semibold text-gray-900">{{ $activity->title ?? '—' }}</h4>
                        <p class="mt-1 text-xs text-gray-500">Time frame: {{ $activity->date ? $activity->date->format('M d, Y') : '—' }}</p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1">
                        <span class="inline-flex rounded-full border px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">{{ $monitoring['status'] }}</span>
                        @if($monitoring['late'])<span class="inline-flex rounded-full bg-rose-100 px-2.5 py-1 text-xs font-semibold text-rose-700">Late</span>@endif
                    </div>
                </div>
                <div class="mt-3">
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">SDGs addressed</p>
                    <div class="mt-1 flex flex-wrap gap-1">
                        @forelse($activity->sdgs ?? [] as $sdg)
                            <x-sdg-badge :number="$sdg" :show-label="false" />
                        @empty
                            <span class="text-sm text-gray-500">—</span>
                        @endforelse
                    </div>
                </div>
                <button type="button" @click="expanded = !expanded" class="mt-3 inline-flex min-h-10 items-center justify-center rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-semibold text-sky-700 hover:bg-sky-100 transition">
                    <span x-text="expanded ? 'Hide Details' : 'View More'"></span>
                </button>
                <div x-show="expanded" x-transition class="mt-3 grid grid-cols-1 gap-3 rounded-lg border border-gray-200 bg-gray-50 p-3">
                    <div><p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Objectives</p><p class="mt-1 break-words whitespace-pre-wrap text-sm text-gray-700">{{ $activity->objectives ?? '—' }}</p></div>
                    <div><p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Expected Outcome</p><p class="mt-1 break-words whitespace-pre-wrap text-sm text-gray-700">{{ $activity->expected_outcome ?? '—' }}</p></div>
                    <div><p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Target Participants</p><p class="mt-1 break-words whitespace-pre-wrap text-sm text-gray-700">{{ $activity->target_participants ?? '—' }}</p></div>
                    <div><p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Delivery Strategy</p><p class="mt-1 break-words whitespace-pre-wrap text-sm text-gray-700">{{ $activity->plan_key_strategy ?? '—' }}</p></div>
                    <div><p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Persons Involved</p><p class="mt-1 break-words whitespace-pre-wrap text-sm text-gray-700">{{ $activity->person_in_charge ?? '—' }}</p></div>
                    <div><p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Facilities / Materials</p><p class="mt-1 break-words whitespace-pre-wrap text-sm text-gray-700">{{ $activity->facilities_materials ?? '—' }}</p></div>
                    <div><p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Budget Allocation</p><p class="mt-1 break-words whitespace-pre-wrap text-sm text-gray-700">{{ $activity->estimated_budget ? '₱' . number_format($activity->estimated_budget, 2) : '—' }}</p></div>
                </div>
            </article>
        @empty
            <p class="py-6 text-center text-sm text-gray-500">No activities are recorded in this GPOA yet.</p>
        @endforelse
    </div>
</div>

@if($versions->isNotEmpty())
    <section class="mb-8 rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b bg-slate-50 px-6 py-4">
            <h3 class="font-bold text-slate-800">Submission and Review History</h3>
            <p class="mt-1 text-sm text-slate-500">Each version preserves the GPOA content and document as submitted.</p>
        </div>
        <div class="divide-y">
            @foreach($versions as $version)
                <article class="p-5">
                    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <div>
                            <h4 class="font-semibold text-slate-900">Version {{ $version->version }} · {{ ucfirst(str_replace('_', ' ', $version->status)) }}</h4>
                            <p class="mt-1 text-xs text-slate-500">Submitted {{ $version->submitted_at?->format('M d, Y g:i A') ?? '—' }}{{ $version->is_current ? ' · Current' : '' }}</p>
                            @if($version->approval_remarks)
                                <p class="mt-2 whitespace-pre-line text-sm text-slate-700">{{ $version->approval_remarks }}</p>
                            @endif
                        </div>
                        @if($version->file_path)
                            <a href="{{ route('gpoa.versions.document', [$gpoa, $version]) }}" data-file-viewer data-title="GPOA Version {{ $version->version }}" class="inline-flex min-h-10 items-center rounded-md border border-sky-200 px-3 text-sm font-semibold text-sky-700 hover:bg-sky-50">View submitted PDF</a>
                        @endif
                    </div>
                    @if($version->snapshot)
                        <details class="mt-3">
                            <summary class="cursor-pointer text-sm font-medium text-slate-600">View this version's activity snapshot</summary>
                            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                @foreach($version->snapshot['activities'] ?? [] as $activity)
                                    <div class="rounded-md border border-slate-200 bg-slate-50 p-3">
                                        <p class="font-semibold text-slate-800">{{ $activity['title'] ?: 'Untitled activity' }}</p>
                                        <p class="mt-1 whitespace-pre-line text-xs text-slate-600">{{ $activity['objectives'] ?? 'No objectives provided.' }}</p>
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @endif
                </article>
            @endforeach
        </div>
        @if($events->isNotEmpty())
            <div class="border-t bg-slate-50 px-6 py-4">
                <h4 class="font-semibold text-slate-800">Actions</h4>
                <ol class="mt-3 space-y-3">
                    @foreach($events as $event)
                        <li class="flex gap-3 text-sm">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-sky-600"></span>
                            <div>
                                <p class="text-slate-700">{{ $event->description }}</p>
                                <p class="text-xs text-slate-500">{{ $event->user?->name ?? 'System' }} · {{ $event->created_at?->format('M d, Y g:i A') ?? '—' }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </div>
        @endif
    </section>
@endif
</x-app-layout>

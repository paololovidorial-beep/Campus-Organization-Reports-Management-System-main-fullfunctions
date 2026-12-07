<x-app-layout>
    <div class="mb-6">
        <p class="text-sm font-semibold uppercase tracking-wide text-orange-700">GPOA Review</p>
        <h1 class="mt-1 text-2xl font-bold text-slate-900">Review Queue</h1>
        <p class="mt-1 text-sm text-slate-600">GPOAs currently awaiting your review at the {{ str_replace('_', ' ', $stage) }} stage.</p>
    </div>

    <div class="space-y-4">
        @forelse($gpoas as $gpoa)
            @php($submission = $gpoa->currentWorkflowSubmission)
            <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">{{ $gpoa->user?->organization?->name ?? $gpoa->user?->org_name ?? $gpoa->user?->name }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $gpoa->term }} / SY {{ $gpoa->school_year }} · {{ $gpoa->activities_count ?? $gpoa->activities()->count() }} activities</p>
                        <p class="mt-1 text-xs text-slate-500">Submitted {{ $submission?->submitted_at?->format('M d, Y g:i A') ?? '—' }} · Version {{ $submission?->version ?? '—' }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('gpoa.show', $gpoa) }}" class="inline-flex min-h-10 items-center rounded-md border border-slate-300 px-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">View GPOA</a>
                        @if($gpoa->document_path)
                            <a href="{{ route('gpoa.document', $gpoa) }}" data-file-viewer data-title="GPOA Document" class="inline-flex min-h-10 items-center rounded-md border border-sky-200 px-3 text-sm font-semibold text-sky-700 hover:bg-sky-50">View PDF</a>
                        @endif
                    </div>
                </div>

                @if($submission?->snapshot)
                    <details class="mt-4 rounded-lg border border-slate-200 bg-slate-50 p-4">
                        <summary class="cursor-pointer text-sm font-semibold text-slate-700">Review submitted snapshot</summary>
                        <div class="mt-3 space-y-3">
                            @foreach($submission->snapshot['activities'] ?? [] as $activity)
                                <div class="rounded-md border border-slate-200 bg-white p-3">
                                    <h3 class="font-semibold text-slate-900">{{ $activity['title'] ?: 'Untitled activity' }}</h3>
                                    <p class="mt-1 whitespace-pre-line text-sm text-slate-600">{{ $activity['objectives'] ?? 'No objectives provided.' }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ $activity['date'] ?? 'Date not set' }} · {{ $activity['venue'] ?? 'Venue not set' }}</p>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif

                <div class="mt-4 grid gap-3 border-t border-slate-100 pt-4 sm:grid-cols-2">
                    @if($stage !== \App\Models\WorkflowSubmission::STAGE_OSDW_HEAD)
                        <form method="POST" action="{{ route('gpoa.review', $gpoa) }}" class="rounded-lg border border-emerald-200 bg-emerald-50 p-4">
                            @csrf
                            <input type="hidden" name="decision" value="endorse">
                            <label class="block text-sm font-semibold text-slate-700" for="endorse-remarks-{{ $gpoa->id }}">Endorsement remarks (optional)</label>
                            <textarea id="endorse-remarks-{{ $gpoa->id }}" name="remarks" rows="2" maxlength="5000" class="mt-2 w-full rounded-md border-slate-300 text-sm"></textarea>
                            <button class="mt-3 inline-flex min-h-10 items-center rounded-md bg-emerald-700 px-4 text-sm font-semibold text-white hover:bg-emerald-800">Endorse to next reviewer</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('gpoa.review', $gpoa) }}" class="rounded-lg border border-emerald-200 bg-emerald-50 p-4">
                            @csrf
                            <input type="hidden" name="decision" value="approve">
                            <label class="block text-sm font-semibold text-slate-700" for="approve-remarks-{{ $gpoa->id }}">Final approval remarks (optional)</label>
                            <textarea id="approve-remarks-{{ $gpoa->id }}" name="remarks" rows="2" maxlength="5000" class="mt-2 w-full rounded-md border-slate-300 text-sm"></textarea>
                            <button class="mt-3 inline-flex min-h-10 items-center rounded-md bg-emerald-700 px-4 text-sm font-semibold text-white hover:bg-emerald-800">Approve GPOA</button>
                        </form>
                    @endif

                    <form method="POST" action="{{ route('gpoa.review', $gpoa) }}" class="rounded-lg border border-amber-200 bg-amber-50 p-4">
                        @csrf
                        <input type="hidden" name="decision" value="return">
                        <label class="block text-sm font-semibold text-slate-700" for="return-remarks-{{ $gpoa->id }}">Return for revision: explain required changes</label>
                        <textarea id="return-remarks-{{ $gpoa->id }}" name="remarks" rows="2" maxlength="5000" required class="mt-2 w-full rounded-md border-slate-300 text-sm"></textarea>
                        <button class="mt-3 inline-flex min-h-10 items-center rounded-md bg-amber-700 px-4 text-sm font-semibold text-white hover:bg-amber-800">Return to Secretary</button>
                    </form>

                    @if($stage === \App\Models\WorkflowSubmission::STAGE_OSDW_HEAD)
                        <form method="POST" action="{{ route('gpoa.review', $gpoa) }}" class="rounded-lg border border-rose-200 bg-rose-50 p-4 sm:col-span-2">
                            @csrf
                            <input type="hidden" name="decision" value="reject">
                            <label class="block text-sm font-semibold text-slate-700" for="reject-remarks-{{ $gpoa->id }}">Reject GPOA: explain the decision</label>
                            <textarea id="reject-remarks-{{ $gpoa->id }}" name="remarks" rows="2" maxlength="5000" required class="mt-2 w-full rounded-md border-slate-300 text-sm"></textarea>
                            <button class="mt-3 inline-flex min-h-10 items-center rounded-md bg-rose-700 px-4 text-sm font-semibold text-white hover:bg-rose-800">Reject GPOA</button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <div class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
                <p class="font-semibold text-slate-700">No GPOAs are awaiting your review.</p>
                <p class="mt-1 text-sm text-slate-500">New submissions routed to your role will appear here.</p>
            </div>
        @endforelse
    </div>

    <div class="mt-5">{{ $gpoas->links() }}</div>
</x-app-layout>

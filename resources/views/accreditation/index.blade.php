<x-app-layout>
    <div class="mx-auto max-w-7xl space-y-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-orange-800">Annual compliance and performance</p>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">Organization Accreditation</h1>
                <p class="mt-1 text-sm text-slate-600">Prepare requirement evidence, follow each review stage, and view accreditation history.</p>
            </div>
            @if(auth()->user()->isAdviser() || auth()->user()->isDean() || auth()->user()->isAdmin())
                <a href="{{ route('accreditation.review.index') }}" class="inline-flex min-h-11 items-center rounded-lg bg-orange-800 px-4 py-2 text-sm font-semibold text-white hover:bg-orange-900">Open review queue</a>
            @endif
            @if(auth()->user()->isAdmin() || auth()->user()->isDean())
                <a href="{{ route('accreditation.reports') }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Performance reports</a>
            @endif
        </header>

        @if(session('status'))
            <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                <p class="font-semibold">Please review the following:</p>
                <ul class="mt-1 list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="space-y-3" aria-labelledby="accreditation-cycles-heading">
            <div>
                <h2 id="accreditation-cycles-heading" class="text-lg font-semibold text-slate-900">Accreditation cycles</h2>
                <p class="text-sm text-slate-600">Submission forms are available only while a cycle is open and within its deadline.</p>
            </div>
            @forelse($cycles as $cycle)
                <article class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:flex sm:items-center sm:justify-between sm:gap-6">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="font-semibold text-slate-900">{{ $cycle->name }}</h3>
                            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">{{ ucfirst($cycle->status) }}</span>
                        </div>
                        <p class="mt-1 text-sm text-slate-600">Academic year {{ $cycle->school_year }}
                            @if($cycle->deadline_at) · Deadline {{ $cycle->deadline_at->format('M j, Y') }} @endif
                        </p>
                        <p class="mt-1 text-xs text-slate-500">{{ $cycle->completed_count }} completed evaluations</p>
                    </div>
                    @if(auth()->user()->isSecretary() && $cycle->isAcceptingSubmissions() && $organizations->isNotEmpty())
                        <form method="GET" action="{{ route('accreditation.prepare', $cycle) }}" class="mt-3 flex flex-wrap items-end gap-2 sm:mt-0">
                            <div>
                                <label for="organization-{{ $cycle->id }}" class="mb-1 block text-xs font-medium text-slate-600">Organization</label>
                                <select id="organization-{{ $cycle->id }}" name="organization_id" required class="min-h-11 rounded-lg border-slate-300 text-sm">
                                    @foreach($organizations as $organization)
                                        <option value="{{ $organization->id }}">{{ $organization->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="submit" class="min-h-11 rounded-lg bg-orange-800 px-4 py-2 text-sm font-semibold text-white hover:bg-orange-900">Prepare / continue</button>
                        </form>
                    @endif
                </article>
            @empty
                <div class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-600">No accreditation cycles are configured yet.</div>
            @endforelse
        </section>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="accreditation-history-heading">
            <div class="border-b border-slate-200 px-4 py-3">
                <h2 id="accreditation-history-heading" class="font-semibold text-slate-900">Submission and review history</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-600">
                        <tr><th class="px-4 py-3">Organization</th><th class="px-4 py-3">Cycle</th><th class="px-4 py-3">Version</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Result</th><th class="px-4 py-3">Score</th><th class="px-4 py-3"><span class="sr-only">Open</span></th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($submissions as $submission)
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $submission->organization?->name ?? 'Organization' }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $submission->cycle?->school_year }}</td>
                                <td class="px-4 py-3 text-slate-700">v{{ $submission->version }}{{ $submission->is_current ? ' · current' : '' }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $submission->statusLabel() }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $submission->outcomeLabel() ?? '—' }}</td>
                                <td class="px-4 py-3 tabular-nums text-slate-700">{{ $submission->score !== null ? number_format((float) $submission->score, 2).'%' : '—' }}</td>
                                <td class="px-4 py-3 text-right"><a href="{{ route('accreditation.show', $submission) }}" class="font-semibold text-orange-900 underline underline-offset-2">View</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No submissions yet for your assigned organization(s).</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-100 px-4 py-3">{{ $submissions->links() }}</div>
        </section>
    </div>
</x-app-layout>

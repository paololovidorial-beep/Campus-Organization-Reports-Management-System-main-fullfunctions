<x-app-layout>
    <div class="mx-auto max-w-7xl space-y-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <a href="{{ route('accreditation.index') }}" class="text-sm font-semibold text-orange-900 underline underline-offset-2">&larr; Accreditation</a>
                <p class="mt-4 text-xs font-semibold uppercase tracking-wide text-orange-800">College and institution performance</p>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">Accreditation compliance report</h1>
            </div>
            @if(auth()->user()->isAdmin())<a href="{{ route('admin.accreditation.index') }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700">Manage cycles and criteria</a>@endif
        </header>

        <form method="GET" action="{{ route('accreditation.reports') }}" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3">
            <div><label for="cycle_id" class="mb-1 block text-xs font-semibold text-slate-600">Accreditation cycle</label><select id="cycle_id" name="cycle_id" class="min-h-11 w-full rounded-lg border-slate-300 text-sm"><option value="">Latest cycle</option>@foreach($cycles as $item)<option value="{{ $item->id }}" @selected($cycle?->id === $item->id)>{{ $item->name }} · {{ $item->school_year }}</option>@endforeach</select></div>
            <div><label for="college_id" class="mb-1 block text-xs font-semibold text-slate-600">College</label><select id="college_id" name="college_id" class="min-h-11 w-full rounded-lg border-slate-300 text-sm"><option value="">All accessible colleges</option>@foreach($colleges as $college)<option value="{{ $college->id }}" @selected((string) $selectedCollegeId === (string) $college->id)>{{ $college->name }}</option>@endforeach</select></div>
            <div class="flex items-end gap-2"><button class="min-h-11 rounded-lg bg-orange-800 px-4 text-sm font-semibold text-white">Apply</button><a href="{{ route('accreditation.reports') }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700">Reset</a></div>
        </form>

        @if(!$cycle)
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-600">No accreditation cycles are available to report.</div>
        @else
            <p class="text-sm text-slate-600">{{ $cycle->name }} · {{ $cycle->school_year }}</p>
            <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5" aria-label="Accreditation summary">
                @foreach([
                    ['Organizations', $summary['organizations']],
                    ['Submitted', $summary['submitted']],
                    ['Accredited', $summary['accredited']],
                    ['Conditional', $summary['conditional']],
                    ['Not accredited', $summary['not_accredited']],
                ] as [$label, $count])
                    <article class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"><p class="text-xs font-semibold uppercase tracking-wide text-slate-600">{{ $label }}</p><p class="mt-2 text-3xl font-semibold tabular-nums text-slate-900">{{ $count }}</p></article>
                @endforeach
            </section>
            @if(auth()->user()->isAdmin())
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <h2 class="border-b border-slate-200 px-4 py-3 font-semibold text-slate-900">College-level summary</h2>
                    <div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-600"><tr><th class="px-4 py-3">College</th><th class="px-4 py-3">Organizations</th><th class="px-4 py-3">Submitted</th><th class="px-4 py-3">Accredited</th><th class="px-4 py-3">Conditional</th><th class="px-4 py-3">Not accredited</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">@forelse($collegeSummary as $row)<tr><td class="px-4 py-3 font-medium">{{ $row['college'] }}</td><td class="px-4 py-3">{{ $row['organizations'] }}</td><td class="px-4 py-3">{{ $row['submitted'] }}</td><td class="px-4 py-3">{{ $row['accredited'] }}</td><td class="px-4 py-3">{{ $row['conditional'] }}</td><td class="px-4 py-3">{{ $row['not_accredited'] }}</td></tr>@empty<tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">No organizations match this report.</td></tr>@endforelse</tbody>
                    </table></div>
                </section>
            @endif
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <h2 class="border-b border-slate-200 px-4 py-3 font-semibold text-slate-900">Organization compliance register</h2>
                <div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-600"><tr><th class="px-4 py-3">Organization</th><th class="px-4 py-3">College</th><th class="px-4 py-3">Submission</th><th class="px-4 py-3">Result</th><th class="px-4 py-3">Score</th><th class="px-4 py-3">Record</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">@forelse($rows as $row)<tr><td class="px-4 py-3 font-medium text-slate-900">{{ $row['organization']->name }}</td><td class="px-4 py-3">{{ $row['college'] }}</td><td class="px-4 py-3">{{ $row['status'] }}</td><td class="px-4 py-3">{{ $row['outcome'] ?? '—' }}</td><td class="px-4 py-3 tabular-nums">{{ $row['score'] !== null ? number_format((float) $row['score'], 2).'%' : '—' }}</td><td class="px-4 py-3">@if($row['submission'])<a href="{{ route('accreditation.show', $row['submission']) }}" class="font-semibold text-orange-900 underline">View</a>@else<span class="text-slate-400">—</span>@endif</td></tr>@empty<tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">No organizations match this report.</td></tr>@endforelse</tbody>
                </table></div>
            </section>
        @endif
    </div>
</x-app-layout>

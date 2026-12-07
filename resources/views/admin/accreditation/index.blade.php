<x-app-layout>
    <div class="mx-auto max-w-7xl space-y-6">
        <header>
            <p class="text-xs font-semibold uppercase tracking-wide text-orange-800">OSDW administration</p>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">Accreditation cycles and criteria</h1>
            <p class="mt-1 text-sm text-slate-600">Configure academic-year cycles, submission windows, scoring thresholds, and the cycle-specific rubric.</p>
        </header>
        @if(session('status'))<div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>@endif
        @if($errors->any())<div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900"><ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1.3fr)_minmax(20rem,0.7fr)]">
            <section class="space-y-3">
                <h2 class="text-lg font-semibold text-slate-900">Existing cycles</h2>
                @forelse($cycles as $item)
                    <a href="{{ route('admin.accreditation.index', ['cycle_id' => $item->id]) }}" @class(['block rounded-xl border bg-white p-4 shadow-sm transition hover:border-orange-300', 'border-orange-400 ring-1 ring-orange-200' => $cycle?->id === $item->id, 'border-slate-200' => $cycle?->id !== $item->id])>
                        <div class="flex items-center justify-between gap-3"><span class="font-semibold text-slate-900">{{ $item->name }} · {{ $item->school_year }}</span><span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold">{{ ucfirst($item->status) }}</span></div>
                        <p class="mt-1 text-xs text-slate-600">{{ $item->criteria_count }} criteria · {{ $item->submissions_count }} submission versions</p>
                    </a>
                @empty
                    <div class="rounded-xl border border-dashed border-slate-300 bg-white p-6 text-sm text-slate-600">Create the first cycle to configure its rubric.</div>
                @endforelse
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="font-semibold text-slate-900">Create a cycle</h2>
                <form method="POST" action="{{ route('admin.accreditation.cycles.store') }}" class="mt-3 space-y-3">
                    @csrf
                    <div><label for="new-name" class="mb-1 block text-xs font-semibold text-slate-600">Cycle name</label><input id="new-name" name="name" required maxlength="120" value="{{ old('name') }}" class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                    <div><label for="new-year" class="mb-1 block text-xs font-semibold text-slate-600">Academic year</label><input id="new-year" name="school_year" required maxlength="20" placeholder="2026-2027" value="{{ old('school_year') }}" class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                    <div class="grid grid-cols-2 gap-3"><div><label for="new-open" class="mb-1 block text-xs font-semibold text-slate-600">Opens on</label><input id="new-open" type="date" name="opens_at" value="{{ old('opens_at') }}" class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div><div><label for="new-deadline" class="mb-1 block text-xs font-semibold text-slate-600">Deadline</label><input id="new-deadline" type="date" name="deadline_at" value="{{ old('deadline_at') }}" class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div></div>
                    <div class="grid grid-cols-2 gap-3"><div><label for="new-accredited" class="mb-1 block text-xs font-semibold text-slate-600">Accredited at (%)</label><input id="new-accredited" type="number" name="accredited_score" value="{{ old('accredited_score', 85) }}" min="0.01" max="100" step="0.01" required class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div><div><label for="new-conditional" class="mb-1 block text-xs font-semibold text-slate-600">Conditional at (%)</label><input id="new-conditional" type="number" name="conditional_score" value="{{ old('conditional_score', 70) }}" min="0.01" max="100" step="0.01" required class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div></div>
                    <button class="min-h-10 w-full rounded-md bg-orange-800 px-4 text-sm font-semibold text-white">Create draft cycle</button>
                </form>
            </section>
        </div>

        @if($cycle)
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div><h2 class="text-lg font-semibold text-slate-900">Cycle settings</h2><p class="mt-1 text-sm text-slate-600">The academic year and name lock after the first draft is created.</p></div>
                    <a href="{{ route('admin.accreditation.reports', ['cycle_id' => $cycle->id]) }}" class="inline-flex min-h-10 items-center rounded-lg border border-slate-300 px-3 text-sm font-semibold text-slate-700">View compliance report</a>
                </div>
                <form method="POST" action="{{ route('admin.accreditation.cycles.update', $cycle) }}" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    @csrf @method('PATCH')
                    <div><label for="cycle-name" class="mb-1 block text-xs font-semibold text-slate-600">Name</label><input id="cycle-name" name="name" required value="{{ $cycle->name }}" class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                    <div><label for="cycle-year" class="mb-1 block text-xs font-semibold text-slate-600">Academic year</label><input id="cycle-year" name="school_year" required value="{{ $cycle->school_year }}" class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                    <div><label for="cycle-open" class="mb-1 block text-xs font-semibold text-slate-600">Opens on</label><input id="cycle-open" type="date" name="opens_at" value="{{ $cycle->opens_at?->toDateString() }}" class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                    <div><label for="cycle-deadline" class="mb-1 block text-xs font-semibold text-slate-600">Deadline</label><input id="cycle-deadline" type="date" name="deadline_at" value="{{ $cycle->deadline_at?->toDateString() }}" class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                    <div><label for="cycle-accredited" class="mb-1 block text-xs font-semibold text-slate-600">Accredited threshold (%)</label><input id="cycle-accredited" type="number" name="accredited_score" value="{{ $cycle->accredited_score }}" min="0.01" max="100" step="0.01" required class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                    <div><label for="cycle-conditional" class="mb-1 block text-xs font-semibold text-slate-600">Conditional threshold (%)</label><input id="cycle-conditional" type="number" name="conditional_score" value="{{ $cycle->conditional_score }}" min="0.01" max="100" step="0.01" required class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                    <div><label for="cycle-status" class="mb-1 block text-xs font-semibold text-slate-600">Cycle status</label><select id="cycle-status" name="status" class="min-h-10 w-full rounded-md border-slate-300 text-sm"><option value="draft" @selected($cycle->status === 'draft')>Draft</option><option value="open" @selected($cycle->status === 'open')>Open</option><option value="closed" @selected($cycle->status === 'closed')>Closed</option></select></div>
                    <div class="flex items-end"><button class="min-h-10 w-full rounded-md bg-orange-800 px-4 text-sm font-semibold text-white">Save cycle settings</button></div>
                </form>
            </section>

            <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                <div><h2 class="text-lg font-semibold text-slate-900">Cycle-specific criteria</h2><p class="mt-1 text-sm text-slate-600">Criteria lock once any organization draft exists; saved submissions preserve criterion snapshots.</p></div>
                <form method="POST" action="{{ route('admin.accreditation.criteria.store', $cycle) }}" class="grid gap-3 rounded-lg bg-slate-50 p-3 sm:grid-cols-2 lg:grid-cols-6">
                    @csrf
                    <div class="lg:col-span-2"><label for="criterion-name-new" class="mb-1 block text-xs font-semibold text-slate-600">Requirement name</label><input id="criterion-name-new" name="name" required maxlength="160" class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                    <div class="lg:col-span-2"><label for="criterion-description-new" class="mb-1 block text-xs font-semibold text-slate-600">Instructions</label><input id="criterion-description-new" name="description" maxlength="2000" class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                    <div><label for="criterion-weight-new" class="mb-1 block text-xs font-semibold text-slate-600">Weight</label><input id="criterion-weight-new" type="number" name="weight" min="0.01" step="0.01" required class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                    <div><label for="criterion-max-new" class="mb-1 block text-xs font-semibold text-slate-600">Maximum score</label><input id="criterion-max-new" type="number" name="max_score" value="100" min="0.01" step="0.01" required class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                    <div><label for="criterion-order-new" class="mb-1 block text-xs font-semibold text-slate-600">Order</label><input id="criterion-order-new" type="number" name="sort_order" value="0" min="0" class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                    <label class="inline-flex min-h-10 items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="is_required" value="1" checked class="rounded border-slate-300 text-orange-700"> Required evidence</label>
                    <label class="inline-flex min-h-10 items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-orange-700"> Active criterion</label>
                    <div class="sm:col-span-2 lg:col-span-6"><button class="min-h-10 rounded-md bg-orange-800 px-4 text-sm font-semibold text-white">Add criterion</button></div>
                </form>
                <div class="space-y-3">
                    @forelse($criteria as $criterion)
                        <form method="POST" action="{{ route('admin.accreditation.criteria.update', $criterion) }}" class="grid gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-2 lg:grid-cols-6">
                            @csrf @method('PATCH')
                            <div class="lg:col-span-2"><label for="criterion-name-{{ $criterion->id }}" class="mb-1 block text-xs font-semibold text-slate-600">Name</label><input id="criterion-name-{{ $criterion->id }}" name="name" value="{{ $criterion->name }}" required class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                            <div class="lg:col-span-2"><label for="criterion-description-{{ $criterion->id }}" class="mb-1 block text-xs font-semibold text-slate-600">Instructions</label><input id="criterion-description-{{ $criterion->id }}" name="description" value="{{ $criterion->description }}" class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                            <div><label for="criterion-weight-{{ $criterion->id }}" class="mb-1 block text-xs font-semibold text-slate-600">Weight</label><input id="criterion-weight-{{ $criterion->id }}" type="number" name="weight" value="{{ $criterion->weight }}" min="0.01" step="0.01" required class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                            <div><label for="criterion-max-{{ $criterion->id }}" class="mb-1 block text-xs font-semibold text-slate-600">Maximum</label><input id="criterion-max-{{ $criterion->id }}" type="number" name="max_score" value="{{ $criterion->max_score }}" min="0.01" step="0.01" required class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                            <div><label for="criterion-order-{{ $criterion->id }}" class="mb-1 block text-xs font-semibold text-slate-600">Order</label><input id="criterion-order-{{ $criterion->id }}" type="number" name="sort_order" value="{{ $criterion->sort_order }}" min="0" class="min-h-10 w-full rounded-md border-slate-300 text-sm"></div>
                            <label class="inline-flex min-h-10 items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="is_required" value="1" @checked($criterion->is_required) class="rounded border-slate-300 text-orange-700"> Required</label>
                            <label class="inline-flex min-h-10 items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="is_active" value="1" @checked($criterion->is_active) class="rounded border-slate-300 text-orange-700"> Active</label>
                            <div class="sm:col-span-2 lg:col-span-6"><button class="min-h-9 rounded-md border border-slate-300 px-3 text-sm font-semibold text-slate-700">Save criterion</button></div>
                        </form>
                    @empty
                        <p class="rounded-lg border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500">No criteria have been configured for this cycle.</p>
                    @endforelse
                </div>
            </section>
        @endif
    </div>
</x-app-layout>

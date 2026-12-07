<x-app-layout>
    <div class="mx-auto max-w-4xl space-y-6">
        <header>
            <a href="{{ route('accreditation.index') }}" class="text-sm font-semibold text-orange-900 underline underline-offset-2">&larr; Accreditation</a>
            <p class="mt-4 text-xs font-semibold uppercase tracking-wide text-orange-800">Evidence preparation</p>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">{{ $submission ? 'Update accreditation draft' : 'Prepare accreditation submission' }}</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $organization->name }} · {{ $cycle->name }} · {{ $cycle->school_year }}</p>
        </header>

        @if($errors->any())
            <div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                <p class="font-semibold">The submission could not be saved.</p>
                <ul class="mt-1 list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <div class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
            Save a draft at any time. Every item marked required must include evidence before submission. Allowed files: PDF, JPG, PNG, WebP, DOCX, and XLSX up to 10 MB.
        </div>

        <form method="POST" action="{{ route('accreditation.drafts.store', $cycle) }}" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <input type="hidden" name="organization_id" value="{{ $organization->id }}">
            @foreach($criteria as $criterion)
                @php
                    $item = $itemsByCriterion->get($criterion->id);
                    $requirementsInput = old('requirements.'.$criterion->id, []);
                @endphp
                <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="font-semibold text-slate-900">{{ $criterion->name }}</h2>
                            @if($criterion->description)<p class="mt-1 text-sm text-slate-600">{{ $criterion->description }}</p>@endif
                        </div>
                        <div class="flex gap-2 text-xs">
                            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-slate-700">Weight {{ number_format((float) $criterion->weight, 2) }}</span>
                            @if($criterion->is_required)<span class="rounded-full bg-rose-50 px-2.5 py-1 font-semibold text-rose-800">Required</span>@else<span class="rounded-full bg-slate-100 px-2.5 py-1 text-slate-600">Optional</span>@endif
                        </div>
                    </div>
                    <label for="notes-{{ $criterion->id }}" class="mb-1 mt-4 block text-sm font-medium text-slate-700">Organization notes</label>
                    <textarea id="notes-{{ $criterion->id }}" name="requirements[{{ $criterion->id }}][notes]" rows="3" maxlength="3000" class="w-full rounded-lg border-slate-300 text-sm focus:border-orange-600 focus:ring-orange-600" placeholder="Add context for this requirement, if helpful.">{{ $requirementsInput['notes'] ?? $item?->organization_notes }}</textarea>
                    <label for="evidence-{{ $criterion->id }}" class="mb-1 mt-3 block text-sm font-medium text-slate-700">Supporting evidence</label>
                    @if($item?->evidence_path)
                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-sm">
                            <a href="{{ route('accreditation.evidence', [$submission, $item]) }}" class="font-semibold text-orange-900 underline underline-offset-2">{{ $item->original_name ?? 'Existing evidence' }}</a>
                            <label class="inline-flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" name="requirements[{{ $criterion->id }}][remove_evidence]" value="1" class="rounded border-slate-300 text-orange-700"> Remove existing file</label>
                        </div>
                    @endif
                    <input id="evidence-{{ $criterion->id }}" type="file" name="requirements[{{ $criterion->id }}][evidence]" accept=".pdf,.jpg,.jpeg,.png,.webp,.docx,.xlsx" class="block w-full text-sm text-slate-700 file:mr-3 file:min-h-10 file:rounded-md file:border-0 file:bg-orange-50 file:px-3 file:font-semibold file:text-orange-900">
                    @if($errors->has('requirements.'.$criterion->id.'.evidence'))<p class="mt-1 text-xs text-rose-700">{{ $errors->first('requirements.'.$criterion->id.'.evidence') }}</p>@endif
                </section>
            @endforeach
            <div class="flex flex-wrap justify-between gap-3">
                @if($submission)<a href="{{ route('accreditation.show', $submission) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700">Cancel</a>@else<a href="{{ route('accreditation.index') }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700">Cancel</a>@endif
                <button type="submit" class="inline-flex min-h-11 items-center rounded-lg bg-orange-800 px-5 py-2 text-sm font-semibold text-white hover:bg-orange-900">Save draft</button>
            </div>
        </form>
    </div>
</x-app-layout>

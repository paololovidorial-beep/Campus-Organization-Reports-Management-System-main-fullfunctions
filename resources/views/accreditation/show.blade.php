<x-app-layout>
    <div class="mx-auto max-w-6xl space-y-6">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('accreditation.index') }}" class="text-sm font-semibold text-orange-900 underline underline-offset-2">&larr; Accreditation</a>
                <p class="mt-4 text-xs font-semibold uppercase tracking-wide text-orange-800">{{ $submission->cycle?->school_year }} · Version {{ $submission->version }}</p>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">{{ $submission->organization?->name ?? 'Organization' }}</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $submission->cycle?->name }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full border border-slate-200 bg-white px-3 py-1.5 text-sm font-semibold text-slate-800">{{ $submission->statusLabel() }}</span>
                @if($submission->outcomeLabel())<span class="rounded-full bg-emerald-50 px-3 py-1.5 text-sm font-semibold text-emerald-900">{{ $submission->outcomeLabel() }}</span>@endif
                @if($submission->score !== null)<span class="rounded-full bg-slate-100 px-3 py-1.5 text-sm font-semibold text-slate-800">{{ number_format((float) $submission->score, 2) }}%</span>@endif
            </div>
        </header>

        @if(session('status'))
            <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                <ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @if($submission->feedback)
            <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950"><strong>Reviewer feedback:</strong> {{ $submission->feedback }}</div>
        @endif

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-4 py-3"><h2 class="font-semibold text-slate-900">Requirement evidence and evaluation</h2></div>
            <div class="divide-y divide-slate-100">
                @forelse($submission->items as $item)
                    @php($criterion = $item->criterion_snapshot ?? [])
                    <article class="grid gap-3 px-4 py-4 sm:grid-cols-[1fr_auto] sm:px-5">
                        <div>
                            <h3 class="font-semibold text-slate-900">{{ $criterion['name'] ?? 'Accreditation item' }}</h3>
                            @if(!empty($criterion['description']))<p class="mt-1 text-sm text-slate-600">{{ $criterion['description'] }}</p>@endif
                            @if($item->organization_notes)<p class="mt-2 whitespace-pre-line text-sm text-slate-700">{{ $item->organization_notes }}</p>@endif
                            @if($item->evidence_path)
                                <a href="{{ route('accreditation.evidence', [$submission, $item]) }}" class="mt-2 inline-flex min-h-9 items-center rounded-md bg-slate-100 px-3 text-sm font-medium text-orange-900 underline underline-offset-2">{{ $item->original_name ?? 'Download evidence' }}</a>
                            @else
                                <p class="mt-2 text-xs font-medium text-slate-500">No evidence file attached</p>
                            @endif
                        </div>
                        <div class="text-left text-sm sm:min-w-40 sm:text-right">
                            <p class="font-medium text-slate-700">Weight {{ number_format((float) ($criterion['weight'] ?? 0), 2) }}</p>
                            @if($item->score !== null)
                                <p class="mt-1 font-semibold text-slate-900">OSDW final score {{ number_format((float) $item->score, 2) }} / {{ number_format((float) ($criterion['max_score'] ?? 0), 2) }}</p>
                            @endif
                            @if($item->college_score !== null)<p class="mt-1 text-xs text-slate-600">Dean score {{ number_format((float) $item->college_score, 2) }} / {{ number_format((float) ($criterion['max_score'] ?? 0), 2) }}</p>@endif
                            @if($item->evaluator_remarks)<p class="mt-1 text-xs text-slate-600">{{ $item->evaluator_remarks }}</p>@endif
                            @if($item->college_evaluator_remarks)<p class="mt-1 text-xs text-slate-600">Dean remarks: {{ $item->college_evaluator_remarks }}</p>@endif
                        </div>
                    </article>
                @empty
                    <p class="px-4 py-8 text-center text-sm text-slate-500">No requirement items were recorded.</p>
                @endforelse
            </div>
        </section>

        @if($canEdit)
            <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div>
                    <h2 class="font-semibold text-slate-900">Secretary actions</h2>
                    <p class="mt-1 text-sm text-slate-600">Save changes as a draft before sending this version into review.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('accreditation.edit', $submission) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700">Edit / continue draft</a>
                    @if($submission->status === \App\Models\AccreditationSubmission::STATUS_DRAFT)
                        <form method="POST" action="{{ route('accreditation.submit', $submission) }}" onsubmit="return confirm('Submit this accreditation version for Adviser review?');">
                            @csrf
                            <button type="submit" class="min-h-11 rounded-lg bg-orange-800 px-4 text-sm font-semibold text-white hover:bg-orange-900">Submit for review</button>
                        </form>
                    @endif
                </div>
            </section>
        @endif

        @if($canReview)
            <section class="rounded-xl border border-orange-200 bg-white p-4 shadow-sm sm:p-5">
                <h2 class="font-semibold text-slate-900">Review this submission</h2>
                <p class="mt-1 text-sm text-slate-600">
                    @if($submission->review_stage === \App\Models\AccreditationSubmission::STAGE_ADVISER)
                        Endorse for college evaluation or return for revision.
                    @elseif($submission->review_stage === \App\Models\AccreditationSubmission::STAGE_DEAN)
                        Score every criterion for the college evaluation, then endorse or return.
                    @else
                        Confirm or adjust criterion scores, then finalize the institutional result or return.
                    @endif
                </p>
                <form method="POST" action="{{ route('accreditation.review', $submission) }}" class="mt-4 space-y-4">
                    @csrf
                    @if($submission->review_stage !== \App\Models\AccreditationSubmission::STAGE_ADVISER)
                        <div class="space-y-3">
                            @foreach($submission->items as $item)
                                @php($criterion = $item->criterion_snapshot ?? [])
                                @php($isFinalEvaluation = $submission->review_stage === \App\Models\AccreditationSubmission::STAGE_OSDW_HEAD)
                                @php($scoreValue = $isFinalEvaluation ? ($item->score ?? $item->college_score) : $item->college_score)
                                @php($criterionRemark = $isFinalEvaluation ? $item->evaluator_remarks : $item->college_evaluator_remarks)
                                <div class="grid gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-[1fr_10rem]">
                                    <div><p class="font-medium text-slate-800">{{ $criterion['name'] ?? 'Criterion' }}</p><p class="text-xs text-slate-500">Maximum {{ number_format((float) ($criterion['max_score'] ?? 0), 2) }} · Weight {{ number_format((float) ($criterion['weight'] ?? 0), 2) }}</p></div>
                                    <div>
                                        <label for="score-{{ $item->id }}" class="mb-1 block text-xs font-medium text-slate-600">{{ $isFinalEvaluation ? 'Final OSDW score' : 'College score' }}</label>
                                        <input id="score-{{ $item->id }}" name="scores[{{ $item->id }}]" type="number" min="0" max="{{ $criterion['max_score'] ?? 100 }}" step="0.01" value="{{ old('scores.'.$item->id, $scoreValue) }}" class="min-h-10 w-full rounded-md border-slate-300 text-sm">
                                        <label for="criterion-remarks-{{ $item->id }}" class="sr-only">Criterion remarks</label>
                                        <input id="criterion-remarks-{{ $item->id }}" name="criterion_remarks[{{ $item->id }}]" value="{{ old('criterion_remarks.'.$item->id, $criterionRemark) }}" maxlength="2000" placeholder="Criterion remarks" class="mt-2 min-h-10 w-full rounded-md border-slate-300 text-sm">
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <div>
                        <label for="review-remarks" class="mb-1 block text-sm font-medium text-slate-700">Overall review remarks</label>
                        <textarea id="review-remarks" name="remarks" rows="3" maxlength="4000" class="w-full rounded-lg border-slate-300 text-sm" placeholder="Provide feedback or context for the organization.">{{ old('remarks') }}</textarea>
                    </div>
                    <div class="flex flex-wrap justify-end gap-2">
                        <button name="decision" value="return" class="min-h-11 rounded-lg border border-amber-300 bg-amber-50 px-4 text-sm font-semibold text-amber-900">Return for revision</button>
                        @if($submission->review_stage === \App\Models\AccreditationSubmission::STAGE_OSDW_HEAD)
                            <button name="decision" value="finalize" class="min-h-11 rounded-lg bg-orange-800 px-4 text-sm font-semibold text-white hover:bg-orange-900">Finalize evaluation</button>
                        @else
                            <button name="decision" value="endorse" class="min-h-11 rounded-lg bg-orange-800 px-4 text-sm font-semibold text-white hover:bg-orange-900">Endorse to next stage</button>
                        @endif
                    </div>
                </form>
            </section>
        @endif

        <section class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="font-semibold text-slate-900">Version history</h2>
                <ul class="mt-3 space-y-2">
                    @foreach($versions as $version)
                        <li class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2 text-sm">
                            <span>Version {{ $version->version }} · {{ $version->statusLabel() }}{{ $version->is_current ? ' · current' : '' }}</span>
                            <a href="{{ route('accreditation.show', $version) }}" class="font-semibold text-orange-900 underline">Open</a>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="font-semibold text-slate-900">Decision history</h2>
                <ol class="mt-3 space-y-3">
                    @forelse($submission->events as $event)
                        <li class="border-l-2 border-orange-300 pl-3">
                            <p class="text-sm font-medium text-slate-800">{{ str($event->action)->replace('_', ' ')->title() }} <span class="font-normal text-slate-500">by {{ $event->user?->name ?? 'Former reviewer' }}</span></p>
                            <p class="mt-0.5 text-xs text-slate-600">{{ $event->remarks }}</p>
                            <time class="mt-1 block text-xs text-slate-500">{{ $event->created_at?->format('M j, Y g:i A') }}</time>
                        </li>
                    @empty
                        <li class="text-sm text-slate-500">No review events recorded.</li>
                    @endforelse
                </ol>
            </div>
        </section>
    </div>
</x-app-layout>

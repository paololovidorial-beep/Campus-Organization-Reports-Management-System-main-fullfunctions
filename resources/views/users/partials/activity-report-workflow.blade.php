@php
    $currentReportSubmission = $activityReport->currentWorkflowSubmission;
    $reportStageLabels = [
        \App\Models\WorkflowSubmission::STAGE_ADVISER => 'Adviser',
        \App\Models\WorkflowSubmission::STAGE_DEAN => 'Dean',
        \App\Models\WorkflowSubmission::STAGE_OSDW_HEAD => 'OSDW Head',
        \App\Models\WorkflowSubmission::STAGE_SECRETARY_REVISION => 'Secretary revision',
    ];
@endphp

<section class="rounded-xl border border-emerald-200 bg-white p-4 shadow-sm">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-sm font-bold text-slate-900">Accomplishment report review</h2>
            <p class="mt-1 text-sm text-slate-700">Status: {{ $activityReport->reviewStatusLabel() }}</p>
            @if($activityReport->feedback)
                <p class="mt-2 whitespace-pre-wrap rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">{{ $activityReport->feedback }}</p>
            @endif
        </div>
        @if($currentReportSubmission)
            <div class="text-right text-xs text-slate-600">
                <p>Version {{ $currentReportSubmission->version }}</p>
                <p>{{ $reportStageLabels[$currentReportSubmission->review_stage] ?? ucfirst(str_replace('_', ' ', $currentReportSubmission->review_stage ?? '')) }} stage</p>
            </div>
        @endif
    </div>

    @if($canReviewReport && $currentReportSubmission)
        <div class="mt-4 flex flex-wrap items-end gap-3 border-t border-slate-200 pt-4">
            @if(!auth()->user()->isAdmin())
                <form method="POST" action="{{ route('activity-reports.review', $activityReport) }}">
                    @csrf
                    <input type="hidden" name="decision" value="endorse">
                    <button type="submit" class="min-h-10 rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Endorse to next reviewer</button>
                </form>
            @else
                <form method="POST" action="{{ route('activity-reports.review', $activityReport) }}" data-confirm data-confirm-title="Accept accomplishment report?" data-confirm-message="This records final OSDW acceptance of the report." data-confirm-label="Accept Report" data-confirm-variant="primary">
                    @csrf
                    <input type="hidden" name="decision" value="approve">
                    <button type="submit" class="min-h-10 rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Accept report</button>
                </form>
                <form method="POST" action="{{ route('activity-reports.review', $activityReport) }}" class="flex flex-wrap items-end gap-2" data-confirm data-confirm-title="Reject accomplishment report?" data-confirm-message="This is a final rejection. Add the reason for the organization." data-confirm-label="Reject Report" data-confirm-variant="danger">
                    @csrf
                    <input type="hidden" name="decision" value="reject">
                    <label class="sr-only" for="report-reject-remarks-{{ $activityReport->id }}">Rejection reason</label>
                    <input id="report-reject-remarks-{{ $activityReport->id }}" name="remarks" required minlength="10" maxlength="5000" class="min-w-64 rounded-md border-slate-300 text-sm" placeholder="Reason for rejection">
                    <button type="submit" class="min-h-10 rounded-md bg-rose-700 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-800">Reject</button>
                </form>
            @endif
            <form method="POST" action="{{ route('activity-reports.review', $activityReport) }}" class="flex flex-wrap items-end gap-2" data-confirm data-confirm-title="Return accomplishment report?" data-confirm-message="The organization will receive your remarks and can revise and resubmit." data-confirm-label="Return for Revision" data-confirm-variant="warning">
                @csrf
                <input type="hidden" name="decision" value="return">
                <label class="sr-only" for="report-return-remarks-{{ $activityReport->id }}">Revision remarks</label>
                <input id="report-return-remarks-{{ $activityReport->id }}" name="remarks" required minlength="10" maxlength="5000" class="min-w-64 rounded-md border-slate-300 text-sm" placeholder="Required revision remarks">
                <button type="submit" class="min-h-10 rounded-md border border-amber-600 bg-white px-4 py-2 text-sm font-semibold text-amber-800 hover:bg-amber-50">Return for Revision</button>
            </form>
        </div>
    @endif

    @if($activityReport->workflowSubmissions->isNotEmpty())
        <ol class="mt-4 space-y-3 border-t border-slate-200 pt-4">
            @foreach($activityReport->workflowSubmissions as $submission)
                <li class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-semibold text-slate-800">Version {{ $submission->version }}</p>
                        <x-status-pill :status="ucfirst(str_replace('_', ' ', $submission->status))" />
                    </div>
                    <p class="mt-1 text-xs text-slate-600">
                        Submitted {{ $submission->submitted_at?->format('M d, Y h:i A') ?? '—' }}
                        @if($submission->review_stage)
                            · {{ $reportStageLabels[$submission->review_stage] ?? ucfirst(str_replace('_', ' ', $submission->review_stage)) }} stage
                        @endif
                    </p>
                    @if($submission->events->isNotEmpty())
                        <ul class="mt-2 space-y-1 border-t border-slate-200 pt-2">
                            @foreach($submission->events as $event)
                                <li class="text-xs text-slate-600">
                                    <span class="font-medium">{{ $event->user?->name ?? 'System' }}</span>
                                    · {{ $event->description }}
                                    · {{ $event->created_at?->format('M d, Y h:i A') }}
                                    @if(data_get($event->metadata, 'remarks'))
                                        <span class="block whitespace-pre-wrap pl-2 text-slate-700">{{ data_get($event->metadata, 'remarks') }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</section>

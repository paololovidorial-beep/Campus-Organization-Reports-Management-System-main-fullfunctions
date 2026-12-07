@php
    $currentSubmission = $activityRequest->currentWorkflowSubmission;
    $stageLabels = [
        \App\Models\WorkflowSubmission::STAGE_ADVISER => 'Adviser',
        \App\Models\WorkflowSubmission::STAGE_DEAN => 'Dean',
        \App\Models\WorkflowSubmission::STAGE_OSDW_HEAD => 'OSDW Head',
        \App\Models\WorkflowSubmission::STAGE_SECRETARY_REVISION => 'Secretary revision',
    ];
    $cancelAvailable = $canCancel
        && ! in_array($activityRequest->status, [
            \App\Models\ActivityRequest::STATUS_APPROVED,
            \App\Models\ActivityRequest::STATUS_REJECTED,
            \App\Models\ActivityRequest::STATUS_CANCELLED,
            'archived',
        ], true)
        && ! filled($activityRequest->communication_letter);
@endphp

@if($canReview || $canEdit || $cancelAvailable)
    <section class="rounded-xl border border-sky-200 bg-sky-50 p-4">
        <h2 class="text-sm font-bold text-slate-900">Activity request actions</h2>
        <div class="mt-3 flex flex-wrap gap-2">
            @if($canEdit)
                <a href="{{ route('activity-requests.edit', $activityRequest) }}" class="rounded-md bg-amber-700 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-800">Revise and resubmit</a>
            @endif
            @if($cancelAvailable)
                <form method="POST" action="{{ route('activity-requests.cancel', $activityRequest) }}" data-confirm data-confirm-title="Cancel activity request?" data-confirm-message="This releases the planned activity and its venue reservation." data-confirm-label="Cancel Request" data-confirm-variant="warning">
                    @csrf
                    <button type="submit" class="rounded-md border border-rose-300 bg-white px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Cancel Request</button>
                </form>
            @endif
        </div>

        @if($canReview && $currentSubmission)
            <div class="mt-4 border-t border-sky-200 pt-4">
                <p class="text-sm font-semibold text-slate-800">
                    Review stage: {{ $stageLabels[$currentSubmission->review_stage] ?? ucfirst(str_replace('_', ' ', $currentSubmission->review_stage ?? '')) }}
                </p>
                <div class="mt-3 flex flex-wrap gap-2">
                    @if(!auth()->user()->isAdmin())
                        <form method="POST" action="{{ route('activity-requests.review', $activityRequest) }}">
                            @csrf
                            <input type="hidden" name="decision" value="endorse">
                            <button type="submit" class="rounded-md bg-emerald-700 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Endorse to next reviewer</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('activity-requests.review', $activityRequest) }}" data-confirm data-confirm-title="Approve activity request?" data-confirm-message="This records final OSDW authorization for the activity." data-confirm-label="Approve" data-confirm-variant="primary">
                            @csrf
                            <input type="hidden" name="decision" value="approve">
                            <button type="submit" class="rounded-md bg-emerald-700 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Final Approve</button>
                        </form>
                        <form method="POST" action="{{ route('activity-requests.review', $activityRequest) }}" class="flex flex-wrap items-end gap-2" data-confirm data-confirm-title="Reject activity request?" data-confirm-message="This is a final rejection. Add the reason for the organization." data-confirm-label="Reject" data-confirm-variant="danger">
                            @csrf
                            <input type="hidden" name="decision" value="reject">
                            <label class="sr-only" for="activity-reject-remarks-{{ $activityRequest->id }}">Rejection reason</label>
                            <input id="activity-reject-remarks-{{ $activityRequest->id }}" name="remarks" required maxlength="5000" class="min-w-64 rounded-md border-slate-300 text-sm" placeholder="Reason for rejection">
                            <button type="submit" class="rounded-md bg-rose-700 px-3 py-2 text-sm font-semibold text-white hover:bg-rose-800">Reject</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('activity-requests.review', $activityRequest) }}" class="flex flex-wrap items-end gap-2" data-confirm data-confirm-title="Return activity request?" data-confirm-message="The organization will receive these remarks and can revise and resubmit." data-confirm-label="Return for Revision" data-confirm-variant="warning">
                        @csrf
                        <input type="hidden" name="decision" value="return">
                        <label class="sr-only" for="activity-return-remarks-{{ $activityRequest->id }}">Revision remarks</label>
                        <input id="activity-return-remarks-{{ $activityRequest->id }}" name="remarks" required maxlength="5000" class="min-w-64 rounded-md border-slate-300 text-sm" placeholder="Required revision remarks">
                        <button type="submit" class="rounded-md border border-amber-600 bg-white px-3 py-2 text-sm font-semibold text-amber-800 hover:bg-amber-50">Return for Revision</button>
                    </form>
                </div>
            </div>
        @endif
    </section>
@endif

@if($activityRequest->workflowSubmissions->isNotEmpty())
    <section class="rounded-xl border border-slate-200 bg-white p-4">
        <h2 class="text-sm font-bold text-slate-900">Approval history</h2>
        <ol class="mt-3 space-y-3">
            @foreach($activityRequest->workflowSubmissions as $submission)
                <li class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-semibold text-slate-800">Version {{ $submission->version }}</p>
                        <x-status-pill :status="ucfirst(str_replace('_', ' ', $submission->status))" />
                    </div>
                    <p class="mt-1 text-xs text-slate-600">
                        Submitted {{ $submission->submitted_at?->format('M d, Y h:i A') ?? '—' }}
                        @if($submission->review_stage)
                            · {{ $stageLabels[$submission->review_stage] ?? ucfirst(str_replace('_', ' ', $submission->review_stage)) }} stage
                        @endif
                        @if($submission->reviewer)
                            · Reviewed by {{ $submission->reviewer->name }}
                        @endif
                    </p>
                    @if($submission->approval_remarks)
                        <p class="mt-2 whitespace-pre-wrap text-sm text-slate-700">{{ $submission->approval_remarks }}</p>
                    @endif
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
    </section>
@endif

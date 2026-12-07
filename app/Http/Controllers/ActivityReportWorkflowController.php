<?php

namespace App\Http\Controllers;

use App\Models\ActivityReport;
use App\Models\ActivityRequest;
use App\Models\WorkflowSubmission;
use App\Services\ActivityReportWorkflowService;
use App\Services\OrganizationAccessService;
use Illuminate\Http\Request;

class ActivityReportWorkflowController extends Controller
{
    public function index(Request $request, OrganizationAccessService $access)
    {
        $user = $request->user();
        $stage = match (true) {
            $user->isAdviser() => WorkflowSubmission::STAGE_ADVISER,
            $user->isDean() => WorkflowSubmission::STAGE_DEAN,
            $user->isAdmin() => WorkflowSubmission::STAGE_OSDW_HEAD,
            default => abort(403),
        };

        $activityRequests = $access->activityRequestsFor($user)
            ->whereHas('report.currentWorkflowSubmission', function ($query) use ($stage): void {
                $query->where('review_stage', $stage)
                    ->whereIn('status', [
                        WorkflowSubmission::STATUS_SUBMITTED,
                        WorkflowSubmission::STATUS_UNDER_REVIEW,
                    ]);
            })
            ->with([
                'user.organization',
                'report.photos',
                'report.currentWorkflowSubmission',
            ])
            ->latest()
            ->paginate(15);

        return view('activity-reports.review.index', compact('activityRequests', 'stage'));
    }

    public function review(
        Request $request,
        ActivityReport $activityReport,
        ActivityReportWorkflowService $workflow
    ) {
        $this->authorize('review', $activityReport);

        $allowedDecisions = $request->user()->isAdmin()
            ? ['approve', 'reject', 'return']
            : ['endorse', 'return'];
        $validated = $request->validate([
            'decision' => ['required', 'string', 'in:' . implode(',', $allowedDecisions)],
            'remarks' => [
                in_array($request->input('decision'), ['return', 'reject'], true) ? 'required' : 'nullable',
                'string',
                'min:10',
                'max:5000',
            ],
        ], [
            'remarks.required' => 'Add remarks explaining why this accomplishment report is being returned or rejected.',
            'remarks.min' => 'Please provide at least 10 characters of review remarks.',
        ]);

        $workflow->review(
            $activityReport,
            $request->user(),
            $validated['decision'],
            $validated['remarks'] ?? null
        );

        $activityRequest = ActivityRequest::findOrFail($activityReport->activity_request_id);

        return redirect()->route('activity-requests.show', $activityRequest)
            ->with('success', match ($validated['decision']) {
                'endorse' => 'Accomplishment report endorsed and forwarded to the next reviewer.',
                'approve' => 'Accomplishment report accepted.',
                'reject' => 'Accomplishment report rejected.',
                default => 'Accomplishment report returned to the Secretary for revision.',
            });
    }
}

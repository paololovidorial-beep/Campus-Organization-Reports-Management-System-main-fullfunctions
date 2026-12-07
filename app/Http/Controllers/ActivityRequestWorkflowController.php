<?php

namespace App\Http\Controllers;

use App\Models\ActivityRequest;
use App\Models\WorkflowSubmission;
use App\Services\ActivityRequestWorkflowService;
use App\Services\OrganizationAccessService;
use Illuminate\Http\Request;

class ActivityRequestWorkflowController extends Controller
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
            ->whereHas('currentWorkflowSubmission', function ($query) use ($stage): void {
                $query->where('review_stage', $stage)
                    ->whereIn('status', [
                        WorkflowSubmission::STATUS_SUBMITTED,
                        WorkflowSubmission::STATUS_UNDER_REVIEW,
                    ]);
            })
            ->with(['user.organization', 'gpoa', 'currentWorkflowSubmission'])
            ->latest()
            ->paginate(15);

        return view('activity-requests.review.index', compact('activityRequests', 'stage'));
    }

    public function review(
        Request $request,
        ActivityRequest $activityRequest,
        ActivityRequestWorkflowService $workflow
    ) {
        $this->authorize('review', $activityRequest);

        $allowedDecisions = $request->user()->isAdmin()
            ? ['approve', 'reject', 'return']
            : ['endorse', 'return'];
        $validated = $request->validate([
            'decision' => ['required', 'string', 'in:' . implode(',', $allowedDecisions)],
            'remarks' => [
                in_array($request->input('decision'), ['return', 'reject'], true) ? 'required' : 'nullable',
                'string',
                'max:5000',
            ],
        ], [
            'remarks.required' => 'Add remarks explaining why this activity request is being returned or rejected.',
        ]);

        $workflow->review(
            $activityRequest,
            $request->user(),
            $validated['decision'],
            $validated['remarks'] ?? null
        );

        return redirect()->route('activity-requests.show', $activityRequest)
            ->with('success', match ($validated['decision']) {
                'endorse' => 'Activity request endorsed and forwarded to the next reviewer.',
                'approve' => 'Activity request approved.',
                'reject' => 'Activity request rejected.',
                default => 'Activity request returned to the Secretary for revision.',
            });
    }
}

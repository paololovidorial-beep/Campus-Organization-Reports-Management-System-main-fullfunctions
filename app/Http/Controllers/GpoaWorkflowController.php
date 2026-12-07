<?php

namespace App\Http\Controllers;

use App\Models\Gpoa;
use App\Models\OrganizationWorkflow;
use App\Models\WorkflowSubmission;
use App\Services\OrganizationAccessService;
use App\Services\GpoaWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class GpoaWorkflowController extends Controller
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

        $gpoas = $access->gpoasFor($user)
            ->whereHas('currentWorkflowSubmission', function ($query) use ($stage): void {
                $query->where('review_stage', $stage)
                    ->whereIn('status', [
                        WorkflowSubmission::STATUS_SUBMITTED,
                        WorkflowSubmission::STATUS_UNDER_REVIEW,
                    ]);
            })
            ->with(['user.organization', 'currentWorkflowSubmission'])
            ->withCount('activities')
            ->latest()
            ->paginate(15);

        return view('gpoa.review.index', compact('gpoas', 'stage'));
    }

    public function review(Request $request, Gpoa $gpoa, GpoaWorkflowService $workflow)
    {
        $this->authorize('review', $gpoa);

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
            'remarks.required' => 'Add remarks explaining why this GPOA is being returned or rejected.',
        ]);

        $workflow->review($gpoa, $request->user(), $validated['decision'], $validated['remarks'] ?? null);

        return redirect()->route('gpoa.show', $gpoa)
            ->with('success', match ($validated['decision']) {
                'endorse' => 'GPOA endorsed and forwarded to the next reviewer.',
                'approve' => 'GPOA approved.',
                'reject' => 'GPOA rejected.',
                default => 'GPOA returned to the Secretary for revision.',
            });
    }

    public function historyDocument(Gpoa $gpoa, WorkflowSubmission $submission)
    {
        $this->authorize('view', $gpoa);
        abort_unless(
            $submission->gpoa_id === $gpoa->id
                && $submission->document_type === OrganizationWorkflow::DOC_GPOA
                && filled($submission->file_path),
            404
        );

        foreach (['private', 'public'] as $diskName) {
            $disk = Storage::disk($diskName);
            if ($disk->exists($submission->file_path)) {
                return $disk->response($submission->file_path, basename($submission->file_path), [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline',
                ]);
            }
        }

        abort(404, 'GPOA document not found.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AccreditationCriterion;
use App\Models\AccreditationCycle;
use App\Models\AccreditationItem;
use App\Models\AccreditationSubmission;
use App\Models\College;
use App\Models\CollegeDeanAssignment;
use App\Models\Organization;
use App\Models\OrganizationCollegeAssignment;
use App\Models\User;
use App\Rules\ValidateDocumentContent;
use App\Services\AccreditationWorkflowService;
use App\Services\OrganizationAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class AccreditationController extends Controller
{
    public function index(Request $request, OrganizationAccessService $access)
    {
        $this->authorize('viewAny', AccreditationSubmission::class);
        $organizations = $access->organizationsFor($request->user())
            ->with('collegeRecord')
            ->orderBy('name')
            ->get();
        $organizationIds = $organizations->modelKeys();
        $submissions = AccreditationSubmission::query()
            ->whereIn('organization_id', $organizationIds)
            ->with(['cycle', 'organization'])
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();
        $cycles = AccreditationCycle::query()
            ->withCount(['submissions as completed_count' => fn ($query) => $query
                ->where('is_current', true)
                ->whereIn('status', [AccreditationSubmission::STATUS_APPROVED, AccreditationSubmission::STATUS_REJECTED])])
            ->orderByDesc('school_year')
            ->get();

        return view('accreditation.index', compact('organizations', 'submissions', 'cycles'));
    }

    public function prepare(Request $request, AccreditationCycle $cycle, OrganizationAccessService $access)
    {
        abort_unless($request->user()->isSecretary(), 403);
        $validated = $request->validate([
            'organization_id' => ['required', 'integer'],
        ]);
        $organization = $access->organizationsFor($request->user())
            ->whereKey($validated['organization_id'])
            ->firstOrFail();
        $existing = AccreditationSubmission::query()
            ->where('accreditation_cycle_id', $cycle->id)
            ->where('organization_id', $organization->id)
            ->orderByDesc('version')
            ->first();

        if ($existing) {
            return redirect()->route('accreditation.show', $existing);
        }

        if (! $cycle->isAcceptingSubmissions()) {
            return redirect()->route('accreditation.index')
                ->withErrors(['cycle' => 'This accreditation cycle is not currently accepting submissions.']);
        }

        $criteria = $cycle->activeCriteria()->get();
        if ($criteria->isEmpty()) {
            return redirect()->route('accreditation.index')
                ->withErrors(['cycle' => 'This cycle has no active requirements yet.']);
        }

        return view('accreditation.form', [
            'cycle' => $cycle,
            'organization' => $organization,
            'submission' => null,
            'itemsByCriterion' => collect(),
            'criteria' => $criteria,
        ]);
    }

    public function saveDraft(
        Request $request,
        AccreditationCycle $cycle,
        AccreditationWorkflowService $workflow
    ) {
        abort_unless($request->user()->isSecretary(), 403);
        $validated = $request->validate([
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'requirements' => ['nullable', 'array'],
            'requirements.*.notes' => ['nullable', 'string', 'max:3000'],
            'requirements.*.remove_evidence' => ['nullable', 'boolean'],
            'requirements.*.evidence' => [
                'nullable',
                'file',
                'mimes:pdf,jpg,jpeg,png,webp,docx,xlsx',
                'max:10240',
                new ValidateDocumentContent(['pdf', 'jpg', 'jpeg', 'png', 'webp', 'docx', 'xlsx']),
            ],
        ], [], [
            'requirements.*.evidence' => 'accreditation evidence',
        ]);

        abort_unless(
            app(OrganizationAccessService::class)->canAccess($request->user(), (int) $validated['organization_id']),
            403
        );
        $criterionIds = $cycle->activeCriteria()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $submittedRequirementIds = array_map('intval', array_keys($validated['requirements'] ?? []));
        if (array_diff($submittedRequirementIds, $criterionIds) !== []) {
            throw ValidationException::withMessages([
                'requirements' => 'The submission contains a requirement that does not belong to this cycle.',
            ]);
        }

        $uploadedPaths = [];
        $evidence = [];
        try {
            foreach ($request->file('requirements', []) as $criterionId => $input) {
                $upload = $input['evidence'] ?? null;
                if (! $upload) {
                    continue;
                }

                $path = $upload->store(
                    'accreditation/evidence/' . (int) $validated['organization_id'] . '/' . $cycle->id,
                    'private'
                );
                if (! $path) {
                    throw new RuntimeException('An accreditation evidence file could not be stored.');
                }

                $uploadedPaths[] = $path;
                $evidence[(int) $criterionId] = [
                    'path' => $path,
                    'original_name' => $upload->getClientOriginalName(),
                    'mime_type' => $upload->getMimeType(),
                    'file_size' => $upload->getSize(),
                ];
            }

            $submission = $workflow->saveDraft(
                $request->user(),
                $cycle,
                (int) $validated['organization_id'],
                $validated['requirements'] ?? [],
                $evidence
            );
        } catch (Throwable $exception) {
            foreach ($uploadedPaths as $path) {
                Storage::disk('private')->delete($path);
            }

            throw $exception;
        }

        return redirect()->route('accreditation.show', $submission)
            ->with('status', 'Accreditation draft saved.');
    }

    public function show(AccreditationSubmission $submission)
    {
        $this->authorize('view', $submission);
        $submission->load([
            'cycle',
            'organization.collegeRecord',
            'items',
            'events.user',
        ]);
        $versions = AccreditationSubmission::query()
            ->where('accreditation_cycle_id', $submission->accreditation_cycle_id)
            ->where('organization_id', $submission->organization_id)
            ->orderByDesc('version')
            ->get();
        $canEdit = auth()->user()->can('update', $submission);
        $canReview = auth()->user()->can('review', $submission);

        return view('accreditation.show', compact('submission', 'versions', 'canEdit', 'canReview'));
    }

    public function edit(AccreditationSubmission $submission)
    {
        $this->authorize('update', $submission);
        $submission->load(['cycle', 'organization', 'items']);
        $itemsByCriterion = $submission->items->keyBy('accreditation_criterion_id');
        $criteria = $submission->cycle->activeCriteria()->get();

        return view('accreditation.form', [
            'cycle' => $submission->cycle,
            'organization' => $submission->organization,
            'submission' => $submission,
            'itemsByCriterion' => $itemsByCriterion,
            'criteria' => $criteria,
        ]);
    }

    public function submit(Request $request, AccreditationSubmission $submission, AccreditationWorkflowService $workflow)
    {
        $this->authorize('submit', $submission);
        $submitted = $workflow->submit($submission, $request->user());

        return redirect()->route('accreditation.show', $submitted)
            ->with('status', 'Accreditation evidence submitted for Adviser review.');
    }

    public function reviewQueue(Request $request, OrganizationAccessService $access)
    {
        abort_unless(
            $request->user()->isAdmin() || $request->user()->isDean() || $request->user()->isAdviser(),
            403
        );
        $query = AccreditationSubmission::query()
            ->where('is_current', true)
            ->whereIn('status', [
                AccreditationSubmission::STATUS_SUBMITTED,
                AccreditationSubmission::STATUS_UNDER_REVIEW,
            ])
            ->where('review_stage', $this->stageFor($request->user()))
            ->with(['cycle', 'organization.collegeRecord'])
            ->orderBy('submitted_at');

        if (! $request->user()->isAdmin()) {
            $query->whereIn('organization_id', $access->organizationIds($request->user()));
        }

        $submissions = $query->paginate(20)->withQueryString();

        return view('accreditation.review.index', compact('submissions'));
    }

    public function review(
        Request $request,
        AccreditationSubmission $submission,
        AccreditationWorkflowService $workflow
    ) {
        $this->authorize('review', $submission);
        $isOdsw = $submission->review_stage === AccreditationSubmission::STAGE_OSDW_HEAD;
        $validated = $request->validate([
            'decision' => ['required', 'in:endorse,return,finalize'],
            'remarks' => ['nullable', 'required_if:decision,return', 'string', 'max:4000'],
            'scores' => ['nullable', 'array'],
            'scores.*' => ['nullable', 'numeric', 'min:0'],
            'criterion_remarks' => ['nullable', 'array'],
            'criterion_remarks.*' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validated['decision'] === 'finalize' && ! $isOdsw) {
            throw ValidationException::withMessages([
                'decision' => 'Only the OSDW Head can finalize the accreditation evaluation.',
            ]);
        }
        if ($validated['decision'] === 'endorse' && $isOdsw) {
            throw ValidationException::withMessages([
                'decision' => 'The OSDW Head must finalize or return this evaluation.',
            ]);
        }

        $reviewed = $workflow->review(
            $submission,
            $request->user(),
            $validated['decision'],
            $validated['remarks'] ?? null,
            $validated['scores'] ?? [],
            $validated['criterion_remarks'] ?? []
        );

        return redirect()->route('accreditation.show', $reviewed)
            ->with('status', 'Accreditation review recorded.');
    }

    public function evidence(AccreditationSubmission $submission, AccreditationItem $item)
    {
        $this->authorize('view', $submission);
        abort_unless((int) $item->accreditation_submission_id === (int) $submission->id, 404);
        abort_unless(filled($item->evidence_path) && Storage::disk('private')->exists($item->evidence_path), 404);

        return Storage::disk('private')->download(
            $item->evidence_path,
            $item->original_name ?: 'accreditation-evidence'
        );
    }

    public function adminIndex(Request $request)
    {
        $cycles = AccreditationCycle::query()
            ->withCount('criteria')
            ->withCount('submissions')
            ->orderByDesc('school_year')
            ->get();
        $selectedId = $request->query('cycle_id');
        $cycle = $selectedId
            ? AccreditationCycle::query()->findOrFail($selectedId)
            : $cycles->first();

        return view('admin.accreditation.index', [
            'cycles' => $cycles,
            'cycle' => $cycle,
            'criteria' => $cycle?->criteria()->get() ?? collect(),
        ]);
    }

    public function storeCycle(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'school_year' => ['required', 'string', 'max:20', 'unique:accreditation_cycles,school_year'],
            'opens_at' => ['nullable', 'date'],
            'deadline_at' => ['nullable', 'date', 'after_or_equal:opens_at'],
            'accredited_score' => ['required', 'numeric', 'gt:0', 'lte:100'],
            'conditional_score' => ['required', 'numeric', 'gt:0', 'lte:100'],
        ]);
        $this->validateThresholds($validated);

        $cycle = AccreditationCycle::create([
            ...$validated,
            'status' => AccreditationCycle::STATUS_DRAFT,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('admin.accreditation.index', ['cycle_id' => $cycle->id])
            ->with('status', 'Accreditation cycle created. Add its criteria before opening submissions.');
    }

    public function updateCycle(Request $request, AccreditationCycle $cycle)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'school_year' => ['required', 'string', 'max:20', 'unique:accreditation_cycles,school_year,' . $cycle->id],
            'opens_at' => ['nullable', 'date'],
            'deadline_at' => ['nullable', 'date', 'after_or_equal:opens_at'],
            'status' => ['required', 'in:draft,open,closed'],
            'accredited_score' => ['required', 'numeric', 'gt:0', 'lte:100'],
            'conditional_score' => ['required', 'numeric', 'gt:0', 'lte:100'],
        ]);
        $this->validateThresholds($validated);

        if ($cycle->submissions()->exists()
            && ($cycle->school_year !== $validated['school_year'] || $cycle->name !== $validated['name'])) {
            throw ValidationException::withMessages([
                'school_year' => 'The cycle name and academic year cannot change after submissions have been created.',
            ]);
        }
        if ($validated['status'] === AccreditationCycle::STATUS_OPEN
            && ! $cycle->activeCriteria()->exists()) {
            throw ValidationException::withMessages([
                'status' => 'Add at least one active criterion before opening this cycle.',
            ]);
        }

        $cycle->update($validated);

        return redirect()->route('admin.accreditation.index', ['cycle_id' => $cycle->id])
            ->with('status', 'Accreditation cycle updated.');
    }

    public function storeCriterion(Request $request, AccreditationCycle $cycle)
    {
        $this->assertCriteriaEditable($cycle);
        $validated = $this->validateCriterion($request);
        $cycle->criteria()->create($validated);

        return redirect()->route('admin.accreditation.index', ['cycle_id' => $cycle->id])
            ->with('status', 'Accreditation criterion added.');
    }

    public function updateCriterion(Request $request, AccreditationCriterion $criterion)
    {
        $cycle = $criterion->cycle;
        $this->assertCriteriaEditable($cycle);
        $validated = $this->validateCriterion($request);
        $criterion->update($validated);

        return redirect()->route('admin.accreditation.index', ['cycle_id' => $cycle->id])
            ->with('status', 'Accreditation criterion updated.');
    }

    public function reports(Request $request)
    {
        abort_unless($request->user()->isAdmin() || $request->user()->isDean(), 403);
        $validated = $request->validate([
            'cycle_id' => ['nullable', 'integer', 'exists:accreditation_cycles,id'],
            'college_id' => ['nullable', 'integer', 'exists:colleges,id'],
        ]);
        $cycles = AccreditationCycle::query()->orderByDesc('school_year')->get();
        $cycle = isset($validated['cycle_id'])
            ? $cycles->firstWhere('id', (int) $validated['cycle_id'])
            : $cycles->first();
        $deanCollegeIds = $request->user()->isDean()
            ? CollegeDeanAssignment::query()->current()
                ->where('user_id', $request->user()->id)
                ->pluck('college_id')
            : null;
        $collegesQuery = College::query();
        if ($deanCollegeIds !== null) {
            $collegesQuery->whereIn('id', $deanCollegeIds);
        }
        $colleges = $collegesQuery->orderBy('name')->get();
        $selectedCollegeId = $validated['college_id'] ?? null;
        if ($deanCollegeIds !== null && $selectedCollegeId !== null
            && ! $deanCollegeIds->contains((int) $selectedCollegeId)) {
            abort(403);
        }
        $organizations = Organization::query()
            ->where('is_active', true)
            ->with('collegeRecord')
            ->orderBy('name')
            ->get();
        $currentSubmissions = $cycle
            ? AccreditationSubmission::query()
                ->where('accreditation_cycle_id', $cycle->id)
                ->where('is_current', true)
                ->get()
                ->keyBy('organization_id')
            : collect();
        $collegeAssignments = $cycle
            ? OrganizationCollegeAssignment::query()
                ->where('school_year', $cycle->school_year)
                ->with('college')
                ->orderByDesc('started_at')
                ->get()
                ->unique('organization_id')
                ->keyBy('organization_id')
            : collect();
        $accessibleCollegeIds = $deanCollegeIds?->map(fn ($id): int => (int) $id)->all()
            ?? College::query()->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $isAdmin = $request->user()->isAdmin();
        $rows = $organizations->map(function (Organization $organization) use ($currentSubmissions, $collegeAssignments): array {
            $submission = $currentSubmissions->get($organization->id);
            $historicalCollege = $collegeAssignments->get($organization->id);
            $collegeId = (int) ($submission?->snapshot['college_id']
                ?? $historicalCollege?->college_id
                ?? $organization->college_id
                ?? 0);

            return [
                'organization' => $organization,
                'college_id' => $collegeId,
                'college' => $submission?->snapshot['college_name']
                    ?? $historicalCollege?->college?->name
                    ?? $organization->collegeRecord?->name
                    ?? $organization->college
                    ?? 'Unassigned',
                'submission' => $submission,
                'status' => $submission?->statusLabel() ?? 'Not submitted',
                'score' => $submission?->score,
                'outcome' => $submission?->outcomeLabel(),
            ];
        })->filter(function (array $row) use ($accessibleCollegeIds, $selectedCollegeId, $isAdmin): bool {
            return ($isAdmin || in_array($row['college_id'], $accessibleCollegeIds, true))
                && ($selectedCollegeId === null || $row['college_id'] === (int) $selectedCollegeId);
        })->values();
        $summary = [
            'organizations' => $organizations->count(),
            'submitted' => $rows->filter(fn (array $row): bool => $row['submission'] !== null
                && $row['submission']->status !== AccreditationSubmission::STATUS_DRAFT)->count(),
            'accredited' => $rows->filter(fn (array $row): bool => $row['outcome'] === 'Accredited')->count(),
            'conditional' => $rows->filter(fn (array $row): bool => $row['outcome'] === 'Conditionally accredited')->count(),
            'not_accredited' => $rows->filter(fn (array $row): bool => $row['outcome'] === 'Not accredited')->count(),
        ];
        $collegeSummary = $rows->groupBy('college')->map(fn ($collegeRows, $college): array => [
            'college' => $college,
            'organizations' => $collegeRows->count(),
            'submitted' => $collegeRows->filter(fn (array $row): bool => $row['submission'] !== null
                && $row['submission']->status !== AccreditationSubmission::STATUS_DRAFT)->count(),
            'accredited' => $collegeRows->filter(fn (array $row): bool => $row['outcome'] === 'Accredited')->count(),
            'conditional' => $collegeRows->filter(fn (array $row): bool => $row['outcome'] === 'Conditionally accredited')->count(),
            'not_accredited' => $collegeRows->filter(fn (array $row): bool => $row['outcome'] === 'Not accredited')->count(),
        ])->values();

        return view('accreditation.reports', compact(
            'cycles',
            'cycle',
            'colleges',
            'selectedCollegeId',
            'rows',
            'summary',
            'collegeSummary'
        ));
    }

    private function stageFor(User $user): string
    {
        return match (true) {
            $user->isAdviser() => AccreditationSubmission::STAGE_ADVISER,
            $user->isDean() => AccreditationSubmission::STAGE_DEAN,
            $user->isAdmin() => AccreditationSubmission::STAGE_OSDW_HEAD,
            default => abort(403),
        };
    }

    private function validateThresholds(array $validated): void
    {
        if ((float) $validated['conditional_score'] >= (float) $validated['accredited_score']) {
            throw ValidationException::withMessages([
                'conditional_score' => 'The conditional accreditation threshold must be lower than the accredited threshold.',
            ]);
        }
    }

    private function validateCriterion(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'weight' => ['required', 'numeric', 'gt:0', 'lte:10000'],
            'max_score' => ['required', 'numeric', 'gt:0', 'lte:99999.99'],
            'is_required' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);

        return [
            ...$validated,
            'is_required' => (bool) ($validated['is_required'] ?? false),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ];
    }

    private function assertCriteriaEditable(AccreditationCycle $cycle): void
    {
        abort_if($cycle->status === AccreditationCycle::STATUS_CLOSED, 409, 'Criteria cannot be changed after the cycle is closed.');
        abort_if($cycle->submissions()->exists(), 409, 'Criteria are locked after the first organization draft to preserve historical scoring.');
    }
}

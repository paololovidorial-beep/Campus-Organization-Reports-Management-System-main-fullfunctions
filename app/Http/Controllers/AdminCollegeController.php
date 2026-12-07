<?php

namespace App\Http\Controllers;

use App\Models\College;
use App\Models\User;
use App\Services\OrganizationAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminCollegeController extends Controller
{
    public function index()
    {
        $colleges = College::query()
            ->with(['deanAssignments' => fn ($query) => $query->current()->with('user')])
            ->withCount('organizations')
            ->orderBy('name')
            ->paginate(20);

        return view('admin.colleges.index', compact('colleges'));
    }

    public function create()
    {
        return view('admin.colleges.create', [
            'college' => new College(),
            'deans' => $this->deanCandidates(),
            'formAction' => route('admin.colleges.store'),
            'method' => 'POST',
        ]);
    }

    public function store(Request $request, OrganizationAssignmentService $assignmentService)
    {
        $validated = $this->validateCollege($request);
        $dean = User::findOrFail($validated['dean_user_id']);

        $college = DB::transaction(function () use ($validated, $dean, $assignmentService): College {
            $college = College::create([
                'name' => $validated['name'],
                'code' => $validated['code'] ?: null,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $assignmentService->assignDean($college, $dean, $validated['school_year'], auth()->user());

            activity('colleges')
                ->causedBy(auth()->user())
                ->performedOn($college)
                ->withProperties(['name' => $college->name, 'code' => $college->code])
                ->log('college.created');

            return $college;
        });

        return redirect()->route('admin.colleges.index')->with('success', "{$college->name} was created.");
    }

    public function edit(College $college)
    {
        $currentDean = $college->currentDeanAssignment();

        return view('admin.colleges.create', [
            'college' => $college,
            'deans' => $this->deanCandidates(),
            'currentDeanId' => $currentDean?->user_id,
            'schoolYear' => $currentDean?->school_year ?? now()->year . '-' . (now()->year + 1),
            'deanAssignmentHistory' => $college->deanAssignments()
                ->with(['user', 'assignedBy', 'endedBy'])
                ->latest('started_at')
                ->get(),
            'formAction' => route('admin.colleges.update', $college),
            'method' => 'PATCH',
        ]);
    }

    public function update(Request $request, College $college, OrganizationAssignmentService $assignmentService)
    {
        $validated = $this->validateCollege($request, $college);
        $dean = User::findOrFail($validated['dean_user_id']);
        $previousValues = $college->only(['name', 'code', 'is_active']);

        DB::transaction(function () use ($college, $validated, $dean, $assignmentService, $previousValues): void {
            $college->update([
                'name' => $validated['name'],
                'code' => $validated['code'] ?: null,
                'is_active' => $validated['is_active'] ?? false,
            ]);

            $assignmentService->assignDean($college, $dean, $validated['school_year'], auth()->user());

            activity('colleges')
                ->causedBy(auth()->user())
                ->performedOn($college)
                ->withProperties([
                    'previous' => $previousValues,
                    'new' => $college->only(['name', 'code', 'is_active']),
                ])
                ->log('college.updated');
        });

        return redirect()->route('admin.colleges.index')->with('success', "{$college->name} was updated.");
    }

    private function validateCollege(Request $request, ?College $college = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('colleges', 'name')->ignore($college?->id)],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('colleges', 'code')->ignore($college?->id)],
            'is_active' => ['sometimes', 'boolean'],
            'dean_user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where('role', User::ROLE_DEAN),
            ],
            'school_year' => [
                'required',
                'regex:/^(\d{4})-(\d{4})$/',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && preg_match('/^(\d{4})-(\d{4})$/', $value, $years)
                        && (int) $years[2] !== (int) $years[1] + 1) {
                        $fail('The school year must end one year after it begins.');
                    }
                },
            ],
        ]);

        if (! $request->boolean('is_active', true) && College::query()->whereKey($college?->id)->whereHas('organizations')->exists()) {
            throw ValidationException::withMessages([
                'is_active' => 'A college with assigned organizations cannot be deactivated.',
            ]);
        }

        return $validated;
    }

    private function deanCandidates()
    {
        return User::query()
            ->where('role', User::ROLE_DEAN)
            ->where(fn ($query) => $query->whereNull('officer_status')->orWhere('officer_status', '!=', 'archived'))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }
}

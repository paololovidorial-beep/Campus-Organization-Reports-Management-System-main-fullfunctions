<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\College;
use App\Models\OrganizationAssignment;
use App\Models\ActivityRequest;
use App\Models\User;
use App\Rules\PasswordRules;
use App\Services\OrganizationClassifierService;
use App\Services\ImageThemeColorService;
use App\Services\OrganizationAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class OrganizationController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->query('tab') === 'inactive' ? 'inactive' : 'active';
        $search = trim((string) $request->query('search', ''));
        $college = trim((string) $request->query('college', ''));
        $type = trim((string) $request->query('type', ''));

        $allUsers = User::query()
            ->where('role', '!=', 'admin')
            ->with('organization')
            ->get();
        $query = Organization::query()
            ->with([
                'members' => fn ($members) => $members->where('role', '!=', 'admin'),
                'members.organization',
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('college', 'like', "%{$search}%")
                    ->orWhere('type', 'like', "%{$search}%")
                    ->orWhereHas('members', function ($members) use ($search) {
                        $members->where(function ($memberSearch) use ($search) {
                            $memberSearch->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhere('student_number', 'like', "%{$search}%");
                        });
                    });
            });
        }

        if ($college !== '') {
            $query->where('college', $college);
        }

        if ($type !== '') {
            $query->where('type', $type);
        }

        $sort = $request->get('sort', 'name');
        $direction = $request->get('direction', 'asc') === 'desc' ? 'desc' : 'asc';

        if (in_array($sort, ['name', 'college', 'status'])) {
            if ($sort === 'status') {
                $query->orderBy('is_active', $direction);
            } else {
                $query->orderBy($sort, $direction);
            }
        } else {
            $query->orderBy('created_at', 'desc');
        }

        $classifiedOrganizations = $query->get()->map(function (Organization $organization): Organization {
            $secretary = $organization->members->first();
            $termEnded = $secretary?->isTermEnded() ?? false;
            $organization->setAttribute('account_term_ended', $termEnded);

            return $organization;
        });
        $activeOrganizations = $classifiedOrganizations
            ->reject(fn (Organization $organization) => $organization->account_term_ended)
            ->values()
            ->map(function (Organization $organization): Organization {
                $organization->setRelation(
                    'members',
                    $organization->members
                        ->filter(fn (User $user) => ! $user->isTermEnded())
                        ->values()
                );

                return $organization;
            });
        $inactiveOrganizations = $classifiedOrganizations
            ->filter(fn (Organization $organization) => $organization->account_term_ended)
            ->values();
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $paginationOptions = [
            'path' => $request->url(),
            'query' => $request->query(),
        ];
        $organizations = new LengthAwarePaginator(
            $activeOrganizations->forPage($currentPage, 12)->values(),
            $activeOrganizations->count(),
            12,
            $currentPage,
            $paginationOptions
        );
        $inactivePage = $currentPage;
        $inactiveAccounts = new LengthAwarePaginator(
            $inactiveOrganizations->forPage($inactivePage, 12)->map(
                fn (Organization $organization) => $organization->members->first()
            )->filter()->values(),
            $inactiveOrganizations->count(),
            12,
            $inactivePage,
            ['path' => $request->url(), 'query' => array_merge($request->query(), ['tab' => 'inactive'])]
        );

        $collegeOptions = Organization::query()->pluck('college')
            ->merge($allUsers->pluck('college'))
            ->filter()->unique()->sort()->values();
        $typeOptions = Organization::query()->pluck('type')
            ->merge($allUsers->pluck('org_type'))
            ->filter()->unique()->sort()->values();
        $summary = [
            'total' => $classifiedOrganizations->count(),
            'active' => $activeOrganizations->count(),
            'inactive' => $inactiveOrganizations->count(),
        ];

        return view('admin.organizations.index', compact(
            'organizations', 'inactiveAccounts', 'summary', 'tab', 'collegeOptions', 'typeOptions', 'search', 'college', 'type'
        ));
    }

    public function create()
    {
        return view('admin.organizations.create', [
            'colleges' => College::query()->where('is_active', true)->orderBy('name')->get(),
            'advisers' => $this->adviserCandidates(),
        ]);
    }

    public function store(
        Request $request,
        ImageThemeColorService $themeColorService,
        OrganizationAssignmentService $assignmentService
    )
    {
        // Build validation rules dynamically to avoid querying non-existing DB columns (e.g. username)
        $rules = [
            'name'                    => 'required|string|max:255',
            'type'                    => 'required|string|max:100',
            'college_id'              => ['required', 'integer', Rule::exists('colleges', 'id')->where('is_active', true)],
            'adviser_user_id'         => ['required', 'integer', Rule::exists('users', 'id')->where('role', User::ROLE_ADVISER)],
            'sc_president'            => 'nullable|string|max:255',
            'term'                    => 'required|string|max:50',
            'school_year'             => $this->schoolYearRules(),
            'description'             => 'nullable|string',
            'storage_limit_mb'        => 'sometimes|integer|min:1|max:102400',
            'logo'                    => 'nullable|image|max:2048',
            'is_active'               => 'boolean',
            'secretary_name'          => 'required|string|max:255',
            'secretary_email'         => 'required|email|max:255|unique:users,email',
            'secretary_username'      => 'nullable|string|max:100',
            'secretary_student_number'=> 'nullable|string|max:100',
            'secretary_password'      => ['required', 'string', PasswordRules::strong(), 'confirmed'],
        ];

        // Only enforce unique username if the users table actually has the column
        try {
            if (Schema::hasColumn('users', 'username')) {
                $rules['secretary_username'] = 'nullable|string|max:100|unique:users,username';
            }
        } catch (\Exception $e) {
            // If there is any DB/schema issue, skip the unique check to avoid throwing SQL errors here.
        }

        $validated = $request->validate($rules);

        $validated = $this->applyAutoClassification($validated, app(OrganizationClassifierService::class));
        $college = College::findOrFail($validated['college_id']);

        $organizationData = [
            'name'         => $validated['name'],
            'type'         => $validated['type'],
            'college_id'   => $college->id,
            'college'      => $college->code ?: $college->name,
            'sc_president' => $validated['sc_president'],
            'term'         => $validated['term'],
            'school_year'  => $validated['school_year'],
            'description'  => $validated['description'],
            'is_active'    => $request->boolean('is_active', true),
            'storage_limit_mb' => $validated['storage_limit_mb'] ?? 500,
        ];

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('organization-logos', 'public');
            $organizationData['logo_path'] = $path;
            $organizationData['theme_color'] = $themeColorService->fromUploadedFile($request->file('logo'));
        }

        $organization = DB::transaction(function () use ($validated, $organizationData, $college, $assignmentService): Organization {
            $organization = Organization::create($organizationData);
            $userData = [
                'name' => $validated['secretary_name'],
                'email' => $validated['secretary_email'],
                'password' => Hash::make($validated['secretary_password']),
                'role' => User::ROLE_SECRETARY,
                'organization_id' => $organization->id,
                'org_name' => $organization->name,
                'org_type' => $organization->type,
                'college' => $organization->college,
                'term' => $organization->term,
                'school_year' => $organization->school_year,
                'position' => 'Secretary',
            ];

            if (! empty($validated['secretary_username'])) {
                $userData['username'] = $validated['secretary_username'];
            }

            if (! empty($validated['secretary_student_number'])) {
                $userData['student_number'] = $validated['secretary_student_number'];
            }

            $secretary = User::create($userData);
            $adviser = User::findOrFail($validated['adviser_user_id']);
            $assignmentService->assignOrganizationCollege($organization, $college, $organization->school_year, auth()->user());
            $assignmentService->assignOrganizationRole(
                $organization,
                $adviser,
                OrganizationAssignment::ROLE_ADVISER,
                $organization->school_year,
                auth()->user()
            );
            $assignmentService->assignOrganizationRole(
                $organization,
                $secretary,
                OrganizationAssignment::ROLE_SECRETARY,
                $organization->school_year,
                auth()->user()
            );

            return $organization;
        });

        return redirect()->route('admin.organizations.index')
            ->with('success', 'Organization account created successfully.');
    }

    public function show(Organization $organization)
    {
        $members = $organization->members()->paginate(10);
        $secretary = $organization->members()->first();

        // Current student submissions are stored as activity requests.
        $memberIds = $organization->members->pluck('id');
        $activities = ActivityRequest::whereIn('user_id', $memberIds)
            ->with(['venueRecord' => fn ($query) => $query->withCount(['scheduledRequests', 'futureReservationRequests'])])
            ->latest()
            ->paginate(10);

        $stats = [
            'total'    => $activities->total(),
            'approved' => ActivityRequest::whereIn('user_id', $memberIds)->where('status', 'approved')->count(),
            'pending'  => ActivityRequest::whereIn('user_id', $memberIds)->where('status', 'pending')->count(),
            'rejected' => ActivityRequest::whereIn('user_id', $memberIds)->where('status', 'rejected')->count(),
        ];

        return view('admin.organizations.show', compact('organization', 'members', 'activities', 'stats', 'secretary'));
    }

    public function deactivate(Organization $organization)
    {
        $organization->update(['is_active' => false]);

        activity('organizations')
            ->performedOn($organization)
            ->causedBy(auth()->user())
            ->withProperties(['organization_id' => $organization->id])
            ->log('organization.deactivated');

        return back()->with('success', 'Organization account deactivated.');
    }

    public function resetPassword(Organization $organization)
    {
        $secretary = $organization->members()->first();

        if (! $secretary) {
            activity('organizations')
                ->performedOn($organization)
                ->causedBy(auth()->user())
                ->withProperties(['organization_id' => $organization->id, 'result' => 'no_secretary'])
                ->log('organization.password_reset_requested');

            return back()->with('error', 'No secretary account is linked to this organization.');
        }

        $status = Password::broker()->sendResetLink([
            'email' => $secretary->email,
        ]);

        activity('organizations')
            ->performedOn($organization)
            ->causedBy(auth()->user())
            ->withProperties([
                'organization_id' => $organization->id,
                'user_id' => $secretary->id,
                'result' => $status === Password::RESET_LINK_SENT ? 'sent' : 'failed',
            ])
            ->log('organization.password_reset_requested');

        return back()->with('success', $status === Password::RESET_LINK_SENT
            ? 'Password reset link sent to ' . $secretary->email
            : 'Unable to send password reset link.');
    }

    public function edit(Organization $organization)
    {
        $currentSecretary = $organization->currentAssignment(OrganizationAssignment::ROLE_SECRETARY);
        $currentAdviser = $organization->currentAssignment(OrganizationAssignment::ROLE_ADVISER);
        $currentSecretaryId = $currentSecretary?->user_id
            ?? $organization->members()->where('role', User::ROLE_SECRETARY)->value('id');
        $collegeIds = College::query()
            ->where('is_active', true)
            ->orWhere('id', $organization->college_id)
            ->orderBy('name')
            ->pluck('id');

        return view('admin.organizations.edit', [
            'organization' => $organization,
            'colleges' => College::query()->whereIn('id', $collegeIds)->orderBy('name')->get(),
            'advisers' => $this->adviserCandidates(),
            'secretaries' => $this->secretaryCandidates($organization),
            'currentSecretaryId' => $currentSecretaryId,
            'currentAdviserId' => $currentAdviser?->user_id,
            'assignmentSchoolYear' => $organization->school_year,
            'organizationAssignmentHistory' => $organization->assignments()
                ->with(['user', 'assignedBy', 'endedBy'])
                ->latest('started_at')
                ->get(),
            'collegeAssignmentHistory' => $organization->collegeAssignments()
                ->with(['college', 'assignedBy', 'endedBy'])
                ->latest('started_at')
                ->get(),
        ]);
    }

    public function update(
        Request $request,
        Organization $organization,
        ImageThemeColorService $themeColorService,
        OrganizationAssignmentService $assignmentService
    )
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:255',
            'type'        => 'required|string|max:100',
            'college_id' => ['required', 'integer', Rule::exists('colleges', 'id')],
            'adviser_user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', User::ROLE_ADVISER)],
            'secretary_user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', User::ROLE_SECRETARY)],
            'sc_president'=> 'nullable|string|max:255',
            'term'        => 'required|string|max:50',
            'school_year' => $this->schoolYearRules(),
            'description' => 'nullable|string',
            'storage_limit_mb' => 'sometimes|integer|min:1|max:102400',
            'logo'        => 'nullable|image|max:2048',
            'is_active'   => 'boolean',
        ]);

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('organization-logos', 'public');
            $validated['logo_path'] = $path;
            $validated['theme_color'] = $themeColorService->fromUploadedFile($request->file('logo'));
        }

        $validated = $this->applyAutoClassification($validated, app(OrganizationClassifierService::class));
        $college = College::findOrFail($validated['college_id']);
        $adviser = User::findOrFail($validated['adviser_user_id']);
        $secretary = User::findOrFail($validated['secretary_user_id']);
        $organizationData = collect($validated)->only([
            'name', 'type', 'sc_president', 'term', 'school_year', 'description', 'storage_limit_mb', 'logo_path', 'theme_color',
        ])->all();
        $organizationData['is_active'] = $request->boolean('is_active');

        DB::transaction(function () use ($organization, $organizationData, $college, $adviser, $secretary, $assignmentService, $validated): void {
            $organization->update($organizationData);
            $assignmentService->assignOrganizationCollege($organization, $college, $validated['school_year'], auth()->user());
            $assignmentService->assignOrganizationRole(
                $organization,
                $adviser,
                OrganizationAssignment::ROLE_ADVISER,
                $validated['school_year'],
                auth()->user()
            );
            $assignmentService->assignOrganizationRole(
                $organization,
                $secretary,
                OrganizationAssignment::ROLE_SECRETARY,
                $validated['school_year'],
                auth()->user()
            );
        });

        return redirect()->route('admin.organizations.index')
            ->with('success', 'Organization updated.');
    }

    private function applyAutoClassification(array $validated, OrganizationClassifierService $classifier): array
    {
        $detected = $classifier->classify($validated['name']);

        if (! $detected) {
            return $validated;
        }

        if (empty($validated['type'])) {
            $validated['type'] = $this->typeForClassification($detected['classification']);
        }

        if (empty($validated['college'])) {
            $validated['college'] = $detected['college_area'];
        }

        return $validated;
    }

    private function schoolYearRules(): array
    {
        return [
            'required',
            'regex:/^\d{4}-\d{4}$/',
            function (string $attribute, mixed $value, \Closure $fail): void {
                if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{4})$/', $value, $years)) {
                    return;
                }

                if ((int) $years[2] !== (int) $years[1] + 1) {
                    $fail('The school year must end one year after it begins.');
                }
            },
        ];
    }

    private function typeForClassification(string $classification): string
    {
        return match ($classification) {
            'Major' => 'Major Student Organization',
            'Minor' => 'Minor Student Organization',
            'Specialized' => 'Specialized Student Organization',
            default => $classification,
        };
    }

    private function adviserCandidates()
    {
        return User::query()
            ->where('role', User::ROLE_ADVISER)
            ->where(fn ($query) => $query->whereNull('officer_status')->orWhere('officer_status', '!=', 'archived'))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    private function secretaryCandidates(Organization $organization)
    {
        return User::query()
            ->where('role', User::ROLE_SECRETARY)
            ->where(function ($query) use ($organization): void {
                $query->whereNull('organization_id')->orWhere('organization_id', $organization->id);
            })
            ->where(fn ($query) => $query->whereNull('officer_status')->orWhere('officer_status', '!=', 'archived'))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'organization_id']);
    }

    public function destroy(Request $request, Organization $organization)
    {
        if (! hash_equals($organization->name, (string) $request->input('confirm_name', ''))) {
            return back()->withErrors(['confirm_name' => 'The organization name did not match. Nothing was deleted.']);
        }

        $userIds = $organization->members()->pluck('id');

        if (User::whereIn('id', $userIds)->where('role', 'admin')->exists()) {
            return back()->with('error', 'This organization is linked to an admin account and cannot be deleted.');
        }

        foreach ([
            ['gpoas', 'user_id'],
            ['activity_requests', 'user_id'],
            ['activities', 'user_id'],
            ['gpoa_modification_requests', 'requested_by'],
        ] as [$table, $column]) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            if (DB::table($table)->whereIn($column, $userIds)->exists()) {
                return back()->with('error', 'This organization has submitted records and cannot be deleted. Deactivate it instead to block access while preserving its history.');
            }

            if (in_array($table, ['gpoas', 'activity_requests', 'activities'], true)
                && Schema::hasColumn($table, 'organization_id')
                && DB::table($table)->where('organization_id', $organization->id)->exists()) {
                return back()->with('error', 'This organization has submitted records and cannot be deleted. Deactivate it instead to block access while preserving its history.');
            }
        }

        if (Schema::hasTable('workflow_submissions') && Schema::hasTable('organization_workflows')
            && DB::table('workflow_submissions')->whereIn(
                'organization_workflow_id',
                DB::table('organization_workflows')->whereIn('user_id', $userIds)->pluck('id')
            )->exists()) {
            return back()->with('error', 'This organization has submitted records and cannot be deleted. Deactivate it instead to block access while preserving its history.');
        }

        DB::transaction(function () use ($organization) {
            $organization->members()->get()->each->delete();
            $organization->delete();
        });

        return redirect()->route('admin.organizations.index')
            ->with('success', 'Organization account deleted. It had no submitted records.');
    }
}

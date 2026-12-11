<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\AcademicYear;
use App\Models\College;
use App\Models\Organization;
use App\Rules\PasswordRules;
use App\Services\AccountInvitationService;
use App\Services\OrganizationAssignmentService;
use App\Services\OrganizationClassifierService;
use App\Rules\ActiveAcademicYear;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use App\Models\OrganizationAssignment;

class AdminUserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::query()
            ->withCount(['activityRequests as activities_count'])
            ->with(['organization', 'organizationAssignments.organization', 'collegeDeanAssignments.college']);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $query->when($request->filled('role'), fn ($builder) => $builder->where('role', $request->input('role')));
        $query->when($request->filled('status'), fn ($builder) => $builder->where('account_status', $request->input('status')));
        $query->when($request->filled('organization_id'), fn ($builder) => $builder->where('organization_id', $request->input('organization_id')));
        $query->when($request->filled('college'), fn ($builder) => $builder->where('college', $request->input('college')));
        $query->when($request->filled('school_year'), fn ($builder) => $builder->where('school_year', $request->input('school_year')));

        $users = $query->latest()->paginate(15)->withQueryString();

        $summary = [
            'total' => User::query()->count(),
            'active' => User::query()->where('account_status', 'active')->count(),
            'pending' => User::query()->where('account_status', 'pending_invitation')->count(),
            'inactive' => User::query()->where('account_status', 'inactive')->count(),
            'suspended' => User::query()->where('account_status', 'suspended')->count(),
            'deans' => User::query()->where('role', User::ROLE_DEAN)->count(),
            'advisers' => User::query()->where('role', User::ROLE_ADVISER)->count(),
            'secretaries' => User::query()->where('role', User::ROLE_SECRETARY)->count(),
        ];

        return view('admin.users.index', [
            'users' => $users,
            'summary' => $summary,
            'organizations' => Organization::query()->orderBy('name')->get(['id', 'name']),
            'colleges' => College::query()->orderBy('name')->get(['id', 'name']),
            'academicYears' => AcademicYear::query()->orderByDesc('name')->get(['name']),
        ]);
    }

    public function create()
    {
        return view('admin.users.create', [
            'roleOptions' => collect(User::ROLE_LABELS)->except(User::ROLE_ADMIN),
            'organizations' => Organization::query()->where('is_active', true)->orderBy('name')->get(),
            'colleges' => College::query()->where('is_active', true)->orderBy('name')->get(),
            'academicYears' => AcademicYear::query()->where('is_active', true)->orderByDesc('name')->get(),
        ]);
    }

    public function store(Request $request, OrganizationAssignmentService $assignmentService, AccountInvitationService $invitations)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in([User::ROLE_DEAN, User::ROLE_ADVISER, User::ROLE_SECRETARY])],
            'college_id' => ['nullable', 'required_if:role,dean', 'integer', 'exists:colleges,id'],
            'organization_id' => ['nullable', 'required_if:role,organization_adviser|required_if:role,organization_secretary', 'integer', 'exists:organizations,id'],
            'school_year' => ['required', 'string', 'regex:/^\d{4}-\d{4}$/', new ActiveAcademicYear()],
        ]);

        $password = Hash::make(Str::random(64));
        $user = null;
        $assignmentLabel = null;

        DB::transaction(function () use (&$user, &$assignmentLabel, $validated, $password, $assignmentService): void {
            $user = new User();
            $user->forceFill([
                'name' => $validated['name'],
                'email' => strtolower(trim($validated['email'])),
                'contact_number' => $validated['contact_number'] ?? null,
                'password' => $password,
                'role' => $validated['role'],
                'account_status' => 'pending_invitation',
                'school_year' => $validated['school_year'],
                'term' => '1st Term',
                'officer_status' => 'active',
            ]);
            $user->save();

            if ($validated['role'] === User::ROLE_DEAN) {
                $college = College::findOrFail($validated['college_id']);
                $assignmentService->assignDean($college, $user, $validated['school_year'], auth()->user());
                $user->forceFill(['college' => $college->name])->save();
                $assignmentLabel = 'College: '.$college->name;
            } else {
                $organization = Organization::findOrFail($validated['organization_id']);
                $role = $validated['role'] === User::ROLE_ADVISER
                    ? \App\Models\OrganizationAssignment::ROLE_ADVISER
                    : \App\Models\OrganizationAssignment::ROLE_SECRETARY;
                $assignmentService->assignOrganizationRole($organization, $user, $role, $validated['school_year'], auth()->user());
                $user->forceFill([
                    'organization_id' => $organization->id,
                    'org_name' => $organization->name,
                    'org_type' => $organization->type,
                    'college' => $organization->college,
                ])->save();
                $assignmentLabel = 'Organization: '.$organization->name;
            }
        });

        try {
            $invitations->issue($user, auth()->user(), $assignmentLabel);
        } catch (\RuntimeException $exception) {
            return redirect()->route('admin.users.index')->with('error', $exception->getMessage());
        }

        activity('admin_users')
            ->performedOn($user)
            ->causedBy(auth()->user())
            ->withProperties(['user_id' => $user->id, 'role' => $user->role])
            ->log('admin_user.created_pending_invitation');

        return redirect()->route('admin.users.index')
            ->with('success', 'Invitation account created and invitation email sent.');
    }

    public function edit(User $user)
    {
        return view('admin.users.edit', [
            'user' => $user,
            'roleOptions' => collect(User::ROLE_LABELS)->except(User::ROLE_ADMIN),
            'organizations' => Organization::query()->where('is_active', true)->orderBy('name')->get(),
            'colleges' => College::query()->where('is_active', true)->orderBy('name')->get(),
            'academicYears' => AcademicYear::query()->where('is_active', true)->orderByDesc('name')->get(),
        ]);
    }

    public function update(Request $request, User $user, OrganizationAssignmentService $assignmentService)
    {
        $validated = $request->validate([
            'name'            => 'required|string|max:255',
            'email'           => 'required|email|max:255|unique:users,email,' . $user->id,
            'role'            => ['required', \Illuminate\Validation\Rule::in([User::ROLE_DEAN, User::ROLE_ADVISER, User::ROLE_SECRETARY])],
            'college_id'      => ['nullable', 'required_if:role,dean', 'integer', 'exists:colleges,id'],
            'organization_id' => ['nullable', 'required_if:role,organization_adviser|required_if:role,organization_secretary', 'integer', 'exists:organizations,id'],
            'school_year'     => ['required', 'string', 'regex:/^\d{4}-\d{4}$/', new ActiveAcademicYear()],
            'contact_number'  => ['nullable', 'string', 'max:30'],
            'position'        => ['nullable', 'string', 'max:100'],
        ]);

        if ($user->isAdmin()) {
            return back()->withErrors(['role' => 'Administrator roles cannot be changed through normal account editing.']);
        }

        $previousRole = $user->role;
        DB::transaction(function () use ($user, $validated, $assignmentService, $previousRole): void {
            if ($previousRole !== $validated['role']) {
                $assignmentService->closeAssignmentsForRoleChange($user, $validated['role'], auth()->user());
            }

            $user->forceFill([
                'name' => $validated['name'],
                'email' => strtolower(trim($validated['email'])),
                'contact_number' => $validated['contact_number'] ?? null,
                'position' => $validated['position'] ?? null,
                'role' => $validated['role'],
                'school_year' => $validated['school_year'],
            ]);

            if ($validated['role'] === User::ROLE_DEAN) {
                $college = College::findOrFail($validated['college_id']);
                $assignmentService->assignDean($college, $user, $validated['school_year'], auth()->user());
                $user->forceFill(['college' => $college->name, 'organization_id' => null, 'org_name' => null]);
            } else {
                $organization = Organization::findOrFail($validated['organization_id']);
                $role = $validated['role'] === User::ROLE_ADVISER
                    ? OrganizationAssignment::ROLE_ADVISER
                    : OrganizationAssignment::ROLE_SECRETARY;
                $assignmentService->assignOrganizationRole($organization, $user, $role, $validated['school_year'], auth()->user());
                $user->forceFill([
                    'organization_id' => $organization->id,
                    'org_name' => $organization->name,
                    'org_type' => $organization->type,
                    'college' => $organization->college,
                ]);
            }

            $user->save();
        });

        activity('admin_users')
            ->performedOn($user)
            ->causedBy(auth()->user())
            ->withProperties([
                'user_id' => $user->id,
                'previous_role' => $previousRole,
                'new_role' => $user->role,
            ])
            ->log('admin_user.updated');

        return redirect()->route('admin.users.index')
            ->with('success', 'User updated successfully.');
    }

    public function destroy(User $user)
    {
        if ($user->isAdmin()) {
            return back()->with('error', 'Cannot delete an admin user.');
        }

        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        if ($user->organizationAssignments()->whereNull('ended_at')->exists()
            || $user->collegeDeanAssignments()->whereNull('ended_at')->exists()) {
            return back()->with('error', 'This account has active organization or college assignments. Reassign them before deleting the account.');
        }

        foreach ([
            ['gpoas', 'user_id'],
            ['activity_requests', 'user_id'],
            ['organization_workflows', 'user_id'],
            ['activities', 'user_id'],
            ['gpoa_modification_requests', 'requested_by'],
        ] as [$table, $column]) {
            if (Schema::hasTable($table) && DB::table($table)->where($column, $user->id)->exists()) {
                return back()->with('error', 'This account has submitted records and cannot be deleted. Use End Term (archive) to block access while keeping the records.');
            }
        }

        DB::transaction(function () use ($user) {
            $user->delete();

            activity('admin_users')
                ->performedOn($user)
                ->causedBy(auth()->user())
                ->withProperties(['user_id' => $user->id])
                ->log('admin_user.deleted');
        });

        return back()->with('success', 'Account deleted. It had no submitted records.');
    }

    public function resend(User $user, AccountInvitationService $invitations)
    {
        if ($user->isAdmin()) {
            return back()->with('error', 'Administrator accounts cannot receive account invitations here.');
        }

        if ($user->account_status !== 'pending_invitation') {
            return back()->with('error', 'Invitations can only be resent while the account is pending activation. Use password reset for active accounts.');
        }

        $assignmentLabel = $user->organization?->name
            ? 'Organization: '.$user->organization->name
            : ($user->college ? 'College: '.$user->college : null);

        try {
            $invitations->issue($user, auth()->user(), $assignmentLabel);
        } catch (\RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'A new invitation was sent and the previous token was invalidated.');
    }

    public function deactivate(User $user)
    {
        if ($user->isAdmin()) {
            return back()->with('error', 'The OSDW Head account cannot be deactivated.');
        }

        $user->forceFill([
            'account_status' => 'inactive',
            'officer_status' => 'archived',
            'archived_at' => now(),
        ])->save();

        activity('admin_users')->performedOn($user)->causedBy(auth()->user())->log('account.deactivated');

        return back()->with('success', 'Account deactivated.');
    }

    public function reactivate(User $user)
    {
        if ($user->isAdmin()) {
            return back()->with('error', 'Administrator accounts are already active.');
        }

        $user->forceFill([
            'account_status' => 'active',
            'officer_status' => 'active',
            'archived_at' => null,
        ])->save();

        activity('admin_users')->performedOn($user)->causedBy(auth()->user())->log('account.reactivated');

        return back()->with('success', 'Account reactivated.');
    }

    public function history(User $user)
    {
        $organizationAssignments = $user->organizationAssignments()->with('organization')->latest('started_at')->get();
        $collegeAssignments = $user->collegeDeanAssignments()->with('college')->latest('started_at')->get();

        return view('admin.users.history', compact('user', 'organizationAssignments', 'collegeAssignments'));
    }

    public function suspend(User $user)
    {
        if ($user->isAdmin()) {
            return back()->with('error', 'The OSDW Head account cannot be suspended.');
        }

        $user->forceFill(['account_status' => 'suspended'])->save();
        activity('admin_users')->performedOn($user)->causedBy(auth()->user())->log('account.suspended');

        return back()->with('success', 'Account suspended.');
    }

    public function resetPassword(User $user)
    {
        if ($user->account_status === 'pending_invitation') {
            return back()->with('error', 'Pending accounts must use the invitation activation workflow.');
        }

        $status = \Illuminate\Support\Facades\Password::sendResetLink(['email' => $user->email]);
        activity('admin_users')
            ->performedOn($user)
            ->causedBy(auth()->user())
            ->withProperties(['result' => $status === \Illuminate\Support\Facades\Password::RESET_LINK_SENT ? 'sent' : 'failed'])
            ->log('account.password_reset_requested');

        return $status === \Illuminate\Support\Facades\Password::RESET_LINK_SENT
            ? back()->with('success', 'Password reset link sent to the account email.')
            : back()->with('error', 'Unable to send the password reset link.');
    }

    private function applyOrganizationClassification(array $validated, OrganizationClassifierService $classifier): array
    {
        if (empty($validated['org_name'])) {
            return $validated;
        }

        $detected = $classifier->classify($validated['org_name']);
        if (! $detected) {
            return $validated;
        }

        if (empty($validated['org_type'])) {
            $validated['org_type'] = $this->typeForClassification($detected['classification']);
        }

        if (empty($validated['college'])) {
            $validated['college'] = $detected['college_area'];
        }

        return $validated;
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
}

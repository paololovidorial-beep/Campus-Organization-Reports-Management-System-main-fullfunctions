<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\PasswordRules;
use App\Services\OrganizationAssignmentService;
use App\Services\OrganizationClassifierService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class AdminUserController extends Controller
{
    public function index()
    {
        $users = User::query()
            ->withCount(['activityRequests as activities_count'])
            ->with('organization')
            ->paginate(15);

        return view('admin.users.index', compact('users'));
    }

    public function create()
    {
        return view('admin.users.create', ['roleOptions' => User::ROLE_LABELS]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'            => 'required|string|max:255',
            'email'           => 'required|email|max:255|unique:users',
            'password'        => ['required', 'string', PasswordRules::strong(), 'confirmed'],
            'position'        => 'nullable|string|max:100',
            'org_name'        => 'nullable|string|max:255',
            'org_type'        => 'nullable|string|max:100',
            'college'         => 'nullable|string|max:100',
            'term'            => 'nullable|string|max:50',
            'school_year'     => 'nullable|string|max:20',
            'role'            => ['required', \Illuminate\Validation\Rule::in(User::ROLES)],
        ]);

        $validated = $this->applyOrganizationClassification($validated, app(OrganizationClassifierService::class));

        $validated['password'] = Hash::make($validated['password']);

        $user = User::create($validated);

        activity('admin_users')
            ->performedOn($user)
            ->causedBy(auth()->user())
            ->withProperties(['user_id' => $user->id])
            ->log('admin_user.created');

        return redirect()->route('admin.users.index')
            ->with('success', 'User created successfully!');
    }

    public function edit(User $user)
    {
        return view('admin.users.edit', [
            'user' => $user,
            'roleOptions' => User::ROLE_LABELS,
        ]);
    }

    public function update(Request $request, User $user, OrganizationAssignmentService $assignmentService)
    {
        $validated = $request->validate([
            'name'            => 'required|string|max:255',
            'email'           => 'required|email|max:255|unique:users,email,' . $user->id,
            'role'            => ['required', \Illuminate\Validation\Rule::in(User::ROLES)],
            'password'        => ['nullable', 'string', PasswordRules::strong(), 'confirmed'],
            'position'        => 'nullable|string|max:100',
            'org_name'        => 'nullable|string|max:255',
            'org_type'        => 'nullable|string|max:100',
            'college'         => 'nullable|string|max:100',
            'sc_president'    => 'nullable|string|max:255',
            'term'            => 'nullable|string|max:50',
            'school_year'     => 'nullable|string|max:20',
        ]);

        $validated = $this->applyOrganizationClassification($validated, app(OrganizationClassifierService::class));

        if ($user->isAdmin() && $validated['role'] !== User::ROLE_ADMIN) {
            if ($user->id === auth()->id() || User::query()->where('role', User::ROLE_ADMIN)->count() <= 1) {
                return back()->withInput()->withErrors([
                    'role' => 'The active OSDW Head account cannot be demoted. Assign another OSDW Head first.',
                ]);
            }
        }

        if (! empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $previousRole = $user->role;
        DB::transaction(function () use ($user, $validated, $assignmentService, $previousRole): void {
            if ($previousRole !== $validated['role']) {
                $assignmentService->closeAssignmentsForRoleChange($user, $validated['role'], auth()->user());
            }

            $user->update($validated);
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

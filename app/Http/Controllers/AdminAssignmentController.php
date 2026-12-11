<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\College;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\User;
use App\Services\OrganizationAssignmentService;
use Illuminate\Http\Request;
use App\Rules\ActiveAcademicYear;
use App\Models\CollegeDeanAssignment;

class AdminAssignmentController extends Controller
{
    public function index()
    {
        return view('admin.assignments.index', [
            'organizations' => Organization::query()->orderBy('name')->get(),
            'colleges' => College::query()->orderBy('name')->get(),
            'advisers' => User::query()->where('role', User::ROLE_ADVISER)->where('account_status', 'active')->orderBy('name')->get(),
            'secretaries' => User::query()->where('role', User::ROLE_SECRETARY)->where('account_status', 'active')->orderBy('name')->get(),
            'deans' => User::query()->where('role', User::ROLE_DEAN)->where('account_status', 'active')->orderBy('name')->get(),
            'academicYears' => AcademicYear::query()->where('is_active', true)->orderByDesc('name')->get(),
            'organizationHistory' => OrganizationAssignment::with(['organization', 'user'])->latest('started_at')->limit(100)->get(),
            'collegeHistory' => CollegeDeanAssignment::with(['college', 'user'])->latest('started_at')->limit(100)->get(),
        ]);
    }

    public function storeOrganization(Request $request, OrganizationAssignmentService $service)
    {
        $validated = $request->validate([
            'organization_id' => ['required', 'exists:organizations,id'],
            'adviser_user_id' => ['required', 'exists:users,id'],
            'secretary_user_id' => ['required', 'exists:users,id'],
            'school_year' => ['required', 'regex:/^\d{4}-\d{4}$/', 'exists:academic_years,name', new ActiveAcademicYear()],
        ]);

        $organization = Organization::findOrFail($validated['organization_id']);
        $adviser = User::findOrFail($validated['adviser_user_id']);
        $secretary = User::findOrFail($validated['secretary_user_id']);

        if (! $adviser->isAdviser() || ! $adviser->isAccountActive()) {
            return back()->withErrors(['adviser_user_id' => 'Select an active Organization Adviser account.']);
        }
        if (! $secretary->isSecretary() || ! $secretary->isAccountActive()) {
            return back()->withErrors(['secretary_user_id' => 'Select an active Organization Secretary account.']);
        }

        $service->assignOrganizationRole($organization, $adviser, OrganizationAssignment::ROLE_ADVISER, $validated['school_year'], auth()->user());
        $service->assignOrganizationRole($organization, $secretary, OrganizationAssignment::ROLE_SECRETARY, $validated['school_year'], auth()->user());

        return back()->with('success', 'Organization assignments updated.');
    }

    public function storeCollege(Request $request, OrganizationAssignmentService $service)
    {
        $validated = $request->validate([
            'college_id' => ['required', 'exists:colleges,id'],
            'dean_user_id' => ['required', 'exists:users,id'],
            'school_year' => ['required', 'regex:/^\d{4}-\d{4}$/', 'exists:academic_years,name', new ActiveAcademicYear()],
        ]);

        $college = College::findOrFail($validated['college_id']);
        $dean = User::findOrFail($validated['dean_user_id']);
        if (! $dean->isDean() || ! $dean->isAccountActive()) {
            return back()->withErrors(['dean_user_id' => 'Select an active Dean account.']);
        }

        $service->assignDean($college, $dean, $validated['school_year'], auth()->user());
        return back()->with('success', 'College Dean assignment updated.');
    }
}

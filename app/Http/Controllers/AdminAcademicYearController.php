<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminAcademicYearController extends Controller
{
    public function index()
    {
        $years = AcademicYear::query()->orderByDesc('name')->paginate(20);
        return view('admin.academic-years.index', compact('years'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'regex:/^\d{4}-\d{4}$/', 'unique:academic_years,name'],
            'is_active' => ['sometimes', 'boolean'],
        ], [], ['name' => 'academic year']);

        DB::transaction(function () use ($validated, $request): void {
            AcademicYear::query()->lockForUpdate()->get();

            if ($request->boolean('is_active')) {
                AcademicYear::query()->update(['is_active' => false, 'active_guard' => null]);
            }

            AcademicYear::create([
                'name' => $validated['name'],
                'is_active' => $request->boolean('is_active'),
                'active_guard' => $request->boolean('is_active') ? 'active' : null,
            ]);
        });

        return back()->with('success', 'Academic year created.');
    }

    public function update(Request $request, AcademicYear $academicYear)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'regex:/^\d{4}-\d{4}$/', Rule::unique('academic_years', 'name')->ignore($academicYear->id)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($academicYear, $validated, $request): void {
            AcademicYear::query()->lockForUpdate()->get();

            if ($request->boolean('is_active')) {
                AcademicYear::query()->update(['is_active' => false, 'active_guard' => null]);
                $academicYear->update([
                    'name' => $validated['name'],
                    'is_active' => true,
                    'active_guard' => 'active',
                ]);
                return;
            }

            $academicYear->update([
                'name' => $validated['name'],
                'is_active' => false,
                'active_guard' => null,
            ]);
        });

        return back()->with('success', 'Academic year updated.');
    }

    public function close(AcademicYear $academicYear)
    {
        DB::transaction(function () use ($academicYear): void {
            $academicYear->update(['is_active' => false, 'active_guard' => null]);
        });
        activity('academic_years')->performedOn($academicYear)->causedBy(auth()->user())->log('academic_year.closed');
        return back()->with('success', 'Academic year closed.');
    }
}

<x-app-layout>
<div class="max-w-6xl mx-auto py-6">
    <div class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
        <div>
            <a href="{{ route('admin.organizations.index') }}" class="inline-flex items-center gap-2 text-slate-500 hover:text-slate-700 text-sm">← Back</a>
            <h1 class="mt-3 text-3xl font-bold text-slate-900">Edit Organization</h1>
            <p class="mt-2 text-sm text-slate-500 max-w-2xl">Update the organization account, logo, and secretary assignment in a single place.</p>
        </div>
    </div>

    <form action="{{ route('admin.organizations.update', $organization) }}" method="POST" enctype="multipart/form-data" class="space-y-6 bg-white rounded-3xl border border-slate-200 p-4 sm:p-6 shadow-sm" data-unsaved-changes data-swal-loading data-swal-loading-title="Updating organization" data-swal-loading-message="Organization information is being saved.">
        @csrf @method('PATCH')

        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-3xl border border-slate-200 bg-slate-50 p-4 sm:p-6">
                <h2 class="text-lg font-semibold text-slate-900 mb-5">Organization Information</h2>
                <div class="space-y-4">
                    <div>
                        <label for="name" class="block text-sm font-semibold text-slate-700 mb-2">Organization Name *</label>
                        <input id="name" name="name" value="{{ old('name', $organization->name) }}" required
                               class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100" />
                        @error('name')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="type" class="block text-sm font-semibold text-slate-700 mb-2">Organization Type *</label>
                        <select id="type" name="type" required
                                class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100">
                            <option value="">Select type</option>
                            <option value="Major Student Organization" {{ old('type', $organization->type) == 'Major Student Organization' ? 'selected' : '' }}>Major Student Organization</option>
                            <option value="Minor Student Organization" {{ old('type', $organization->type) == 'Minor Student Organization' ? 'selected' : '' }}>Minor Student Organization</option>
                            <option value="Specialized Student Organization" {{ old('type', $organization->type) == 'Specialized Student Organization' ? 'selected' : '' }}>Specialized Student Organization</option>
                        </select>
                        @error('type')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="college_id" class="block text-sm font-semibold text-slate-700 mb-2">College / Unit <span class="text-rose-500">*</span></label>
                        <select id="college_id" name="college_id" required
                                class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100">
                            <option value="">Select college</option>
                            @foreach($colleges as $college)
                            <option value="{{ $college->id }}" @selected((string) old('college_id', $organization->college_id) === (string) $college->id)>{{ $college->name }}{{ $college->code ? ' ('.$college->code.')' : '' }}</option>
                            @endforeach
                        </select>
                        @error('college_id')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="logo" class="block text-sm font-semibold text-slate-700 mb-2">Organization Logo</label>
                        <input id="logo" type="file" name="logo" accept="image/*"
                               class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100" />
                        @error('logo')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="storage_limit_mb" class="block text-sm font-semibold text-slate-700 mb-2">Storage limit (MB)</label>
                        <input id="storage_limit_mb" type="number" name="storage_limit_mb" min="1" max="102400" required value="{{ old('storage_limit_mb', $organization->storage_limit_mb ?? 500) }}"
                               class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100" />
                        @error('storage_limit_mb')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="sc_president" class="block text-sm font-semibold text-slate-700 mb-2">Secretary / SC Head</label>
                        <input id="sc_president" name="sc_president" value="{{ old('sc_president', $organization->sc_president) }}"
                               class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="term" class="block text-sm font-semibold text-slate-700 mb-2">Term <span class="text-rose-500">*</span></label>
                            <select id="term" name="term" required
                                    class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100">
                                <option value="">Select term</option>
                                <option value="1st Term" {{ old('term',$organization->term)=='1st Term'?'selected':'' }}>1st Term</option>
                                <option value="2nd Term" {{ old('term',$organization->term)=='2nd Term'?'selected':'' }}>2nd Term</option>
                            </select>
                            @error('term')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="school_year" class="block text-sm font-semibold text-slate-700 mb-2">School Year <span class="text-rose-500">*</span></label>
                            <input id="school_year" name="school_year" required value="{{ old('school_year', $organization->school_year) }}"
                                   class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100"
                                   placeholder="e.g. 2026-2027" />
                            @error('school_year')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div>
                        <label for="description" class="block text-sm font-semibold text-slate-700 mb-2">Description</label>
                        <textarea id="description" name="description" rows="4"
                                  class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100">{{ old('description', $organization->description) }}</textarea>
                    </div>
                    <div class="flex items-center gap-3">
                        <input id="is_active" type="checkbox" name="is_active" value="1" {{ old('is_active', $organization->is_active) ? 'checked' : '' }} class="h-4 w-4 rounded border-slate-300 text-orange-600 focus:ring-orange-500" />
                        <label for="is_active" class="text-sm font-semibold text-slate-700">Active Organization</label>
                    </div>
                </div>
            </div>

            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-semibold text-slate-900 mb-5">Secretary Account</h2>
                <div class="space-y-4">
                    <div>
                        <label for="secretary_user_id" class="block text-sm font-semibold text-slate-700 mb-2">Assigned Secretary *</label>
                        <select id="secretary_user_id" name="secretary_user_id" required class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm">
                            <option value="">Select a Secretary</option>
                            @foreach($secretaries as $secretary)
                                <option value="{{ $secretary->id }}" @selected((string) old('secretary_user_id', $currentSecretaryId) === (string) $secretary->id)>{{ $secretary->name }} — {{ $secretary->email }}</option>
                            @endforeach
                        </select>
                        @error('secretary_user_id')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="adviser_user_id" class="block text-sm font-semibold text-slate-700 mb-2">Assigned Adviser *</label>
                        <select id="adviser_user_id" name="adviser_user_id" required class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm">
                            <option value="">Select an Adviser</option>
                            @foreach($advisers as $adviser)
                                <option value="{{ $adviser->id }}" @selected((string) old('adviser_user_id', $currentAdviserId) === (string) $adviser->id)>{{ $adviser->name }} — {{ $adviser->email }}</option>
                            @endforeach
                        </select>
                        @error('adviser_user_id')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    @error('assignment')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                    @error('school_year')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                </div>
                <p class="mt-5 text-sm text-slate-500">Assignment changes are recorded with their school year and remain in the assignment history.</p>
                <div class="mt-6 space-y-4">
                    @if($organization->members->count())
                        @foreach($organization->members as $member)
                            <div class="rounded-3xl border border-slate-200 bg-slate-50 p-4">
                                <p class="text-sm font-semibold text-slate-900">{{ $member->name }}</p>
                                <p class="mt-1 text-sm text-slate-500">{{ $member->email }}</p>
                                <p class="mt-2 text-xs uppercase tracking-[0.2em] text-slate-400">Position</p>
                                <p class="mt-1 text-sm text-slate-700">{{ $member->position ?? 'Secretary' }}</p>
                            </div>
                        @endforeach
                    @else
                        <div class="rounded-3xl border border-slate-200 bg-slate-50 p-4">
                            <p class="text-sm text-slate-500">No secretary account linked yet.</p>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
            <button type="submit" class="inline-flex items-center justify-center rounded-3xl bg-orange-600 px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-orange-700">Update Organization</button>
            <a href="{{ route('admin.organizations.index') }}" class="inline-flex items-center justify-center rounded-3xl border border-slate-200 bg-white px-6 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-100">Cancel</a>
        </div>
    </form>

    <section class="mt-6 rounded-3xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
        <h2 class="text-lg font-semibold text-slate-900">Assignment History</h2>
        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[640px] text-left text-sm">
                <thead class="border-b text-xs uppercase text-slate-500"><tr><th class="py-2 pr-4">Role / College</th><th class="py-2 pr-4">Assigned to</th><th class="py-2 pr-4">School year</th><th class="py-2 pr-4">Period</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($collegeAssignmentHistory as $assignment)
                        <tr><td class="py-3 pr-4">College: {{ $assignment->college?->name ?? 'Unknown' }}</td><td class="py-3 pr-4">—</td><td class="py-3 pr-4">{{ $assignment->school_year ?? '—' }}</td><td class="py-3 pr-4">{{ $assignment->started_at?->toDateString() }} – {{ $assignment->ended_at?->toDateString() ?? 'Current' }}</td></tr>
                    @endforeach
                    @foreach($organizationAssignmentHistory as $assignment)
                        <tr><td class="py-3 pr-4">{{ \App\Models\User::ROLE_LABELS[$assignment->role] ?? $assignment->role }}</td><td class="py-3 pr-4">{{ $assignment->assignee_name ?? $assignment->user?->name ?? 'Deleted account' }}</td><td class="py-3 pr-4">{{ $assignment->school_year ?? '—' }}</td><td class="py-3 pr-4">{{ $assignment->started_at?->toDateString() }} – {{ $assignment->ended_at?->toDateString() ?? 'Current' }}</td></tr>
                    @endforeach
                    @if($collegeAssignmentHistory->isEmpty() && $organizationAssignmentHistory->isEmpty())
                        <tr><td colspan="4" class="py-4 text-slate-500">No assignment history is recorded.</td></tr>
                    @endif
                </tbody>
            </table>
        </div>
    </section>
</div>
</x-app-layout>

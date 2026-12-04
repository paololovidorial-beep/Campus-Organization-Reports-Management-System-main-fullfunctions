<x-app-layout>
<div class="max-w-6xl mx-auto py-6">
    <div class="flex flex-col md:flex-row justify-between items-start gap-4 mb-6">
        <div>
            <a href="{{ route('admin.organizations.index') }}" class="inline-flex items-center gap-2 text-slate-500 hover:text-slate-700 text-sm">← Back</a>
            <h2 class="mt-3 text-3xl font-bold text-slate-900">Create Organization Account</h2>
            <p class="mt-2 text-sm text-slate-500 max-w-2xl">Register the organization and create the secretary account in one clean workflow.</p>
        </div>
    </div>

    <form action="{{ route('admin.organizations.store') }}" method="POST" enctype="multipart/form-data" class="space-y-6" data-loading data-loading-text="Uploading…" data-unsaved-changes data-swal-loading data-swal-loading-title="Creating organization" data-swal-loading-message="Organization information is being saved.">
        @csrf

        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-3xl border border-slate-200 bg-white p-4 sm:p-6 shadow-sm">
                <h3 class="text-lg font-semibold text-slate-900 mb-5">Organization Information</h3>
                <div class="space-y-4">
                    <div>
                        <label for="name" class="block text-sm font-semibold text-slate-700 mb-2">Organization Name <span class="text-rose-500">*</span></label>
                        <input id="name" name="name" value="{{ old('name') }}" required
                               class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100"
                               placeholder="e.g. CITE-SC" />
                        @error('name')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="type" class="block text-sm font-semibold text-slate-700 mb-2">Organization Type <span class="text-rose-500">*</span></label>
                        <select id="type" name="type" required
                                class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100">
                            <option value="">Select type</option>
                            <option value="Major Student Organization" {{ old('type')=='Major Student Organization' ? 'selected' : '' }}>Major Student Organization</option>
                            <option value="Minor Student Organization" {{ old('type')=='Minor Student Organization' ? 'selected' : '' }}>Minor Student Organization</option>
                            <option value="Specialized Student Organization" {{ old('type')=='Specialized Student Organization' ? 'selected' : '' }}>Specialized Student Organization</option>
                        </select>
                        @error('type')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="college" class="block text-sm font-semibold text-slate-700 mb-2">College / Unit <span class="text-rose-500">*</span></label>
                        <select id="college" name="college" required
                                class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100">
                            <option value="">Select college</option>
                            <option value="CTED" {{ old('college')=='CTED' ? 'selected' : '' }}>CTED</option>
                            <option value="CCJE" {{ old('college')=='CCJE' ? 'selected' : '' }}>CCJE</option>
                            <option value="CHM" {{ old('college')=='CHM' ? 'selected' : '' }}>CHM</option>
                            <option value="CFAS" {{ old('college')=='CFAS' ? 'selected' : '' }}>CFAS</option>
                            <option value="CBEA" {{ old('college')=='CBEA' ? 'selected' : '' }}>CBEA</option>
                            <option value="CIT" {{ old('college')=='CIT' ? 'selected' : '' }}>CIT</option>
                            <option value="CICS" {{ old('college')=='CICS' ? 'selected' : '' }}>CICS</option>
                            <option value="University-Wide" {{ old('college')=='University-Wide' ? 'selected' : '' }}>University-Wide</option>
                        </select>
                        @error('college')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                        @error('college')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="logo" class="block text-sm font-semibold text-slate-700 mb-2">Organization Logo</label>
                        <input id="logo" type="file" name="logo" accept="image/*"
                               class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100" />
                        @error('logo')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="storage_limit_mb" class="block text-sm font-semibold text-slate-700 mb-2">Storage limit (MB)</label>
                        <input id="storage_limit_mb" type="number" name="storage_limit_mb" min="1" max="102400" required value="{{ old('storage_limit_mb', 500) }}"
                               class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100" />
                        @error('storage_limit_mb')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="sc_president" class="block text-sm font-semibold text-slate-700 mb-2">Secretary / SC Head</label>
                        <input id="sc_president" name="sc_president" value="{{ old('sc_president') }}"
                               class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100"
                               placeholder="Secretary full name" />
                        @error('sc_president')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="term" class="block text-sm font-semibold text-slate-700 mb-2">Term <span class="text-rose-500">*</span></label>
                            <select id="term" name="term" required
                                    class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100">
                                <option value="">Select term</option>
                                <option value="1st Term" {{ old('term')=='1st Term' ? 'selected' : '' }}>1st Term</option>
                                <option value="2nd Term" {{ old('term')=='2nd Term' ? 'selected' : '' }}>2nd Term</option>
                            </select>
                            @error('term')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="school_year" class="block text-sm font-semibold text-slate-700 mb-2">School Year <span class="text-rose-500">*</span></label>
                            <input id="school_year" name="school_year" required value="{{ old('school_year', now()->year . '-' . (now()->year + 1)) }}"
                                   class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100"
                                placeholder="e.g. 2026-2027" />
                            <p class="mt-1 text-xs text-slate-500">Monitoring only shows GPOAs that match this term and school year.</p>
                            @error('school_year')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <div>
                        <label for="description" class="block text-sm font-semibold text-slate-700 mb-2">Description</label>
                        <textarea id="description" name="description" rows="4"
                                  class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100"
                                  placeholder="Short summary of the organization">{{ old('description') }}</textarea>
                    </div>
                </div>
            </div>

            <div class="rounded-3xl border border-slate-200 bg-white p-4 sm:p-6 shadow-sm">
                <h3 class="text-lg font-semibold text-slate-900 mb-5">Secretary Account</h3>
                <div class="space-y-4">
                    <div>
                        <label for="secretary_name" class="block text-sm font-semibold text-slate-700 mb-2">Secretary Name <span class="text-rose-500">*</span></label>
                        <input id="secretary_name" name="secretary_name" value="{{ old('secretary_name') }}" required
                               class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100"
                               placeholder="Full name" />
                        @error('secretary_name')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="secretary_student_number" class="block text-sm font-semibold text-slate-700 mb-2">Student Number</label>
                        <input id="secretary_student_number" name="secretary_student_number" value="{{ old('secretary_student_number') }}"
                               class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100"
                               placeholder="e.g. 2025-12345" />
                        @error('secretary_student_number')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="secretary_email" class="block text-sm font-semibold text-slate-700 mb-2">School Email <span class="text-rose-500">*</span></label>
                        <input id="secretary_email" name="secretary_email" value="{{ old('secretary_email') }}" required type="email"
                               class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100"
                               placeholder="secretary@school.edu" />
                        @error('secretary_email')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="secretary_username" class="block text-sm font-semibold text-slate-700 mb-2">Username</label>
                        <input id="secretary_username" name="secretary_username" value="{{ old('secretary_username') }}"
                               class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100"
                               placeholder="username" />
                        @error('secretary_username')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="secretary_password" class="block text-sm font-semibold text-slate-700 mb-2">Temporary Password <span class="text-rose-500">*</span></label>
                            <input id="secretary_password" name="secretary_password" required type="password" autocomplete="new-password"
                                   class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100"
                                   placeholder="Enter temporary password" />
                            <div id="secretary-password-strength" class="org-password-strength" aria-live="polite" aria-atomic="true" hidden>
                                <div class="org-password-strength__bar" aria-hidden="true"><span id="secretary-password-strength-fill" class="org-password-strength__fill"></span></div>
                                <div id="secretary-password-strength-label" class="org-password-strength__label">Password strength:</div>
                            </div>
                            <ul class="org-password-requirements" aria-live="polite">
                                <li class="org-password-requirement" data-secretary-password-rule="length"><span class="org-password-requirement__icon" aria-hidden="true">✓</span><span>At least 8 characters</span></li>
                                <li class="org-password-requirement" data-secretary-password-rule="uppercase"><span class="org-password-requirement__icon" aria-hidden="true">✓</span><span>Uppercase letter</span></li>
                                <li class="org-password-requirement" data-secretary-password-rule="lowercase"><span class="org-password-requirement__icon" aria-hidden="true">✓</span><span>Lowercase letter</span></li>
                                <li class="org-password-requirement" data-secretary-password-rule="number"><span class="org-password-requirement__icon" aria-hidden="true">✓</span><span>Number</span></li>
                                <li class="org-password-requirement" data-secretary-password-rule="symbol"><span class="org-password-requirement__icon" aria-hidden="true">✓</span><span>Symbol</span><span class="org-password-requirement__note">Recommended</span></li>
                            </ul>
                            @error('secretary_password')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="secretary_password_confirmation" class="block text-sm font-semibold text-slate-700 mb-2">Confirm Password <span class="text-rose-500">*</span></label>
                            <input id="secretary_password_confirmation" name="secretary_password_confirmation" required type="password" autocomplete="new-password"
                                   class="w-full rounded-3xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100"
                                   placeholder="Confirm password" />
                            <div id="secretary-password-match-status" class="org-password-match-status" aria-live="polite">Passwords match: No</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center gap-3">
            <button type="submit" class="inline-flex items-center justify-center rounded-3xl bg-orange-600 px-6 py-3 text-sm font-semibold text-black shadow-sm hover:bg-orange-700">Create Account</button>
            <a href="{{ route('admin.organizations.index') }}" class="inline-flex items-center justify-center rounded-3xl border border-slate-200 bg-white px-6 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</a>
        </div>
    </form>
</div>
@push('scripts')
    <link rel="stylesheet" href="{{ asset('css/password-strength.css') }}">
    <script src="{{ asset('js/password-strength.js') }}" defer></script>
@endpush
</x-app-layout>

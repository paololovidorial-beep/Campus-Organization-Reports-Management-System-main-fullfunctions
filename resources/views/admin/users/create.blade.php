<x-app-layout>
<div class="mb-6">
    <a href="{{ route('admin.users.index') }}" class="text-sm font-medium text-blue-600 hover:text-blue-800">← Back to User Management</a>
    <h2 class="mt-3 text-3xl font-bold text-gray-800">Create New Account</h2>
    <p class="mt-1 text-sm text-gray-500">The account will remain pending until the recipient activates it.</p>
</div>

<div class="max-w-2xl rounded-xl border border-gray-200 bg-white p-4 sm:p-8">
    <form action="{{ route('admin.users.store') }}" method="POST" class="space-y-6" x-data="{ role: '{{ old('role', 'organization_secretary') }}' }" data-swal-loading data-swal-loading-title="Creating account" data-swal-loading-message="The invitation is being prepared.">
        @csrf
        <div>
            <label for="name" class="mb-2 block text-sm font-semibold text-gray-700">Full Name *</label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" required class="w-full rounded-lg border-gray-300 px-4 py-2.5">
            @error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="email" class="mb-2 block text-sm font-semibold text-gray-700">Institutional Email *</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required class="w-full rounded-lg border-gray-300 px-4 py-2.5">
            @error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="contact_number" class="mb-2 block text-sm font-semibold text-gray-700">Contact Number</label>
            <input id="contact_number" type="text" name="contact_number" value="{{ old('contact_number') }}" class="w-full rounded-lg border-gray-300 px-4 py-2.5">
        </div>
        <div>
            <label for="role" class="mb-2 block text-sm font-semibold text-gray-700">Role *</label>
            <select id="role" name="role" x-model="role" required class="w-full rounded-lg border-gray-300 px-4 py-2.5">
                @foreach($roleOptions as $value => $label)
                    <option value="{{ $value }}" @selected(old('role', 'organization_secretary') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('role')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>

        <div x-show="role === 'dean'" x-cloak>
            <label for="college_id" class="mb-2 block text-sm font-semibold text-gray-700">College *</label>
            <select id="college_id" name="college_id" class="w-full rounded-lg border-gray-300 px-4 py-2.5">
                <option value="">Select a college</option>
                @foreach($colleges as $college)<option value="{{ $college->id }}" @selected(old('college_id') == $college->id)>{{ $college->name }}</option>@endforeach
            </select>
            @error('college_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>

        <div x-show="role === 'organization_adviser' || role === 'organization_secretary'" x-cloak>
            <label for="organization_id" class="mb-2 block text-sm font-semibold text-gray-700">Student Organization *</label>
            <select id="organization_id" name="organization_id" class="w-full rounded-lg border-gray-300 px-4 py-2.5">
                <option value="">Select an organization</option>
                @foreach($organizations as $organization)<option value="{{ $organization->id }}" @selected(old('organization_id') == $organization->id)>{{ $organization->name }}</option>@endforeach
            </select>
            @error('organization_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>

        <div>
            <label for="school_year" class="mb-2 block text-sm font-semibold text-gray-700">Academic Year *</label>
            <select id="school_year" name="school_year" required class="w-full rounded-lg border-gray-300 px-4 py-2.5">
                <option value="">Select an academic year</option>
                @foreach($academicYears as $year)<option value="{{ $year->name }}" @selected(old('school_year') === $year->name)>{{ $year->name }}</option>@endforeach
            </select>
            @error('school_year')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>

        <div class="flex flex-col gap-3 border-t pt-6 sm:flex-row">
            <button type="submit" class="min-h-11 rounded-lg bg-orange-600 px-6 py-2.5 font-bold text-white hover:bg-orange-700">Create &amp; Send Invitation</button>
            <a href="{{ route('admin.users.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-gray-200 px-6 py-2.5 font-bold text-gray-800">Cancel</a>
        </div>
    </form>
</div>
</x-app-layout>

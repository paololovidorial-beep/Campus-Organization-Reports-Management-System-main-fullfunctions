<x-app-layout>
    <div class="mx-auto max-w-3xl py-6">
        <a href="{{ route('admin.colleges.index') }}" class="text-sm font-medium text-slate-500 hover:text-slate-800">← Back to Colleges</a>
        <h1 class="mb-6 mt-3 text-2xl font-bold text-slate-900">{{ $college->exists ? 'Edit College' : 'Add College' }}</h1>
        <form action="{{ $formAction }}" method="POST" class="space-y-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
            @csrf
            @if($method !== 'POST') @method($method) @endif
            <div>
                <label for="name" class="mb-1 block text-sm font-semibold text-slate-700">College name *</label>
                <input id="name" name="name" required maxlength="255" value="{{ old('name', $college->name) }}" class="w-full rounded-lg border-slate-300 focus:border-orange-500 focus:ring-orange-500">
                @error('name')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="code" class="mb-1 block text-sm font-semibold text-slate-700">Short code</label>
                <input id="code" name="code" maxlength="50" value="{{ old('code', $college->code) }}" class="w-full rounded-lg border-slate-300 focus:border-orange-500 focus:ring-orange-500">
                @error('code')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="dean_user_id" class="mb-1 block text-sm font-semibold text-slate-700">Assigned Dean *</label>
                <select id="dean_user_id" name="dean_user_id" required class="w-full rounded-lg border-slate-300 focus:border-orange-500 focus:ring-orange-500">
                    <option value="">Select a Dean</option>
                    @foreach($deans as $dean)
                        <option value="{{ $dean->id }}" @selected((string) old('dean_user_id', $currentDeanId ?? '') === (string) $dean->id)>{{ $dean->name }} — {{ $dean->email }}</option>
                    @endforeach
                </select>
                @error('dean_user_id')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                @if($deans->isEmpty())<p class="mt-1 text-sm text-amber-700">Create a Dean account in Manage Users first.</p>@endif
            </div>
            <div>
                <label for="school_year" class="mb-1 block text-sm font-semibold text-slate-700">Assignment school year *</label>
                <input id="school_year" name="school_year" required pattern="\d{4}-\d{4}" value="{{ old('school_year', $schoolYear ?? now()->year . '-' . (now()->year + 1)) }}" placeholder="2026-2027" class="w-full rounded-lg border-slate-300 focus:border-orange-500 focus:ring-orange-500">
                @error('school_year')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
            </div>
            <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $college->is_active ?? true)) class="rounded border-slate-300 text-orange-600 focus:ring-orange-500">
                Active college
            </label>
            @error('is_active')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
            <div class="flex flex-col gap-3 sm:flex-row">
                <button class="min-h-11 rounded-lg bg-orange-600 px-5 py-2.5 font-semibold text-white hover:bg-orange-700">Save College</button>
                <a href="{{ route('admin.colleges.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-slate-300 px-5 py-2.5 font-semibold text-slate-700 hover:bg-slate-50">Cancel</a>
            </div>
        </form>
        @if(isset($deanAssignmentHistory))
            <section class="mt-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                <h2 class="text-lg font-semibold text-slate-900">Dean Assignment History</h2>
                <div class="mt-3 space-y-3">
                    @forelse($deanAssignmentHistory as $assignment)
                        <div class="rounded-lg border border-slate-100 p-3 text-sm">
                            <p class="font-semibold text-slate-800">{{ $assignment->assignee_name ?? $assignment->user?->name ?? 'Deleted account' }}</p>
                            <p class="mt-1 text-slate-500">{{ $assignment->school_year ?? '—' }} · {{ $assignment->started_at?->toDateString() }} – {{ $assignment->ended_at?->toDateString() ?? 'Current' }}</p>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No Dean assignment history is recorded.</p>
                    @endforelse
                </div>
            </section>
        @endif
    </div>
</x-app-layout>

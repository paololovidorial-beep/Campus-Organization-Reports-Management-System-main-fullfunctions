<x-app-layout>
<div class="mx-auto max-w-5xl py-6">
    <div class="mb-6"><h1 class="text-2xl font-bold text-slate-900">Academic Year Management</h1><p class="mt-1 text-sm text-slate-600">Create, activate, and close academic years.</p></div>
    @if(session('success'))<div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>@endif

    <form method="POST" action="{{ route('admin.academic-years.store') }}" class="mb-6 grid gap-3 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:grid-cols-[1fr_auto_auto] sm:items-end">
        @csrf
        <div><label for="name" class="mb-1 block text-sm font-semibold text-slate-700">Academic Year</label><input id="name" name="name" required pattern="\d{4}-\d{4}" placeholder="2026-2027" class="w-full rounded-lg border-slate-300"></div>
        <label class="inline-flex min-h-11 items-center gap-2"><input type="checkbox" name="is_active" value="1" class="rounded border-slate-300"> Set active</label>
        <button class="min-h-11 rounded-lg bg-orange-600 px-5 font-semibold text-white">Create</button>
    </form>

    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full text-sm"><thead class="bg-slate-50"><tr><th class="p-4 text-left">Academic Year</th><th class="p-4 text-left">Status</th><th class="p-4 text-right">Actions</th></tr></thead><tbody class="divide-y">
        @forelse($years as $year)
            <tr><td class="p-4 font-semibold">{{ $year->name }}</td><td class="p-4"><span class="rounded-full px-2 py-1 text-xs font-semibold {{ $year->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ $year->is_active ? 'Active' : 'Closed' }}</span></td><td class="p-4"><div class="flex justify-end gap-2">
                <form method="POST" action="{{ route('admin.academic-years.update', $year) }}">@csrf @method('PATCH')<input type="hidden" name="name" value="{{ $year->name }}"><input type="hidden" name="is_active" value="1"><button class="rounded-lg bg-emerald-50 px-3 py-2 font-semibold text-emerald-700">Set Active</button></form>
                @if($year->is_active)<form method="POST" action="{{ route('admin.academic-years.close', $year) }}">@csrf<button class="rounded-lg bg-slate-100 px-3 py-2 font-semibold text-slate-700">Close</button></form>@endif
            </div></td></tr>
        @empty<tr><td colspan="3" class="p-8 text-center text-slate-500">No academic years found.</td></tr>@endforelse
        </tbody></table>
    </div><div class="mt-4">{{ $years->links() }}</div>
</div>
</x-app-layout>

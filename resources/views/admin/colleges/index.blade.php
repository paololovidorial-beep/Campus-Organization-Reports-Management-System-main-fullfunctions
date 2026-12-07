<x-app-layout>
    <div class="mx-auto max-w-6xl py-6">
        <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Manage Colleges</h1>
                <p class="mt-1 text-sm text-slate-600">Maintain college records and school-year Dean assignments.</p>
            </div>
            <a href="{{ route('admin.colleges.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-orange-600 px-5 py-2.5 font-semibold text-white hover:bg-orange-700">Add College</a>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="p-4 font-semibold">College</th>
                            <th class="p-4 font-semibold">Dean</th>
                            <th class="p-4 font-semibold">Organizations</th>
                            <th class="p-4 font-semibold">Status</th>
                            <th class="p-4 text-right font-semibold">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($colleges as $college)
                            @php($deanAssignment = $college->deanAssignments->first())
                            <tr>
                                <td class="p-4">
                                    <div class="font-semibold text-slate-900">{{ $college->name }}</div>
                                    @if($college->code)<div class="text-xs text-slate-500">{{ $college->code }}</div>@endif
                                </td>
                                <td class="p-4">
                                    {{ $deanAssignment?->assignee_name ?? $deanAssignment?->user?->name ?? 'Not assigned' }}
                                    @if($deanAssignment?->school_year)<div class="text-xs text-slate-500">{{ $deanAssignment->school_year }}</div>@endif
                                </td>
                                <td class="p-4">{{ $college->organizations_count }}</td>
                                <td class="p-4">
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $college->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $college->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="p-4 text-right"><a href="{{ route('admin.colleges.edit', $college) }}" class="font-semibold text-orange-700 hover:text-orange-900">Edit</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-8 text-center text-slate-500">No colleges have been added yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-4">{{ $colleges->links() }}</div>
    </div>
</x-app-layout>

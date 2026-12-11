<x-app-layout>
    <div class="mb-6">
        <a href="{{ route('admin.users.index') }}" class="text-sm font-medium text-blue-600">← Back to User Management</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Assignment History</h1>
        <p class="text-sm text-slate-600">{{ $user->name }} · {{ $user->roleLabel() }}</p>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="font-bold text-slate-900">Organization Assignments</h2>
            <div class="mt-4 space-y-3">
                @forelse($organizationAssignments as $assignment)
                    <article class="rounded-lg border border-slate-200 p-3 text-sm">
                        <p class="font-semibold">{{ $assignment->organization?->name ?? 'Organization unavailable' }}</p>
                        <p class="text-slate-600">{{ str_replace('_', ' ', $assignment->role) }} · SY {{ $assignment->school_year ?? 'Unspecified' }}</p>
                        <p class="text-xs text-slate-500">{{ $assignment->started_at?->format('M d, Y') }} – {{ $assignment->ended_at?->format('M d, Y') ?? 'Current' }}</p>
                    </article>
                @empty
                    <p class="text-sm text-slate-500">No organization assignments.</p>
                @endforelse
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="font-bold text-slate-900">College Assignments</h2>
            <div class="mt-4 space-y-3">
                @forelse($collegeAssignments as $assignment)
                    <article class="rounded-lg border border-slate-200 p-3 text-sm">
                        <p class="font-semibold">{{ $assignment->college?->name ?? 'College unavailable' }}</p>
                        <p class="text-slate-600">Dean · SY {{ $assignment->school_year ?? 'Unspecified' }}</p>
                        <p class="text-xs text-slate-500">{{ $assignment->started_at?->format('M d, Y') }} – {{ $assignment->ended_at?->format('M d, Y') ?? 'Current' }}</p>
                    </article>
                @empty
                    <p class="text-sm text-slate-500">No college assignments.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-app-layout>

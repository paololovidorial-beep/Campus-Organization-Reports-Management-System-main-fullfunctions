<x-app-layout>
    <div class="mx-auto max-w-7xl space-y-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-orange-800">{{ $user->roleLabel() }}</p>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">{{ $user->isDean() ? 'Dean Dashboard' : 'Adviser Dashboard' }}</h1>
                <p class="mt-1 text-sm text-slate-600">Review submissions and monitor your assigned organizations.</p>
            </div>
            @if($unreadCount > 0)
                <a href="{{ route('notifications.index') }}" class="inline-flex min-h-11 items-center rounded-lg border border-orange-200 bg-orange-50 px-4 text-sm font-semibold text-orange-900">
                    {{ $unreadCount }} unread notification{{ $unreadCount === 1 ? '' : 's' }}
                </a>
            @endif
        </header>

        @if($user->isDean())
            <div class="flex justify-end">
                <a href="{{ route('reports.college-summary') }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-800 hover:bg-slate-50">View college activity report</a>
            </div>
        @endif

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Pending review queues">
            @foreach([
                ['GPOA submissions', $reviewCounts['gpoas'], route('gpoa.review.index')],
                ['Activity requests', $reviewCounts['activity_requests'], route('activity-requests.review.index')],
                ['Accomplishment reports', $reviewCounts['activity_reports'], route('activity-reports.review.index')],
                ['Accreditation submissions', $reviewCounts['accreditation'], route('accreditation.review.index')],
            ] as [$label, $count, $url])
                <a href="{{ $url }}" class="rounded-xl border border-slate-200 border-t-4 border-t-orange-700 bg-white p-5 shadow-sm transition hover:border-orange-300 hover:shadow-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-orange-700">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">{{ $label }}</p>
                    <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-900">{{ $count }}</p>
                    <p class="mt-1 text-xs text-slate-600">Awaiting your review</p>
                </a>
            @endforeach
        </section>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-4 py-3">
                <h2 class="font-semibold text-slate-900">Assigned organizations</h2>
                <p class="mt-1 text-xs text-slate-600">{{ $organizations->count() }} organization{{ $organizations->count() === 1 ? '' : 's' }} in your current assignment scope</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-600">
                        <tr><th class="px-4 py-3">Organization</th><th class="px-4 py-3">College</th><th class="px-4 py-3">Classification</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($organizations as $organization)
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $organization->name }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $organization->collegeRecord?->name ?? $organization->college ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $organization->type ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-4 py-8 text-center text-slate-600">No organizations are currently assigned to you.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm" aria-label="Upcoming deadlines">
            <h2 class="font-semibold text-slate-900">Upcoming deadlines · next 30 days</h2>
            <div class="mt-3 divide-y divide-slate-100">
                @forelse($upcomingDeadlines as $deadline)
                    <div class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                        <span class="text-slate-700">{{ str($deadline->document_type)->replace('_', ' ')->title() }} · {{ $deadline->term }} / {{ $deadline->school_year }}</span>
                        <time class="font-semibold text-slate-900" datetime="{{ $deadline->deadline_date->toDateString() }}">{{ $deadline->deadline_date->format('M j, Y') }}</time>
                    </div>
                @empty
                    <p class="py-3 text-sm text-slate-600">No configured deadlines are approaching for your assigned organizations.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-app-layout>

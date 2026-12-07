<x-app-layout>
    <div class="mx-auto max-w-7xl space-y-6">
        <header>
            <a href="{{ route('accreditation.index') }}" class="text-sm font-semibold text-orange-900 underline underline-offset-2">&larr; Accreditation</a>
            <p class="mt-4 text-xs font-semibold uppercase tracking-wide text-orange-800">Assigned organizations only</p>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">Accreditation review queue</h1>
            <p class="mt-1 text-sm text-slate-600">Submissions currently waiting at your assigned review stage.</p>
        </header>
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-600"><tr><th class="px-4 py-3">Organization</th><th class="px-4 py-3">College</th><th class="px-4 py-3">Cycle</th><th class="px-4 py-3">Version</th><th class="px-4 py-3">Submitted</th><th class="px-4 py-3"><span class="sr-only">Review</span></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($submissions as $submission)
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $submission->organization?->name }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $submission->organization?->collegeRecord?->name ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $submission->cycle?->school_year }}</td>
                                <td class="px-4 py-3 text-slate-700">v{{ $submission->version }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $submission->submitted_at?->format('M j, Y') }}</td>
                                <td class="px-4 py-3 text-right"><a href="{{ route('accreditation.show', $submission) }}" class="font-semibold text-orange-900 underline underline-offset-2">Review</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No accreditation submissions are waiting for your review.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-100 px-4 py-3">{{ $submissions->links() }}</div>
        </section>
    </div>
</x-app-layout>

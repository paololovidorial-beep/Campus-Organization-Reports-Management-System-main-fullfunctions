<x-app-layout>
    <div class="mx-auto max-w-2xl py-12">
        <div class="rounded-3xl border border-emerald-200 bg-emerald-50 p-6 shadow-sm">
            <p class="text-sm font-medium uppercase tracking-[0.2em] text-emerald-700">Replacement Onboarded</p>
            <h2 class="mt-3 text-3xl font-bold text-slate-900">Officer account created successfully</h2>
            <p class="mt-3 text-slate-600">The account for {{ session('replacement_name') }} has been created with an active officer profile.</p>

            <div class="mt-6 rounded-2xl border border-emerald-200 bg-white p-4">
                <p class="text-sm font-medium text-slate-600">Account activation</p>
                <p class="mt-2 text-sm text-slate-700">A secure invitation has been sent to the replacement officer's institutional email. No password is shared through this page or email.</p>
            </div>

            <div class="mt-6 flex flex-wrap gap-3">
                <a href="{{ route('admin.officers.index') }}" class="rounded-2xl bg-sky-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-sky-700">Return to officers</a>
                <a href="{{ route('admin.officers.replacement.create') }}" class="rounded-2xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Create another</a>
            </div>
        </div>
    </div>
</x-app-layout>

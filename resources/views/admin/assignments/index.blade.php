<x-app-layout>
<div class="mx-auto max-w-6xl space-y-8 py-6">
    <div><h1 class="text-2xl font-bold text-slate-900">Assignment Management</h1><p class="mt-1 text-sm text-slate-600">Maintain organization and college assignments by academic year.</p></div>
    @if(session('success'))<div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>@endif

    <div class="grid gap-6 lg:grid-cols-2">
        <form method="POST" action="{{ route('admin.assignments.organization') }}" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
            @csrf
            <h2 class="text-lg font-bold">Organization Assignment</h2>
            <div><label class="mb-1 block text-sm font-semibold">Organization</label><select name="organization_id" required class="w-full rounded-lg border-slate-300">@foreach($organizations as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></div>
            <div><label class="mb-1 block text-sm font-semibold">Adviser</label><select name="adviser_user_id" required class="w-full rounded-lg border-slate-300"><option value="">Select Adviser</option>@foreach($advisers as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></div>
            <div><label class="mb-1 block text-sm font-semibold">Secretary</label><select name="secretary_user_id" required class="w-full rounded-lg border-slate-300"><option value="">Select Secretary</option>@foreach($secretaries as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></div>
            <div><label class="mb-1 block text-sm font-semibold">Academic Year</label><select name="school_year" required class="w-full rounded-lg border-slate-300">@foreach($academicYears as $item)<option value="{{ $item->name }}">{{ $item->name }}</option>@endforeach</select></div>
            <button class="min-h-11 w-full rounded-lg bg-sky-700 px-4 font-semibold text-white">Update Organization Assignment</button>
        </form>

        <form method="POST" action="{{ route('admin.assignments.college') }}" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
            @csrf
            <h2 class="text-lg font-bold">College Dean Assignment</h2>
            <div><label class="mb-1 block text-sm font-semibold">College</label><select name="college_id" required class="w-full rounded-lg border-slate-300">@foreach($colleges as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></div>
            <div><label class="mb-1 block text-sm font-semibold">Dean</label><select name="dean_user_id" required class="w-full rounded-lg border-slate-300"><option value="">Select Dean</option>@foreach($deans as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></div>
            <div><label class="mb-1 block text-sm font-semibold">Academic Year</label><select name="school_year" required class="w-full rounded-lg border-slate-300">@foreach($academicYears as $item)<option value="{{ $item->name }}">{{ $item->name }}</option>@endforeach</select></div>
            <button class="min-h-11 w-full rounded-lg bg-orange-600 px-4 font-semibold text-white">Update Dean Assignment</button>
        </form>
    </div>

    <section class="grid gap-6 lg:grid-cols-2">
        <div class="rounded-xl border border-slate-200 bg-white p-5"><h2 class="font-bold">Organization Assignment History</h2><div class="mt-3 space-y-2">@forelse($organizationHistory as $assignment)<div class="rounded-lg border p-3 text-sm"><strong>{{ $assignment->organization?->name }}</strong> · {{ str_replace('_',' ', $assignment->role) }} · {{ $assignment->user?->name }} · {{ $assignment->school_year }} · {{ $assignment->ended_at ? 'Ended '.$assignment->ended_at->toDateString() : 'Current' }}</div>@empty<p class="text-sm text-slate-500">No organization assignment history.</p>@endforelse</div></div>
        <div class="rounded-xl border border-slate-200 bg-white p-5"><h2 class="font-bold">College Dean Assignment History</h2><div class="mt-3 space-y-2">@forelse($collegeHistory as $assignment)<div class="rounded-lg border p-3 text-sm"><strong>{{ $assignment->college?->name }}</strong> · Dean: {{ $assignment->user?->name }} · {{ $assignment->school_year }} · {{ $assignment->ended_at ? 'Ended '.$assignment->ended_at->toDateString() : 'Current' }}</div>@empty<p class="text-sm text-slate-500">No Dean assignment history.</p>@endforelse</div></div>
    </section>
</div>
</x-app-layout>

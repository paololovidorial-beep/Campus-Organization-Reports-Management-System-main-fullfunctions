<x-app-layout>
<div class="mb-6">
    <a href="{{ route('activity-requests.show', $activityRequest) }}" class="text-sky-600 text-sm hover:underline">← Back to Activity</a>
    <h2 class="text-2xl font-bold text-gray-800 mt-2">{{ $existingReport ? 'Revise Accomplishment Report' : 'Submit Accomplishment Report' }}</h2>
    <p class="mt-1 text-sm text-gray-600">Narrative Report and supporting documentation</p>
    <p class="text-sm text-gray-500">{{ $activityRequest->title }} — {{ $activityRequest->date?->format('M d, Y') ?? 'Date not set' }}</p>
</div>

@if($errors->any())
    <div role="alert" class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
        <ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

@if($existingReport?->feedback)
    <div role="status" class="mb-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <p class="font-semibold">Reviewer feedback</p>
        <p class="mt-1 whitespace-pre-wrap">{{ $existingReport->feedback }}</p>
    </div>
@endif

@php
    $selectedSource = old('narrative_source', $existingReport?->narrative_source ?? ($existingReport?->narrative_report ? 'uploaded' : 'generated'));
    $hasExistingUpload = $existingReport?->narrative_source === 'uploaded' && filled($existingReport?->narrative_report);
@endphp

<div class="bg-white rounded-xl shadow-sm border p-4 sm:p-8 max-w-2xl">
    <form action="{{ route('activity-reports.store', $activityRequest) }}" method="POST" enctype="multipart/form-data" class="space-y-6" data-has-existing-upload="{{ $hasExistingUpload ? 'true' : 'false' }}" data-loading data-loading-text="Uploading…" data-unsaved-changes data-swal-loading data-swal-loading-title="Submitting narrative report" data-swal-loading-message="Your report and supporting documents are being submitted.">
        @csrf

        <div class="bg-gray-50 rounded-lg p-4 text-sm">
            <p><strong>Activity:</strong> {{ $activityRequest->title }}</p>
            <p><strong>Date:</strong> {{ $activityRequest->date?->format('M d, Y') ?? 'Date not set' }}</p>
            <p><strong>Venue:</strong> {{ $activityRequest->venue }} <x-venue-status-badge :venue="$activityRequest->venueRecord" /></p>
        </div>

        <fieldset>
            <legend class="mb-2 text-sm font-semibold text-gray-700">Narrative source</legend>
            <div class="flex flex-wrap gap-4">
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="radio" name="narrative_source" value="uploaded" {{ $selectedSource === 'uploaded' ? 'checked' : '' }}>
                    Upload PDF
                </label>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="radio" name="narrative_source" value="generated" {{ $selectedSource === 'generated' ? 'checked' : '' }}>
                    Create in System
                </label>
            </div>
            @error('narrative_source')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
        </fieldset>

        <div id="narrativeUploadSection">
            <label class="mb-2 block text-sm font-semibold text-gray-700">Narrative Report PDF {{ $hasExistingUpload ? '(optional replacement)' : '*' }}</label>
            @if($hasExistingUpload)
                <p class="mb-2 text-xs text-gray-500">Current file: <a class="text-sky-700 underline" data-file-viewer data-title="Narrative Report" href="{{ route('activity-requests.documents.show', [$activityRequest, 'narrative-report']) }}">View narrative report</a></p>
            @endif
            <input id="narrativeReportFile" type="file" name="narrative_report" accept=".pdf" {{ $hasExistingUpload ? '' : 'required' }} class="w-full rounded-lg border border-gray-300 px-3 py-2">
            <p class="mt-1 text-xs text-gray-500">PDF, up to 20 MB.</p>
            @error('narrative_report')<p class="text-xs text-red-500">{{ $message }}</p>@enderror
        </div>

        <div id="narrativeEditorSection">
            <label for="narrative_content" class="mb-2 block text-sm font-semibold text-gray-700">Narrative text *</label>
            <textarea id="narrative_content" name="narrative_content" rows="12" maxlength="30000" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" placeholder="Write the activity narrative">{{ old('narrative_content', data_get($existingReport?->narrative_content, 'body')) }}</textarea>
            @error('narrative_content')<p class="text-xs text-red-500">{{ $message }}</p>@enderror
        </div>

        <div>
            <label for="description" class="block text-sm font-semibold text-gray-700 mb-2">Report Description</label>
            <textarea id="description" name="description" maxlength="1000" rows="3"
                      class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"
                      placeholder="Briefly summarize what this report covers (optional)">{{ old('description') }}</textarea>
            <p class="text-xs text-gray-500 mt-1">Optional metadata summary, up to 1000 characters.</p>
            @error('description')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>

        <div class="border border-gray-200 rounded-lg p-4">
            <p class="text-sm font-semibold text-gray-700 mb-3">Signatory Confirmation</p>
            <p class="text-xs text-gray-500 mb-3">Confirm that the uploaded PDF has been physically signed by each signatory.</p>
            <div class="space-y-2 text-sm text-gray-700">
                @foreach([
                    'signed_by_secretary' => 'Secretary',
                    'signed_by_organization_head' => 'Organization Head',
                    'signed_by_adviser' => 'Adviser',
                    'signed_by_dean_president' => 'Dean',
                ] as $field => $label)
                <label class="flex items-center gap-2">
                    <input type="checkbox" name="{{ $field }}" value="1" required {{ old($field) ? 'checked' : '' }}
                           class="rounded border-gray-300 text-green-600 focus:ring-green-500">
                    <span>{{ $label }}</span>
                </label>
                @error($field)<p class="text-red-500 text-xs">{{ $message }}</p>@enderror
                @endforeach
            </div>
        </div>

        <div>
            <label for="attendance_sheet" class="mb-2 block text-sm font-semibold text-gray-700">Attendance sheet (optional)</label>
            @if(filled($existingReport?->attendance_sheet_path))
                <p class="mb-2 text-xs text-gray-500">Current sheet: <a class="text-sky-700 underline" data-file-viewer data-title="Attendance Sheet" href="{{ route('activity-requests.documents.show', [$activityRequest, 'attendance-sheet']) }}">View attendance sheet</a>. Uploading another replaces the current sheet.</p>
            @endif
            <input id="attendance_sheet" type="file" name="attendance_sheet" accept=".pdf,image/jpeg,image/png,image/webp,image/gif" class="w-full rounded-lg border border-gray-300 px-3 py-2">
            <p class="mt-1 text-xs text-gray-500">PDF or image, up to 10 MB.</p>
            @error('attendance_sheet')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
        </div>

        <div>
            <label for="photos" class="mb-2 block text-sm font-semibold text-gray-700">Activity photos (optional)</label>
            @if($existingReport?->photos->isNotEmpty())
                <ul class="mb-2 space-y-1 text-xs text-gray-600">
                    @foreach($existingReport->photos as $index => $photo)
                        <li><a class="text-sky-700 underline" data-file-viewer data-title="Activity Photo {{ $index + 1 }}" href="{{ route('activity-requests.report-photos.show', [$activityRequest, $photo]) }}">View existing photo {{ $index + 1 }}</a></li>
                    @endforeach
                </ul>
                <p class="mb-2 text-xs text-gray-500">New photos are added to the existing evidence.</p>
            @endif
            <input id="photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple class="w-full rounded-lg border border-gray-300 px-3 py-2">
            <p class="mt-1 text-xs text-gray-500">JPG, PNG, or WebP; up to 10 photos, 10 MB each.</p>
            @error('photos')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
        </div>

        <button type="submit" class="min-h-11 w-full bg-green-700 hover:bg-green-800 text-white font-bold py-3 px-8 rounded-lg sm:w-auto">
            {{ $existingReport ? 'Resubmit for Review' : 'Submit for Adviser Review' }}
        </button>
    </form>
</div>

<script>
    const narrativeSourceInputs = document.querySelectorAll('input[name="narrative_source"]');
    const narrativeUploadSection = document.getElementById('narrativeUploadSection');
    const narrativeEditorSection = document.getElementById('narrativeEditorSection');
    const narrativeReportFile = document.getElementById('narrativeReportFile');
    const narrativeContent = document.getElementById('narrative_content');
    const hasExistingUpload = document.querySelector('form[data-has-existing-upload]')?.dataset.hasExistingUpload === 'true';

    function updateNarrativeSourceFields() {
        const source = document.querySelector('input[name="narrative_source"]:checked')?.value;
        narrativeUploadSection.hidden = source !== 'uploaded';
        narrativeEditorSection.hidden = source !== 'generated';
        narrativeReportFile.required = source === 'uploaded' && !hasExistingUpload;
        narrativeContent.required = source === 'generated';
    }

    narrativeSourceInputs.forEach(input => input.addEventListener('change', updateNarrativeSourceFields));
    updateNarrativeSourceFields();

</script>
</x-app-layout>

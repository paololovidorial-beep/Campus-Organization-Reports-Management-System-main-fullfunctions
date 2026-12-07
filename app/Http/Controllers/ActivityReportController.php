<?php

namespace App\Http\Controllers;

use App\Models\ActivityReport;
use App\Models\ActivityRequest;
use App\Rules\ValidateDocumentContent;
use App\Services\ActivityReportWorkflowService;
use App\Services\DocumentValidationService;
use App\Services\StoredFileMetadata;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ActivityReportController extends Controller
{
    public function create(ActivityRequest $activityRequest)
    {
        $this->authorize('submitReport', $activityRequest);
        $existingReport = $activityRequest->report;
        $this->assertReportCanBeEdited($existingReport);
        $existingReport?->loadMissing('photos', 'currentWorkflowSubmission');

        return view('users.submit-report', compact('activityRequest', 'existingReport'));
    }

    public function store(
        Request $request,
        ActivityRequest $activityRequest,
        DocumentValidationService $documentValidation,
        ActivityReportWorkflowService $workflow
    ) {
        $this->authorize('submitReport', $activityRequest);
        $existingReport = $activityRequest->report;
        $this->assertReportCanBeEdited($existingReport);
        $isResubmission = $existingReport !== null;

        $request->merge([
            'signed_by_organization_head' => $request->input('signed_by_organization_head', $request->input('signed_by_governor')),
            'signed_by_adviser' => $request->input('signed_by_adviser', $request->input('signed_by_advisor')),
        ]);

        $validated = Validator::make($request->all(), [
            'narrative_source' => 'required|in:uploaded,generated',
            'narrative_report' => ['nullable', 'file', 'mimes:pdf', 'max:20480', new ValidateDocumentContent(['pdf'])],
            'narrative_content' => 'nullable|string|max:30000',
            'description' => 'nullable|string|max:1000',
            'signed_by_secretary' => 'required|accepted',
            'signed_by_organization_head' => 'required|accepted',
            'signed_by_adviser' => 'required|accepted',
            'signed_by_dean_president' => 'required|accepted',
            'attendance_sheet' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp,gif', 'max:10240', new ValidateDocumentContent(['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif'])],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240', new ValidateDocumentContent(['jpg', 'jpeg', 'png', 'webp'])],
            'photo_captions' => ['nullable', 'array', 'max:10'],
            'photo_captions.*' => ['nullable', 'string', 'max:500'],
        ], [], [
            'signed_by_organization_head' => 'Organization Head signature confirmation',
            'signed_by_adviser' => 'Adviser signature confirmation',
            'signed_by_dean_president' => 'Dean signature confirmation',
        ])->validate();

        if ($validated['narrative_source'] === 'uploaded'
            && ! $request->hasFile('narrative_report')
            && ! ($existingReport?->narrative_source === 'uploaded' && filled($existingReport?->narrative_report))) {
            throw ValidationException::withMessages([
                'narrative_report' => 'Choose a PDF narrative report to upload.',
            ]);
        }

        if ($validated['narrative_source'] === 'generated' && ! filled($validated['narrative_content'] ?? null)) {
            throw ValidationException::withMessages([
                'narrative_content' => 'Enter the narrative report text.',
            ]);
        }

        $user = $request->user();
        $newPrivateFiles = [];

        try {
            if ($validated['narrative_source'] === 'uploaded') {
                $narrativeUpload = $request->file('narrative_report');
                $narrativeValidation = $narrativeUpload
                    ? $documentValidation->validateUpload($narrativeUpload, 'narrative_report', [
                        'organization_name' => $activityRequest->user?->organization?->name ?? $activityRequest->user?->org_name,
                        'activity_title' => $activityRequest->title,
                        'activity_date' => $activityRequest->date?->toDateString(),
                    ])
                    : [
                        'status' => $existingReport?->validation_status ?? 'needs_review',
                        'notes' => $existingReport?->validation_notes
                            ? explode("\n", $existingReport->validation_notes)
                            : ['Existing narrative report was not revalidated. Administrator review required.'],
                    ];
                $path = $narrativeUpload
                    ? $narrativeUpload->store('activity-documents/narrative-reports', 'private')
                    : $existingReport->narrative_report;
                if (! $path) {
                    throw new RuntimeException('The narrative report could not be stored.');
                }
                if ($narrativeUpload) {
                    $newPrivateFiles[] = $path;
                }
                $narrativeMetadata = $narrativeUpload
                    ? StoredFileMetadata::fromUpload($narrativeUpload)
                    : [
                        'size' => $existingReport?->narrative_report_size,
                        'mime_type' => $existingReport?->narrative_report_mime_type,
                        'sha256' => $existingReport?->narrative_report_sha256,
                    ];
                $narrativeContent = null;
            } else {
                $narrativeContent = ['body' => trim($validated['narrative_content'])];
                $path = 'activity-documents/narrative-reports/' . $activityRequest->id . '/' . Str::uuid() . '.pdf';
                $pdfContents = Pdf::loadView('reports.narrative-report', [
                    'activityRequest' => $activityRequest,
                    'body' => $narrativeContent['body'],
                ])->output();
                if (! Storage::disk('private')->put($path, $pdfContents)) {
                    throw new RuntimeException('The generated narrative report could not be stored.');
                }
                $newPrivateFiles[] = $path;
                $narrativeMetadata = StoredFileMetadata::fromContents($pdfContents, 'application/pdf');
                $narrativeValidation = $documentValidation->validateUpload($path, 'narrative_report', [
                    'organization_name' => $activityRequest->user?->organization?->name ?? $activityRequest->user?->org_name,
                    'activity_title' => $activityRequest->title,
                    'activity_date' => $activityRequest->date?->toDateString(),
                ]);
            }

            $attendanceUpload = $request->file('attendance_sheet');
            $attendancePath = $attendanceUpload
                ? $attendanceUpload->store('activity-documents/attendance-sheets', 'private')
                : $existingReport?->attendance_sheet_path;
            if ($attendanceUpload && ! $attendancePath) {
                throw new RuntimeException('The attendance sheet could not be stored.');
            }
            if ($attendanceUpload) {
                $newPrivateFiles[] = $attendancePath;
            }
            $attendanceMetadata = $attendanceUpload
                ? StoredFileMetadata::fromUpload($attendanceUpload)
                : [
                    'size' => $existingReport?->attendance_sheet_size,
                    'mime_type' => $existingReport?->attendance_sheet_mime_type,
                    'sha256' => $existingReport?->attendance_sheet_sha256,
                ];

            $newPhotos = [];
            foreach ($request->file('photos', []) as $index => $photoUpload) {
                $photoPath = $photoUpload->store('activity-documents/activity-photos', 'private');
                if (! $photoPath) {
                    throw new RuntimeException('An activity photo could not be stored.');
                }
                $newPrivateFiles[] = $photoPath;
                $newPhotos[] = [
                    'path' => $photoPath,
                    'caption' => $validated['photo_captions'][$index] ?? null,
                    'metadata' => StoredFileMetadata::fromUpload($photoUpload),
                ];
            }

            $report = DB::transaction(function () use (
                $activityRequest,
                $existingReport,
                $validated,
                $path,
                $narrativeMetadata,
                $narrativeValidation,
                $narrativeContent,
                $attendancePath,
                $attendanceMetadata,
                $newPhotos,
                $user,
                $workflow,
                $isResubmission
            ): ActivityReport {
                $attributes = [
                    'narrative_report' => $path,
                    'narrative_report_size' => $narrativeMetadata['size'],
                    'narrative_report_mime_type' => $narrativeMetadata['mime_type'],
                    'narrative_report_sha256' => $narrativeMetadata['sha256'],
                    'validation_status' => $narrativeValidation['status'],
                    'validation_notes' => implode("\n", $narrativeValidation['notes']),
                    'validated_at' => now(),
                    'narrative_source' => $validated['narrative_source'],
                    'narrative_content' => $narrativeContent,
                    'submitted_at' => now(),
                    'description' => $validated['description'] ?? null,
                    'signed_by_secretary' => $validated['signed_by_secretary'],
                    'signed_by_governor' => $validated['signed_by_organization_head'],
                    'signed_by_organization_head' => $validated['signed_by_organization_head'],
                    'signed_by_advisor' => $validated['signed_by_adviser'],
                    'signed_by_dean_president' => $validated['signed_by_dean_president'],
                    'attendance_sheet_path' => $attendancePath,
                    'attendance_sheet_size' => $attendanceMetadata['size'],
                    'attendance_sheet_mime_type' => $attendanceMetadata['mime_type'],
                    'attendance_sheet_sha256' => $attendanceMetadata['sha256'],
                ];

                if ($existingReport) {
                    $existingReport->update($attributes);
                    $report = $existingReport;
                } else {
                    $report = ActivityReport::create([
                        'activity_request_id' => $activityRequest->id,
                        ...$attributes,
                    ]);
                }

                $nextSortOrder = (int) $report->photos()->max('sort_order') + 1;
                foreach ($newPhotos as $photo) {
                    $report->photos()->create([
                        'path' => $photo['path'],
                        'caption' => $photo['caption'],
                        'sort_order' => $nextSortOrder++,
                        'file_size' => $photo['metadata']['size'],
                        'mime_type' => $photo['metadata']['mime_type'],
                        'sha256' => $photo['metadata']['sha256'],
                    ]);
                }

                $workflow->submit($report, $user, $isResubmission);

                activity('activity_reports')
                    ->performedOn($report)
                    ->causedBy($user)
                    ->withProperties([
                        'activity_request_id' => $activityRequest->id,
                        'photo_count' => count($newPhotos),
                    ])
                    ->log($isResubmission ? 'activity_report.resubmitted' : 'activity_report.submitted');

                return $report;
            });
        } catch (Throwable $exception) {
            $cleanupFailed = false;
            foreach ($newPrivateFiles as $filePath) {
                if (Storage::disk('private')->exists($filePath)) {
                    $cleanupFailed = ! Storage::disk('private')->delete($filePath) || $cleanupFailed;
                }
            }

            if ($cleanupFailed) {
                throw new RuntimeException('The report submission failed and one or more uploaded files could not be cleaned up.', 0, $exception);
            }

            throw $exception;
        }

        return redirect()->route('activity-requests.show', $activityRequest)
            ->with('success', $isResubmission
                ? 'Accomplishment report resubmitted for review.'
                : 'Accomplishment report submitted for review.');
    }

    private function assertReportCanBeEdited(?ActivityReport $report): void
    {
        if (! $report) {
            return;
        }

        abort_unless(
            in_array($report->status, ['needs_revision', 'rejected'], true),
            409,
            'This report is already submitted and cannot be changed.'
        );

        $submission = $report->currentWorkflowSubmission;
        abort_unless(
            $submission === null || in_array($submission->status, [
                \App\Models\WorkflowSubmission::STATUS_RETURNED,
                \App\Models\WorkflowSubmission::STATUS_REJECTED,
            ], true),
            409,
            'This report is not awaiting a revision.'
        );
    }
}

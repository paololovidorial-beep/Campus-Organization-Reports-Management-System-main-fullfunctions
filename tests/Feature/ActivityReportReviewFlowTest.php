<?php

namespace Tests\Feature;

use App\Models\ActivityReport;
use App\Models\ActivityRequest;
use App\Models\ActivityReportPhoto;
use App\Models\Gpoa;
use App\Models\GpoaActivity;
use App\Models\User;
use App\Models\UserNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesGpoaReviewAssignments;
use Tests\TestCase;

class ActivityReportReviewFlowTest extends TestCase
{
    use RefreshDatabase;
    use CreatesGpoaReviewAssignments;

    public function test_report_can_be_created_and_submitted_for_a_future_activity(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 1)->startOfDay());
        $user = User::factory()->create(['role' => 'user']);
        [, , $activityRequest] = $this->activityFixture($user, '2026-10-03', '2026-10-04');

        $this->actingAs($user)
            ->from(route('activity-monitor.index'))
            ->get(route('activity-reports.create', $activityRequest))
            ->assertOk()
            ->assertSee('Narrative Report')
            ->assertSee('Organization Head')
            ->assertSee('Adviser')
            ->assertSee('Dean')
            ->assertSee('name="photos[]"', false)
            ->assertSee('Activity photos (optional)')
            ->assertSee('Attendance sheet (optional)');

        $this->actingAs($user)
            ->post(route('activity-reports.store', $activityRequest), $this->reportPayload())
            ->assertRedirect(route('activity-requests.show', $activityRequest));

        $this->assertDatabaseHas('activity_reports', [
            'activity_request_id' => $activityRequest->id,
            'status' => 'pending',
        ]);
    }

    public function test_activity_monitor_offers_report_submission_before_the_end_date(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 1)->startOfDay());
        $user = User::factory()->create([
            'role' => 'user',
            'term' => '1st Term',
            'school_year' => '2026-2027',
        ]);
        $this->activityFixture($user, '2026-09-30', '2026-10-02');

        $this->actingAs($user)
            ->get(route('activity-monitor.index'))
            ->assertOk()
            ->assertSee('Submit report')
            ->assertDontSee('Report unavailable')
            ->assertDontSee('Available after the activity end date');
    }

    public function test_initial_report_does_not_require_photos_or_attendance_sheet(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        [, , $activityRequest] = $this->activityFixture($user, '2026-09-30');

        $this->actingAs($user)
            ->post(route('activity-reports.store', $activityRequest), $this->reportPayload())
            ->assertRedirect(route('activity-requests.show', $activityRequest));

        $this->assertDatabaseHas('activity_reports', [
            'activity_request_id' => $activityRequest->id,
            'status' => 'pending',
            'attendance_sheet_path' => null,
        ]);
    }

    public function test_narrative_report_validation_unavailable_is_saved_for_admin_review(): void
    {
        Storage::fake('private');
        $user = User::factory()->create(['role' => 'user']);
        [, , $activityRequest] = $this->activityFixture($user, '2026-09-30');
        $this->app->bind(\App\Services\DocumentValidationService::class, fn () => new class extends \App\Services\DocumentValidationService
        {
            protected function extractWithOcr(string $path, string $mime): ?string
            {
                return null;
            }
        });

        $this->actingAs($user)
            ->post(route('activity-reports.store', $activityRequest), $this->reportPayload([
                'narrative_source' => 'uploaded',
                'narrative_report' => UploadedFile::fake()->createWithContent(
                    'scanned-narrative.pdf',
                    Pdf::loadHTML('<html><body></body></html>')->output()
                ),
            ]))
            ->assertRedirect(route('activity-requests.show', $activityRequest));

        $report = ActivityReport::where('activity_request_id', $activityRequest->id)->firstOrFail();
        $this->assertSame('needs_review', $report->validation_status);
        $this->assertStringContainsString('OCR is unavailable', $report->validation_notes);
        $this->assertSame('pending', $report->status);
        Storage::disk('private')->assertExists($report->narrative_report);
    }

    public function test_corrupt_image_attendance_sheet_is_rejected(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        [, , $activityRequest] = $this->activityFixture($user, '2026-09-30');

        $this->actingAs($user)
            ->post(route('activity-reports.store', $activityRequest), $this->reportPayload([
                'attendance_sheet' => UploadedFile::fake()->createWithContent('corrupt.jpg', "\xFF\xD8\xFF\xE0" . str_repeat("\0", 100)),
            ]))
            ->assertSessionHasErrors('attendance_sheet');

        $this->assertDatabaseCount('activity_reports', 0);
    }

    public function test_admin_can_approve_report_and_notify_organization(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'user']);
        [, $plannedActivity, $activityRequest] = $this->activityFixture($user, '2026-09-30');
        $report = $this->createReport($activityRequest, ['feedback' => 'Previously marked.']);

        $reviewUrl = route('admin.activity-requests.show', $activityRequest);
        $this->actingAs($admin)
            ->from($reviewUrl)
            ->post(route('admin.reports.approve', $report))
            ->assertRedirect($reviewUrl);

        $this->assertDatabaseHas('activity_reports', [
            'id' => $report->id,
            'status' => 'approved',
            'reviewed_by' => $admin->id,
            'feedback' => null,
        ]);
        $this->assertNotNull($report->fresh()->reviewed_at);
        $this->assertDatabaseHas('activity_log', [
            'description' => 'activity_report.approved',
            'causer_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $user->id,
            'type' => 'activity_report_approved',
        ]);
        $this->assertSame('Completed', $plannedActivity->fresh()->monitoringStatus()['status']);
    }

    public function test_admin_cannot_approve_activity_with_invalid_communication_letter(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'user']);
        [, , $activityRequest] = $this->activityFixture($user, '2026-09-30');
        $activityRequest->update([
            'communication_letter' => 'letters/invalid.pdf',
            'validation_status' => 'invalid',
            'validation_notes' => 'Organization name not found.',
        ]);
        $report = $this->createReport($activityRequest);

        $this->actingAs($admin)
            ->post(route('admin.reports.approve', $report))
            ->assertRedirect()
            ->assertSessionHas('error', 'This activity cannot be approved because its communication letter failed document validation.');

        $this->assertSame('pending', $report->fresh()->status);
    }

    public function test_admin_can_request_revision_with_feedback_and_notify_organization(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'user']);
        [, , $activityRequest] = $this->activityFixture($user, '2026-09-30');
        $report = $this->createReport($activityRequest);

        $this->actingAs($admin)
            ->from(route('admin.activities'))
            ->post(route('admin.reports.request-revision', $report), ['feedback' => ''])
            ->assertSessionHasErrors('feedback');

        $feedback = 'Please include a clearer participant count.';
        $this->actingAs($admin)
            ->from(route('admin.activity-requests.show', $activityRequest))
            ->post(route('admin.reports.request-revision', $report), ['feedback' => $feedback])
            ->assertRedirect(route('admin.activity-requests.show', $activityRequest));

        $this->assertDatabaseHas('activity_reports', [
            'id' => $report->id,
            'status' => 'needs_revision',
            'feedback' => $feedback,
            'reviewed_by' => $admin->id,
        ]);
        $this->assertNotNull($report->fresh()->reviewed_at);
        $this->assertDatabaseHas('activity_log', [
            'description' => 'activity_report.revision_requested',
            'causer_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $user->id,
            'type' => 'activity_report_revision_requested',
            'message' => $feedback,
        ]);
    }

    public function test_organization_resubmission_resets_review_and_keeps_existing_photos(): void
    {
        Storage::fake('private');
        Storage::fake('public');
        $user = User::factory()->create(['role' => 'user']);
        [, , $activityRequest] = $this->activityFixture($user, '2026-09-30');
        $report = $this->createReport($activityRequest, [
            'status' => 'needs_revision',
            'feedback' => 'Add the attendance documentation.',
            'reviewed_at' => now(),
            'reviewed_by' => User::factory()->create(['role' => 'admin'])->id,
        ]);
        $photoPath = 'uploads/activity-photos/previous-proof.jpg';
        Storage::disk('public')->put($photoPath, 'previous proof');
        ActivityReportPhoto::create([
            'activity_report_id' => $report->id,
            'path' => $photoPath,
            'sort_order' => 0,
        ]);

        $this->actingAs($user)
            ->post(route('activity-reports.store', $activityRequest), $this->reportPayload([
                'attendance_sheet' => UploadedFile::fake()->createWithContent(
                    'attendance.pdf',
                    Pdf::loadHTML('<html><body>Attendance sheet.</body></html>')->output()
                ),
            ]))
            ->assertRedirect(route('activity-requests.show', $activityRequest));

        $report->refresh();
        $this->assertSame('pending', $report->status);
        $this->assertNull($report->feedback);
        $this->assertNull($report->reviewed_at);
        $this->assertNull($report->reviewed_by);
        $this->assertSame(1, $report->photos()->count());
        $this->assertNotNull($report->attendance_sheet_path);
        Storage::disk('private')->assertExists($report->attendance_sheet_path);
    }

    private function activityFixture(User $user, string $date, ?string $endDate = null): array
    {
        $this->assignGpoaReviewers($user);
        $gpoa = Gpoa::create([
            'user_id' => $user->id,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'college' => 'CICS',
            'status' => 'approved',
        ]);
        $plannedActivity = GpoaActivity::create([
            'gpoa_id' => $gpoa->id,
            'title' => 'Community Workshop',
            'date' => $date,
            'end_date' => $endDate,
            'venue' => 'Main Hall',
            'category' => 'Academic',
        ]);
        $activityRequest = ActivityRequest::create([
            'user_id' => $user->id,
            'gpoa_id' => $gpoa->id,
            'gpoa_activity_id' => $plannedActivity->id,
            'title' => $plannedActivity->title,
            'date' => $date,
            'end_date' => $endDate,
            'venue' => $plannedActivity->venue,
            'category' => $plannedActivity->category,
            'communication_letter' => 'letters/approved.pdf',
            'status' => ActivityRequest::STATUS_APPROVED,
        ]);
        $plannedActivity->update(['activity_request_id' => $activityRequest->id]);

        return [$gpoa, $plannedActivity, $activityRequest];
    }

    private function createReport(ActivityRequest $activityRequest, array $attributes = []): ActivityReport
    {
        return ActivityReport::create(array_merge([
            'activity_request_id' => $activityRequest->id,
            'narrative_report' => 'activity-documents/narrative-reports/report.pdf',
            'narrative_source' => 'generated',
            'narrative_content' => ['body' => 'The event took place.'],
            'submitted_at' => now(),
            'signed_by_secretary' => true,
            'signed_by_governor' => true,
            'signed_by_advisor' => true,
            'signed_by_dean_president' => true,
        ], $attributes));
    }

    private function reportPayload(array $attributes = []): array
    {
        return array_merge([
            'narrative_source' => 'generated',
            'narrative_content' => 'The activity was conducted as planned.',
            'signed_by_secretary' => '1',
            'signed_by_organization_head' => '1',
            'signed_by_adviser' => '1',
            'signed_by_dean_president' => '1',
        ], $attributes);
    }
}
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accreditation_cycles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('school_year', 20)->unique();
            $table->date('opens_at')->nullable();
            $table->date('deadline_at')->nullable();
            $table->string('status', 20)->default('draft');
            $table->decimal('accredited_score', 5, 2)->default(85);
            $table->decimal('conditional_score', 5, 2)->default(70);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'school_year']);
        });

        Schema::create('accreditation_criteria', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('accreditation_cycle_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('weight', 7, 2);
            $table->decimal('max_score', 7, 2)->default(100);
            $table->boolean('is_required')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['accreditation_cycle_id', 'is_active', 'sort_order'], 'accreditation_criteria_cycle_active_order_idx');
        });

        Schema::create('accreditation_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('accreditation_cycle_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 24)->default('draft');
            $table->string('review_stage', 24)->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->decimal('score', 5, 2)->nullable();
            $table->string('outcome', 24)->nullable();
            $table->text('feedback')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->boolean('is_current')->default(true);
            $table->json('snapshot')->nullable();
            $table->timestamps();
            $table->unique(['accreditation_cycle_id', 'organization_id', 'version'], 'accreditation_submission_version_unique');
            $table->index(['accreditation_cycle_id', 'status', 'review_stage'], 'accreditation_submission_review_queue_idx');
            $table->index(['organization_id', 'accreditation_cycle_id', 'is_current'], 'accreditation_submission_org_current_idx');
        });

        Schema::create('accreditation_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('accreditation_submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('accreditation_criterion_id')->nullable()->constrained()->nullOnDelete();
            $table->json('criterion_snapshot');
            $table->text('organization_notes')->nullable();
            $table->string('evidence_path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->decimal('college_score', 7, 2)->nullable();
            $table->text('college_evaluator_remarks')->nullable();
            $table->foreignId('college_evaluated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('score', 7, 2)->nullable();
            $table->text('evaluator_remarks')->nullable();
            $table->foreignId('evaluated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['accreditation_submission_id', 'accreditation_criterion_id'], 'accreditation_item_criterion_unique');
            $table->index('accreditation_criterion_id');
        });

        Schema::create('accreditation_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('accreditation_submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->text('remarks')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['accreditation_submission_id', 'created_at'], 'accreditation_events_history_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accreditation_events');
        Schema::dropIfExists('accreditation_items');
        Schema::dropIfExists('accreditation_submissions');
        Schema::dropIfExists('accreditation_criteria');
        Schema::dropIfExists('accreditation_cycles');
    }
};

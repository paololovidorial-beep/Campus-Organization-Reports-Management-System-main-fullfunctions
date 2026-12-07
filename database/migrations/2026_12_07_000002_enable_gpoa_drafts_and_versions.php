<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gpoa_activities', function (Blueprint $table): void {
            $table->string('title')->nullable()->change();
            $table->date('date')->nullable()->change();
        });

        Schema::table('workflow_submissions', function (Blueprint $table): void {
            if (! Schema::hasColumn('workflow_submissions', 'review_stage')) {
                $table->string('review_stage', 40)->nullable();
            }

            if (! Schema::hasColumn('workflow_submissions', 'snapshot')) {
                $table->json('snapshot')->nullable();
            }

            $table->index(['review_stage', 'is_current'], 'workflow_gpoa_review_queue_idx');
        });
    }

    public function down(): void
    {
        Schema::table('workflow_submissions', function (Blueprint $table): void {
            $table->dropIndex('workflow_gpoa_review_queue_idx');
            $table->dropColumn(['review_stage', 'snapshot']);
        });

        // Keep title/date nullable so persisted drafts are not made invalid by rollback.
    }
};

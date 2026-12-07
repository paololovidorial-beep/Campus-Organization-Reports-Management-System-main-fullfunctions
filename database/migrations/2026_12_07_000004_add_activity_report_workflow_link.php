<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflow_submissions', function (Blueprint $table): void {
            if (! Schema::hasColumn('workflow_submissions', 'activity_report_id')) {
                $table->foreignId('activity_report_id')
                    ->nullable()
                    ->constrained('activity_reports')
                    ->nullOnDelete();
            }
        });

        Schema::table('workflow_submissions', function (Blueprint $table): void {
            $table->index(
                ['document_type', 'activity_report_id', 'is_current'],
                'wf_subs_activity_report_current_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('workflow_submissions', function (Blueprint $table): void {
            $table->dropIndex('wf_subs_activity_report_current_idx');
            $table->dropConstrainedForeignId('activity_report_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflow_submissions', function (Blueprint $table): void {
            if (! Schema::hasColumn('workflow_submissions', 'activity_request_id')) {
                $table->foreignId('activity_request_id')
                    ->nullable()
                    ->constrained('activity_requests')
                    ->nullOnDelete();
            }
        });

        Schema::table('workflow_submissions', function (Blueprint $table): void {
            $table->index(
                ['document_type', 'activity_request_id', 'is_current'],
                'wf_subs_activity_request_current_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('workflow_submissions', function (Blueprint $table): void {
            $table->dropIndex('wf_subs_activity_request_current_idx');
            $table->dropConstrainedForeignId('activity_request_id');
        });
    }
};

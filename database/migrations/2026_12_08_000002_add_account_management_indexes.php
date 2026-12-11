<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->index('account_status', 'users_account_status_index');
            $table->index('email_verified_at', 'users_email_verified_at_index');
        });

        Schema::table('invitation_tokens', function (Blueprint $table): void {
            $table->index(['expires_at', 'accepted_at'], 'invitation_tokens_lifecycle_index');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_account_status_index');
            $table->dropIndex('users_email_verified_at_index');
        });

        Schema::table('invitation_tokens', function (Blueprint $table): void {
            $table->dropIndex('invitation_tokens_lifecycle_index');
        });
    }
};

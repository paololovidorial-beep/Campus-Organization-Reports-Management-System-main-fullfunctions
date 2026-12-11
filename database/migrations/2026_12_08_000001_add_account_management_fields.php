<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'contact_number')) {
                $table->string('contact_number', 30)->nullable()->after('email');
            }
            if (! Schema::hasColumn('users', 'account_status')) {
                $table->string('account_status', 20)->default('active')->after('role');
            }
        });

        if (Schema::hasTable('users')) {
            DB::table('users')->whereNull('account_status')->update(['account_status' => 'active']);
            DB::table('users')->whereNotNull('archived_at')->update(['account_status' => 'inactive']);
            DB::table('users')->where('officer_status', 'archived')->update(['account_status' => 'inactive']);
        }

        Schema::create('invitation_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('resent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'expires_at']);
        });

        if (! Schema::hasTable('academic_years')) {
            Schema::create('academic_years', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 20)->unique();
                $table->boolean('is_active')->default(true);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->timestamps();
            });

            $years = collect(DB::table('users')->whereNotNull('school_year')->pluck('school_year'))
                ->merge(DB::table('organizations')->whereNotNull('school_year')->pluck('school_year'))
                ->merge(DB::table('organization_assignments')->whereNotNull('school_year')->pluck('school_year'))
                ->merge(DB::table('college_dean_assignments')->whereNotNull('school_year')->pluck('school_year'))
                ->filter(fn ($year) => is_string($year) && preg_match('/^\d{4}-\d{4}$/', $year))
                ->unique()
                ->values();

            foreach ($years as $year) {
                DB::table('academic_years')->insert([
                    'name' => $year,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invitation_tokens');
        Schema::dropIfExists('academic_years');

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'contact_number')) {
                $table->dropColumn('contact_number');
            }
            if (Schema::hasColumn('users', 'account_status')) {
                $table->dropColumn('account_status');
            }
        });
    }
};

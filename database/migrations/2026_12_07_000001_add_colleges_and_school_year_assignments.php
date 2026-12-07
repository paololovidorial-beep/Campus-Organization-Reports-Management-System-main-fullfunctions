<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('colleges', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('code')->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('organizations', function (Blueprint $table): void {
            $table->foreignId('college_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        DB::table('organizations')
            ->select('college')
            ->whereNotNull('college')
            ->distinct()
            ->orderBy('college')
            ->get()
            ->each(function (object $row): void {
                $name = trim((string) $row->college);
                if ($name === '') {
                    return;
                }

                DB::table('colleges')->insertOrIgnore([
                    'name' => $name,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $collegeId = DB::table('colleges')->where('name', $name)->value('id');
                if ($collegeId) {
                    DB::table('organizations')
                        ->where('college', $row->college)
                        ->update(['college_id' => $collegeId]);
                }
            });

        Schema::create('organization_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 40);
            $table->string('school_year', 20)->nullable();
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assignee_name')->nullable();
            $table->string('assignee_email')->nullable();
            $table->string('current_assignment_key', 80)->nullable()->unique('org_assign_current_unique');
            $table->string('current_user_role_key', 80)->nullable()->unique('org_assign_user_current_unique');
            $table->timestamps();
            $table->index(['organization_id', 'role', 'ended_at'], 'org_assignments_current_idx');
            $table->index(['user_id', 'role', 'ended_at'], 'user_org_assignments_current_idx');
            $table->index(['school_year', 'role'], 'org_assignments_school_year_idx');
        });

        Schema::create('college_dean_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('college_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('school_year', 20)->nullable();
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assignee_name')->nullable();
            $table->string('assignee_email')->nullable();
            $table->string('current_assignment_key', 80)->nullable()->unique('college_dean_assign_current_unique');
            $table->timestamps();
            $table->index(['college_id', 'ended_at'], 'college_dean_current_idx');
            $table->index(['user_id', 'ended_at'], 'user_college_dean_current_idx');
            $table->index('school_year', 'college_dean_school_year_idx');
        });

        Schema::create('organization_college_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('college_id')->constrained()->restrictOnDelete();
            $table->string('school_year', 20)->nullable();
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('current_assignment_key', 80)->nullable()->unique('org_college_assign_current_unique');
            $table->timestamps();
            $table->index(['organization_id', 'ended_at'], 'org_college_current_idx');
            $table->index(['college_id', 'school_year'], 'org_college_school_year_idx');
        });

        DB::table('organizations')
            ->whereNotNull('college_id')
            ->get(['id', 'college_id', 'school_year', 'created_at', 'updated_at'])
            ->each(function (object $organization): void {
                DB::table('organization_college_assignments')->insert([
                    'organization_id' => $organization->id,
                    'college_id' => $organization->college_id,
                    'school_year' => $organization->school_year,
                    'started_at' => $organization->created_at ?? now(),
                    'current_assignment_key' => $organization->id,
                    'created_at' => $organization->created_at ?? now(),
                    'updated_at' => $organization->updated_at ?? now(),
                ]);
            });

        DB::table('users')->where('role', 'user')->update(['role' => 'organization_secretary']);
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role')->default('organization_secretary')->change();
        });

        DB::table('organizations')
            ->select('id', 'school_year')
            ->orderBy('id')
            ->get()
            ->each(function (object $organization): void {
                $secretaries = DB::table('users')
                    ->where('organization_id', $organization->id)
                    ->where('role', 'organization_secretary')
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->get();

                $current = $secretaries
                    ->filter(fn (object $user): bool => $user->officer_status !== 'archived' && $user->archived_at === null)
                    ->sortByDesc(fn (object $user) => $user->updated_at ?? $user->created_at)
                    ->first();

                foreach ($secretaries as $secretary) {
                    $startedAt = $secretary->created_at ?? now()->toDateTimeString();
                    $endedAt = $secretary->archived_at;
                    if ($current && (int) $secretary->id !== (int) $current->id && $endedAt === null) {
                        $endedAt = $secretary->updated_at ?? $startedAt;
                    }

                    DB::table('organization_assignments')->insert([
                        'organization_id' => $organization->id,
                        'user_id' => $secretary->id,
                        'role' => 'organization_secretary',
                        'school_year' => $secretary->school_year ?: $organization->school_year,
                        'started_at' => $startedAt,
                        'ended_at' => $endedAt,
                        'assignee_name' => $secretary->name,
                        'assignee_email' => $secretary->email,
                        'current_assignment_key' => $current && (int) $secretary->id === (int) $current->id
                            ? $organization->id . ':' . 'organization_secretary'
                            : null,
                        'current_user_role_key' => $current && (int) $secretary->id === (int) $current->id
                            ? $secretary->id . ':' . 'organization_secretary'
                            : null,
                        'created_at' => $secretary->created_at ?? now(),
                        'updated_at' => $secretary->updated_at ?? now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role')->default('user')->change();
        });

        DB::table('users')
            ->where('role', 'organization_secretary')
            ->update(['role' => 'user']);

        Schema::dropIfExists('organization_college_assignments');
        Schema::dropIfExists('college_dean_assignments');
        Schema::dropIfExists('organization_assignments');

        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropForeign(['college_id']);
            $table->dropColumn('college_id');
        });

        Schema::dropIfExists('colleges');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_years', function (Blueprint $table): void {
            $table->string('active_guard', 8)->nullable()->unique();
        });

        $active = DB::table('academic_years')
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first();

        if ($active) {
            DB::table('academic_years')->update(['is_active' => false, 'active_guard' => null]);
            DB::table('academic_years')->where('id', $active->id)->update([
                'is_active' => true,
                'active_guard' => 'active',
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('academic_years', function (Blueprint $table): void {
            $table->dropUnique(['active_guard']);
            $table->dropColumn('active_guard');
        });
    }
};

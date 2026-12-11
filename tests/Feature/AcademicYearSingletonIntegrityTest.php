<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AcademicYearSingletonIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_has_singleton_active_guard_column(): void
    {
        $this->assertTrue(Schema::hasColumn('academic_years', 'active_guard'));

        DB::table('academic_years')->insert([
            'name' => '2026-2027',
            'is_active' => true,
            'active_guard' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertDatabaseHas('academic_years', ['name' => '2026-2027', 'is_active' => 1]);

        $duplicate = DB::table('academic_years')->where('name', '2026-2027')->first();
        $this->assertNotNull($duplicate);

        try {
            DB::table('academic_years')->insert([
                'name' => '2027-2028',
                'is_active' => true,
                'active_guard' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('A second active-year guard unexpectedly succeeded.');
        } catch (\Throwable $exception) {
            $this->assertNotEmpty($exception);
        }

        $this->assertSame(1, DB::table('academic_years')->where('active_guard', 'active')->count());
    }
}

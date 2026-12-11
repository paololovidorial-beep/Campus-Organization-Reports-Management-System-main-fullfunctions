<?php

namespace Database\Seeders;

use App\Models\College;
use App\Models\Organization;
use App\Models\AcademicYear;
use Illuminate\Database\Seeder;

class OfficialDirectorySeeder extends Seeder
{
    public function run(): void
    {
        $colleges = [
            'College of Business Entrepreneurship and Accountancy',
            'College of Criminal Justice Education',
            'College of Fisheries and Aquatic Sciences',
            'College of Hospitality Management',
            'College of Industrial Technology',
            'College of Information and Computing Sciences',
            'College of Teacher Education',
        ];

        foreach ($colleges as $name) {
            College::query()->firstOrCreate(['name' => $name], ['is_active' => true]);
        }

        $organizations = [
            'CSC', 'JEWEL', 'CHM-SC', 'CIT-SC', 'CTE-SC', 'MARAHUYO',
            'CICS-SC', 'CFAS-SC', 'CCJE-SC', 'ASDHS', 'EAS-SCO', 'FAME',
            'HMS', 'DAB-CIM', 'PASSFEED', 'CBI', 'GS-SC', 'iTOUCH',
            'KASINDAKAN', 'SARIHADA', 'SIKLAHON', 'STA', 'SARIGAWAN',
            'THE AQUARIUS', 'THE ACADEMIA', 'THE BANQUET', 'THE CALIBER',
            'THE CONDUIT', 'THE LEDGER', 'THE MENTOR', 'THE WATERWORLDC',
        ];

        foreach ($organizations as $name) {
            Organization::query()->firstOrCreate(
                ['name' => $name],
                ['is_active' => true]
            );
        }

        $start = (int) now()->month >= 8 ? (int) now()->year : (int) now()->year - 1;
        foreach ([[$start, $start + 1, true], [$start + 1, $start + 2, false]] as [$begin, $end, $active]) {
            AcademicYear::query()->updateOrCreate(
                ['name' => $begin.'-'.$end],
                ['is_active' => $active]
            );
        }
    }
}

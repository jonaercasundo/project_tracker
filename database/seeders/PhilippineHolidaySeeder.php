<?php

namespace Database\Seeders;

use App\Models\HrHoliday;
use Illuminate\Database\Seeder;

class PhilippineHolidaySeeder extends Seeder
{
    public function run(): void
    {
        $holidays = [
            ['2026-01-01', "New Year's Day", 'regular'],
            ['2026-02-17', 'Chinese New Year', 'special_non_working'],
            ['2026-02-25', 'EDSA People Power Revolution Anniversary', 'special_working'],
            ['2026-03-20', "Eid'l Fitr", 'regular'],
            ['2026-04-02', 'Maundy Thursday', 'regular'],
            ['2026-04-03', 'Good Friday', 'regular'],
            ['2026-04-04', 'Black Saturday', 'special_non_working'],
            ['2026-04-09', 'Araw ng Kagitingan', 'regular'],
            ['2026-05-01', 'Labor Day', 'regular'],
            ['2026-05-27', "Eid'l Adha", 'regular'],
            ['2026-06-12', 'Independence Day', 'regular'],
            ['2026-08-21', 'Ninoy Aquino Day', 'special_non_working'],
            ['2026-08-31', 'National Heroes Day', 'regular'],
            ['2026-11-01', "All Saints' Day", 'special_non_working'],
            ['2026-11-02', "All Souls' Day", 'special_non_working'],
            ['2026-11-30', 'Bonifacio Day', 'regular'],
            ['2026-12-08', 'Feast of the Immaculate Conception of Mary', 'special_non_working'],
            ['2026-12-24', 'Christmas Eve', 'special_non_working'],
            ['2026-12-25', 'Christmas Day', 'regular'],
            ['2026-12-30', 'Rizal Day', 'regular'],
            ['2026-12-31', 'Last Day of the Year', 'special_non_working'],
            ['2027-01-01', "New Year's Day", 'regular'],
            ['2027-02-06', 'Chinese New Year', 'special_non_working'],
            ['2027-02-25', 'EDSA People Power Revolution Anniversary', 'special_working'],
            ['2027-03-25', 'Maundy Thursday', 'regular'],
            ['2027-03-26', 'Good Friday', 'regular'],
            ['2027-03-27', 'Black Saturday', 'special_non_working'],
            ['2027-04-09', 'Araw ng Kagitingan', 'regular'],
            ['2027-05-01', 'Labor Day', 'regular'],
            ['2027-06-12', 'Independence Day', 'regular'],
            ['2027-08-21', 'Ninoy Aquino Day', 'special_non_working'],
            ['2027-08-30', 'National Heroes Day', 'regular'],
            ['2027-11-01', "All Saints' Day", 'special_non_working'],
            ['2027-11-02', "All Souls' Day", 'special_non_working'],
            ['2027-11-30', 'Bonifacio Day', 'regular'],
            ['2027-12-08', 'Feast of the Immaculate Conception of Mary', 'special_non_working'],
            ['2027-12-24', 'Christmas Eve', 'special_non_working'],
            ['2027-12-25', 'Christmas Day', 'regular'],
            ['2027-12-30', 'Rizal Day', 'regular'],
            ['2027-12-31', 'Last Day of the Year', 'special_non_working'],
        ];

        foreach ($holidays as [$date, $name, $type]) {
            $sourceReference = match (true) {
                $date === '2026-03-20' => 'Proclamation No. 1189 (2026)',
                $date === '2026-05-27' => 'Proclamation No. 1264 (2026)',
                str_starts_with($date, '2026-') => 'Proclamation No. 1006 (2025)',
                default => 'Proclamation No. 1427 (2026)',
            };
            HrHoliday::query()->firstOrCreate(
                ['holiday_on' => $date],
                ['name' => $name, 'type' => $type, 'source_reference' => $sourceReference]
            );
        }
    }
}

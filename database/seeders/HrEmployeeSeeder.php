<?php

namespace Database\Seeders;

use App\Models\HrEmployee;
use Illuminate\Database\Seeder;

class HrEmployeeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (app()->environment(['local', 'testing'])) {
            foreach (HrEmployee::COMPANIES as $company) {
                HrEmployee::factory()->create(['company' => $company]);
            }
        }
    }
}

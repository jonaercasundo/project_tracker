<?php

namespace Database\Factories;

use App\Models\HrEmployee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HrEmployee>
 */
class HrEmployeeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company' => 'MMC',
            'employee_number' => fake()->unique()->numerify('#####'),
            'full_name' => fake()->name(),
            'position' => fake()->jobTitle(),
            'status' => 'active',
        ];
    }
}

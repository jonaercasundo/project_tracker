<?php

namespace Database\Factories;

use App\Models\PplFactoryCostLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PplFactoryCostLine>
 */
class PplFactoryCostLineFactory extends Factory
{
    protected $model = PplFactoryCostLine::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => 1,
            'ppl_form_id' => 1,
            'item_code' => fake()->bothify('SKU-####'),
            'description' => fake()->words(3, true),
            'unit' => 'pcs',
            'supplier_name' => fake()->company(),
            'purchase_origin' => 'local',
            'quantity' => '2.000',
            'unit_cost' => '10.0000',
            'currency' => 'PHP',
            'exchange_rate_php' => '1.000000',
            'cost_type' => 'quote',
        ];
    }
}

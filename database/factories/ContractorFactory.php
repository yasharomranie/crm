<?php

namespace Database\Factories;

use App\Enums\ContractorType;
use App\Models\Contractor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contractor>
 */
class ContractorFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => null,
            'legal_type' => ContractorType::Legal,
            'name' => fake()->unique()->company(),
            'national_id' => fake()->unique()->numerify('###########'),
            'economic_code' => fake()->numerify('############'),
            'phone' => fake()->numerify('021########'),
            'address' => fake()->address(),
            'representative_name' => fake()->name(),
            'representative_role' => 'مدیرعامل',
            'is_active' => true,
            'is_verified' => true,
        ];
    }
}

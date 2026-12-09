<?php

namespace Database\Factories;

use App\Models\Decree;
use App\Models\DecreeAmendment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DecreeAmendment>
 */
class DecreeAmendmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'amending_decree_id' => Decree::factory(),
            'amended_decree_id' => null,
            'amended_number' => fake()->unique()->numerify('###/20##'),
            'amended_date' => fake()->date('Y-m-d'),
            'positions_count' => fake()->numberBetween(1, 5),
            'applied_at' => null,
        ];
    }

    /**
     * Mark the correction as already applied to the registry.
     */
    public function applied(): static
    {
        return $this->state([
            'applied_at' => now(),
        ]);
    }
}

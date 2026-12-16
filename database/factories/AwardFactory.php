<?php

namespace Database\Factories;

use App\Enums\AwardType;
use App\Models\Award;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Award>
 */
class AwardFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->randomElement([
                'Орден "За мужність" III ступеня',
                'Орден Богдана Хмельницького III ступеня',
                'Відзнака Президента України "Хрест бойових заслуг"',
            ]).' '.fake()->unique()->numerify('###'),
        ];
    }

    /**
     * Derive the award type from the name when the test does not set it explicitly.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (Award $award): void {
            if (! array_key_exists('type', $award->getAttributes())) {
                $award->type = Award::typeFromName($award->name) ?? AwardType::Order;
            }
        });
    }
}

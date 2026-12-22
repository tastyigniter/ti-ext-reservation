<?php

declare(strict_types=1);

namespace Igniter\Reservation\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\Reservation\Models\DiningSection;
use Override;

class DiningSectionFactory extends Factory
{
    protected $model = DiningSection::class;

    #[Override]
    public function definition(): array
    {
        return [
            'location_id' => fake()->numberBetween(1, 10),
            'name' => fake()->sentence(2),
            'description' => fake()->sentence(5),
            'priority' => fake()->randomDigit(),
            'is_enabled' => 1,
            'created_at' => fake()->dateTime(),
            'updated_at' => fake()->dateTime(),
        ];
    }
}

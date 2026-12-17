<?php

declare(strict_types=1);

namespace Igniter\Reservation\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\Reservation\Models\DiningTable;
use Override;

class DiningTableFactory extends Factory
{
    protected $model = DiningTable::class;

    #[Override]
    public function definition(): array
    {
        return [
            'name' => fake()->sentence(2),
            'min_capacity' => fake()->randomDigitNotNull(),
            'max_capacity' => fake()->numberBetween(10, 20),
            'priority' => fake()->randomDigit(),
            'is_enabled' => 1,
        ];
    }
}

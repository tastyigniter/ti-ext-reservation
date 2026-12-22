<?php

declare(strict_types=1);

namespace Igniter\Reservation\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\Reservation\Models\DiningTableAttribute;
use Override;

class DiningTableAttributeFactory extends Factory
{
    protected $model = DiningTableAttribute::class;

    #[Override]
    public function definition(): array
    {
        return [
            'location_id' => fake()->numberBetween(1, 10),
            'name' => fake()->randomElement(['Outdoor', 'Quiet', 'Step-free', 'Window', 'Booth']),
            'icon' => null,
            'priority' => fake()->randomDigit(),
            'is_enabled' => true,
        ];
    }
}

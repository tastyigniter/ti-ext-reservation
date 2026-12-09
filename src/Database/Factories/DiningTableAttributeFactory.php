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
            'location_id' => $this->faker->numberBetween(1, 10),
            'name' => $this->faker->randomElement(['Outdoor', 'Quiet', 'Step-free', 'Window', 'Booth']),
            'icon' => null,
            'priority' => $this->faker->randomDigit(),
            'is_enabled' => true,
        ];
    }
}

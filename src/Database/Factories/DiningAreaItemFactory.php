<?php

declare(strict_types=1);

namespace Igniter\Reservation\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\Reservation\Models\DiningArea;
use Igniter\Reservation\Models\DiningAreaItem;
use Override;

class DiningAreaItemFactory extends Factory
{
    protected $model = DiningAreaItem::class;

    #[Override]
    public function definition(): array
    {
        return [
            'dining_area_id' => DiningArea::factory(),
            'name' => $this->faker->randomElement(['Stage', 'Bar']),
            'type' => $this->faker->randomElement(DiningAreaItem::TYPES),
            'shape' => 'rectangle',
            'width' => 160,
            'height' => 60,
            'layout' => ['x' => 100, 'y' => 100, 'rotation' => 0],
        ];
    }
}

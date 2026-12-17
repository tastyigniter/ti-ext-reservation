<?php

declare(strict_types=1);

namespace Igniter\Reservation\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\Local\Models\Location;
use Igniter\Reservation\Models\Reservation;
use Override;

class ReservationFactory extends Factory
{
    protected $model = Reservation::class;

    #[Override]
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->email(),
            'telephone' => fake()->phoneNumber(),
            'reserve_date' => fake()->date(),
            'reserve_time' => fake()->time(),
            'guest_num' => fake()->numberBetween(0, 99),
            'location_id' => Location::factory(),
        ];
    }
}

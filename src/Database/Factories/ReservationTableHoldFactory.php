<?php

declare(strict_types=1);

namespace Igniter\Reservation\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\Reservation\Models\ReservationTableHold;
use Illuminate\Support\Str;
use Override;

class ReservationTableHoldFactory extends Factory
{
    protected $model = ReservationTableHold::class;

    #[Override]
    public function definition(): array
    {
        $startAt = now()->addDay()->setTime(19, 0);

        return [
            'location_id' => 1,
            'dining_table_id' => 1,
            'token' => Str::random(40),
            'start_at' => $startAt,
            'end_at' => $startAt->copy()->addMinutes(45),
            'guest_num' => 2,
            'expires_at' => now()->addMinutes(10),
        ];
    }
}

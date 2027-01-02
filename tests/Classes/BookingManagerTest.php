<?php

declare(strict_types=1);

namespace Igniter\Reservation\Tests\Classes;

use Carbon\Carbon;
use DateTime;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Local\Classes\WorkingSchedule;
use Igniter\Local\Models\Location;
use Igniter\Reservation\Classes\BookingManager;
use Igniter\Reservation\Exceptions\TableNotAvailableException;
use Igniter\Reservation\Models\DiningArea;
use Igniter\Reservation\Models\DiningTable;
use Igniter\Reservation\Models\Reservation;
use Igniter\Reservation\Models\ReservationTableHold;
use Igniter\User\Facades\Auth;
use Igniter\User\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Support\Facades\Event;
use Mockery;

it('loads reservation with associated customer and location', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $location = Mockery::mock(Location::class)->makePartial();
    $location->shouldReceive('isReservationEnabled')->andReturnTrue()->byDefault();
    Auth::shouldReceive('customer')->andReturn($customer);
    Auth::shouldReceive('getUser')->andReturn($customer);

    $manager = new BookingManager;
    $manager->useLocation($location);

    $reservation = $manager->loadReservation();

    expect($reservation->customer)->toBe($customer)
        ->and($reservation->location)->toBe($location);
});

it('returns reservation by hash for specific customer', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->customer_id = 1;
    $reservation = Reservation::factory()->create([
        'customer_id' => $customer->customer_id,
    ]);

    expect((new BookingManager)->getReservationByHash($reservation->hash, $customer))->hash->toBe($reservation->hash);
});

it('returns empty collection if location is not set when making time slots', function(): void {
    expect((new BookingManager)->makeTimeSlots(now()))->toBeEmpty();
});

it('returns time slots with default interval and lead time', function(): void {
    $this->travelTo(Carbon::now()->startOfDay());
    $location = Mockery::mock(Location::class)->makePartial();
    $location->shouldReceive('isReservationEnabled')->andReturnTrue()->byDefault();
    $schedule = Mockery::mock(WorkingSchedule::class)->makePartial();

    $location->shouldReceive('getReservationInterval')->andReturn(30);
    $location->shouldReceive('getReservationLeadTime')->andReturn(15);
    $location->shouldReceive('getMinReservationAdvanceTime')->andReturn(2);
    $location->shouldReceive('getMaxReservationAdvanceTime')->andReturn(90);
    $location->shouldReceive('shouldIncludeReservationStartTime')->andReturn(true);
    $schedule->shouldReceive('generateTimeslot')->andReturn(collect([Carbon::now()->addMinutes(30)]));
    $location->shouldReceive('newWorkingSchedule')->andReturn($schedule);

    $manager = new BookingManager;
    $manager->useLocation($location);

    expect($manager->makeTimeSlots(now())->count())->toBe(1);
});

it('returns time slots with custom interval and lead time', function(): void {
    $this->travelTo(Carbon::now()->startOfDay());
    $location = Mockery::mock(Location::class)->makePartial();
    $location->shouldReceive('isReservationEnabled')->andReturnTrue()->byDefault();
    $schedule = Mockery::mock(WorkingSchedule::class)->makePartial();

    $location->shouldReceive('shouldIncludeReservationStartTime')->andReturn(true);
    $location->shouldReceive('getMinReservationAdvanceTime')->andReturn(2);
    $location->shouldReceive('getMaxReservationAdvanceTime')->andReturn(90);
    $schedule->shouldReceive('generateTimeslot')->andReturn(collect([Carbon::now()->addMinutes(45)]));
    $location->shouldReceive('newWorkingSchedule')->andReturn($schedule);

    $manager = new BookingManager;
    $manager->useLocation($location);

    $result = $manager->makeTimeSlots(Carbon::now(), 45, 10);

    expect($result->count())->toBe(1);
});

it('filters out past time slots based on lead time', function(): void {
    $this->travelTo(Carbon::now()->startOfDay());
    $location = Mockery::mock(Location::class)->makePartial();
    $location->shouldReceive('isReservationEnabled')->andReturnTrue()->byDefault();
    $schedule = Mockery::mock(WorkingSchedule::class)->makePartial();

    $location->shouldReceive('getMaxReservationAdvanceTime')->andReturn(90);
    $location->shouldReceive('getReservationInterval')->andReturn(30);
    $location->shouldReceive('getReservationLeadTime')->andReturn(15);
    $location->shouldReceive('shouldIncludeReservationStartTime')->andReturn(true);
    $location->shouldReceive('getMinReservationAdvanceTime')->andReturn(2);
    $location->shouldReceive('getMaxReservationAdvanceTime')->andReturn(90);
    $schedule->shouldReceive('generateTimeslot')->andReturn(collect([Carbon::now()->subMinutes(10), Carbon::now()->addMinutes(30)]));
    $location->shouldReceive('newWorkingSchedule')->andReturn($schedule);

    $manager = new BookingManager;
    $manager->useLocation($location);

    $result = $manager->makeTimeSlots(Carbon::now());

    expect($result->count())->toBe(2);
});

it('saves reservation with provided data', function(): void {
    Event::fake();

    $location = Mockery::mock(Location::class)->makePartial();
    $location->shouldReceive('isReservationEnabled')->andReturnTrue()->byDefault();
    $customer = Mockery::mock(Customer::class)->makePartial();
    $reservation = Mockery::mock(Reservation::class)->makePartial();

    $customer->email = 'john@example.com';
    Auth::shouldReceive('customer')->andReturn($customer);
    $location->shouldReceive('getReservationStayTime')->andReturn(60);
    $location->shouldReceive('getKey')->andReturn(1);
    $location->shouldReceive('shouldLimitReservationGuests')->andReturn(false);
    $location->shouldReceive('shouldAllowTableSelection')->andReturn(false);
    $location->shouldReceive('shouldAutoAllocateTable')->andReturn(false);
    $manager = new BookingManager;
    $manager->useLocation($location);

    $data = [
        'guest' => 2,
        'first_name' => 'John',
        'last_name' => 'Doe',
        'email' => 'john@example.com',
        'telephone' => '1234567890',
        'comment' => 'Test comment',
        'sdateTime' => now()->toDateTimeString(),
    ];

    $reservation->shouldReceive('save')->once();
    $reservation->shouldReceive('addStatusHistory')->once();
    $result = $manager->saveReservation($reservation, $data);

    expect($result->guest_num)->toBe(2)
        ->and($result->first_name)->toBe('John')
        ->and($result->last_name)->toBe('Doe')
        ->and($result->email)->toBe('john@example.com')
        ->and($result->telephone)->toBe('1234567890')
        ->and($result->comment)->toBe('Test comment');

    Event::assertDispatched('igniter.reservation.confirmed');
});

it('returns false if not fully booked on given date and time', function(): void {
    Event::fake();

    $dateTime = Carbon::now();
    $location = Mockery::mock(Location::class)->makePartial();
    $location->shouldReceive('isReservationEnabled')->andReturnTrue()->byDefault();
    $location->shouldReceive('getReservationStayTime')->andReturn(60);
    $manager = new BookingManager;
    $manager->useLocation($location);

    $manager->isFullyBookedOn($dateTime);

    expect($manager->isFullyBookedOn($dateTime))->toBeFalse();

    Event::assertDispatched('igniter.reservation.isFullyBookedOn');
});

it('returns next bookable table for given date and time and number of guests', function(): void {
    $location = Mockery::mock(Location::class)->makePartial();
    $location->shouldReceive('isReservationEnabled')->andReturnTrue()->byDefault();
    $manager = Mockery::mock(BookingManager::class)->makePartial();
    $reservation = Mockery::mock(Reservation::class)->makePartial();

    $location->shouldReceive('getReservationStayTime')->andReturn(60);
    $reservation->shouldReceive('getNextBookableTable')->andReturn(collect(['table1', 'table2']));
    $manager->shouldReceive('getReservation')->andReturn($reservation);

    $dateTime = new DateTime;
    $manager->useLocation($location);
    $result = $manager->getNextBookableTable($dateTime, 4);

    expect($result)->toContain('table1', 'table2');
});

it('checks timeslots is fully booked', function(): void {
    /** @var Location $location */
    $location = Location::factory()->create();
    $diningArea = DiningArea::factory()->create(['location_id' => $location->getKey()]);
    $diningTableAttributes = ['min_capacity' => 21, 'max_capacity' => 26, 'dining_area_id' => $diningArea->getKey()];
    $diningTable1 = DiningTable::factory()->create($diningTableAttributes);
    $diningTable2 = DiningTable::factory()->create($diningTableAttributes);
    $diningTable3 = DiningTable::factory()->create($diningTableAttributes);
    Reservation::factory()
        ->count(5)
        ->state(new Sequence(
            [
                'reserve_date' => '2025-06-30',
                'reserve_time' => '14:00:00',
                'duration' => 60, // 15:00
                'guest_num' => 22,
                'status_id' => 1,
                'location_id' => $location->getKey(),
                'tables' => [$diningTable1],
            ],
            [
                'reserve_date' => '2025-06-30',
                'reserve_time' => '14:00:00',
                'duration' => 60, // 15:00
                'guest_num' => 23,
                'status_id' => 1,
                'location_id' => $location->getKey(),
                'tables' => [$diningTable2],
            ],
            [
                'reserve_date' => '2025-06-30',
                'reserve_time' => '14:00:00',
                'duration' => 60, // 15:00
                'guest_num' => 24,
                'status_id' => 1,
                'location_id' => $location->getKey(),
                'tables' => [$diningTable3],
            ],
            [
                'reserve_date' => '2025-06-30',
                'reserve_time' => '16:00:00',
                'duration' => 60, // 17:00
                'guest_num' => 22,
                'status_id' => 1,
                'location_id' => $location->getKey(),
                'tables' => [$diningTable1],
            ],
            [
                'reserve_date' => '2025-06-30',
                'reserve_time' => '16:00:00',
                'duration' => 60, // 17:00
                'guest_num' => 22,
                'status_id' => 1,
                'location_id' => $location->getKey(),
                'tables' => [$diningTable2, $diningTable3],
            ],
        ))
        ->create();

    $dateTime = Carbon::parse('2025-06-30');
    $manager = new BookingManager;
    $manager->useLocation($location);

    $timeslots = collect([
        Carbon::parse('2025-06-30 14:00:00'),
        Carbon::parse('2025-06-30 15:00:00'),
        Carbon::parse('2025-06-30 16:00:00'),
        Carbon::parse('2025-06-30 17:00:00'),
        Carbon::parse('2025-06-30 18:00:00'),
    ]);

    $result = $manager->isTimeslotsFullyBookedOn($timeslots, $dateTime, 22);
    expect($result)->toContain('2025-06-30 14:00:00', '2025-06-30 16:00:00')
        ->and($result)->not->toContain('2025-06-30 15:00:00')
        ->and($result)->not->toContain('2025-06-30 17:00:00')
        ->and($result)->not->toContain('2025-06-30 18:00:00');
});

it('leaves a timeslot open while a table is free, whatever tables within combinations are booked', function(): void {
    /** @var Location $location */
    $location = Location::factory()->create();
    $diningArea = DiningArea::factory()->create(['location_id' => $location->getKey()]);
    $freeTable = DiningTable::factory()->create(['min_capacity' => 2, 'max_capacity' => 8, 'dining_area_id' => $diningArea->getKey()]);
    $combo = DiningTable::factory()->create(['min_capacity' => 4, 'max_capacity' => 6, 'is_combo' => 1, 'dining_area_id' => $diningArea->getKey()]);
    $bookedTables = collect(range(1, 2))->map(fn(): DiningTable => DiningTable::factory()->create([
        'min_capacity' => 2, 'max_capacity' => 2, 'parent_id' => $combo->getKey(), 'dining_area_id' => $diningArea->getKey(),
    ]));
    foreach ($bookedTables as $bookedTable) {
        Reservation::factory()->create([
            'reserve_date' => '2025-06-30',
            'reserve_time' => '19:00:00',
            'duration' => 60,
            'guest_num' => 2,
            'status_id' => 1,
            'location_id' => $location->getKey(),
            'tables' => [$bookedTable],
        ]);
    }

    $manager = new BookingManager;
    $manager->useLocation($location);

    expect($freeTable->fresh()->parent_id)->toBeNull()
        ->and($manager->isTimeslotsFullyBookedOn(collect([Carbon::parse('2025-06-30 19:00:00')]), Carbon::parse('2025-06-30'), 2))->toBe([]);
});

it('checks timeslots is fully booked when no dining tables to accommodate guest', function(): void {
    /** @var Location $location */
    $location = Location::factory()->create();
    $dateTime = Carbon::parse('2025-06-30');
    $manager = new BookingManager;
    $manager->useLocation($location);

    $timeslots = collect([
        Carbon::parse('2025-06-30 14:00:00'),
        Carbon::parse('2025-06-30 15:00:00'),
    ]);

    expect($manager->isTimeslotsFullyBookedOn($timeslots, $dateTime, 22))->toContain(
        '2025-06-30 14:00:00',
        '2025-06-30 15:00:00',
    );
});

function makeTableSelectionManager(array $settings = []): array
{
    $location = Location::factory()->create();
    $location->settings()->create([
        'item' => 'booking',
        'data' => array_merge([
            'allow_table_selection' => 1,
            'auto_allocate_table' => 1,
            'stay_time' => 60,
            'table_hold_minutes' => 10,
        ], $settings),
    ]);
    $location = $location->fresh();

    $diningArea = DiningArea::factory()->create(['location_id' => $location->getKey()]);
    $table = DiningTable::factory()->create([
        'dining_area_id' => $diningArea->getKey(),
        'min_capacity' => 2,
        'max_capacity' => 4,
        'is_enabled' => true,
        'is_selectable' => true,
    ]);

    $manager = new BookingManager;
    $manager->useLocation($location);

    return [$manager, $location, $table];
}

function bookingData(Carbon $dateTime, array $extra = []): array
{
    return array_merge([
        'guest' => 2,
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'jane@example.com',
        'telephone' => '1234567890',
        'sdateTime' => $dateTime->toDateTimeString(),
    ], $extra);
}

it('saves a reservation with the customer-chosen table and releases the hold', function(): void {
    Event::fake(['igniter.reservation.confirmed']);
    [$manager, $location, $table] = makeTableSelectionManager();
    $dateTime = Carbon::now()->addDays(2)->setTime(19, 0);

    $manager->tableSelection()->hold($table->getKey(), $dateTime, 2, 'token-a');

    $reservation = $manager->saveReservation($manager->loadReservation(), bookingData($dateTime, [
        'dining_table_id' => $table->getKey(),
        'table_hold_token' => 'token-a',
    ]));

    expect($reservation->fresh()->tables->pluck('id')->all())->toBe([$table->getKey()])
        ->and(ReservationTableHold::query()->where('token', 'token-a')->exists())->toBeFalse();
});

it('rejects a chosen table another customer is holding', function(): void {
    Event::fake(['igniter.reservation.confirmed']);
    [$manager, , $table] = makeTableSelectionManager();
    $dateTime = Carbon::now()->addDays(2)->setTime(19, 0);

    $manager->tableSelection()->hold($table->getKey(), $dateTime, 2, 'token-a');

    expect(fn() => $manager->saveReservation($manager->loadReservation(), bookingData($dateTime, [
        'dining_table_id' => $table->getKey(),
        'table_hold_token' => 'token-b',
    ])))->toThrow(TableNotAvailableException::class)
        ->and(Reservation::query()->where('email', 'jane@example.com')->exists())->toBeFalse();
});

it('rejects a chosen table already booked at an overlapping time', function(): void {
    Event::fake(['igniter.reservation.confirmed']);
    [$manager, , $table] = makeTableSelectionManager();
    $dateTime = Carbon::now()->addDays(2)->setTime(19, 0);

    $manager->saveReservation($manager->loadReservation(), bookingData($dateTime, ['dining_table_id' => $table->getKey()]));

    expect(fn() => $manager->saveReservation($manager->loadReservation(), bookingData($dateTime->copy()->addMinutes(30), [
        'dining_table_id' => $table->getKey(),
    ])))->toThrow(TableNotAvailableException::class);
});

it('does not double-book the only table with overlapping auto-assigned bookings', function(): void {
    Event::fake(['igniter.reservation.confirmed']);
    [$manager, , $table] = makeTableSelectionManager(['allow_table_selection' => 0]);
    $dateTime = Carbon::now()->addDays(2)->setTime(19, 0);

    $first = $manager->saveReservation($manager->loadReservation(), bookingData($dateTime));

    expect($first->fresh()->tables->pluck('id')->all())->toBe([$table->getKey()])
        ->and(fn() => $manager->saveReservation($manager->loadReservation(), bookingData($dateTime->copy()->addMinutes(15))))
        ->toThrow(TableNotAvailableException::class);
});

it('auto-assigns when the customer chose no table', function(): void {
    Event::fake(['igniter.reservation.confirmed']);
    [$manager, , $table] = makeTableSelectionManager();
    $dateTime = Carbon::now()->addDays(2)->setTime(19, 0);

    $reservation = $manager->saveReservation($manager->loadReservation(), bookingData($dateTime));

    expect($reservation->fresh()->tables->pluck('id')->all())->toBe([$table->getKey()]);
});

it('ignores a chosen table when table selection is turned off', function(): void {
    Event::fake(['igniter.reservation.confirmed']);
    [$manager, , $table] = makeTableSelectionManager(['allow_table_selection' => 0, 'auto_allocate_table' => 0]);
    $dateTime = Carbon::now()->addDays(2)->setTime(19, 0);

    $reservation = $manager->saveReservation($manager->loadReservation(), bookingData($dateTime, [
        'dining_table_id' => $table->getKey(),
    ]));

    expect($reservation->fresh()->tables)->toBeEmpty();
});

it('leaves the reservation unassigned when auto allocation and table selection are off', function(): void {
    Event::fake(['igniter.reservation.confirmed']);
    [$manager, , $table] = makeTableSelectionManager(['allow_table_selection' => 0, 'auto_allocate_table' => 0]);
    $dateTime = Carbon::now()->addDays(2)->setTime(19, 0);

    $manager->saveReservation($manager->loadReservation(), bookingData($dateTime));
    $second = $manager->saveReservation($manager->loadReservation(), bookingData($dateTime));

    expect($second->exists)->toBeTrue()
        ->and($second->fresh()->tables)->toBeEmpty();
});

it('rejects a booking that would exceed the guest limit for the timeslot', function(): void {
    Event::fake(['igniter.reservation.confirmed']);
    [$manager, $location] = makeTableSelectionManager(['limit_guests' => 1, 'limit_guests_count' => 3, 'auto_allocate_table' => 0]);
    $dateTime = Carbon::now()->addDays(2)->setTime(19, 0);

    $manager->saveReservation($manager->loadReservation(), bookingData($dateTime));

    expect($manager->isGuestLimitReached($dateTime, 2))->toBeTrue()
        ->and($manager->isGuestLimitReached($dateTime, 1))->toBeFalse()
        ->and(fn() => $manager->saveReservation($manager->loadReservation(), bookingData($dateTime)))
        ->toThrow(TableNotAvailableException::class);
});

it('counts held tables as booked when listing fully booked timeslots', function(): void {
    [$manager, $location, $table] = makeTableSelectionManager();
    $dateTime = Carbon::now()->addDays(2)->setTime(19, 0);

    $manager->tableSelection()->hold($table->getKey(), $dateTime, 2, 'token-a');

    $slots = collect([$dateTime->copy(), $dateTime->copy()->addMinutes(60)]);

    expect($manager->isTimeslotsFullyBookedOn($slots, $dateTime->copy()->startOfDay(), 2))
        ->toBe([0 => $dateTime->toDateTimeString()])
        ->and($manager->isTimeslotsFullyBookedOn($slots, $dateTime->copy()->startOfDay(), 2, 'token-a'))
        ->toBe([]);
});

it('lists timeslots over the guest limit as fully booked while tables are free', function(): void {
    [$manager, $location] = makeTableSelectionManager(['limit_guests' => 1, 'limit_guests_count' => 4]);
    DiningTable::factory()->count(3)->create([
        'dining_area_id' => DiningArea::query()->where('location_id', $location->getKey())->value('id'),
        'min_capacity' => 1,
        'max_capacity' => 10,
        'is_enabled' => true,
    ]);
    $dateTime = Carbon::now()->addDays(2)->setTime(19, 0);
    $day = $dateTime->copy()->startOfDay();
    $slots = collect([$dateTime->copy()->subHour(), $dateTime->copy(), $dateTime->copy()->addHour()]);
    $booking = ['location_id' => $location->getKey(), 'reserve_date' => $day->toDateString(), 'guest_num' => 2, 'duration' => 60];
    Reservation::factory()->create($booking + ['reserve_time' => '19:00:00', 'status_id' => 1]);
    Reservation::factory()->create($booking + ['reserve_time' => '20:00:00', 'status_id' => setting('canceled_reservation_status')]);

    expect($manager->isTimeslotsFullyBookedOn($slots, $day, 2))->toBe([])
        ->and($manager->isTimeslotsFullyBookedOn($slots, $day, 3))->toBe([1 => $dateTime->toDateTimeString()])
        ->and($manager->isTimeslotsFullyBookedOn($slots, $day, 5))->toHaveCount(3);

    [$manager, $location] = makeTableSelectionManager(['limit_guests' => 0, 'limit_guests_count' => 1, 'auto_allocate_table' => 0]);
    Reservation::factory()->create(['location_id' => $location->getKey()] + $booking + ['reserve_time' => '19:00:00', 'status_id' => 1]);

    expect($manager->isTimeslotsFullyBookedOn($slots, $day, 3))->toBe([])
        ->and(Reservation::sumGuestsAtTimeslots($location->getKey(), []))->toBe([])
        ->and(Reservation::sumGuestsAtTimeslots($location->getKey(), [$dateTime->toDateTimeString()]))
        ->toBe([$dateTime->toDateTimeString() => 2]);
});

it('does not limit guests when the guest limit is zero', function(): void {
    [$manager] = makeTableSelectionManager(['limit_guests' => 1, 'limit_guests_count' => 0]);

    expect($manager->isGuestLimitReached(Carbon::now()->addDays(2)->setTime(19, 0), 50))->toBeFalse();
});

it('offers no times and refuses bookings while the location does not take reservations', function(): void {
    $location = Location::factory()->create();
    $location->settings()->create(['item' => 'booking', 'data' => ['is_enabled' => 0]]);
    $manager = new BookingManager;
    $manager->useLocation($location->fresh());

    expect($manager->makeTimeSlots(Carbon::tomorrow()))->toBeEmpty()
        ->and(fn() => $manager->saveReservation(new Reservation, ['sdateTime' => Carbon::tomorrow()->setTime(12, 0)->toDateTimeString()]))
        ->toThrow(ApplicationException::class, lang('igniter.reservation::default.alert_reservation_disabled'))
        ->and(Reservation::query()->where('location_id', $location->getKey())->exists())->toBeFalse();
});

it('takes bookings while the reservations switch is on or unset', function(?int $enabled): void {
    $location = Location::factory()->create();
    if ($enabled !== null) {
        $location->settings()->create(['item' => 'booking', 'data' => ['is_enabled' => $enabled]]);
    }

    expect($location->fresh()->isReservationEnabled())->toBeTrue();
})->with([
    'switched on' => [1],
    'never set' => [null],
]);

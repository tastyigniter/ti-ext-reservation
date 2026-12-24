<?php

declare(strict_types=1);

namespace Igniter\Reservation\Tests\Http\Controllers;

use Igniter\Admin\Models\Status;
use Igniter\Local\Facades\Location as LocationFacade;
use Igniter\Local\Models\Location;
use Igniter\Reservation\Models\DiningArea;
use Igniter\Reservation\Models\Reservation;
use Igniter\System\Mail\AnonymousTemplateMailable;
use Igniter\User\Models\User;
use Igniter\User\Models\UserRole;
use Illuminate\Support\Facades\Mail;

it('loads reservations page', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.reservation.reservations'))
        ->assertOk()
        ->assertSee('<tbody id="lists-table-body">', false);
});

it('loads reservation floor plan page', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.reservation.reservations', ['slug' => 'floor_plan']))
        ->assertOk();
});

it('draws the chosen dining area when the floor plan filter is submitted', function(): void {
    $diningArea = DiningArea::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.reservation.reservations', ['slug' => 'floor_plan']), [
            'floor_plan_filter' => ['dining_area' => $diningArea->getKey()],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'floor_plan_filter::onSubmit',
        ])
        ->assertOk()
        ->assertSee('data-dining-tables', false)
        ->assertDontSee(lang('igniter.reservation::default.alert_no_selected_dining_area'));
});

it('renders reserve time options for submitted date on reservation floor plan filter submit', function(): void {
    actingAsSuperUser()
        ->post(route('igniter.reservation.reservations', ['slug' => 'floor_plan']), [
            'floor_plan_filter' => ['reserve_date' => '2021-04-20'],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'floor_plan_filter::onSubmit',
        ])
        ->assertOk()
        ->assertSee('filter-scope:has(select[name=\"floor_plan_filter[reserve_time]\"])', false)
        ->assertSee('2021-04-20 18:00:00', false);
});

it('clears reserve time when date changes on reservation floor plan filter submit', function(): void {
    $selectedTime = function(array $filter): ?string {
        $response = actingAsSuperUser()
            ->post(route('igniter.reservation.reservations', ['slug' => 'floor_plan']), [
                'floor_plan_filter' => $filter,
            ], [
                'X-Requested-With' => 'XMLHttpRequest',
                'X-IGNITER-REQUEST-HANDLER' => 'floor_plan_filter::onSubmit',
            ])
            ->assertOk()
            ->json();

        $html = collect($response)->first(fn($html, $selector): bool => str_contains($selector, '[reserve_time]'));
        preg_match('/value="([^"]+)"\s+selected="selected"/', (string)$html, $matches);

        return $matches[1] ?? null;
    };

    expect($selectedTime(['reserve_date' => '2021-04-20', 'reserve_time' => '2021-04-20 18:00:00']))->toBe('2021-04-20 18:00:00')
        ->and($selectedTime(['reserve_date' => '2021-04-20']))->toBe('2021-04-20 18:00:00')
        ->and($selectedTime(['reserve_date' => '2021-04-21']))->toBeNull()
        // The stale time must not come back when returning to its date
        ->and($selectedTime(['reserve_date' => '2021-04-20']))->toBeNull();
});

it('loads reservation calender page', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.reservation.reservations', ['slug' => 'calendar']))
        ->assertOk();
});

it('generates events on reservation calender page', function(): void {
    $location = Location::factory()->create();
    $status = Status::factory()->create();
    LocationFacade::shouldReceive('current')->andReturn($location);
    LocationFacade::shouldReceive('getId')->andReturn($location->getKey());
    LocationFacade::shouldReceive('currentOrAssigned')->andReturn([$location->getKey()]);
    $this->travelTo('2021-04-01');

    Reservation::factory()->for($location, 'location')->for($status, 'status')->count(5)->create([
        'reserve_date' => '2021-04-01',
    ]);
    Reservation::factory()->for($location, 'location')->for($status, 'status')->count(3)->create([
        'reserve_date' => '2021-04-10',
    ]);

    actingAsSuperUser()
        ->post(route('igniter.reservation.reservations', ['slug' => 'calendar']), [
            'start' => '2021-03-29T00:00:00.000Z',
            'end' => '2021-04-09T00:00:00.000Z',
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'calender::onGenerateEvents',
        ])
        ->assertJsonCount(5, 'generatedEvents');
});

it('updates events on reservation calender page', function(): void {
    $this->travelTo('2021-04-01');

    $reservation = Reservation::factory()->create(['reserve_date' => '2021-04-01']);

    actingAsSuperUser()
        ->post(route('igniter.reservation.reservations', ['slug' => 'calendar']), [
            'eventId' => $reservation->getKey(),
            'start' => '2021-04-09T00:00:00.000Z',
            'end' => '2021-04-09T00:30:00.000Z',
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'calender::onUpdateEvent',
        ])
        ->assertOk();

    $reservation = Reservation::find($reservation->getKey());
    expect($reservation->duration)->toBe(30)
        ->and($reservation->reserve_date->toDateString())->toBe('2021-04-09');
});

it('loads create reservation page', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.reservation.reservations', ['slug' => 'create']))
        ->assertOk();
});

it('loads edit reservation page', function(): void {
    $reservation = Reservation::factory()->create();

    actingAsSuperUser()
        ->get(route('igniter.reservation.reservations', ['slug' => 'edit/'.$reservation->getKey()]))
        ->assertOk();
});

it('loads reservation preview page', function(): void {
    $reservation = Reservation::factory()->create();

    actingAsSuperUser()
        ->get(route('igniter.reservation.reservations', ['slug' => 'preview/'.$reservation->getKey()]))
        ->assertOk();
});

it('creates reservation', function(): void {
    actingAsSuperUser()
        ->post(route('igniter.reservation.reservations', ['slug' => 'create']), [
            'Reservation' => [
                'location_id' => 1,
                'first_name' => 'John',
                'last_name' => 'Doe',
                'email' => 'john@example.com',
                'telephone' => '1234567890',
                'reserve_date' => '2021-01-01',
                'reserve_time' => '12:00',
                'guest_num' => 2,
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    $this->assertDatabaseHas('reservations', [
        'first_name' => 'John',
        'last_name' => 'Doe',
        'email' => 'john@example.com',
        'telephone' => '1234567890',
        'reserve_date' => '2021-01-01',
        'reserve_time' => '12:00',
        'guest_num' => 2,
    ]);
});

it('sends the confirmation when creating a reservation with notify on', function(bool $notify): void {
    Mail::fake();

    actingAsSuperUser()
        ->post(route('igniter.reservation.reservations', ['slug' => 'create']), [
            'Reservation' => [
                'location_id' => 1,
                'first_name' => 'John',
                'last_name' => 'Doe',
                'email' => 'john@example.com',
                'telephone' => '1234567890',
                'reserve_date' => '2021-01-01',
                'reserve_time' => '12:00',
                'guest_num' => 2,
                'notify' => $notify ? '1' : '0',
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(Reservation::firstWhere('email', 'john@example.com')->notify)->toBe($notify);

    $sent = fn($mail): bool => $mail->getTemplateCode() === 'igniter.reservation::mail.reservation';
    $notify
        ? Mail::assertQueued(AnonymousTemplateMailable::class, $sent)
        : Mail::assertNotQueued(AnonymousTemplateMailable::class, $sent);
})->with([
    'notify on' => [true],
    'notify off' => [false],
]);

it('offers the tables field only with the assign tables permission', function(array $permissions, bool $offered): void {
    $reservation = Reservation::factory()->create();
    $role = UserRole::factory()->create(['permissions' => $permissions]);
    $user = User::factory()->create(['user_role_id' => $role->getKey(), 'super_user' => false, 'sale_permission' => 1]);

    $response = $this->actingAs($user, 'igniter-admin')
        ->get(route('igniter.reservation.reservations', ['slug' => 'edit/'.$reservation->getKey()]))
        ->assertOk();

    $offered
        ? $response->assertSee('Reservation[tables]', false)
        : $response->assertDontSee('Reservation[tables]', false);
})->with([
    'without' => [['Admin.Reservations' => 1], false],
    'with' => [['Admin.Reservations' => 1, 'Admin.AssignReservationTables' => 1], true],
]);

it('updates reservation', function(): void {
    $reservation = Reservation::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.reservation.reservations', ['slug' => 'edit/'.$reservation->getKey()]), [
            'Reservation' => [
                'location_id' => 1,
                'first_name' => 'Jane',
                'last_name' => 'Doe',
                'email' => 'john@example.com',
                'telephone' => '1234567890',
                'reserve_date' => '2025-05-05',
                'reserve_time' => '16:00',
                'guest_num' => 2,
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    $this->assertDatabaseHas('reservations', [
        'first_name' => 'Jane',
        'reserve_date' => '2025-05-05',
        'reserve_time' => '16:00',
        'guest_num' => 2,
    ]);
});

it('updates reservation status', function(): void {
    $reservation = Reservation::factory()->create();
    $status = Status::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.reservation.reservations'), [
            'recordId' => $reservation->getKey(),
            'statusId' => $status->getKey(),
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onUpdateStatus',
        ]);

    $this->assertDatabaseHas('reservations', [
        'reservation_id' => $reservation->getKey(),
        'status_id' => $status->getKey(),
    ]);
});

it('does not update reservation status when missing status id', function(): void {
    $reservation = Reservation::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.reservation.reservations'), [
            'recordId' => $reservation->getKey(),
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onUpdateStatus',
        ]);

    $this->assertDatabaseHas('reservations', [
        'reservation_id' => $reservation->getKey(),
        'status_id' => 0,
    ]);
});

it('deletes reservation from list page', function(): void {
    $reservation = Reservation::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.reservation.reservations'), ['checked' => [$reservation->getKey()]], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onDelete',
        ]);

    expect(Reservation::find($reservation->getKey()))->toBeNull();
});

it('deletes reservation from edit page', function(): void {
    $reservation = Reservation::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.reservation.reservations', ['slug' => 'edit/'.$reservation->getKey()]), [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onDelete',
        ]);

    expect(Reservation::find($reservation->getKey()))->toBeNull();
});

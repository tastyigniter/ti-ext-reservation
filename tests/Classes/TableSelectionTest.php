<?php

declare(strict_types=1);

namespace Igniter\Reservation\Tests\Classes;

use Carbon\Carbon;
use Igniter\Local\Models\Location;
use Igniter\Reservation\Classes\TableSelection;
use Igniter\Reservation\Exceptions\TableNotAvailableException;
use Igniter\Reservation\Models\DiningArea;
use Igniter\Reservation\Models\DiningAreaItem;
use Igniter\Reservation\Models\DiningTable;
use Igniter\Reservation\Models\DiningTableAttribute;
use Igniter\Reservation\Models\Reservation;
use Igniter\Reservation\Models\ReservationTableHold;
use Illuminate\Support\Facades\DB;

function createTableSelectionLocation(array $settings = []): array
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

    $diningArea = DiningArea::factory()->create(['location_id' => $location->getKey()]);
    $tableAttributes = [
        'dining_area_id' => $diningArea->getKey(),
        'min_capacity' => 2,
        'max_capacity' => 4,
        'is_enabled' => true,
    ];

    $tables = [
        'window' => DiningTable::factory()->create($tableAttributes + ['name' => 'Window', 'is_selectable' => true]),
        'patio' => DiningTable::factory()->create($tableAttributes + ['name' => 'Patio', 'is_selectable' => true]),
        'staff' => DiningTable::factory()->create($tableAttributes + ['name' => 'Staff only', 'is_selectable' => false]),
    ];

    return [$location->fresh(), $diningArea, $tables];
}

beforeEach(function(): void {
    $this->dateTime = Carbon::now()->addDays(3)->setTime(19, 0);
});

it('lists customer-selectable tables with availability, attributes and items', function(): void {
    [$location, $diningArea, $tables] = createTableSelectionLocation();

    $outdoor = DiningTableAttribute::factory()->create(['location_id' => $location->getKey(), 'name' => 'Outdoor']);
    DiningTableAttribute::factory()->create(['location_id' => $location->getKey(), 'name' => 'Hidden', 'is_enabled' => false]);
    $tables['patio']->table_attributes()->attach($outdoor);
    DiningAreaItem::factory()->create(['dining_area_id' => $diningArea->getKey(), 'name' => 'Stage', 'type' => 'stage']);

    $reservation = Reservation::factory()->create([
        'location_id' => $location->getKey(),
        'reserve_date' => $this->dateTime->toDateString(),
        'reserve_time' => $this->dateTime->toTimeString(),
        'duration' => 60,
        'guest_num' => 2,
        'status_id' => 1,
        'tables' => [$tables['window']->getKey()],
    ]);

    $floorPlan = (new TableSelection($location))->floorPlanFor($this->dateTime, 2);

    expect($floorPlan['areas'])->toHaveCount(1)
        ->and($floorPlan['attributes'])->toBe([['id' => $outdoor->getKey(), 'name' => 'Outdoor', 'icon' => null]]);

    $area = $floorPlan['areas'][0];
    $tablesById = collect($area['tables'])->keyBy('id');

    expect($tablesById->keys()->all())->toEqualCanonicalizing([$tables['window']->getKey(), $tables['patio']->getKey()])
        ->and($tablesById[$tables['window']->getKey()]['available'])->toBeFalse()
        ->and($tablesById[$tables['patio']->getKey()]['available'])->toBeTrue()
        ->and($tablesById[$tables['patio']->getKey()]['attributes'][0]['name'])->toBe('Outdoor')
        ->and($area['items'][0]['name'])->toBe('Stage')
        ->and($area['viewBox']['width'])->toBeGreaterThan(0)
        ->and($reservation->fresh()->tables->pluck('id')->all())->toBe([$tables['window']->getKey()]);
});

it('marks tables that do not fit the party as unavailable', function(): void {
    [$location, , $tables] = createTableSelectionLocation();

    $floorPlan = (new TableSelection($location))->floorPlanFor($this->dateTime, 6);

    expect(collect($floorPlan['areas'][0]['tables'])->pluck('available')->unique()->all())->toBe([false])
        ->and(collect($floorPlan['areas'][0]['tables'])->pluck('fitsParty')->unique()->all())->toBe([false]);
});

it('holds a table and hides it from other customers until the hold expires', function(): void {
    [$location, , $tables] = createTableSelectionLocation();
    $selection = new TableSelection($location);
    $tableId = $tables['window']->getKey();

    $hold = $selection->hold($tableId, $this->dateTime, 2, 'customer-a');

    expect($hold->expires_at->diffInMinutes(now(), true))->toBeGreaterThan(9)
        ->and($selection->isTableAvailable($tableId, $this->dateTime, 2, 'customer-a'))->toBeTrue()
        ->and($selection->isTableAvailable($tableId, $this->dateTime, 2, 'customer-b'))->toBeFalse()
        ->and($selection->floorPlanFor($this->dateTime, 2, 'customer-a')['selectedTableId'])->toBe($tableId);

    $this->travel(11)->minutes();

    expect($selection->isTableAvailable($tableId, $this->dateTime, 2, 'customer-b'))->toBeTrue();
});

it('refuses to hold a table another customer is holding at the same time', function(): void {
    [$location, , $tables] = createTableSelectionLocation();
    $selection = new TableSelection($location);

    $selection->hold($tables['window']->getKey(), $this->dateTime, 2, 'customer-a');

    expect(fn(): ReservationTableHold => $selection->hold($tables['window']->getKey(), $this->dateTime, 2, 'customer-b'))
        ->toThrow(TableNotAvailableException::class);
});

it('refuses to hold a table another customer is holding at an overlapping time', function(): void {
    [$location, , $tables] = createTableSelectionLocation();
    $selection = new TableSelection($location);

    $selection->hold($tables['window']->getKey(), $this->dateTime, 2, 'customer-a');

    expect(fn(): ReservationTableHold => $selection->hold($tables['window']->getKey(), $this->dateTime->copy()->addMinutes(30), 2, 'customer-b'))
        ->toThrow(TableNotAvailableException::class)
        ->and($selection->hold($tables['window']->getKey(), $this->dateTime->copy()->addMinutes(60), 2, 'customer-b'))
        ->toBeInstanceOf(ReservationTableHold::class);
});

it('refuses to hold a table that is not customer-selectable', function(): void {
    [$location, , $tables] = createTableSelectionLocation();

    expect(fn(): ReservationTableHold => (new TableSelection($location))->hold($tables['staff']->getKey(), $this->dateTime, 2, 'customer-a'))
        ->toThrow(TableNotAvailableException::class);
});

it("replaces the customer's previous hold when they pick another table", function(): void {
    [$location, , $tables] = createTableSelectionLocation();
    $selection = new TableSelection($location);

    $selection->hold($tables['window']->getKey(), $this->dateTime, 2, 'customer-a');
    $selection->hold($tables['patio']->getKey(), $this->dateTime, 2, 'customer-a');

    expect(ReservationTableHold::query()->where('token', 'customer-a')->pluck('dining_table_id')->all())
        ->toBe([$tables['patio']->getKey()])
        ->and($selection->isTableAvailable($tables['window']->getKey(), $this->dateTime, 2, 'customer-b'))->toBeTrue();
});

it('releases a hold', function(): void {
    [$location, , $tables] = createTableSelectionLocation();
    $selection = new TableSelection($location);

    $selection->hold($tables['window']->getKey(), $this->dateTime, 2, 'customer-a');
    $selection->release('customer-a');

    expect(ReservationTableHold::query()->where('token', 'customer-a')->exists())->toBeFalse();
});

it('locks the location tables for update', function(): void {
    [$location] = createTableSelectionLocation();
    $queries = [];
    DB::listen(function($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    DB::transaction(fn() => (new TableSelection($location))->lockLocation());

    expect(collect($queries)->contains(fn(string $sql): bool => str_contains($sql, 'for update')))->toBeTrue();
});

it('prunes expired holds only', function(): void {
    $expired = ReservationTableHold::factory()->create(['expires_at' => now()->subMinute()]);
    $active = ReservationTableHold::factory()->create(['expires_at' => now()->addMinute()]);

    expect((new ReservationTableHold)->prunable()->pluck('id')->all())->toBe([$expired->getKey()])
        ->and(ReservationTableHold::query()->whereIsActive()->pluck('id')->all())->toBe([$active->getKey()]);
});

it('keeps the same hold token for the session', function(): void {
    $token = TableSelection::holdToken();

    expect($token)->toHaveLength(40)
        ->and(TableSelection::holdToken())->toBe($token)
        ->and(session('igniter.reservation.tableHoldToken'))->toBe($token);
});

it('reports whether table selection is enabled for the location', function(): void {
    [$enabled] = createTableSelectionLocation();
    [$disabled] = createTableSelectionLocation(['allow_table_selection' => 0]);

    expect((new TableSelection($enabled))->isEnabled())->toBeTrue()
        ->and((new TableSelection($disabled))->isEnabled())->toBeFalse();
});

it('leaves out dining areas without customer-selectable tables', function(): void {
    [$location] = createTableSelectionLocation();
    $staffArea = DiningArea::factory()->create(['location_id' => $location->getKey(), 'name' => 'Staff area']);
    DiningTable::factory()->create(['dining_area_id' => $staffArea->getKey(), 'is_enabled' => true, 'is_selectable' => false]);

    $floorPlan = (new TableSelection($location))->floorPlanFor($this->dateTime, 2);

    expect(collect($floorPlan['areas'])->pluck('id')->all())->not->toContain($staffArea->getKey());
});

it('sizes round and large tables like the admin floor planner', function(): void {
    [$location, $diningArea] = createTableSelectionLocation();
    $attributes = ['dining_area_id' => $diningArea->getKey(), 'is_enabled' => true, 'is_selectable' => true, 'min_capacity' => 1];
    $round = DiningTable::factory()->create($attributes + ['shape' => 'round', 'max_capacity' => 6]);
    $smallRound = DiningTable::factory()->create($attributes + ['shape' => 'round', 'max_capacity' => 2]);
    $long = DiningTable::factory()->create($attributes + ['shape' => 'rectangle', 'max_capacity' => 8]);
    $odd = DiningTable::factory()->create($attributes + ['shape' => 'rectangle', 'max_capacity' => 7]);
    $short = DiningTable::factory()->create($attributes + ['shape' => 'rectangle', 'max_capacity' => 4]);

    $floorPlan = (new TableSelection($location))->floorPlanFor($this->dateTime, 2);
    $tables = collect($floorPlan['areas'][0]['tables'])->keyBy('id');

    expect($tables[$round->getKey()]['shape'])->toBe('round')
        ->and($tables[$round->getKey()]['width'])->toBe($tables[$round->getKey()]['height'])
        ->and($tables[$round->getKey()]['offsetX'])->toBe($tables[$round->getKey()]['offsetY'])
        ->and($tables[$round->getKey()]['width'])->toBeGreaterThan($tables[$smallRound->getKey()]['width'])
        ->and($tables[$long->getKey()]['width'])->toBeGreaterThan($tables[$short->getKey()]['width'])
        // Seven seats use the same three-seat top row as eight
        ->and($tables[$odd->getKey()]['width'])->toBe($tables[$long->getKey()]['width']);
});

it('lays out tables without a saved position in a grid where none overlap', function(): void {
    [$location, $diningArea] = createTableSelectionLocation();
    $attributes = ['dining_area_id' => $diningArea->getKey(), 'is_enabled' => true, 'is_selectable' => true, 'min_capacity' => 1, 'seat_layout' => null];
    foreach (range(1, 12) as $number) {
        DiningTable::factory()->create($attributes + [
            'shape' => $number % 3 === 0 ? 'round' : 'rectangle',
            'max_capacity' => $number % 2 === 0 ? 8 : 4,
        ]);
    }

    $floorPlan = (new TableSelection($location))->floorPlanFor($this->dateTime, 2);
    $boxes = collect($floorPlan['areas'][0]['tables'])
        ->map(fn(array $table): array => [
            'left' => $table['x'] + $table['offsetX'],
            'top' => $table['y'] + $table['offsetY'],
            'right' => $table['x'] + $table['offsetX'] + $table['width'],
            'bottom' => $table['y'] + $table['offsetY'] + $table['height'],
        ])
        ->values();

    $overlaps = 0;
    foreach ($boxes as $i => $a) {
        foreach ($boxes->slice($i + 1) as $b) {
            if ($a['left'] < $b['right'] && $b['left'] < $a['right'] && $a['top'] < $b['bottom'] && $b['top'] < $a['bottom']) {
                $overlaps++;
            }
        }
    }

    expect($boxes)->toHaveCount(14)
        ->and($overlaps)->toBe(0)
        ->and($boxes->max('right'))->toBeLessThanOrEqual(TableSelection::CANVAS_WIDTH);
});

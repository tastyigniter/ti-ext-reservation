<?php

declare(strict_types=1);

namespace Igniter\Reservation\Tests\Models\Scopes;

use Igniter\Flame\Database\Builder;
use Igniter\Local\Models\Location;
use Igniter\Reservation\Models\DiningArea;
use Igniter\Reservation\Models\DiningTable;
use Igniter\Reservation\Models\Reservation;
use Igniter\Reservation\Models\Scopes\ReservationScope;
use Mockery;

beforeEach(function(): void {
    $this->scope = new ReservationScope;
    $this->builder = Mockery::mock(Builder::class);
});

it('applies date time filter with valid range', function(): void {
    $this->builder->shouldReceive('whereBetweenReservationDateTime')
        ->with('2023-10-10 12:00:00', '2023-10-10 14:00:00')
        ->once()
        ->andReturnSelf();

    $applyDateTimeFilter = $this->scope->addApplyDateTimeFilter();
    $applyDateTimeFilter($this->builder, ['startAt' => '2023-10-10 12:00:00', 'endAt' => '2023-10-10 14:00:00']);
});

it('applies date time filter with separate start and end arguments', function(): void {
    $this->builder->shouldReceive('whereBetweenReservationDateTime')
        ->with('2023-10-10 12:00:00', '2023-10-10 14:00:00')
        ->once()
        ->andReturnSelf();

    $applyDateTimeFilter = $this->scope->addApplyDateTimeFilter();
    $applyDateTimeFilter($this->builder, '2023-10-10 12:00:00', '2023-10-10 14:00:00');
});

it('applies date time filter with missing range', function(): void {
    $this->travelTo('2023-10-10 12:00:00');

    $this->builder->shouldReceive('whereBetweenReservationDateTime')
        ->with('2023-10-10 12:00:00', '2023-10-10 12:00:00')
        ->once()
        ->andReturnSelf();

    $applyDateTimeFilter = $this->scope->addApplyDateTimeFilter();
    $applyDateTimeFilter($this->builder, []);
});

it('applies where between reservation date time', function(): void {
    $this->builder->shouldReceive('whereRaw')
        ->with('ADDTIME(reserve_date, reserve_time) between ? and ?', ['2023-10-10 12:00:00', '2023-10-10 14:00:00'])
        ->once()
        ->andReturnSelf();

    $whereBetweenReservationDateTime = $this->scope->addWhereBetweenReservationDateTime();
    $whereBetweenReservationDateTime($this->builder, '2023-10-10 12:00:00', '2023-10-10 14:00:00');
});

it('applies where between date time', function(): void {
    $this->builder->shouldReceive('whereRaw')
        ->with('? between DATE_SUB(ADDTIME(reserve_date, reserve_time), INTERVAL 2 MINUTE) and DATE_ADD(ADDTIME(reserve_date, reserve_time), INTERVAL duration MINUTE)', ['2023-10-10 12:00:00'])
        ->once()
        ->andReturnSelf();

    $whereBetweenStayTime = $this->scope->addWhereBetweenDate();
    $whereBetweenStayTime($this->builder, '2023-10-10 12:00:00');
});

it('applies where between stay time', function(): void {
    $this->builder->shouldReceive('whereRaw')
        ->with('? between DATE_SUB(ADDTIME(reserve_date, reserve_time), INTERVAL 2 MINUTE) and DATE_ADD(ADDTIME(reserve_date, reserve_time), INTERVAL duration MINUTE)', ['2023-10-10 12:00:00'])
        ->once()
        ->andReturnSelf();

    $whereBetweenStayTime = $this->scope->addWhereBetweenStayTime();
    $whereBetweenStayTime($this->builder, '2023-10-10 12:00:00');
});

it('applies where not between stay time', function(): void {
    $this->builder->shouldReceive('whereRaw')
        ->with('? not between DATE_SUB(ADDTIME(reserve_date, reserve_time), INTERVAL (duration - 2) MINUTE) and DATE_ADD(ADDTIME(reserve_date, reserve_time), INTERVAL duration MINUTE)', ['2023-10-10 12:00:00'])
        ->once()
        ->andReturnSelf();

    $whereNotBetweenStayTime = $this->scope->addWhereNotBetweenStayTime();
    $whereNotBetweenStayTime($this->builder, '2023-10-10 12:00:00');
});

it('keeps other filters applied when filtering by dining area', function(): void {
    $location = Location::factory()->create();
    $location->settings()->create(['item' => 'booking', 'data' => ['auto_allocate_table' => 0]]);
    $diningArea = DiningArea::factory()->create(['location_id' => $location->getKey()]);
    $otherArea = DiningArea::factory()->create(['location_id' => $location->getKey()]);
    $table = DiningTable::factory()->create(['dining_area_id' => $diningArea->getKey()]);
    $otherTable = DiningTable::factory()->create(['dining_area_id' => $otherArea->getKey()]);
    $make = fn(string $date, array $tables) => Reservation::factory()->create([
        'location_id' => $location->getKey(),
        'reserve_date' => $date,
        'tables' => $tables,
    ]);

    $inArea = $make('2025-06-30', [$table]);
    $noTable = $make('2025-06-30', []);
    $otherAreaOnDate = $make('2025-06-30', [$otherTable]);
    $inAreaOtherDate = $make('2025-07-15', [$table]);
    $noTableOtherDate = $make('2025-07-15', []);

    $ids = Reservation::query()
        ->where('reserve_date', '2025-06-30')
        ->whereHasDiningArea($diningArea->getKey())
        ->pluck('reservation_id');

    expect($ids->all())->toEqualCanonicalizing([$inArea->getKey(), $noTable->getKey()]);
});

<?php

declare(strict_types=1);

namespace Igniter\Reservation\Tests\Models;

use Igniter\Reservation\Models\DiningArea;
use Igniter\Reservation\Models\DiningAreaItem;
use Igniter\Reservation\Models\DiningTable;
use Igniter\Reservation\Models\DiningTableAttribute;

it('returns item floor plan data and type options', function(): void {
    $item = DiningAreaItem::factory()->create(['name' => 'Stage', 'type' => 'stage', 'width' => 200, 'height' => 80]);

    expect($item->toFloorPlanArray())->toMatchArray([
        'name' => 'Stage',
        'type' => 'stage',
        'shape' => 'rectangle',
        'width' => 200,
        'height' => 80,
    ])->and(array_keys($item->getTypeOptions()))->toBe(DiningAreaItem::TYPES);
});

it('duplicates items and table attributes with the dining area', function(): void {
    $diningArea = DiningArea::factory()->create();
    DiningAreaItem::factory()->create(['dining_area_id' => $diningArea->getKey(), 'name' => 'Bar']);
    $table = DiningTable::factory()->create(['dining_area_id' => $diningArea->getKey()]);
    $attribute = DiningTableAttribute::factory()->create(['location_id' => $diningArea->location_id]);
    $table->table_attributes()->attach($attribute);

    $copy = $diningArea->fresh()->duplicate();

    expect($copy->items->pluck('name')->all())->toBe(['Bar'])
        ->and($copy->dining_tables->first()->table_attributes->pluck('id')->all())->toBe([$attribute->getKey()])
        ->and($diningArea->fresh()->getItemsForFloorPlan()->pluck('name')->all())->toBe(['Bar']);
});

it('deletes items with the dining area', function(): void {
    $diningArea = DiningArea::factory()->create();
    $item = DiningAreaItem::factory()->create(['dining_area_id' => $diningArea->getKey()]);

    $diningArea->delete();

    expect(DiningAreaItem::query()->find($item->getKey()))->toBeNull();
});

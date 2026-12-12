<?php

declare(strict_types=1);

namespace Igniter\Reservation\Tests\Models;

use Igniter\Local\Models\Location;
use Igniter\Reservation\Models\DiningArea;
use Igniter\Reservation\Models\DiningTable;
use Igniter\Reservation\Models\DiningTableAttribute;

it('attaches attributes to tables and lists them for the table form', function(): void {
    $location = Location::factory()->create();
    $diningArea = DiningArea::factory()->create(['location_id' => $location->getKey()]);
    $table = DiningTable::factory()->create(['dining_area_id' => $diningArea->getKey()]);
    $quiet = DiningTableAttribute::factory()->create(['location_id' => $location->getKey(), 'name' => 'Quiet']);
    $elsewhere = DiningTableAttribute::factory()->create(['location_id' => $location->getKey() + 1000, 'name' => 'Elsewhere']);

    $table->table_attributes()->sync([$quiet->getKey()]);

    expect($table->fresh()->table_attributes->pluck('name')->all())->toBe(['Quiet'])
        ->and($table->fresh()->getTableAttributesOptions()->all())->toHaveKey($quiet->getKey(), 'Quiet')->not->toHaveKey($elsewhere->getKey())
        ->and((new DiningTableAttribute)->getRecordEditorOptions($diningArea)->all())->toHaveKey($quiet->getKey(), 'Quiet')->not->toHaveKey($elsewhere->getKey())
        ->and($quiet->toFloorPlanArray())->toBe(['id' => $quiet->getKey(), 'name' => 'Quiet', 'icon' => null]);
});

it('includes enabled attributes in the table floor plan array', function(): void {
    $table = DiningTable::factory()->create(['dining_area_id' => DiningArea::factory()->create()->getKey(), 'is_selectable' => true]);
    $enabled = DiningTableAttribute::factory()->create(['name' => 'Step-free']);
    $disabled = DiningTableAttribute::factory()->create(['name' => 'Old', 'is_enabled' => false]);
    $table->table_attributes()->attach([$enabled->getKey(), $disabled->getKey()]);

    $floorPlan = $table->fresh()->toFloorPlanArray();

    expect($floorPlan['isSelectable'])->toBeTrue()
        ->and(collect($floorPlan['attributes'])->pluck('name')->all())->toBe(['Step-free']);
});

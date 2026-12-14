<?php

declare(strict_types=1);

namespace Igniter\Reservation\Tests\FormWidgets;

use Igniter\Admin\Classes\AdminController;
use Igniter\Admin\Classes\FormField;
use Igniter\Flame\Support\Facades\File;
use Igniter\Reservation\FormWidgets\FloorPlanner;
use Igniter\Reservation\Models\DiningArea;
use Igniter\Reservation\Models\DiningAreaItem;
use Igniter\Reservation\Models\Reservation;
use Igniter\System\Facades\Assets;
use Mockery;

beforeEach(function(): void {
    $controller = new class extends AdminController {};
    $this->floorPlanner = new FloorPlanner($controller, new FormField('test_field', 'Floor planner'), []);
});

it('initializes with default configuration', function(): void {
    $this->floorPlanner->initialize();

    $colors = [
        '#1abc9c', '#16a085',
        '#9b59b6', '#8e44ad',
        '#34495e', '#2b3e50',
        '#f1c40f', '#f39c12',
        '#e74c3c', '#c0392b',
        '#95a5a6', '#7f8c8d',
    ];
    expect($this->floorPlanner->sectionColors)->toBe($colors)
        ->and($this->floorPlanner->connectorField)->toBe('dining_tables')
        ->and($this->floorPlanner->formTitle)->toBe('Edit table');
});

it('prepares vars', function(): void {
    $this->floorPlanner->prepareVars();

    expect($this->floorPlanner->vars['field'])->toBeInstanceOf(FormField::class)
        ->and($this->floorPlanner->vars)->toHaveKeys(['sectionColors', 'diningTables', 'connectorWidgetAlias']);
});

it('loads assets correctly', function(): void {
    // The extension's own copy of Konva, resolved to its path in the extension
    Assets::shouldReceive('addJs')->with(Mockery::on(fn(string $path): bool => str_ends_with($path, 'ti-ext-reservation/resources/js/vendor/konva.min.js')), 'konva-js')->once();
    Assets::shouldReceive('addCss')->with('css/floorplanner.css', 'floorplanner-css')->once();
    Assets::shouldReceive('addJs')->with('js/floorplanner.js', 'floorplanner-js')->once();

    $this->floorPlanner->loadAssets();
});

it('ships the Konva library with the extension instead of loading it from a CDN', function(): void {
    $konva = File::symbolizePath('igniter.reservation::/js/vendor/konva.min.js');

    expect(File::exists($konva))->toBeTrue()
        ->and(File::get($konva))->toContain('Konva JavaScript Framework v8.3.12')
        ->and(File::get(__DIR__.'/../../src/FormWidgets/FloorPlanner.php'))->not->toContain('unpkg.com')
        ->and(File::get(__DIR__.'/../../src/Http/Controllers/Reservations.php'))->not->toContain('unpkg.com');
});

it('saves state and updates model and tables', function(): void {
    $model = Mockery::mock(Reservation::class)->makePartial();

    $model->shouldReceive('save')->once();
    $model->shouldReceive('dining_tables')->andReturnSelf();
    $model->shouldReceive('find')->with('1')->andReturn($table = Mockery::mock());
    $table->shouldReceive('save')->once();
    $this->floorPlanner->model = $model;

    $state = json_encode([
        'stage' => ['x' => 0, 'y' => 0, 'scaleX' => 1, 'scaleY' => 1],
        'groups' => [['id' => 'group-1', 'x' => 0, 'y' => 0, 'rotation' => 0]],
    ]);
    request()->merge(['state' => $state]);

    $this->floorPlanner->onSaveState();
});

it('returns no save data for getSaveValue', function(): void {
    $result = $this->floorPlanner->getSaveValue('any value');

    expect($result)->toBe(FormField::NO_SAVE_DATA);
});

it('saves floor plan item positions and sizes', function(): void {
    $diningArea = DiningArea::factory()->create();
    $item = DiningAreaItem::factory()->create(['dining_area_id' => $diningArea->getKey(), 'width' => 100, 'height' => 50]);
    $this->floorPlanner->model = $diningArea;

    request()->merge(['state' => json_encode([
        'stage' => ['x' => 0, 'y' => 0, 'scaleX' => 1, 'scaleY' => 1],
        'groups' => [],
        'items' => [['id' => 'item-'.$item->getKey(), 'x' => 40, 'y' => 60, 'rotation' => 90, 'width' => 220.4, 'height' => 80]],
    ])]);

    $this->floorPlanner->onSaveState();

    $item->refresh();
    expect($item->width)->toBe(220)
        ->and($item->height)->toBe(80)
        ->and($item->layout)->toBe(['x' => 40, 'y' => 60, 'rotation' => 90]);
});

it('provides items and the item connector alias when configured', function(): void {
    $diningArea = DiningArea::factory()->create();
    DiningAreaItem::factory()->create(['dining_area_id' => $diningArea->getKey(), 'name' => 'Bar']);
    $this->floorPlanner->model = $diningArea;
    $this->floorPlanner->itemConnectorField = 'items';

    $this->floorPlanner->prepareVars();

    expect($this->floorPlanner->vars['diningItems']->pluck('name')->all())->toBe(['Bar'])
        ->and($this->floorPlanner->vars['itemConnectorWidgetAlias'])->toEndWith('Items');
});

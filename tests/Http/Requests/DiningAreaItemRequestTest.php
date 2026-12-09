<?php

declare(strict_types=1);

namespace Igniter\Reservation\Tests\Http\Requests;

use Igniter\Reservation\Http\Requests\DiningAreaItemRequest;

it('returns correct attribute labels for dining area item', function(): void {
    $attributes = (new DiningAreaItemRequest)->attributes();

    expect($attributes['name'])->toBe(lang('igniter::admin.label_name'))
        ->and($attributes['type'])->toBe(lang('igniter.reservation::default.dining_area_items.label_type'))
        ->and($attributes['shape'])->toBe(lang('igniter.reservation::default.dining_area_items.label_shape'))
        ->and($attributes['width'])->toBe(lang('igniter.reservation::default.dining_area_items.label_width'))
        ->and($attributes['height'])->toBe(lang('igniter.reservation::default.dining_area_items.label_height'));
});

it('validates rules correctly for dining area item', function(): void {
    $rules = (new DiningAreaItemRequest)->rules();

    expect($rules['dining_area_id'])->toBe(['sometimes', 'integer'])
        ->and($rules['name'])->toBe(['required', 'string', 'between:1,128'])
        ->and($rules['type'])->toBe(['required', 'in:stage,bar,wall,other'])
        ->and($rules['shape'])->toBe(['required', 'in:rectangle,round'])
        ->and($rules['width'])->toBe(['required', 'integer', 'min:10', 'max:2000'])
        ->and($rules['height'])->toBe(['required', 'integer', 'min:10', 'max:2000']);
});

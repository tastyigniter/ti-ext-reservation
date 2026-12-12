<?php

declare(strict_types=1);

namespace Igniter\Reservation\Tests\Http\Requests;

use Igniter\Reservation\Http\Requests\DiningTableAttributeRequest;

it('returns correct attribute labels for table attribute', function(): void {
    $attributes = (new DiningTableAttributeRequest)->attributes();

    expect($attributes['location_id'])->toBe(lang('igniter::admin.label_location'))
        ->and($attributes['name'])->toBe(lang('igniter::admin.label_name'))
        ->and($attributes['icon'])->toBe(lang('igniter.reservation::default.table_attributes.label_icon'))
        ->and($attributes['priority'])->toBe(lang('igniter.reservation::default.dining_tables.label_priority'))
        ->and($attributes['is_enabled'])->toBe(lang('igniter::admin.label_status'));
});

it('validates rules correctly for table attribute', function(): void {
    $rules = (new DiningTableAttributeRequest)->rules();

    expect($rules['location_id'])->toBe(['required', 'integer'])
        ->and($rules['name'])->toBe(['required', 'string', 'between:2,128'])
        ->and($rules['icon'])->toBe(['nullable', 'string', 'max:64', 'regex:/^[a-z0-9\- ]+$/i'])
        ->and($rules['priority'])->toBe(['sometimes', 'integer'])
        ->and($rules['is_enabled'])->toBe(['sometimes', 'boolean']);
});

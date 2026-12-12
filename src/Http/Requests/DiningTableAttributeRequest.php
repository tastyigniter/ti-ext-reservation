<?php

declare(strict_types=1);

namespace Igniter\Reservation\Http\Requests;

use Igniter\System\Classes\FormRequest;
use Override;

class DiningTableAttributeRequest extends FormRequest
{
    #[Override]
    public function attributes(): array
    {
        return [
            'location_id' => lang('igniter::admin.label_location'),
            'name' => lang('igniter::admin.label_name'),
            'icon' => lang('igniter.reservation::default.table_attributes.label_icon'),
            'priority' => lang('igniter.reservation::default.dining_tables.label_priority'),
            'is_enabled' => lang('igniter::admin.label_status'),
        ];
    }

    public function rules(): array
    {
        return [
            'location_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'between:2,128'],
            'icon' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9\- ]+$/i'],
            'priority' => ['sometimes', 'integer'],
            'is_enabled' => ['sometimes', 'boolean'],
        ];
    }
}

<?php

declare(strict_types=1);

namespace Igniter\Reservation\Http\Requests;

use Igniter\Reservation\Models\DiningAreaItem;
use Igniter\System\Classes\FormRequest;
use Override;

class DiningAreaItemRequest extends FormRequest
{
    #[Override]
    public function attributes(): array
    {
        return [
            'name' => lang('igniter::admin.label_name'),
            'type' => lang('igniter.reservation::default.dining_area_items.label_type'),
            'shape' => lang('igniter.reservation::default.dining_area_items.label_shape'),
            'width' => lang('igniter.reservation::default.dining_area_items.label_width'),
            'height' => lang('igniter.reservation::default.dining_area_items.label_height'),
        ];
    }

    public function rules(): array
    {
        return [
            'dining_area_id' => ['sometimes', 'integer'],
            'name' => ['required', 'string', 'between:1,128'],
            'type' => ['required', 'in:'.implode(',', DiningAreaItem::TYPES)],
            'shape' => ['required', 'in:rectangle,round'],
            'width' => ['required', 'integer', 'min:10', 'max:2000'],
            'height' => ['required', 'integer', 'min:10', 'max:2000'],
        ];
    }
}

<?php

declare(strict_types=1);

namespace Igniter\Reservation\Models;

use Igniter\Flame\Database\Builder;
use Igniter\Flame\Database\Factories\HasFactory;
use Igniter\Flame\Database\Model;
use Igniter\Flame\Database\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * DiningAreaItem Model Class
 *
 * A non-bookable item drawn on a dining area floor plan, e.g. a stage or the bar.
 *
 * @property int $id
 * @property int $dining_area_id
 * @property string $name
 * @property string $type
 * @property string $shape
 * @property int $width
 * @property int $height
 * @property array|null $layout
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read DiningArea|null $dining_area
 * @method static Builder<static>|DiningAreaItem query()
 * @method static BelongsTo<static>|DiningAreaItem dining_area()
 * @mixin Model
 */
class DiningAreaItem extends Model
{
    use HasFactory;

    public const array TYPES = ['stage', 'bar', 'wall', 'other'];

    public $table = 'dining_area_items';

    public $timestamps = true;

    public $attributes = [
        'type' => 'other',
        'shape' => 'rectangle',
        'width' => 120,
        'height' => 60,
    ];

    public $relation = [
        'belongsTo' => [
            'dining_area' => [DiningArea::class],
        ],
    ];

    public function getTypeOptions(): array
    {
        return collect(self::TYPES)
            ->mapWithKeys(fn(string $type): array => [$type => 'lang:igniter.reservation::default.dining_area_items.text_type_'.$type])
            ->all();
    }

    public function toFloorPlanArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'shape' => $this->shape,
            'width' => $this->width,
            'height' => $this->height,
            'layout' => $this->layout,
        ];
    }

    protected function casts(): array
    {
        return [
            'dining_area_id' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'layout' => 'array',
        ];
    }
}

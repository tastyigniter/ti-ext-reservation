<?php

declare(strict_types=1);

namespace Igniter\Reservation\Models;

use Igniter\Flame\Database\Builder;
use Igniter\Flame\Database\Factories\HasFactory;
use Igniter\Flame\Database\Model;
use Igniter\Flame\Database\Relations\BelongsTo;
use Igniter\Flame\Database\Relations\BelongsToMany;
use Igniter\Local\Models\Concerns\Locationable;
use Igniter\Local\Models\Location;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * DiningTableAttribute Model Class
 *
 * Describes a feature of a dining table customers can choose by, e.g. outdoor, quiet or step-free.
 *
 * @property int $id
 * @property int $location_id
 * @property string $name
 * @property string|null $icon
 * @property int $priority
 * @property bool $is_enabled
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Location $location
 * @property-read Collection<int, DiningTable> $dining_tables
 * @method static Builder<static>|DiningTableAttribute query()
 * @method static Builder<static>|DiningTableAttribute dropdown(string $column, string $key = null)
 * @method static BelongsTo<static>|DiningTableAttribute location()
 * @method static BelongsToMany<static>|DiningTableAttribute dining_tables()
 * @method static Builder<static>|DiningTableAttribute whereHasLocation(int|string|Model $locationId)
 * @method static Builder<static>|DiningTableAttribute whereIsEnabled()
 * @mixin Model
 */
class DiningTableAttribute extends Model
{
    use HasFactory;
    use Locationable;

    public $table = 'dining_table_attributes';

    public $timestamps = true;

    public $attributes = [
        'priority' => 0,
        'is_enabled' => true,
    ];

    public $relation = [
        'belongsTo' => [
            'location' => [Location::class],
        ],
        'belongsToMany' => [
            'dining_tables' => [
                DiningTable::class,
                'table' => 'dining_table_attribute_values',
                'foreignKey' => 'dining_table_attribute_id',
                'otherKey' => 'dining_table_id',
            ],
        ],
    ];

    public function getRecordEditorOptions(DiningArea $diningArea)
    {
        return self::query()
            ->whereHasLocation($diningArea->location_id)
            ->orderBy('priority', 'desc')
            ->dropdown('name');
    }

    public function scopeWhereIsEnabled($query)
    {
        return $query->where('is_enabled', 1);
    }

    public function toFloorPlanArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'icon' => $this->icon,
        ];
    }

    protected function casts(): array
    {
        return [
            'location_id' => 'integer',
            'priority' => 'integer',
            'is_enabled' => 'boolean',
        ];
    }
}

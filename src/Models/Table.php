<?php

declare(strict_types=1);

namespace Igniter\Reservation\Models;

use Igniter\Flame\Database\Factories\HasFactory;
use Igniter\Flame\Database\Model;
use Igniter\Flame\Database\Traits\Sortable;
use Igniter\Local\Models\Concerns\Locationable;
use Igniter\Local\Models\Location;
use Igniter\System\Models\Concerns\Switchable;

/**
 * Tables Model Class
 *
 * @deprecated Use the DiningTable model instead
 */
#[\Illuminate\Database\Eloquent\Attributes\Table(name: 'tables', key: 'table_id')]
class Table extends Model
{
    use HasFactory;
    use Locationable;
    use Sortable;
    use Switchable;

    public const LOCATIONABLE_RELATION = 'locations';

    public const SWITCHABLE_COLUMN = 'table_status';

    const SORT_ORDER = 'priority';

    public $relation = [
        'morphToMany' => [
            'locations' => [Location::class, 'name' => 'locationable'],
        ],
    ];

    public $timestamps = true;

    // @codeCoverageIgnoreStart
    public static function getDropdownOptions()
    {
        return self::selectRaw('table_id, concat(table_name, " (", min_capacity, " - ", max_capacity, ")") AS display_name')
            ->dropdown('display_name');
    }

    public function scopeWhereBetweenCapacity($query, $noOfGuests)
    {
        return $query->where('min_capacity', '<=', $noOfGuests)
            ->where('max_capacity', '>=', $noOfGuests);
    }

    protected function casts(): array
    {
        return [
            'min_capacity' => 'integer',
            'max_capacity' => 'integer',
            'extra_capacity' => 'integer',
            'priority' => 'integer',
            'is_joinable' => 'boolean',
        ];
    }
    // @codeCoverageIgnoreEnd
}

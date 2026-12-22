<?php

declare(strict_types=1);

namespace Igniter\Reservation\Models;

use Carbon\Carbon;
use DateTimeInterface;
use Igniter\Flame\Database\Builder;
use Igniter\Flame\Database\Factories\HasFactory;
use Igniter\Flame\Database\Model;
use Igniter\Flame\Database\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Prunable;

/**
 * ReservationTableHold Model Class
 *
 * A short-lived claim on a dining table while a customer completes a booking.
 *
 * @property int $id
 * @property int $location_id
 * @property int $dining_table_id
 * @property string $token
 * @property Carbon $start_at
 * @property Carbon $end_at
 * @property int $guest_num
 * @property Carbon $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read DiningTable|null $dining_table
 * @method static Builder<static>|ReservationTableHold query()
 * @method static Builder<static>|ReservationTableHold whereIsActive()
 * @method static Builder<static>|ReservationTableHold whereOverlaps(DateTimeInterface $startAt, DateTimeInterface $endAt)
 * @method static Builder<static>|ReservationTableHold whereNotToken(?string $token)
 * @method static BelongsTo<static>|ReservationTableHold dining_table()
 * @mixin Model
 */
#[Unguarded]
class ReservationTableHold extends Model
{
    use HasFactory;
    use Prunable;

    public $table = 'reservation_table_holds';

    public $timestamps = true;

    public $relation = [
        'belongsTo' => [
            'dining_table' => [DiningTable::class],
        ],
    ];

    public function prunable()
    {
        return static::query()->where('expires_at', '<=', now());
    }

    public function scopeWhereIsActive($query)
    {
        return $query->where('expires_at', '>', now());
    }

    /**
     * Holds whose [start_at, end_at) interval overlaps the given interval.
     */
    public function scopeWhereOverlaps($query, DateTimeInterface $startAt, DateTimeInterface $endAt)
    {
        return $query
            ->where('start_at', '<', $endAt->format('Y-m-d H:i:s'))
            ->where('end_at', '>', $startAt->format('Y-m-d H:i:s'));
    }

    public function scopeWhereNotToken($query, ?string $token)
    {
        return $token ? $query->where('token', '!=', $token) : $query;
    }

    /**
     * IDs of tables held by someone other than $token during the given interval.
     */
    public static function heldTableIds(DateTimeInterface $startAt, DateTimeInterface $endAt, ?string $token = null): array
    {
        return static::query()
            ->whereIsActive()
            ->whereOverlaps($startAt, $endAt)
            ->whereNotToken($token)
            ->pluck('dining_table_id')
            ->map(fn($id): int => (int)$id)
            ->unique()
            ->values()
            ->all();
    }

    protected function casts(): array
    {
        return [
            'location_id' => 'integer',
            'dining_table_id' => 'integer',
            'guest_num' => 'integer',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}

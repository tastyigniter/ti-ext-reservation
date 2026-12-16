<?php

declare(strict_types=1);

namespace Igniter\Reservation\Classes;

use Carbon\Carbon;
use Igniter\Local\Models\Location;
use Igniter\Reservation\Exceptions\TableNotAvailableException;
use Igniter\Reservation\Models\Concerns\LocationAction;
use Igniter\Reservation\Models\DiningArea;
use Igniter\Reservation\Models\DiningAreaItem;
use Igniter\Reservation\Models\DiningTable;
use Igniter\Reservation\Models\DiningTableAttribute;
use Igniter\Reservation\Models\ReservationTableHold;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Customer table selection: floor plan data, table holds and the per-location lock
 * that serializes bookings so two reservations can't take the same table.
 */
class TableSelection
{
    // Geometry defaults mirror resources/js/floorplanner.js so customer floor plans match the admin planner.
    public const int SEAT_WIDTH = 40;

    public const int SEAT_SPACING = 20;

    public const int TABLE_HORIZONTAL_PADDING = 30;

    public const int TABLE_VERTICAL_PADDING = 20;

    public const int TABLE_LAYOUT_PADDING = 10;

    public const int CANVAS_WIDTH = 1200;

    public const int CANVAS_HEIGHT = 600;

    public function __construct(protected Location|LocationAction $location) {}

    /**
     * Identifies this customer's table hold. Kept in the session rather than using the session id,
     * which changes when the customer signs in part way through booking.
     */
    public static function holdToken(): string
    {
        $key = 'igniter.reservation.tableHoldToken';
        if (!is_string($token = session()->get($key)) || $token === '') {
            session()->put($key, $token = Str::random(40));
        }

        return $token;
    }

    public function isEnabled(): bool
    {
        return $this->location->shouldAllowTableSelection();
    }

    public function getStayTime(): int
    {
        return $this->location->getReservationStayTime() ?: 15;
    }

    /**
     * Take a row lock on every dining table at this location for the rest of the current transaction.
     * Must be the first query inside the transaction so later reads see bookings committed by whoever held the lock before.
     */
    public function lockLocation(): void
    {
        DiningTable::query()
            ->whereIsAvailableAt($this->location->getKey())
            ->select('dining_tables.id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * Tables free for the party at the given time: reservable, not booked and not held by another customer.
     */
    public function availableTablesQuery(Carbon $dateTime, int $guests, ?string $token = null, bool $selectableOnly = false): Builder
    {
        $stayTime = $this->getStayTime();

        return DiningTable::query()
            ->reservable([
                'locationId' => $this->location->getKey(),
                'dateTime' => $dateTime,
                'guestNum' => $guests,
                'duration' => $stayTime,
            ])
            ->when($selectableOnly, fn($query) => $query->whereIsSelectable())
            ->whereNotIn('dining_tables.id', ReservationTableHold::heldTableIds(
                $dateTime, $dateTime->copy()->addMinutes($stayTime), $token,
            ))
            ->select('dining_tables.*');
    }

    public function availableTableIds(Carbon $dateTime, int $guests, ?string $token = null, bool $selectableOnly = true): array
    {
        return $this->availableTablesQuery($dateTime, $guests, $token, $selectableOnly)
            ->pluck('dining_tables.id')
            ->map(fn($id): int => (int)$id)
            ->all();
    }

    public function isTableAvailable(int $tableId, Carbon $dateTime, int $guests, ?string $token = null): bool
    {
        return $this->availableTablesQuery($dateTime, $guests, $token, true)
            ->where('dining_tables.id', $tableId)
            ->exists();
    }

    /**
     * Floor plan data for the booking form: each dining area with its customer-selectable tables
     * (flagged available or not), non-bookable items and a viewBox that fits everything.
     */
    public function floorPlanFor(Carbon $dateTime, int $guests, ?string $token = null): array
    {
        $availableIds = array_flip($this->availableTableIds($dateTime, $guests, $token));
        $attributesByTable = $this->attributesByTable();

        $areas = DiningArea::query()
            ->whereHasLocation($this->location->getKey())
            ->orderBy('name')
            ->get()
            ->map(function(DiningArea $area) use ($availableIds, $guests, $attributesByTable): ?array {
                // Keep the admin planner's index and grid so tables without a saved position land in the same default spot
                $cellSize = $this->defaultCellSize($area->available_tables->all());
                $tables = $area->available_tables
                    ->values()
                    ->map(fn(DiningTable $table, int $index): ?array => $table->is_selectable && $table->is_enabled
                        ? $this->tableToArray($table, $guests, isset($availableIds[$table->id]), $index, $attributesByTable[$table->id] ?? [], $cellSize)
                        : null)
                    ->filter()
                    ->values()
                    ->all();

                if ($tables === []) {
                    return null;
                }

                $items = $area->items->values()
                    ->map(fn(DiningAreaItem $item, int $index): array => $this->itemToArray($item, $index))
                    ->all();

                return [
                    'id' => $area->id,
                    'name' => $area->name,
                    'viewBox' => $this->computeViewBox(array_merge($tables, $items)),
                    'tables' => $tables,
                    'items' => $items,
                ];
            })
            ->filter()
            ->values()
            ->all();

        $hold = $token ? $this->findHold($token) : null;

        return [
            'areas' => $areas,
            'attributes' => DiningTableAttribute::query()
                ->whereHasLocation($this->location->getKey())
                ->whereIsEnabled()
                ->orderBy('priority', 'desc')
                ->get()
                ->map(fn(DiningTableAttribute $attribute): array => $attribute->toFloorPlanArray())
                ->all(),
            'selectedTableId' => $hold instanceof ReservationTableHold && isset($availableIds[$hold->dining_table_id])
            && $hold->start_at->equalTo($dateTime) ? $hold->dining_table_id : null,
            'holdExpiresAt' => $hold?->expires_at?->toIso8601String(),
            'holdMinutes' => $this->location->getTableHoldMinutes(),
        ];
    }

    /**
     * Hold a table for this customer (identified by $token) while they complete the booking.
     * Replaces any hold the customer already has.
     *
     * @throws TableNotAvailableException
     */
    public function hold(int $tableId, Carbon $dateTime, int $guests, string $token): ReservationTableHold
    {
        return DB::transaction(function() use ($tableId, $dateTime, $guests, $token): ReservationTableHold {
            $this->lockLocation();

            if (!$this->isTableAvailable($tableId, $dateTime, $guests, $token)) {
                throw new TableNotAvailableException(lang('igniter.reservation::default.alert_table_not_available'));
            }

            ReservationTableHold::query()->where('token', $token)->delete();

            return ReservationTableHold::query()->create([
                'location_id' => $this->location->getKey(),
                'dining_table_id' => $tableId,
                'token' => $token,
                'start_at' => $dateTime,
                'end_at' => $dateTime->copy()->addMinutes($this->getStayTime()),
                'guest_num' => $guests,
                'expires_at' => now()->addMinutes($this->location->getTableHoldMinutes()),
            ]);
        });
    }

    public function release(string $token): void
    {
        ReservationTableHold::query()->where('token', $token)->delete();
    }

    public function findHold(string $token): ?ReservationTableHold
    {
        return ReservationTableHold::query()
            ->where('token', $token)
            ->where('location_id', $this->location->getKey())
            ->whereIsActive()
            ->first();
    }

    /**
     * Enabled attributes of every table at this location, keyed by table id, in one query.
     */
    protected function attributesByTable(): array
    {
        return DiningTableAttribute::query()
            ->join('dining_table_attribute_values', 'dining_table_attribute_values.dining_table_attribute_id', '=', 'dining_table_attributes.id')
            ->whereHasLocation($this->location->getKey())
            ->whereIsEnabled()
            ->orderBy('dining_table_attributes.priority', 'desc')
            ->get(['dining_table_attributes.*', 'dining_table_attribute_values.dining_table_id as pivot_dining_table_id'])
            ->groupBy('pivot_dining_table_id')
            ->map(fn($attributes) => $attributes->map(fn(DiningTableAttribute $attribute): array => $attribute->toFloorPlanArray())->values()->all())
            ->all();
    }

    protected function tableToArray(DiningTable $table, int $guests, bool $available, int $index = 0, array $attributes = [], ?float $cellSize = null): array
    {
        $layout = $table->seat_layout ?? [];
        $geometry = $this->tableGeometry($table);
        $defaultPosition = $this->defaultTablePosition($geometry, $index, $cellSize ?? $this->defaultCellSize([$table]));

        return [
            'id' => $table->id,
            'name' => $table->name,
            'minCapacity' => $table->min_capacity,
            'maxCapacity' => $table->max_capacity,
            'fitsParty' => $table->min_capacity <= $guests && $table->max_capacity >= $guests,
            'available' => $available,
            'attributes' => $attributes,
            'shape' => $table->shape === 'round' ? 'round' : 'rectangle',
            'x' => (float)($layout['x'] ?? $defaultPosition['x']),
            'y' => (float)($layout['y'] ?? $defaultPosition['y']),
            'rotation' => (float)($layout['rotation'] ?? 0),
        ] + $geometry;
    }

    /**
     * Same as FloorPlanner.defaultCellSize in floorplanner.js: tables without a saved position are laid
     * out in a grid of equal square cells, big enough for the largest table and the seats around it.
     *
     * @param array<int, DiningTable> $tables
     */
    protected function defaultCellSize(array $tables): float
    {
        $largest = collect($tables)
            ->map(function(DiningTable $table): float {
                $geometry = $this->tableGeometry($table);

                return (float)max($geometry['width'], $geometry['height']);
            })
            ->max() ?? self::SEAT_WIDTH;

        return $largest + (self::SEAT_WIDTH * 2);
    }

    /**
     * Same as FloorPlanner.defaultTablePosition in floorplanner.js: the table's shape starts at the
     * top left of its cell, filling rows across the canvas width.
     *
     * @return array{x: float, y: float}
     */
    protected function defaultTablePosition(array $geometry, int $index, float $cellSize): array
    {
        $margin = self::SEAT_WIDTH;
        $columns = max(1, (int)floor((self::CANVAS_WIDTH - $margin) / $cellSize));

        return [
            'x' => $margin + (($index % $columns) * $cellSize) - $geometry['offsetX'],
            'y' => $margin + (intdiv($index, $columns) * $cellSize) - $geometry['offsetY'],
        ];
    }

    protected function itemToArray(DiningAreaItem $item, int $index = 0): array
    {
        $layout = $item->layout ?? [];

        return [
            'id' => $item->id,
            'name' => $item->name,
            'type' => $item->type,
            'shape' => $item->shape === 'round' ? 'round' : 'rectangle',
            'x' => (float)($layout['x'] ?? self::SEAT_WIDTH * ($index + 1)),
            'y' => (float)($layout['y'] ?? self::CANVAS_HEIGHT - $item->height - self::SEAT_WIDTH),
            'rotation' => (float)($layout['rotation'] ?? 0),
            'offsetX' => 0,
            'offsetY' => 0,
            'width' => $item->width,
            'height' => $item->height,
        ];
    }

    /**
     * Same sizing rules as FloorPlanner.applyRectLayout/applyRoundLayout in floorplanner.js.
     * Shape coordinates are relative to the table's (x, y) origin, before rotation.
     */
    protected function tableGeometry(DiningTable $table): array
    {
        $capacity = max(1, (int)$table->max_capacity);

        if ($table->shape === 'round') {
            $width = self::SEAT_WIDTH;
            if ($capacity > 2) {
                $width = self::SEAT_WIDTH * (int)round(($capacity - 2) / 2);
            }

            $width += self::SEAT_WIDTH;
            $radius = $width / 2;

            // Konva circles are positioned by their centre at (layoutPadding, layoutPadding)
            return [
                'offsetX' => self::TABLE_LAYOUT_PADDING - $radius,
                'offsetY' => self::TABLE_LAYOUT_PADDING - $radius,
                'width' => $width,
                'height' => $width,
            ];
        }

        $width = self::SEAT_WIDTH;
        if ($capacity > 4) {
            $top = ($capacity % 2) === 0 ? ($capacity - 2) / 2 : ($capacity - 1) / 2;
            $width = (self::SEAT_WIDTH * $top) + (self::SEAT_SPACING * ($top - 1));
        }

        return [
            'offsetX' => self::TABLE_LAYOUT_PADDING,
            'offsetY' => self::TABLE_LAYOUT_PADDING,
            'width' => $width + (self::TABLE_HORIZONTAL_PADDING * 2),
            'height' => self::SEAT_WIDTH + (self::TABLE_VERTICAL_PADDING * 2),
        ];
    }

    /**
     * Bounding box of all shapes (never empty: areas without tables are skipped), rotating each shape's corners around its (x, y) origin like Konva does.
     */
    protected function computeViewBox(array $shapes): array
    {
        $minX = PHP_FLOAT_MAX;
        $minY = PHP_FLOAT_MAX;
        $maxX = -PHP_FLOAT_MAX;
        $maxY = -PHP_FLOAT_MAX;

        foreach ($shapes as $shape) {
            $radians = deg2rad($shape['rotation']);
            $cos = cos($radians);
            $sin = sin($radians);

            foreach ([0, $shape['width']] as $dx) {
                foreach ([0, $shape['height']] as $dy) {
                    $cornerX = $shape['offsetX'] + $dx;
                    $cornerY = $shape['offsetY'] + $dy;
                    $x = $shape['x'] + ($cornerX * $cos) - ($cornerY * $sin);
                    $y = $shape['y'] + ($cornerX * $sin) + ($cornerY * $cos);

                    $minX = min($minX, $x);
                    $minY = min($minY, $y);
                    $maxX = max($maxX, $x);
                    $maxY = max($maxY, $y);
                }
            }
        }

        $padding = self::TABLE_LAYOUT_PADDING;

        return [
            'x' => round($minX - $padding, 2),
            'y' => round($minY - $padding, 2),
            'width' => round(($maxX - $minX) + ($padding * 2), 2),
            'height' => round(($maxY - $minY) + ($padding * 2), 2),
        ];
    }
}

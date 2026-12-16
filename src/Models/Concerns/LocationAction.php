<?php

declare(strict_types=1);

namespace Igniter\Reservation\Models\Concerns;

use Igniter\Local\Models\Location;
use Igniter\System\Actions\ModelAction;

/**
 * LocationAction Trait
 *
 * @property Location $model
 */
class LocationAction extends ModelAction
{
    /** The location's "Offer Reservations" switch, on unless it was switched off */
    public function isReservationEnabled(): bool
    {
        return (bool)$this->model->getSettings('booking.is_enabled', 1);
    }

    public function getReservationInterval(): int
    {
        return (int)$this->model->getSettings('booking.time_interval', 0);
    }

    /** The stay time the booking settings form starts with, used while none is set */
    public const int DEFAULT_STAY_TIME = 45;

    public function getReservationLeadTime(): int
    {
        return (int)$this->model->getSettings('booking.stay_time', 0);
    }

    public function getReservationStayTime(): int
    {
        // A stay of 0 minutes would never overlap another booking, so the same table could be booked twice
        return (int)$this->model->getSettings('booking.stay_time', 0) ?: self::DEFAULT_STAY_TIME;
    }

    public function getMinReservationGuestCount(): int
    {
        return (int)$this->model->getSettings('booking.min_guest_count', 2);
    }

    public function getMaxReservationGuestCount(): int
    {
        return (int)$this->model->getSettings('booking.max_guest_count', 20);
    }

    public function getMinReservationAdvanceTime(): int
    {
        return (int)$this->model->getSettings('booking.min_advance_time', 2);
    }

    public function getMaxReservationAdvanceTime(): int
    {
        return (int)$this->model->getSettings('booking.max_advance_time', 30);
    }

    public function getReservationCancellationTimeout(): int
    {
        return (int)$this->model->getSettings('booking.cancellation_timeout', 0);
    }

    public function shouldAutoAllocateTable(): bool
    {
        return (bool)$this->model->getSettings('booking.auto_allocate_table', 1);
    }

    public function shouldAllowTableSelection(): bool
    {
        return (bool)$this->model->getSettings('booking.allow_table_selection', 0);
    }

    public function getTableHoldMinutes(): int
    {
        return max(1, (int)$this->model->getSettings('booking.table_hold_minutes', 10));
    }

    public function shouldIncludeReservationStartTime(): bool
    {
        // The settings form saves 'reservation_include_start_time'; older code read 'include_start_time'.
        return (bool)$this->model->getSettings(
            'booking.reservation_include_start_time',
            $this->model->getSettings('booking.include_start_time', 1),
        );
    }

    public function shouldLimitReservationGuests(): bool
    {
        return (bool)$this->model->getSettings('booking.limit_guests', 0);
    }

    public function getReservationGuestLimit(): int
    {
        return (int)$this->model->getSettings('booking.limit_guests_count', 20);
    }
}

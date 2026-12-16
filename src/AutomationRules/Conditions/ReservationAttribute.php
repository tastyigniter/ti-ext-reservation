<?php

declare(strict_types=1);

namespace Igniter\Reservation\AutomationRules\Conditions;

use Igniter\Admin\Models\Status;
use Igniter\Automation\AutomationException;
use Igniter\Automation\Classes\BaseModelAttributesCondition;
use Igniter\Local\Models\Location;
use Igniter\Reservation\Models\Reservation;
use Override;

class ReservationAttribute extends BaseModelAttributesCondition
{
    protected $modelClass = Reservation::class;

    protected $modelAttributes;

    #[Override]
    public function conditionDetails(): array
    {
        return [
            'name' => 'Reservation attribute',
            'description' => 'Reservation attributes',
        ];
    }

    /**
     * Event groups this condition works with, used to filter the automation editor.
     * @return array<int, string>
     */
    public function eventGroups(): array
    {
        return ['reservation'];
    }

    #[Override]
    public function defineModelAttributes(): array
    {
        return [
            'first_name' => [
                'label' => 'First Name',
                'operators' => ['is', 'is_not', 'contains', 'does_not_contain', 'is_empty', 'is_not_empty'],
            ],
            'last_name' => [
                'label' => 'Last Name',
                'operators' => ['is', 'is_not', 'contains', 'does_not_contain', 'is_empty', 'is_not_empty'],
            ],
            'email' => [
                'label' => 'Email address',
                'operators' => ['is', 'is_not', 'contains', 'does_not_contain', 'is_empty', 'is_not_empty'],
            ],
            'location_id' => [
                'label' => 'Location ID',
                'input' => 'select',
                'values' => 'getLocationIdOptions',
                'multiple' => true,
                'operators' => ['in', 'not_in'],
            ],
            'status_id' => [
                'label' => 'Last reservation status ID',
                'input' => 'select',
                'values' => 'getStatusIdOptions',
                'multiple' => true,
                'operators' => ['in', 'not_in'],
            ],
            'guest_num' => [
                'label' => 'Number of guests',
                'type' => 'number',
                'operators' => ['is', 'is_not', 'greater', 'less', 'equals_or_greater', 'equals_or_less'],
            ],
            'hours_since' => [
                'label' => 'Hours since reservation time',
                'type' => 'number',
                'operators' => ['is', 'is_not', 'greater', 'less', 'equals_or_greater', 'equals_or_less'],
            ],
            'hours_until' => [
                'label' => 'Hours until reservation time',
                'type' => 'number',
                'operators' => ['is', 'is_not', 'greater', 'less', 'equals_or_greater', 'equals_or_less'],
            ],
            'days_since' => [
                'label' => 'Days since reservation time',
                'type' => 'number',
                'operators' => ['is', 'is_not', 'greater', 'less', 'equals_or_greater', 'equals_or_less'],
            ],
            'days_until' => [
                'label' => 'Days until reservation time',
                'type' => 'number',
                'operators' => ['is', 'is_not', 'greater', 'less', 'equals_or_greater', 'equals_or_less'],
            ],
            'history_status_id' => [
                'label' => 'Recent reservation status IDs (eg. 1,2,3)',
                'operators' => ['contains', 'does_not_contain'],
            ],
        ];
    }

    public function getLocationIdOptions(): array
    {
        return Location::getDropdownOptions()->all();
    }

    public function getStatusIdOptions(): array
    {
        return Status::getDropdownOptionsForReservation()->all();
    }

    public function getHoursSinceAttribute($value, $reservation): float|int
    {
        $currentDateTime = now();

        return $currentDateTime->isAfter($reservation->reservation_datetime)
            ? floor($reservation->reservation_datetime->diffInUTCHours($currentDateTime))
            : 0;
    }

    public function getHoursUntilAttribute($value, $reservation): int
    {
        $currentDateTime = now();

        // Whole hours, so "is 72" matches on an hourly schedule
        return $currentDateTime->isBefore($reservation->reservation_datetime)
            ? (int)floor($currentDateTime->diffInUTCHours($reservation->reservation_datetime))
            : 0;
    }

    public function getDaysSinceAttribute($value, $reservation): float|int
    {
        $currentDateTime = now();

        return $currentDateTime->isAfter($reservation->reservation_datetime)
            ? floor($reservation->reservation_datetime->diffInDays($currentDateTime))
            : 0;
    }

    public function getDaysUntilAttribute($value, $reservation): float|int
    {
        $currentDateTime = now();

        return $currentDateTime->isBefore($reservation->reservation_datetime)
            ? floor($currentDateTime->diffInDays($reservation->reservation_datetime))
            : 0;
    }

    public function getHistoryStatusIdAttribute($value, $reservation)
    {
        return $reservation->status_history()->pluck('status_id')->implode(',');
    }

    /**
     * Checks whether the condition is TRUE for specified parameters
     * @param array $params Specifies a list of parameters as an associative array.
     */
    #[Override]
    public function isTrue(&$params): bool
    {
        if (!$reservation = array_get($params, 'reservation')) {
            throw new AutomationException('Error evaluating the reservation attribute condition: the reservation object is not found in the condition parameters.');
        }

        return $this->evalIsTrue($reservation);
    }
}

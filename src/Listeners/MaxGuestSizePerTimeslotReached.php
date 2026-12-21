<?php

declare(strict_types=1);

namespace Igniter\Reservation\Listeners;

use Carbon\Carbon;
use DateTimeInterface;
use Igniter\Local\Facades\Location as LocationFacade;
use Igniter\Local\Models\Location;
use Igniter\Reservation\Models\Reservation;

class MaxGuestSizePerTimeslotReached
{
    /** Request attribute holding this request's guest counts, keyed by location and timeslot. */
    protected const string GUESTS_ATTRIBUTE = 'igniter.reservation.timeslot_limit.guests';

    public function handle(DateTimeInterface $timeslot, int|string $guestNum): ?bool
    {
        /** @var Location $locationModel */
        $locationModel = LocationFacade::current();
        if (!(bool)$locationModel->getSettings('booking.limit_guests')) {
            return null;
        }

        if (($limitCount = (int)$locationModel->getSettings('booking.limit_guests_count', 20)) === 0) {
            return null;
        }

        $totalGuestNumOnThisDay = $this->getGuestNum($timeslot);
        if (!$totalGuestNumOnThisDay) {
            return null;
        }

        return ($totalGuestNumOnThisDay + $guestNum) > $limitCount || $totalGuestNumOnThisDay >= $limitCount;
    }

    protected function getGuestNum(DateTimeInterface $timeslot)
    {
        $locationId = LocationFacade::getId();
        $key = $locationId.'|'.Carbon::parse($timeslot)->toDateTimeString();
        $cache = request()->attributes->get(self::GUESTS_ATTRIBUTE, []);
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $startTime = Carbon::parse($timeslot)->subMinutes(2);
        $endTime = Carbon::parse($timeslot)->addMinutes(2);

        $guestNum = Reservation::query()
            ->where('location_id', $locationId)
            ->where('status_id', '!=', setting('canceled_reservation_status'))
            ->whereBetweenReservationDateTime($startTime->toDateTimeString(), $endTime->toDateTimeString())
            ->sum('guest_num');

        $cache[$key] = (int)$guestNum;
        request()->attributes->set(self::GUESTS_ATTRIBUTE, $cache);

        return $cache[$key];
    }

    /**
     * Forget the guest counts looked up during this request. They are kept on the request: the
     * listener lives as long as the process, which in long-running workers such as Octane serves
     * many requests, while reservations are made between them.
     */
    public function clearInternalCache(): void
    {
        request()->attributes->remove(self::GUESTS_ATTRIBUTE);
    }
}

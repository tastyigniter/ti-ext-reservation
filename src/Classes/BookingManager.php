<?php

declare(strict_types=1);

namespace Igniter\Reservation\Classes;

use Carbon\Carbon;
use DateInterval;
use DateTime;
use DateTimeInterface;
use Deprecated;
use Exception;
use Igniter\Admin\Models\Status;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Local\Classes\WorkingSchedule;
use Igniter\Local\Models\Location;
use Igniter\Reservation\Exceptions\TableNotAvailableException;
use Igniter\Reservation\Models\Concerns\LocationAction;
use Igniter\Reservation\Models\Reservation;
use Igniter\User\Facades\Auth;
use Igniter\User\Models\Customer;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class BookingManager
{
    protected Customer|Authenticatable|null $customer;

    protected Location|LocationAction|null $location = null;

    protected $availableTables;

    protected $fullyBookedCache = [];

    public function __construct()
    {
        $this->customer = Auth::customer();
    }

    public function useLocation(Location|LocationAction|null $location): void
    {
        $this->location = $location;
    }

    public function getReservation(): Reservation
    {
        return $this->loadReservation();
    }

    public function loadReservation(): Reservation
    {
        $reservation = new Reservation($this->getRequiredAttributes());

        $reservation->customer()->associate($this->customer);
        $reservation->location()->associate($this->location);

        return $reservation;
    }

    public function getReservationByHash($hash, $customer = null)
    {
        $query = Reservation::query()->whereHash($hash);

        if (!is_null($customer)) {
            $query->where('customer_id', $customer->getKey());
        }

        return $query->first();
    }

    /**
     * @param int $interval
     * @param int $lead
     * @return array|Collection
     * @throws Exception
     */
    public function makeTimeSlots(Carbon $date, $interval = null, $lead = null)
    {
        // A location that does not take reservations offers no times
        if ($this->location === null || !$this->location->isReservationEnabled()) {
            return collect();
        }

        $interval ??= $this->location->getReservationInterval();

        $lead ??= $this->location->getReservationLeadTime();
        if ($this->location->shouldIncludeReservationStartTime()) {
            $lead = 0;
        }

        $dateInterval = new DateInterval('PT'.$interval.'M');
        $leadTime = new DateInterval('PT'.$lead.'M');

        return $this->getSchedule()
            ->generateTimeslot($date, $dateInterval, $leadTime)
            ->filter(fn($dateTime, $timestamp) => $date->copy()
                ->setTimeFromTimeString($dateTime->format('H:i'))
                ->gte(Carbon::now()->addMinutes($lead)));
    }

    public function tableSelection(): TableSelection
    {
        return new TableSelection($this->location);
    }

    /**
     * Save a customer booking. Runs under a per-location lock and re-checks availability, so two
     * bookings can't take the same table, and rejects the booking when no table can be given.
     *
     * Optional $data keys: 'dining_table_id' (customer-chosen table), 'table_hold_token' (the customer's hold).
     *
     * @return Reservation
     * @throws TableNotAvailableException
     */
    public function saveReservation($reservation, $data)
    {
        throw_unless($this->location?->isReservationEnabled(), new ApplicationException(
            lang('igniter.reservation::default.alert_reservation_disabled'),
        ));

        Event::dispatch('igniter.reservation.beforeSaveReservation', [$reservation, $data]);

        $reservation->guest_num = (int)array_get($data, 'guest', 1);
        $reservation->first_name = array_get($data, 'first_name', $reservation->first_name);
        $reservation->last_name = array_get($data, 'last_name', $reservation->last_name);
        $reservation->email = $this->customer->email ?? array_get($data, 'email', $reservation->email);
        $reservation->telephone = array_get($data, 'telephone', $reservation->telephone);
        $reservation->comment = array_get($data, 'comment');

        $dateTime = make_carbon(array_get($data, 'sdateTime'));
        $reservation->reserve_date = $dateTime->format('Y-m-d');
        $reservation->reserve_time = $dateTime->format('H:i:s');
        $reservation->duration = $this->location->getReservationStayTime();
        $reservation->status = setting('default_reservation_status');

        $tableId = array_get($data, 'dining_table_id') ? (int)array_get($data, 'dining_table_id') : null;
        $holdToken = array_get($data, 'table_hold_token');

        DB::transaction(function() use ($reservation, $dateTime, $tableId, $holdToken): void {
            $tableSelection = $this->tableSelection();
            $tableSelection->lockLocation();

            $this->ensureGuestLimitNotReached($dateTime, $reservation->guest_num);

            if (!is_null($tableIds = $this->resolveReservationTables($reservation, $tableId, $holdToken))) {
                // Purgeable attribute: ReservationObserver syncs it and skips auto-assignment
                $reservation->tables = $tableIds;
            }

            $reservation->save();

            $status = Status::find(setting('default_reservation_status'));
            $reservation->addStatusHistory($status, ['notify' => false]);

            if ($holdToken) {
                $tableSelection->release($holdToken);
            }
        });

        Event::dispatch('igniter.reservation.confirmed', [$reservation]);

        return $reservation;
    }

    /**
     * Tables to give the reservation, or null to leave it unassigned for staff.
     *
     * @throws TableNotAvailableException
     */
    protected function resolveReservationTables(Reservation $reservation, ?int $tableId, ?string $holdToken): ?array
    {
        $dateTime = $reservation->reservation_datetime;

        if ($tableId && $this->location->shouldAllowTableSelection()) {
            if (!$this->tableSelection()->isTableAvailable($tableId, $dateTime, $reservation->guest_num, $holdToken)) {
                throw new TableNotAvailableException(lang('igniter.reservation::default.alert_table_not_available'));
            }

            return [$tableId];
        }

        if (!$this->location->shouldAutoAllocateTable()) {
            return null;
        }

        $diningTables = $reservation->getNextBookableTable();
        if ($diningTables->isEmpty()) {
            throw new TableNotAvailableException(lang('igniter.reservation::default.alert_no_table_available'));
        }

        return $diningTables->pluck('id')->all();
    }

    public function isGuestLimitReached(DateTimeInterface $dateTime, int $guestNum): bool
    {
        if (!$this->location->shouldLimitReservationGuests()) {
            return false;
        }

        if (($limit = $this->location->getReservationGuestLimit()) <= 0) {
            return false;
        }

        $booked = Reservation::sumGuestsAtTimeslot($this->location->getKey(), $dateTime);

        return ($booked + $guestNum) > $limit;
    }

    /**
     * @throws TableNotAvailableException
     */
    protected function ensureGuestLimitNotReached(DateTimeInterface $dateTime, int $guestNum): void
    {
        if ($this->isGuestLimitReached($dateTime, $guestNum)) {
            throw new TableNotAvailableException(lang('igniter.reservation::default.alert_guest_limit_reached'));
        }
    }

    //
    //
    //
    /**
     * @param $dateTime
     * @return WorkingSchedule
     */
    public function getSchedule($days = null)
    {
        $days ??= [
            $this->location->getMinReservationAdvanceTime(),
            $this->location->getMaxReservationAdvanceTime(),
        ];

        return $this->location->newWorkingSchedule('opening', $days);
    }

    public function isTimeslotsFullyBookedOn(Collection $timeslots, Carbon $date, ?int $noOfGuest = null, ?string $holdToken = null): array
    {
        $dateTimesToCheck = $timeslots->map(fn($slot) => $date->copy()->setTimeFromTimeString($slot->format('H:i'))->toDateTimeString())->all();

        $fullyBooked = Reservation::listFullyBookedTimeslots(
            $dateTimesToCheck,
            $this->location->location_id,
            $noOfGuest,
            $holdToken,
        );

        // Keyed by the timeslot's position, so a timeslot in both lists is returned once
        $fullyBooked += $this->listGuestLimitedTimeslots($dateTimesToCheck, $noOfGuest ?? 1);
        ksort($fullyBooked);

        return $fullyBooked;
    }

    /**
     * Timeslots with too few guests left under the location's guest limit, as checked when a booking is saved.
     */
    protected function listGuestLimitedTimeslots(array $dateTimes, int $guestNum): array
    {
        if (!$this->location->shouldLimitReservationGuests() || ($limit = $this->location->getReservationGuestLimit()) <= 0) {
            return [];
        }

        $booked = Reservation::sumGuestsAtTimeslots($this->location->getKey(), $dateTimes);

        return array_filter($dateTimes, fn(string $dateTime): bool => ($booked[$dateTime] + $guestNum) > $limit);
    }

    #[Deprecated('Deprecated in favour of isTimeslotsFullyBookedOn()')]
    public function isFullyBookedOn(DateTime $dateTime, $noOfGuests = null)
    {
        /** @var Carbon $dateTime */
        $index = $dateTime->timestamp.'-'.$noOfGuests;

        if (array_key_exists($index, $this->fullyBookedCache)) {
            return $this->fullyBookedCache[$index];
        }

        /** @var string|array|bool|null $isFullyBooked */
        $isFullyBooked = Event::dispatch('igniter.reservation.isFullyBookedOn', [$dateTime, $noOfGuests], true);
        if (!is_bool($isFullyBooked)) {
            $isFullyBooked = $this->getNextBookableTable($dateTime, $noOfGuests)->isEmpty();
        }

        return $this->fullyBookedCache[$index] = $isFullyBooked;
    }

    /**
     * @param int $noOfGuests
     */
    public function getNextBookableTable(DateTime $dateTime, $noOfGuests): Collection
    {
        $reservation = $this->getReservation();

        $reservation->reserve_date = $dateTime->format('Y-m-d');
        $reservation->reserve_time = $dateTime->format('H:i:s');
        $reservation->guest_num = $noOfGuests;
        $reservation->duration = $this->location->getReservationStayTime();

        return $reservation->getNextBookableTable();
    }

    protected function getRequiredAttributes(): array
    {
        return [
            'customer_id' => $this->customer->customer_id ?? null,
            'first_name' => $this->customer->first_name ?? null,
            'last_name' => $this->customer->last_name ?? null,
            'email' => $this->customer->email ?? null,
            'telephone' => $this->customer->telephone ?? null,
        ];
    }
}

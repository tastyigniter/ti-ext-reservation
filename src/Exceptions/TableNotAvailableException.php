<?php

declare(strict_types=1);

namespace Igniter\Reservation\Exceptions;

use Igniter\Flame\Exception\ApplicationException;

/**
 * Thrown when a reservation can't be given a table, e.g. the chosen table was
 * taken by another booking, no table is free, or the guest limit is reached.
 */
class TableNotAvailableException extends ApplicationException {}

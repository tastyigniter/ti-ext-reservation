<?php

declare(strict_types=1);

namespace Igniter\Reservation\Tests;

use Igniter\Reservation\Classes\BookingManager;
use Illuminate\Support\Facades\Facade;

it('gives each request its own instance of the services that capture the customer, cart or location', function(string $abstract): void {
    // Resolved while a long-running worker boots, for example through octane.warm.
    $first = resolve($abstract);

    // What Laravel Octane does between two requests.
    app()->forgetScopedInstances();
    Facade::clearResolvedInstances();

    expect(resolve($abstract))->not->toBe($first);
})->with([
    'BookingManager' => [BookingManager::class],
]);

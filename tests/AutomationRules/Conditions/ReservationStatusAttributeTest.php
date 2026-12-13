<?php

declare(strict_types=1);

namespace Igniter\Local\Tests\AutomationRules\Conditions;

use Igniter\Admin\Models\Status;
use Igniter\Admin\Models\StatusHistory;
use Igniter\Automation\AutomationException;
use Igniter\Automation\Models\RuleCondition;
use Igniter\Reservation\AutomationRules\Conditions\ReservationStatusAttribute;
use Mockery;

it('returns correct condition details', function(): void {
    $result = (new ReservationStatusAttribute)->conditionDetails();

    expect($result)->toBe([
        'name' => 'Reservation status attribute',
        'description' => 'Reservation status attributes',
    ]);
});

it('defines model attributes correctly', function(): void {
    $reservationStatusAttribute = new ReservationStatusAttribute;

    $attributes = $reservationStatusAttribute->defineModelAttributes();

    expect($attributes)->toHaveKeys(['status_id', 'status_name', 'notify_customer']);
});

it('returns true if status attribute condition is met', function(): void {
    $status = Mockery::mock(Status::class);
    $condition = Mockery::mock(ReservationStatusAttribute::class)->makePartial();
    $condition->shouldReceive('evalIsTrue')->with($status)->andReturn(true);
    $params = ['status' => $status];

    $result = $condition->isTrue($params);
    expect($result)->toBeTrue();
});

it('throws exception if status object is not found in parameters', function(): void {
    $params = [];

    $this->expectException(AutomationException::class);
    $this->expectExceptionMessage('Error evaluating the status attribute condition: the status object is not found in the condition parameters.');

    (new ReservationStatusAttribute)->isTrue($params);
});

it('returns false if status attribute condition is not met', function(): void {
    $status = Mockery::mock(Status::class);
    $condition = Mockery::mock(ReservationStatusAttribute::class)->makePartial();
    $condition->shouldReceive('evalIsTrue')->with($status)->andReturn(false);
    $params = ['status' => $status];

    expect((new ReservationStatusAttribute)->isTrue($params))->toBeFalse();
});

it('evaluates the status history entry passed by the status update event', function(): void {
    $status = Status::factory()->create(['status_name' => 'Confirmed', 'status_for' => 'reservation']);
    $history = StatusHistory::create(['status_id' => $status->getKey()]);

    $condition = new ReservationStatusAttribute(new RuleCondition([
        'options' => [
            ['attribute' => 'status_id', 'operator' => 'in', 'value' => [$status->getKey()]],
            ['attribute' => 'status_name', 'operator' => 'is', 'value' => 'Confirmed'],
        ],
    ]));

    $params = ['status' => $history];
    expect($condition->isTrue($params))->toBeTrue();
});

it('reads notify customer from the status history entry', function(bool $notify): void {
    $status = Status::factory()->create(['notify_customer' => !$notify, 'status_for' => 'reservation']);
    $history = StatusHistory::create(['status_id' => $status->getKey(), 'notify' => $notify]);

    $condition = new ReservationStatusAttribute(new RuleCondition([
        'options' => [
            ['attribute' => 'notify_customer', 'operator' => 'is', 'value' => '1'],
        ],
    ]));

    $params = ['status' => $history];
    expect($condition->isTrue($params))->toBe($notify);
})->with([true, false]);

it('works with reservation events only', function(): void {
    expect((new ReservationStatusAttribute)->eventGroups())->toBe(['reservation']);
});

it('lists reservation statuses as value options', function(): void {
    $status = Status::factory()->create(['status_name' => 'Test Reservation Status', 'status_for' => 'reservation']);
    $orderStatus = Status::factory()->create(['status_name' => 'Test Order Status', 'status_for' => 'order']);

    $options = (new ReservationStatusAttribute)->getStatusIdOptions();

    expect($options)->toHaveKey($status->getKey(), 'Test Reservation Status')
        ->and($options)->not->toHaveKey($orderStatus->getKey());
});

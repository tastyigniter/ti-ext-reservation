<?php

declare(strict_types=1);

namespace Igniter\Reservation\Tests\Database;

use Igniter\Reservation\AutomationRules\Conditions\ReservationAttribute;
use Illuminate\Support\Facades\DB;

function reminderPresetWith(array $conditions): int
{
    $ruleId = DB::table('igniter_automation_rules')->insertGetId([
        'name' => 'Send a reminder 3 days before the confirmed reservation date',
        'code' => 'remind_confirmed_reservation_3_days_before_date',
        'event_class' => 'Igniter\\Reservation\\AutomationRules\\Events\\ReservationSchedule',
        'is_custom' => 0,
        'status' => 0,
    ]);

    foreach ($conditions as $priority => $row) {
        DB::table('igniter_automation_rule_conditions')->insert([
            'automation_rule_id' => $ruleId,
            'class_name' => ReservationAttribute::class,
            'options' => json_encode([$row]),
            'priority' => $priority,
        ]);
    }

    return $ruleId;
}

function runReminderPresetMigration(): void
{
    $migration = require __DIR__.'/../../database/migrations/2026_12_14_000000_fix_reservation_reminder_preset_conditions.php';
    $migration->up();
}

function reminderPresetConditions(int $ruleId): array
{
    return DB::table('igniter_automation_rule_conditions')
        ->where('automation_rule_id', $ruleId)
        ->orderBy('priority')
        ->pluck('options')
        ->map(fn($options): mixed => json_decode((string)$options, true)[0])
        ->all();
}

beforeEach(function(): void {
    DB::table('igniter_automation_rules')->where('code', 'remind_confirmed_reservation_3_days_before_date')->delete();
});

it('rewrites the original reminder preset conditions', function(): void {
    $ruleId = reminderPresetWith([
        ['attribute' => 'days_until', 'operator' => 'is', 'value' => 3],
        ['attribute' => 'status_id', 'operator' => 'is', 'value' => '6'],
        ['attribute' => 'hours_until', 'operator' => 'is', 'value' => 15],
    ]);

    runReminderPresetMigration();

    expect(reminderPresetConditions($ruleId))->toBe([
        ['attribute' => 'hours_until', 'operator' => 'is', 'value' => 72],
        ['attribute' => 'status_id', 'operator' => 'is', 'value' => '6'],
    ]);
});

it('leaves an edited reminder preset alone', function(): void {
    $conditions = [
        ['attribute' => 'days_until', 'operator' => 'is', 'value' => 2],
        ['attribute' => 'status_id', 'operator' => 'is', 'value' => '6'],
    ];
    $ruleId = reminderPresetWith($conditions);

    runReminderPresetMigration();

    expect(reminderPresetConditions($ruleId))->toBe($conditions);
});

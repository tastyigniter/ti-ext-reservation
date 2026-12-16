<?php

declare(strict_types=1);

use Igniter\Reservation\AutomationRules\Conditions\ReservationAttribute;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The reminder preset asked for "days until is 3" and "hours until is 15" at once, which no reservation meets.
 * Presets are copied once, so rewrite a copy whose conditions are still the original ones (an edited rule is left alone).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('igniter_automation_rules') || !Schema::hasTable('igniter_automation_rule_conditions')) {
            return;
        }

        $rule = DB::table('igniter_automation_rules')
            ->where('code', 'remind_confirmed_reservation_3_days_before_date')
            ->where('is_custom', 0)
            ->first();

        if (!$rule) {
            return;
        }

        $conditions = DB::table('igniter_automation_rule_conditions')
            ->where('automation_rule_id', $rule->id)
            ->get();

        $rows = $conditions->mapWithKeys(function($condition): array {
            $options = json_decode((string)$condition->options, true);

            return [$condition->id => is_array($options) ? ($options[0] ?? []) : []];
        });

        $isOriginal = $conditions->count() === 3
            && $conditions->every(fn($condition): bool => $condition->class_name === ReservationAttribute::class)
            && $rows->contains(fn(array $row): bool => ($row['attribute'] ?? null) === 'days_until' && (int)($row['value'] ?? 0) === 3)
            && $rows->contains(fn(array $row): bool => ($row['attribute'] ?? null) === 'hours_until' && (int)($row['value'] ?? 0) === 15)
            && $rows->contains(fn(array $row): bool => ($row['attribute'] ?? null) === 'status_id');

        if (!$isOriginal) {
            return;
        }

        $statusConditionId = $rows->search(fn(array $row): bool => ($row['attribute'] ?? null) === 'status_id');

        DB::table('igniter_automation_rule_conditions')
            ->where('automation_rule_id', $rule->id)
            ->where('id', '!=', $statusConditionId)
            ->delete();

        DB::table('igniter_automation_rule_conditions')
            ->where('id', $statusConditionId)
            ->update(['priority' => 1, 'updated_at' => now()]);

        DB::table('igniter_automation_rule_conditions')->insert([
            'automation_rule_id' => $rule->id,
            'class_name' => ReservationAttribute::class,
            'options' => json_encode([['attribute' => 'hours_until', 'operator' => 'is', 'value' => 72]]),
            'priority' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};

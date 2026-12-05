<?php

namespace App\Services\Attendance;

use App\Enums\DeductionCategory;
use App\Enums\ItemStatus;
use App\Enums\NotificationCategory;
use App\Enums\PenaltyAction;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\PenaltyRule;
use App\Services\Notifications\NotificationService;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Applies the penalty escalation table: the n-th violation of a rule within the
 * repeat window gets the first / second / third action (spec 4.8).
 */
class PenaltyService
{
    public function __construct(private NotificationService $notifications) {}

    public function apply(Employee $employee, string $ruleCode, CarbonImmutable $date, ?Model $source = null): ?Deduction
    {
        $rule = PenaltyRule::query()->where('code', $ruleCode)->where('is_active', true)->first();

        if ($rule === null) {
            return null;
        }

        if ($source !== null && Deduction::query()->where('penalty_rule_id', $rule->id)->whereMorphedTo('source', $source)->exists()) {
            return null;
        }

        $windowMonths = $rule->repeat_window_months ?: Settings::int('penalty_repeat_window_months');

        $previous = Deduction::query()
            ->where('employee_id', $employee->id)
            ->where('penalty_rule_id', $rule->id)
            ->where('status', ItemStatus::Active)
            ->whereDate('date', '>', $date->subMonths($windowMonths)->toDateString())
            ->whereDate('date', '<=', $date->toDateString())
            ->count();

        $occurrence = $previous + 1;
        $action = $rule->actionFor($occurrence);
        $amount = round($this->dailyRate($employee) * $action->days(), 2);

        $deduction = Deduction::query()->create([
            'employee_id' => $employee->id,
            'month' => $date->startOfMonth()->toDateString(),
            'date' => $date->toDateString(),
            'category' => DeductionCategory::Penalty,
            'penalty_rule_id' => $rule->id,
            'occurrence' => $occurrence,
            'action' => $action,
            'days' => $action->days(),
            'amount' => $amount,
            'title_ar' => $rule->violation_ar,
            'title_en' => $rule->violation_en,
            'description_ar' => $date->toDateString().' · '.__('enums.penalty_action.'.$action->value, [], 'ar').' ('.__('enums.occurrence.'.min($occurrence, 3), [], 'ar').')',
            'description_en' => $date->toDateString().' · '.__('enums.penalty_action.'.$action->value, [], 'en').' ('.__('enums.occurrence.'.min($occurrence, 3), [], 'en').')',
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'is_appealable' => true,
        ]);

        $this->notifications->notify(
            $employee,
            $action === PenaltyAction::Warning ? NotificationCategory::Attendance : NotificationCategory::Pay,
            $action === PenaltyAction::Warning ? 'penalty_warning' : 'deduction_added',
            [
                'violation' => ['ar' => $rule->violation_ar, 'en' => $rule->violation_en],
                'amount' => number_format($amount, 2),
                'currency' => Settings::currency(),
                'date' => $date->toDateString(),
            ],
            ['deduction_id' => $deduction->id],
        );

        return $deduction;
    }

    public function dailyRate(Employee $employee): float
    {
        return (float) $employee->basic_salary / max(1, Settings::int('salary_days_per_month'));
    }
}

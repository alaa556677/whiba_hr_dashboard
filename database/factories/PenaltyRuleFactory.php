<?php

namespace Database\Factories;

use App\Enums\PenaltyAction;
use App\Models\PenaltyRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PenaltyRule>
 */
class PenaltyRuleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->lexify('rule_????'),
            'violation_ar' => 'مخالفة',
            'violation_en' => 'Violation',
            'first_action' => PenaltyAction::Warning,
            'second_action' => PenaltyAction::QuarterDay,
            'third_action' => PenaltyAction::Day,
            'repeat_window_months' => 6,
            'is_active' => true,
        ];
    }
}

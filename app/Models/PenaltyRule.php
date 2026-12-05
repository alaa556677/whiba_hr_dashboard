<?php

namespace App\Models;

use App\Enums\PenaltyAction;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\LogsChanges;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The escalation table: one action for the first, second and third (or later) time
 * a violation repeats within the window.
 */
#[Fillable(['code', 'violation_ar', 'violation_en', 'first_action', 'second_action', 'third_action', 'repeat_window_months', 'sort', 'is_active'])]
class PenaltyRule extends Model
{
    use HasFactory, HasTranslations, LogsChanges;

    public const Late = 'late';

    public const NoCheckout = 'no_checkout';

    public const Absence = 'absence';

    public const LeaveWithoutPermission = 'leave_without_permission';

    protected function casts(): array
    {
        return [
            'first_action' => PenaltyAction::class,
            'second_action' => PenaltyAction::class,
            'third_action' => PenaltyAction::class,
            'repeat_window_months' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function actionFor(int $occurrence): PenaltyAction
    {
        return match (true) {
            $occurrence <= 1 => $this->first_action,
            $occurrence === 2 => $this->second_action,
            default => $this->third_action,
        };
    }
}

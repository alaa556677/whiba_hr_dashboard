<?php

namespace App\Models;

use App\Enums\DeductionCategory;
use App\Enums\ItemStatus;
use App\Enums\PenaltyAction;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\LogsChanges;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A deduction waiting for payroll: manual deductions, automatic penalties
 * (from the penalty rules) and unpaid leave.
 */
#[Fillable([
    'employee_id', 'month', 'date', 'category', 'penalty_rule_id', 'occurrence', 'action', 'days', 'amount',
    'title_ar', 'title_en', 'description_ar', 'description_en', 'source_type', 'source_id', 'is_appealable',
    'status', 'created_by',
])]
#[ScopedBy([CompanyScope::class])]
class Deduction extends Model
{
    use HasFactory, HasTranslations, LogsChanges, SoftDeletes;

    protected function casts(): array
    {
        return [
            'month' => 'date',
            'date' => 'date',
            'category' => DeductionCategory::class,
            'action' => PenaltyAction::class,
            'days' => 'float',
            'amount' => 'float',
            'is_appealable' => 'boolean',
            'status' => ItemStatus::class,
            'occurrence' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<PenaltyRule, $this>
     */
    public function penaltyRule(): BelongsTo
    {
        return $this->belongsTo(PenaltyRule::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @param  Builder<Deduction>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', ItemStatus::Active);
    }
}

<?php

namespace App\Models;

use App\Enums\IncentiveType;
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
 * Bonuses and incentives entered before payroll. Shown in the app only after approval.
 */
#[Fillable([
    'employee_id', 'type', 'title_ar', 'title_en', 'amount', 'month', 'created_by', 'approved_by',
    'approved_by_name', 'approved_at', 'source_type', 'source_id',
])]
#[ScopedBy([CompanyScope::class])]
class Incentive extends Model
{
    use HasFactory, HasTranslations, LogsChanges, SoftDeletes;

    protected $table = 'bonuses_and_incentives';

    protected function casts(): array
    {
        return [
            'type' => IncentiveType::class,
            'amount' => 'float',
            'month' => 'date',
            'approved_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @param  Builder<Incentive>  $query
     */
    public function scopeApproved(Builder $query): void
    {
        $query->whereNotNull('approved_at');
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }
}

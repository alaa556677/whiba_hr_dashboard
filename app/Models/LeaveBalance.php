<?php

namespace App\Models;

use App\Models\Concerns\LogsChanges;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Used 4 days · Booked 3 days (approved) · 14 days available of 21".
 */
#[Fillable(['employee_id', 'leave_type_id', 'year', 'total_days', 'carried_over_days', 'used_days', 'booked_days', 'expires_at'])]
#[ScopedBy([CompanyScope::class])]
class LeaveBalance extends Model
{
    use HasFactory, LogsChanges;

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'total_days' => 'float',
            'carried_over_days' => 'float',
            'used_days' => 'float',
            'booked_days' => 'float',
            'expires_at' => 'date',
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
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    protected function entitledDays(): Attribute
    {
        return Attribute::get(fn (): float => round($this->total_days + $this->carried_over_days, 1));
    }

    protected function availableDays(): Attribute
    {
        return Attribute::get(fn (): float => max(0, round($this->entitled_days - $this->used_days - $this->booked_days, 1)));
    }
}

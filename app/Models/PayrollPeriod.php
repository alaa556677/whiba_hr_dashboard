<?php

namespace App\Models;

use App\Enums\PayrollStatus;
use App\Models\Concerns\LogsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['year', 'month', 'pay_date', 'status', 'generated_by', 'generated_at', 'approved_by', 'approved_at', 'paid_at'])]
class PayrollPeriod extends Model
{
    use HasFactory, LogsChanges;

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'pay_date' => 'date',
            'status' => PayrollStatus::class,
            'generated_at' => 'datetime',
            'approved_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function firstDay(): CarbonImmutable
    {
        return CarbonImmutable::create($this->year, $this->month, 1)->startOfDay();
    }

    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => $this->firstDay()->locale(app()->getLocale())->translatedFormat('F Y'));
    }

    public function isLocked(): bool
    {
        return $this->status->isLocked();
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\LogsChanges;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'code', 'name_ar', 'name_en', 'yearly_days', 'is_paid', 'deducts_from_salary', 'requires_attachment',
    'min_notice_days', 'allows_half_day', 'has_balance', 'is_active',
])]
class LeaveType extends Model
{
    use HasFactory, HasTranslations, LogsChanges, SoftDeletes;

    public const Annual = 'annual';

    public const Casual = 'casual';

    public const Sick = 'sick';

    public const Unpaid = 'unpaid';

    public const Emergency = 'emergency';

    protected function casts(): array
    {
        return [
            'yearly_days' => 'float',
            'is_paid' => 'boolean',
            'deducts_from_salary' => 'boolean',
            'requires_attachment' => 'boolean',
            'min_notice_days' => 'integer',
            'allows_half_day' => 'boolean',
            'has_balance' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<LeaveBalance, $this>
     */
    public function balances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    /**
     * @param  Builder<LeaveType>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    protected function name(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->translated('name'));
    }
}

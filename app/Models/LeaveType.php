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
use Illuminate\Support\Str;

#[Fillable([
    'code', 'name_ar', 'name_en', 'yearly_days', 'is_paid', 'requires_attachment',
    'min_notice_days', 'has_balance', 'is_active',
])]
class LeaveType extends Model
{
    use HasFactory, HasTranslations, LogsChanges, SoftDeletes;

    public const Annual = 'annual';

    public const Casual = 'casual';

    public const Sick = 'sick';

    public const Unpaid = 'unpaid';

    public const Emergency = 'emergency';

    /**
     * A leave type has a yearly balance exactly when it has yearly days (unpaid leave has 0).
     */
    protected static function booted(): void
    {
        static::creating(function (LeaveType $leaveType): void {
            if (blank($leaveType->code)) {
                $leaveType->code = static::uniqueCode((string) $leaveType->name_en);
            }
        });

        static::saving(function (LeaveType $leaveType): void {
            $leaveType->has_balance = (float) $leaveType->yearly_days > 0;
        });
    }

    /**
     * A code made from the English name ("Marriage leave" → marriage_leave), numbered when taken.
     */
    public static function uniqueCode(string $name): string
    {
        $base = Str::limit(Str::slug($name, '_'), 25, '') ?: 'leave';
        $code = $base;

        for ($number = 2; static::withTrashed()->where('code', $code)->exists(); $number++) {
            $code = "{$base}_{$number}";
        }

        return $code;
    }

    protected function casts(): array
    {
        return [
            'yearly_days' => 'float',
            'is_paid' => 'boolean',
            'requires_attachment' => 'boolean',
            'min_notice_days' => 'integer',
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

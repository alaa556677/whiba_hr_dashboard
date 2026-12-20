<?php

namespace App\Models;

use App\Enums\CustodyCategory;
use App\Enums\CustodyCondition;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\LogsChanges;
use App\Models\Scopes\CompanyScope;
use Database\Factories\CustodyItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An item in an employee's custody (guide 2.1). Shown in the app until it is returned.
 */
#[Fillable([
    'employee_id', 'name_ar', 'name_en', 'category', 'serial_number', 'received_at', 'condition', 'notes',
    'handed_by', 'returned_at', 'returned_to',
])]
#[ScopedBy([CompanyScope::class])]
class CustodyItem extends Model
{
    /** @use HasFactory<CustodyItemFactory> */
    use HasFactory, HasTranslations, LogsChanges, SoftDeletes;

    protected function casts(): array
    {
        return [
            'category' => CustodyCategory::class,
            'condition' => CustodyCondition::class,
            'received_at' => 'date',
            'returned_at' => 'date',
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
    public function handedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function returnedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_to');
    }

    /**
     * Items the employee still holds.
     *
     * @param  Builder<CustodyItem>  $query
     */
    public function scopeHeld(Builder $query): void
    {
        $query->whereNull('returned_at');
    }

    public function isReturned(): bool
    {
        return $this->returned_at !== null;
    }
}

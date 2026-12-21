<?php

namespace App\Models;

use App\Enums\RequestCategory;
use App\Enums\RequestStatus;
use App\Enums\RequestStepName;
use App\Enums\RequestType;
use App\Enums\StepStatus;
use App\Models\Concerns\LogsChanges;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Every employee request (leave, permission, mission, …) lives in the single
 * "requests" table so the app and the dashboard inbox read one place.
 */
#[Fillable([
    'employee_id', 'type', 'category', 'status', 'title', 'summary', 'payload', 'attachments', 'is_confidential',
    'current_step', 'decided_by', 'decided_at', 'decision_note', 'result_file', 'read_at', 'read_by',
])]
#[ScopedBy([CompanyScope::class])]
class EmployeeRequest extends Model
{
    use HasFactory, LogsChanges, SoftDeletes;

    protected $table = 'requests';

    protected static function booted(): void
    {
        static::saving(function (EmployeeRequest $request): void {
            if ($request->type instanceof RequestType) {
                $request->category = $request->type->category();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => RequestType::class,
            'category' => RequestCategory::class,
            'status' => RequestStatus::class,
            'payload' => 'array',
            'attachments' => 'array',
            'is_confidential' => 'boolean',
            'current_step' => RequestStepName::class,
            'decided_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return HasMany<RequestStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(RequestStep::class, 'request_id')->orderBy('sort');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return HasOne<Loan, $this>
     */
    public function loan(): HasOne
    {
        return $this->hasOne(Loan::class, 'request_id');
    }

    /**
     * @param  Builder<EmployeeRequest>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', RequestStatus::Pending);
    }

    /**
     * @param  Builder<EmployeeRequest>  $query
     */
    public function scopeOfType(Builder $query, RequestType $type): void
    {
        $query->where('type', $type);
    }

    /**
     * @param  Builder<EmployeeRequest>  $query
     */
    public function scopeUnread(Builder $query): void
    {
        $query->whereNull('read_at');
    }

    /**
     * @param  Builder<EmployeeRequest>  $query
     */
    public function scopeOfCategory(Builder $query, RequestCategory $category): void
    {
        $query->where('category', $category);
    }

    /**
     * Counts the request as read the first time someone opens it in the dashboard.
     */
    public function markAsRead(?User $user): void
    {
        if ($this->read_at !== null) {
            return;
        }

        $this->forceFill(['read_at' => now(), 'read_by' => $user?->id])->saveQuietly();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by');
    }

    public function currentStepRecord(): ?RequestStep
    {
        return $this->steps->first(fn (RequestStep $step): bool => $step->status === StepStatus::Pending);
    }

    public function payloadValue(string $key, mixed $default = null): mixed
    {
        return data_get($this->payload, $key, $default);
    }
}

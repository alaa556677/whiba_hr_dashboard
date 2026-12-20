<?php

namespace App\Models;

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
    'employee_id', 'type', 'status', 'title', 'summary', 'payload', 'attachments', 'is_confidential',
    'current_step', 'decided_by', 'decided_at', 'decision_note', 'result_file',
])]
#[ScopedBy([CompanyScope::class])]
class EmployeeRequest extends Model
{
    use HasFactory, LogsChanges, SoftDeletes;

    protected $table = 'requests';

    protected function casts(): array
    {
        return [
            'type' => RequestType::class,
            'status' => RequestStatus::class,
            'payload' => 'array',
            'attachments' => 'array',
            'is_confidential' => 'boolean',
            'current_step' => RequestStepName::class,
            'decided_at' => 'datetime',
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

    public function currentStepRecord(): ?RequestStep
    {
        return $this->steps->first(fn (RequestStep $step): bool => $step->status === StepStatus::Pending);
    }

    public function payloadValue(string $key, mixed $default = null): mixed
    {
        return data_get($this->payload, $key, $default);
    }
}

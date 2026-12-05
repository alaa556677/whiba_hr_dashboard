<?php

namespace App\Models;

use App\Enums\RequestStepName;
use App\Enums\StepStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['request_id', 'step', 'sort', 'status', 'user_id', 'note', 'decided_at'])]
class RequestStep extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'step' => RequestStepName::class,
            'status' => StepStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<EmployeeRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(EmployeeRequest::class, 'request_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

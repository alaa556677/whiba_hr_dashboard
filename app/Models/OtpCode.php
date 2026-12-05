<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'purpose', 'code_hash', 'reset_token_hash', 'attempts', 'expires_at', 'verified_at', 'consumed_at'])]
#[Hidden(['code_hash', 'reset_token_hash'])]
class OtpCode extends Model
{
    public const PurposeLogin = 'login';

    public const PurposeReset = 'reset';

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'consumed_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}

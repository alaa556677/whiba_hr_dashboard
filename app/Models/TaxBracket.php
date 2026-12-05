<?php

namespace App\Models;

use App\Models\Concerns\LogsChanges;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Yearly progressive income tax brackets (rate in %).
 */
#[Fillable(['from_amount', 'to_amount', 'rate', 'sort'])]
class TaxBracket extends Model
{
    use HasFactory, LogsChanges;

    protected function casts(): array
    {
        return [
            'from_amount' => 'decimal:2',
            'to_amount' => 'decimal:2',
            'rate' => 'decimal:2',
        ];
    }
}

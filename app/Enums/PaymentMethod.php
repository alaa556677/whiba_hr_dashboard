<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentMethod: string implements HasLabel
{
    use Concerns;

    case BankTransfer = 'bank_transfer';
    case Cash = 'cash';

    public static function translationKey(): string
    {
        return 'payment_method';
    }
}

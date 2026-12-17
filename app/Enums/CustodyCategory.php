<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Kind of a custody item; the app picks the icon from it (guide 2.1).
 */
enum CustodyCategory: string implements HasLabel
{
    use Concerns;

    case Laptop = 'laptop';
    case Phone = 'phone';
    case Vehicle = 'vehicle';
    case AccessCard = 'access_card';
    case Other = 'other';

    public static function translationKey(): string
    {
        return 'custody_category';
    }
}

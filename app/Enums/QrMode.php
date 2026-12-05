<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum QrMode: string implements HasLabel
{
    use Concerns;

    case Rotating = 'rotating';
    case Static = 'static';

    public static function translationKey(): string
    {
        return 'qr_mode';
    }
}

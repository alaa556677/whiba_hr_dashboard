<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum RequestStepName: string implements HasLabel
{
    use Concerns;

    case Manager = 'manager';
    case Hr = 'hr';
    case Finance = 'finance';

    public static function translationKey(): string
    {
        return 'request_step';
    }
}

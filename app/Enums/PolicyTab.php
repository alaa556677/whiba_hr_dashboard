<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PolicyTab: string implements HasLabel
{
    use Concerns;

    case Internal = 'internal';
    case Penalties = 'penalties';

    public static function translationKey(): string
    {
        return 'policy_tab';
    }
}

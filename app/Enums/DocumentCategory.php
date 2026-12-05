<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DocumentCategory: string implements HasLabel
{
    use Concerns;

    case Contract = 'contract';
    case Insurance = 'insurance';
    case Certificate = 'certificate';
    case Personal = 'personal';

    public static function translationKey(): string
    {
        return 'document_category';
    }
}

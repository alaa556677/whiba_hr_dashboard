<?php

namespace App\Filament\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Default user avatar: initials in white on the brand olive (instead of Filament's near-black).
 */
class OliveAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $initials = str(Filament::getNameForDefaultAvatar($record))
            ->trim()
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn (string $segment): string => mb_substr($segment, 0, 1))
            ->join(' ');

        return 'https://ui-avatars.com/api/?name='.urlencode($initials).'&color=FFFFFF&background=435629&bold=true';
    }
}

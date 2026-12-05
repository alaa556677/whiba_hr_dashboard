<?php

namespace App\Filament\Resources\AttendanceSiteResource\Pages;

use App\Filament\Resources\AttendanceSiteResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAttendanceSite extends EditRecord
{
    protected static string $resource = AttendanceSiteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}

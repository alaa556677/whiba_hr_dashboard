<?php

namespace App\Filament\Resources\AttendanceSiteResource\Pages;

use App\Filament\Resources\AttendanceSiteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAttendanceSites extends ListRecords
{
    protected static string $resource = AttendanceSiteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

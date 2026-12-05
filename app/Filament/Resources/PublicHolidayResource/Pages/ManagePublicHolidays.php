<?php

namespace App\Filament\Resources\PublicHolidayResource\Pages;

use App\Filament\Resources\PublicHolidayResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePublicHolidays extends ManageRecords
{
    protected static string $resource = PublicHolidayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

<?php

namespace App\Filament\Resources\ShiftResource\Pages;

use App\Filament\Resources\ShiftResource;
use App\Filament\Support\FlipsSortDirection;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageShifts extends ManageRecords
{
    use FlipsSortDirection;

    protected static string $resource = ShiftResource::class;

    /**
     * Shifts open sorted by when they start, earliest first.
     */
    public ?string $tableSortColumn = 'start_time';

    public ?string $tableSortDirection = 'asc';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

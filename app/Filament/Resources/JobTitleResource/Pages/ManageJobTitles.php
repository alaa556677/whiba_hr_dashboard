<?php

namespace App\Filament\Resources\JobTitleResource\Pages;

use App\Filament\Resources\JobTitleResource;
use App\Filament\Support\FlipsSortDirection;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageJobTitles extends ManageRecords
{
    use FlipsSortDirection;

    protected static string $resource = JobTitleResource::class;

    /**
     * Job titles open sorted by their number of employees, most first.
     */
    public ?string $tableSortColumn = 'employees_count';

    public ?string $tableSortDirection = 'desc';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

<?php

namespace App\Filament\Resources\DepartmentResource\Pages;

use App\Filament\Resources\DepartmentResource;
use App\Filament\Support\FlipsSortDirection;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDepartments extends ManageRecords
{
    use FlipsSortDirection;

    protected static string $resource = DepartmentResource::class;

    /**
     * Departments open sorted by their number of employees, most first.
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

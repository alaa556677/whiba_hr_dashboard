<?php

namespace App\Filament\Resources\CustodyItemResource\Pages;

use App\Filament\Resources\CustodyItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCustodyItems extends ManageRecords
{
    protected static string $resource = CustodyItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('Hand over custody to employee'))
                ->mutateFormDataUsing(fn (array $data): array => CustodyItemResource::fillHandedBy($data)),
        ];
    }
}

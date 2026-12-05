<?php

namespace App\Filament\Resources\TaxBracketResource\Pages;

use App\Filament\Resources\TaxBracketResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTaxBrackets extends ManageRecords
{
    protected static string $resource = TaxBracketResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

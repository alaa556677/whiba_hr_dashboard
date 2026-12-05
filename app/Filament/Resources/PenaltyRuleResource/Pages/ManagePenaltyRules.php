<?php

namespace App\Filament\Resources\PenaltyRuleResource\Pages;

use App\Filament\Resources\PenaltyRuleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePenaltyRules extends ManageRecords
{
    protected static string $resource = PenaltyRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

<?php

namespace App\Filament\Resources\LoanResource\Pages;

use App\Filament\Resources\LoanResource;
use Filament\Resources\Pages\ViewRecord;

class ViewLoan extends ViewRecord
{
    protected static string $resource = LoanResource::class;

    public function getTitle(): string
    {
        return __('Advance').' · '.$this->record->employee?->full_name;
    }

    protected function getHeaderActions(): array
    {
        return LoanResource::loanActions();
    }
}

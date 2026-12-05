<?php

namespace App\Filament\Resources\PayrollPeriodResource\Pages;

use App\Filament\Resources\PayrollPeriodResource;
use Filament\Resources\Pages\ViewRecord;

class ViewPayrollPeriod extends ViewRecord
{
    protected static string $resource = PayrollPeriodResource::class;

    public function getTitle(): string
    {
        return __('Payroll').' · '.$this->record->label;
    }

    protected function getHeaderActions(): array
    {
        return PayrollPeriodResource::workflowActions();
    }
}

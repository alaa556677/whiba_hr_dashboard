<?php

namespace App\Filament\Resources\PayrollPeriodResource\Pages;

use App\Filament\Resources\PayrollPeriodResource;
use App\Models\PayrollPeriod;
use App\Services\Payroll\PayrollService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPayrollPeriods extends ListRecords
{
    protected static string $resource = PayrollPeriodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('New payroll month'))
                ->using(fn (array $data): PayrollPeriod => app(PayrollService::class)->periodFor((int) $data['year'], (int) $data['month']))
                ->successRedirectUrl(fn (PayrollPeriod $record): string => PayrollPeriodResource::getUrl('view', ['record' => $record])),
        ];
    }
}

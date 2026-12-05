<?php

namespace App\Filament\Resources\LoanResource\Pages;

use App\Filament\Resources\LoanResource;
use App\Models\Employee;
use App\Models\Loan;
use App\Services\Payroll\LoanService;
use Carbon\CarbonImmutable;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLoans extends ListRecords
{
    protected static string $resource = LoanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->using(fn (array $data): Loan => app(LoanService::class)->create(
                    Employee::query()->findOrFail($data['employee_id']),
                    (float) $data['amount'],
                    (int) $data['installments_count'],
                    CarbonImmutable::parse($data['start_month']),
                    $data['reason'] ?? null,
                ))
                ->successRedirectUrl(fn (Loan $record): string => LoanResource::getUrl('view', ['record' => $record])),
        ];
    }
}

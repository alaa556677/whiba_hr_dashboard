<?php

namespace App\Filament\Resources\PayslipResource\Pages;

use App\Filament\Resources\PayrollPeriodResource;
use App\Filament\Resources\PayslipResource;
use App\Services\Payroll\PayrollService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;

class ViewPayslip extends ViewRecord
{
    protected static string $resource = PayslipResource::class;

    public function getTitle(): string
    {
        return __('Payslip').' · '.$this->record->employee?->full_name.' · '.$this->record->period->label;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('period')->label(__('Payroll month'))->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->url(fn (): string => PayrollPeriodResource::getUrl('view', ['record' => $this->record->period])),
            Action::make('regenerate')->label(__('Regenerate'))->icon('heroicon-o-arrow-path')->color('gray')
                ->visible(fn (): bool => ! $this->record->period->isLocked() && Gate::allows('payroll.update'))
                ->requiresConfirmation()
                ->action(function (): void {
                    app(PayrollService::class)->generateFor($this->record->period, $this->record->employee);
                    $this->record->refresh();
                    Notification::make()->success()->title(__('Payslip regenerated'))->send();
                }),
            Action::make('pdf_ar')->label('PDF ع')->icon('heroicon-o-document-arrow-down')->color('gray')
                ->url(fn (): string => route('dashboard.payslips.pdf', [$this->record, 'ar']), shouldOpenInNewTab: true),
            Action::make('pdf_en')->label('PDF EN')->icon('heroicon-o-document-arrow-down')->color('gray')
                ->url(fn (): string => route('dashboard.payslips.pdf', [$this->record, 'en']), shouldOpenInNewTab: true),
        ];
    }
}

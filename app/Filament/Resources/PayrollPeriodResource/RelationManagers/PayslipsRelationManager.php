<?php

namespace App\Filament\Resources\PayrollPeriodResource\RelationManagers;

use App\Filament\Resources\PayslipResource;
use App\Filament\Support\Fields;
use App\Models\Payslip;
use App\Services\Payroll\PayrollService;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class PayslipsRelationManager extends RelationManager
{
    protected static string $relationship = 'payslips';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Payslips');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('employee'))
            ->columns([
                Fields::employeeColumn(),
                TextColumn::make('basic_salary')->label(__('Basic'))->numeric(2)->toggleable(),
                TextColumn::make('earnings_total')->label(__('Earnings'))->numeric(2)->sortable(),
                TextColumn::make('deductions_total')->label(__('Deductions'))->numeric(2)->sortable()->color('danger'),
                TextColumn::make('net')->label(__('Net'))->numeric(2)->sortable()->weight('bold'),
                TextColumn::make('payment_method')->label(__('Payment'))->badge()->color('gray')->toggleable(),
                TextColumn::make('status')->label(__('Status'))->badge(),
            ])
            ->filters([Fields::departmentFilter()])
            ->actions([
                Tables\Actions\Action::make('open')->label(__('Review'))->icon('heroicon-o-pencil-square')
                    ->url(fn (Payslip $record): string => PayslipResource::getUrl('view', ['record' => $record])),
                Tables\Actions\Action::make('regenerate')->label(__('Regenerate'))->icon('heroicon-o-arrow-path')->color('gray')
                    ->visible(fn (Payslip $record): bool => ! $this->getOwnerRecord()->isLocked() && Gate::allows('payroll.update'))
                    ->action(function (Payslip $record): void {
                        app(PayrollService::class)->generateFor($this->getOwnerRecord(), $record->employee);
                        Notification::make()->success()->title(__('Payslip regenerated'))->send();
                    }),
                Tables\Actions\Action::make('pdf_ar')->label('PDF ع')->icon('heroicon-o-document-arrow-down')->color('gray')
                    ->url(fn (Payslip $record): string => route('dashboard.payslips.pdf', [$record, 'ar']), shouldOpenInNewTab: true),
                Tables\Actions\Action::make('pdf_en')->label('PDF EN')->icon('heroicon-o-document-arrow-down')->color('gray')
                    ->url(fn (Payslip $record): string => route('dashboard.payslips.pdf', [$record, 'en']), shouldOpenInNewTab: true),
            ]);
    }
}

<?php

namespace App\Filament\Resources;

use App\Enums\PayrollStatus;
use App\Filament\Resources\PayslipResource\Pages;
use App\Filament\Resources\PayslipResource\RelationManagers;
use App\Filament\Support\Exports;
use App\Filament\Support\Fields;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Payslips (spec 7.10): review each payslip and edit its items while the month is open.
 */
class PayslipResource extends BaseResource
{
    protected static ?string $model = Payslip::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 71;

    protected static string $labelKey = 'Payslip';

    protected static string $pluralLabelKey = 'Payslips';

    protected static ?string $groupKey = 'Payroll';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'period']))
            ->columns([
                TextColumn::make('period.year')->label(__('Month'))
                    ->formatStateUsing(fn (Payslip $record): string => $record->period->label)
                    ->sortable(),
                Fields::employeeColumn(),
                TextColumn::make('earnings_total')->label(__('Earnings'))->numeric(2)->sortable(),
                TextColumn::make('deductions_total')->label(__('Deductions'))->numeric(2)->sortable(),
                TextColumn::make('net')->label(__('Net'))->numeric(2)->sortable()->weight('bold'),
                TextColumn::make('status')->label(__('Status'))->badge(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('payroll_period_id')->label(__('Month'))
                    ->options(fn (): array => PayrollPeriod::query()->orderByDesc('year')->orderByDesc('month')->get()->mapWithKeys(fn (PayrollPeriod $period): array => [$period->id => $period->label])->all()),
                SelectFilter::make('status')->label(__('Status'))->options(PayrollStatus::options()),
                Fields::employeeFilter(),
                Fields::departmentFilter(),
            ])
            ->headerActions([Exports::header(Payslip::class, 'payslips')])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('pdf')->label('PDF')->icon('heroicon-o-document-arrow-down')->color('gray')
                    ->url(fn (Payslip $record): string => route('dashboard.payslips.pdf', [$record, app()->getLocale() === 'en' ? 'en' : 'ar']), shouldOpenInNewTab: true),
            ])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Exports::bulk(Payslip::class, 'payslips')])]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make()->columns(4)->schema([
                TextEntry::make('employee.full_name')->label(__('Employee')),
                TextEntry::make('period.label')->label(__('Month')),
                TextEntry::make('status')->label(__('Status'))->badge(),
                TextEntry::make('payment_method')->label(__('Payment method'))->badge()->color('gray'),
                TextEntry::make('earnings_total')->label(__('Earnings'))->numeric(2),
                TextEntry::make('deductions_total')->label(__('Deductions'))->numeric(2)->color('danger'),
                TextEntry::make('net')->label(__('Net'))->numeric(2)->weight('bold')->size(TextEntry\TextEntrySize::Large),
                TextEntry::make('bank_account_last4')->label(__('Account'))->prefix('•••• ')->placeholder('—'),
            ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\ItemsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayslips::route('/'),
            'view' => Pages\ViewPayslip::route('/{record}'),
        ];
    }
}

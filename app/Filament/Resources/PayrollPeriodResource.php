<?php

namespace App\Filament\Resources;

use App\Enums\PayrollStatus;
use App\Exports\BankSheetExport;
use App\Filament\Resources\PayrollPeriodResource\Pages;
use App\Filament\Resources\PayrollPeriodResource\RelationManagers;
use App\Filament\Support\Exports;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Services\Payroll\PayrollService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Payroll months (spec 7.10): generate, review, approve, mark paid, PDFs and bank sheet.
 */
class PayrollPeriodResource extends BaseResource
{
    protected static ?string $model = PayrollPeriod::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?int $navigationSort = 70;

    protected static string $labelKey = 'Payroll month';

    protected static string $pluralLabelKey = 'Payroll';

    protected static ?string $groupKey = 'Payroll';

    /**
     * @return array<int, string>
     */
    public static function monthOptions(): array
    {
        return collect(range(1, 12))
            ->mapWithKeys(fn (int $month): array => [$month => CarbonImmutable::create(2026, $month)->locale(app()->getLocale())->translatedFormat('F')])
            ->all();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('year')->label(__('Year'))->numeric()->default(now()->year)->required()->disabledOn('edit'),
            Select::make('month')->label(__('Month'))->options(static::monthOptions())->default(now()->month)->required()->disabledOn('edit'),
            DatePicker::make('pay_date')->label(__('Pay date'))->visibleOn('edit')->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')->label(__('Month'))->sortable(['year', 'month']),
                TextColumn::make('status')->label(__('Status'))->badge(),
                TextColumn::make('pay_date')->label(__('Pay date'))->date()->sortable(),
                TextColumn::make('payslips_count')->label(__('Employees'))->counts('payslips')->badge(),
                TextColumn::make('payslips_sum_net')->label(__('Total net'))->sum('payslips', 'net')->numeric(2),
                TextColumn::make('generated_at')->label(__('Generated'))->since()->toggleable(),
            ])
            ->defaultSort(fn ($query) => $query->orderByDesc('year')->orderByDesc('month'))
            ->headerActions([Exports::header(PayrollPeriod::class, 'payroll')])
            ->actions([Tables\Actions\ViewAction::make()]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make()->columns(5)->schema([
                TextEntry::make('status')->label(__('Status'))->badge(),
                TextEntry::make('pay_date')->label(__('Pay date'))->date(),
                TextEntry::make('totals.employees')->label(__('Employees'))
                    ->getStateUsing(fn (PayrollPeriod $record): int => $record->payslips()->count()),
                TextEntry::make('totals.earnings')->label(__('Earnings'))
                    ->getStateUsing(fn (PayrollPeriod $record): string => number_format((float) $record->payslips()->sum('earnings_total'), 2)),
                TextEntry::make('totals.net')->label(__('Total net'))->weight('bold')
                    ->getStateUsing(fn (PayrollPeriod $record): string => number_format((float) $record->payslips()->sum('net'), 2)),
                TextEntry::make('generated_at')->label(__('Generated'))->dateTime()->placeholder('—'),
                TextEntry::make('approver.name')->label(__('Approved by'))->placeholder('—'),
                TextEntry::make('approved_at')->label(__('Approved at'))->dateTime()->placeholder('—'),
                TextEntry::make('paid_at')->label(__('Paid at'))->dateTime()->placeholder('—'),
            ]),
        ]);
    }

    /**
     * Header actions of the payroll month page.
     *
     * @return list<Action>
     */
    public static function workflowActions(): array
    {
        $run = function (callable $callback, string $success): void {
            try {
                $callback();
                Notification::make()->success()->title($success)->send();
            } catch (Throwable $exception) {
                Notification::make()->danger()->title($exception->getMessage())->send();
            }
        };

        return [
            Action::make('generate')
                ->label(fn (PayrollPeriod $record): string => $record->generated_at ? __('Regenerate') : __('Generate payslips'))
                ->icon('heroicon-o-cog-6-tooth')
                ->visible(fn (PayrollPeriod $record): bool => ! $record->isLocked() && Gate::allows('update', $record))
                ->requiresConfirmation()
                ->modalDescription(__('Payslips are rebuilt from salaries, attendance, incentives, deductions and installments. Items added by hand are kept.'))
                ->action(function (PayrollPeriod $record) use ($run): void {
                    $run(fn () => app(PayrollService::class)->generate($record, User::current()), __('Payslips generated'));
                }),
            Action::make('approve')
                ->label(__('Approve payroll'))
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->visible(fn (PayrollPeriod $record): bool => $record->status === PayrollStatus::InPreparation && Gate::allows('approve', $record))
                ->requiresConfirmation()
                ->modalDescription(__('After approval the payslips cannot be changed and their PDFs are generated.'))
                ->action(function (PayrollPeriod $record) use ($run): void {
                    $run(fn () => app(PayrollService::class)->approve($record, User::current()), __('Payroll approved'));
                }),
            Action::make('mark_paid')
                ->label(__('Mark as paid'))
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->visible(fn (PayrollPeriod $record): bool => $record->status === PayrollStatus::Approved && Gate::allows('approve', $record))
                ->requiresConfirmation()
                ->modalDescription(__('Every employee is notified that the salary was paid and loan installments are settled.'))
                ->action(function (PayrollPeriod $record) use ($run): void {
                    $run(fn () => app(PayrollService::class)->markPaid($record), __('Payroll marked as paid'));
                }),
            Action::make('zip')
                ->label(__('All payslips (ZIP)'))
                ->icon('heroicon-o-archive-box-arrow-down')
                ->color('gray')
                ->visible(fn (PayrollPeriod $record): bool => $record->payslips()->exists())
                ->url(fn (PayrollPeriod $record): string => route('dashboard.payroll.zip', $record)),
            Action::make('bank_sheet')
                ->label(__('Bank sheet'))
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->visible(fn (PayrollPeriod $record): bool => $record->payslips()->exists() && Gate::allows('export', $record))
                ->action(fn (PayrollPeriod $record) => Excel::download(new BankSheetExport($record), sprintf('bank-sheet-%d-%02d.xlsx', $record->year, $record->month))),
            EditAction::make()->visible(fn (PayrollPeriod $record): bool => ! $record->isLocked() && Gate::allows('update', $record)),
        ];
    }

    public static function getRelations(): array
    {
        return [RelationManagers\PayslipsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayrollPeriods::route('/'),
            'view' => Pages\ViewPayrollPeriod::route('/{record}'),
        ];
    }
}

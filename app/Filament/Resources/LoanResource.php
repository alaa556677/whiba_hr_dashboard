<?php

namespace App\Filament\Resources;

use App\Enums\LoanStatus;
use App\Filament\Resources\LoanResource\Pages;
use App\Filament\Resources\LoanResource\RelationManagers;
use App\Filament\Support\Exports;
use App\Filament\Support\Fields;
use App\Models\Loan;
use App\Services\Payroll\LoanService;
use App\Support\Settings;
use Filament\Actions\Action;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Advances (spec 7.13): schedule, early payment and closing.
 */
class LoanResource extends BaseResource
{
    protected static ?string $model = Loan::class;

    protected static ?string $navigationIcon = 'heroicon-o-credit-card';

    protected static ?int $navigationSort = 75;

    protected static string $labelKey = 'Advance';

    protected static string $pluralLabelKey = 'Advances';

    protected static ?string $groupKey = 'Payroll';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Fields::employeeSelect()->required(),
            TextInput::make('amount')->label(__('Amount'))->numeric()->minValue(1)->required(),
            Select::make('installments_count')->label(__('Installments'))->required()
                ->options(fn (): array => collect((array) Settings::get('advance_installment_choices'))->mapWithKeys(fn ($count): array => [$count => $count])->all()),
            DatePicker::make('start_month')->label(__('First installment month'))->default(now()->startOfMonth()->addMonth())->required(),
            TextInput::make('reason')->label(__('Reason'))->maxLength(150),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('employee'))
            ->columns([
                Fields::employeeColumn(),
                TextColumn::make('amount')->label(__('Amount'))->numeric(2)->sortable(),
                TextColumn::make('installments_count')->label(__('Installments')),
                TextColumn::make('monthly_installment')->label(__('Monthly installment'))->numeric(2),
                TextColumn::make('paid_amount')->label(__('Paid'))->numeric(2),
                TextColumn::make('remaining_amount')->label(__('Remaining'))->numeric(2)->sortable()->weight('bold'),
                TextColumn::make('start_month')->label(__('Start month'))->date('m/Y')->sortable(),
                TextColumn::make('status')->label(__('Status'))->badge(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(LoanStatus::options())->default(LoanStatus::Active->value),
                Fields::employeeFilter(),
                Fields::departmentFilter(),
            ])
            ->headerActions([Exports::header(Loan::class, 'advances')])
            ->actions([Tables\Actions\ViewAction::make()])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Exports::bulk(Loan::class, 'advances')])]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make()->columns(4)->schema([
                TextEntry::make('employee.full_name')->label(__('Employee')),
                TextEntry::make('status')->label(__('Status'))->badge(),
                TextEntry::make('amount')->label(__('Amount'))->numeric(2),
                TextEntry::make('remaining_amount')->label(__('Remaining'))->numeric(2)->weight('bold'),
                TextEntry::make('installments_count')->label(__('Installments')),
                TextEntry::make('monthly_installment')->label(__('Monthly installment'))->numeric(2),
                TextEntry::make('paid_amount')->label(__('Paid'))->numeric(2),
                TextEntry::make('reason')->label(__('Reason'))->placeholder('—'),
            ]),
        ]);
    }

    /**
     * @return list<Action>
     */
    public static function loanActions(): array
    {
        return [
            Action::make('early_payment')
                ->label(__('Early payment'))
                ->icon('heroicon-o-forward')
                ->visible(fn (Loan $record): bool => $record->status === LoanStatus::Active && Gate::allows('update', $record))
                ->form(fn (Loan $record): array => [
                    TextInput::make('amount')->label(__('Amount'))->numeric()->minValue(0.01)->maxValue($record->remaining_amount)->default($record->remaining_amount)->required(),
                    Select::make('method')->label(__('Method'))->required()->default('cash')
                        ->options([
                            'cash' => __('enums.early_payment_method.cash'),
                            'bank_transfer' => __('enums.early_payment_method.bank_transfer'),
                            'next_pay' => __('enums.early_payment_method.next_pay'),
                        ]),
                ])
                ->action(function (Loan $record, array $data): void {
                    app(LoanService::class)->earlyPayment($record, (float) $data['amount'], $data['method']);
                    Notification::make()->success()->title(__('Payment recorded'))->send();
                }),
            Action::make('close')
                ->label(__('Close advance'))
                ->icon('heroicon-o-lock-closed')
                ->color('danger')
                ->visible(fn (Loan $record): bool => $record->status === LoanStatus::Active && Gate::allows('update', $record))
                ->requiresConfirmation()
                ->modalDescription(__('Open installments are removed and the advance is closed.'))
                ->action(function (Loan $record): void {
                    app(LoanService::class)->close($record);
                    Notification::make()->success()->title(__('Advance closed'))->send();
                }),
        ];
    }

    public static function getRelations(): array
    {
        return [RelationManagers\InstallmentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLoans::route('/'),
            'view' => Pages\ViewLoan::route('/{record}'),
        ];
    }
}

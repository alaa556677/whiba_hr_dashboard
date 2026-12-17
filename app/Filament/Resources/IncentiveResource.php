<?php

namespace App\Filament\Resources;

use App\Enums\IncentiveType;
use App\Filament\Resources\IncentiveResource\Pages;
use App\Filament\Support\Exports;
use App\Filament\Support\Fields;
use App\Models\Incentive;
use App\Models\User;
use App\Services\Payroll\IncentiveService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Incentives & bonuses (spec 7.11). Approved ones are added to the month's payslip.
 */
class IncentiveResource extends BaseResource
{
    protected static ?string $model = Incentive::class;

    protected static ?string $navigationIcon = 'heroicon-o-gift';

    protected static ?int $navigationSort = 72;

    protected static string $labelKey = 'Incentive';

    protected static string $pluralLabelKey = 'Incentives & bonuses';

    protected static ?string $groupKey = 'Payroll';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Fields::employeeSelect()->required(),
            Select::make('type')->label(__('Type'))->options(IncentiveType::options())->default(IncentiveType::Incentive->value)->required(),
            TextInput::make('title_ar')->label(__('Title (Arabic)'))->required()->maxLength(150),
            TextInput::make('title_en')->label(__('Title (English)'))->required()->maxLength(150),
            TextInput::make('amount')->label(__('Amount'))->numeric()->minValue(0.01)->required(),
            DatePicker::make('month')->label(__('Payroll month'))->default(now()->startOfMonth())->required()
                ->helperText(__('Any day of the month; it is added to that month\'s payslip.')),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('employee'))
            ->columns([
                Fields::employeeColumn(),
                TextColumn::make('type')->label(__('Type'))->badge()->color('gray'),
                TextColumn::make(Incentive::localizedColumn('title'))->label(__('Title'))->searchable(['title_ar', 'title_en']),
                TextColumn::make('amount')->label(__('Amount'))->numeric(2)->sortable(),
                TextColumn::make('month')->label(__('Month'))->date('m/Y')->sortable(),
                TextColumn::make('approved_at')->label(__('Approved'))
                    ->formatStateUsing(fn (Incentive $record): string => $record->approved_by_name ?? __('Yes'))
                    ->placeholder(__('Awaiting approval'))->badge()
                    ->color(fn (Incentive $record): string => $record->isApproved() ? 'success' : 'warning'),
            ])
            ->defaultSort('month', 'desc')
            ->filters([
                SelectFilter::make('type')->label(__('Type'))->options(IncentiveType::options()),
                TernaryFilter::make('approved')->label(__('Approved'))->nullable()->attribute('approved_at'),
                Fields::employeeFilter(),
                Fields::departmentFilter(),
            ])
            ->headerActions([Exports::header(Incentive::class, 'incentives')])
            ->actions([
                Action::make('approve')->label(__('Approve'))->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Incentive $record): bool => ! $record->isApproved() && Gate::allows('approve', $record))
                    ->requiresConfirmation()
                    ->action(function (Incentive $record): void {
                        app(IncentiveService::class)->approve($record, User::current());
                        Notification::make()->success()->title(__('Approved and the employee was notified'))->send();
                    }),
                Tables\Actions\EditAction::make()->visible(fn (Incentive $record): bool => ! $record->isApproved()),
                Tables\Actions\DeleteAction::make()->visible(fn (Incentive $record): bool => ! $record->isApproved()),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    BulkAction::make('approve_selected')->label(__('Approve selected'))->icon('heroicon-o-check')
                        ->visible(fn (): bool => Gate::allows('incentives.approve'))
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $records->each(fn (Incentive $record) => app(IncentiveService::class)->approve($record, User::current()));
                            Notification::make()->success()->title(__(':count approved', ['count' => $records->count()]))->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    Exports::bulk(Incentive::class, 'incentives'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageIncentives::route('/')];
    }
}

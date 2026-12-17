<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LeaveBalanceResource\Pages;
use App\Filament\Support\Exports;
use App\Filament\Support\Fields;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Leave balances (spec 7.9) per employee, type and year; yearly reset with carry-over.
 */
class LeaveBalanceResource extends BaseResource
{
    protected static ?string $model = LeaveBalance::class;

    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?int $navigationSort = 51;

    protected static string $labelKey = 'Leave balance';

    protected static string $pluralLabelKey = 'Leave balances';

    protected static ?string $groupKey = 'Leaves';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Fields::employeeSelect()->required(),
            Select::make('leave_type_id')->label(__('Leave type'))
                ->options(fn (): array => LeaveType::query()->where('has_balance', true)->pluck(LeaveType::localizedColumn(), 'id')->all())->required(),
            TextInput::make('year')->label(__('Year'))->numeric()->default(now()->year)->required(),
            TextInput::make('total_days')->label(__('Yearly days'))->numeric()->minValue(0)->required(),
            TextInput::make('carried_over_days')->label(__('Carried over'))->numeric()->minValue(0)->default(0),
            TextInput::make('used_days')->label(__('Used'))->numeric()->minValue(0)->default(0),
            TextInput::make('booked_days')->label(__('Booked'))->numeric()->minValue(0)->default(0),
            DatePicker::make('expires_at')->label(__('Carry-over expires at')),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'leaveType']))
            ->columns([
                Fields::employeeColumn(),
                TextColumn::make('leaveType.'.LeaveType::localizedColumn())->label(__('Leave type')),
                TextColumn::make('year')->label(__('Year'))->sortable(),
                TextColumn::make('total_days')->label(__('Yearly days')),
                TextColumn::make('carried_over_days')->label(__('Carried over')),
                TextColumn::make('used_days')->label(__('Used'))->sortable(),
                TextColumn::make('booked_days')->label(__('Booked')),
                TextColumn::make('available_days')->label(__('Available'))->badge()
                    ->color(fn (LeaveBalance $record): string => $record->available_days > 0 ? 'success' : 'danger'),
            ])
            ->defaultSort('year', 'desc')
            ->filters([
                SelectFilter::make('year')->label(__('Year'))->default(now()->year)
                    ->options(fn (): array => collect(range(now()->year + 1, now()->year - 4))->mapWithKeys(fn (int $year): array => [$year => $year])->all()),
                SelectFilter::make('leave_type_id')->label(__('Leave type'))->options(fn (): array => LeaveType::query()->pluck(LeaveType::localizedColumn(), 'id')->all()),
                Fields::employeeFilter(),
                Fields::departmentFilter(),
            ])
            ->headerActions([Exports::header(LeaveBalance::class, 'leave-balances')])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Exports::bulk(LeaveBalance::class, 'leave-balances')])]);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = User::current();

        if ($user && $user->isTeamScoped() && $user->employee_id) {
            $query->whereHas('employee', fn (Builder $query) => $query->where('manager_id', $user->employee_id));
        }

        return $query;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageLeaveBalances::route('/')];
    }
}

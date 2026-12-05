<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Models\LeaveBalance;
use App\Models\LeaveType;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class LeaveBalancesRelationManager extends RelationManager
{
    protected static string $relationship = 'leaveBalances';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Leave balances');
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Select::make('leave_type_id')->label(__('Leave type'))
                ->options(fn (): array => LeaveType::query()->where('has_balance', true)->pluck(LeaveType::localizedColumn(), 'id')->all())->required(),
            TextInput::make('year')->label(__('Year'))->numeric()->default(now()->year)->required(),
            TextInput::make('total_days')->label(__('Yearly days'))->numeric()->minValue(0)->required(),
            TextInput::make('carried_over_days')->label(__('Carried over'))->numeric()->minValue(0)->default(0),
            TextInput::make('used_days')->label(__('Used'))->numeric()->minValue(0)->default(0),
            TextInput::make('booked_days')->label(__('Booked'))->numeric()->minValue(0)->default(0),
            DatePicker::make('expires_at')->label(__('Carry-over expires at')),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('leaveType'))
            ->columns([
                TextColumn::make('leaveType.'.LeaveType::localizedColumn())->label(__('Leave type')),
                TextColumn::make('year')->label(__('Year'))->sortable(),
                TextColumn::make('entitled_days')->label(__('Entitled')),
                TextColumn::make('used_days')->label(__('Used')),
                TextColumn::make('booked_days')->label(__('Booked')),
                TextColumn::make('available_days')->label(__('Available'))->badge()->color(fn (LeaveBalance $record): string => $record->available_days > 0 ? 'success' : 'danger'),
            ])
            ->defaultSort('year', 'desc')
            ->filters([SelectFilter::make('year')->label(__('Year'))->options(fn (): array => collect(range(now()->year + 1, now()->year - 4))->mapWithKeys(fn ($y) => [$y => $y])->all())])
            ->headerActions([Tables\Actions\CreateAction::make()])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()]);
    }
}

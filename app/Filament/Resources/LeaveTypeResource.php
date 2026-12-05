<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LeaveTypeResource\Pages;
use App\Filament\Support\Exports;
use App\Models\LeaveType;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LeaveTypeResource extends BaseResource
{
    protected static ?string $model = LeaveType::class;

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 50;

    protected static string $labelKey = 'Leave type';

    protected static string $pluralLabelKey = 'Leave types';

    protected static ?string $groupKey = 'Leaves';

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('code')->label(__('Code'))->required()->alphaDash()->maxLength(30)->unique(ignoreRecord: true)
                ->disabled(fn (?LeaveType $record): bool => $record !== null && in_array($record->code, [LeaveType::Annual, LeaveType::Casual, LeaveType::Sick, LeaveType::Unpaid], true)),
            TextInput::make('yearly_days')->label(__('Yearly days'))->numeric()->minValue(0)->default(0)->required(),
            TextInput::make('name_ar')->label(__('Name (Arabic)'))->required()->maxLength(100),
            TextInput::make('name_en')->label(__('Name (English)'))->required()->maxLength(100),
            TextInput::make('min_notice_days')->label(__('Minimum notice (days)'))->numeric()->minValue(0)->default(0),
            Toggle::make('is_paid')->label(__('Paid'))->default(true),
            Toggle::make('deducts_from_salary')->label(__('Deducted from salary')),
            Toggle::make('requires_attachment')->label(__('Attachment required')),
            Toggle::make('allows_half_day')->label(__('Half day allowed')),
            Toggle::make('has_balance')->label(__('Has a yearly balance'))->default(true),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label(__('Code'))->badge()->color('gray'),
                TextColumn::make(LeaveType::localizedColumn())->label(__('Name'))->searchable(['name_ar', 'name_en']),
                TextColumn::make('yearly_days')->label(__('Yearly days')),
                TextColumn::make('min_notice_days')->label(__('Notice')),
                IconColumn::make('is_paid')->label(__('Paid'))->boolean(),
                IconColumn::make('requires_attachment')->label(__('Attachment'))->boolean(),
                IconColumn::make('has_balance')->label(__('Balance'))->boolean(),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->reorderable(false)
            ->headerActions([Exports::header(LeaveType::class, 'leave-types')])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageLeaveTypes::route('/')];
    }
}

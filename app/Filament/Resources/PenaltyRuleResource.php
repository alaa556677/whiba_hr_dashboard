<?php

namespace App\Filament\Resources;

use App\Enums\PenaltyAction;
use App\Filament\Resources\PenaltyRuleResource\Pages;
use App\Filament\Support\Exports;
use App\Models\PenaltyRule;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Penalty rules (spec 4.9 / 7.12): the action for the 1st, 2nd and 3rd+ occurrence
 * of a violation within the repeat window.
 */
class PenaltyRuleResource extends BaseResource
{
    protected static ?string $model = PenaltyRule::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static ?int $navigationSort = 74;

    protected static string $labelKey = 'Penalty rule';

    protected static string $pluralLabelKey = 'Penalty rules';

    protected static ?string $groupKey = 'Payroll';

    public static function form(Form $form): Form
    {
        $isSystem = fn (?PenaltyRule $record): bool => $record !== null && in_array($record->code, [PenaltyRule::Late, PenaltyRule::NoCheckout, PenaltyRule::Absence, PenaltyRule::LeaveWithoutPermission], true);

        return $form->schema([
            TextInput::make('code')->label(__('Code'))->required()->alphaDash()->maxLength(50)->unique(ignoreRecord: true)->disabled($isSystem),
            TextInput::make('repeat_window_months')->label(__('Repeat window (months)'))->numeric()->minValue(1)->maxValue(24)->default(6)->required()
                ->helperText(__('Repetitions are counted within this period; if the employee does not repeat the violation during it, counting starts over.')),
            TextInput::make('violation_ar')->label(__('Violation (Arabic)'))->required()->maxLength(150),
            TextInput::make('violation_en')->label(__('Violation (English)'))->required()->maxLength(150),
            Select::make('first_action')->label(__('First time'))->options(PenaltyAction::options())->required(),
            Select::make('second_action')->label(__('Second time'))->options(PenaltyAction::options())->required(),
            Select::make('third_action')->label(__('Third time and more'))->options(PenaltyAction::options())->required(),
            TextInput::make('sort')->label(__('Order'))->numeric()->default(0),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make(PenaltyRule::localizedColumn('violation'))->label(__('Violation'))->searchable(['violation_ar', 'violation_en']),
                TextColumn::make('first_action')->label(__('First time'))->formatStateUsing(fn ($state): string => PenaltyAction::from(is_string($state) ? $state : $state->value)->label())->badge()->color('gray'),
                TextColumn::make('second_action')->label(__('Second time'))->formatStateUsing(fn ($state): string => PenaltyAction::from(is_string($state) ? $state : $state->value)->label())->badge()->color('warning'),
                TextColumn::make('third_action')->label(__('Third time and more'))->formatStateUsing(fn ($state): string => PenaltyAction::from(is_string($state) ? $state : $state->value)->label())->badge()->color('danger'),
                TextColumn::make('repeat_window_months')->label(__('Window (months)')),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->defaultSort('sort')
            ->reorderable('sort')
            ->headerActions([Exports::header(PenaltyRule::class, 'penalty-rules')])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePenaltyRules::route('/')];
    }
}

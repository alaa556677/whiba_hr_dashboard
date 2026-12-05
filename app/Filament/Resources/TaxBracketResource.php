<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TaxBracketResource\Pages;
use App\Models\TaxBracket;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Yearly income tax brackets used by the payroll (spec 7.18).
 */
class TaxBracketResource extends BaseResource
{
    protected static ?string $model = TaxBracket::class;

    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?int $navigationSort = 91;

    protected static string $labelKey = 'Tax bracket';

    protected static string $pluralLabelKey = 'Tax brackets';

    protected static ?string $groupKey = 'Administration';

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('from_amount')->label(__('From (yearly)'))->numeric()->minValue(0)->required(),
            TextInput::make('to_amount')->label(__('To (yearly)'))->numeric()->gt('from_amount')->helperText(__('Empty = no upper limit')),
            TextInput::make('rate')->label(__('Rate'))->numeric()->minValue(0)->maxValue(100)->suffix('%')->required(),
            TextInput::make('sort')->label(__('Order'))->numeric()->default(0),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('from_amount')->label(__('From (yearly)'))->numeric(2),
                TextColumn::make('to_amount')->label(__('To (yearly)'))->numeric(2)->placeholder('∞'),
                TextColumn::make('rate')->label(__('Rate'))->suffix('%'),
            ])
            ->defaultSort('from_amount')
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageTaxBrackets::route('/')];
    }
}

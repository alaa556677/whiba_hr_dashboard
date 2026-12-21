<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PublicHolidayResource\Pages;
use App\Filament\Support\Exports;
use App\Models\PublicHoliday;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PublicHolidayResource extends BaseResource
{
    protected static ?string $model = PublicHoliday::class;

    protected static ?string $navigationIcon = 'heroicon-o-sparkles';

    protected static ?int $navigationSort = 53;

    protected static string $labelKey = 'Public holiday';

    protected static string $pluralLabelKey = 'Public holidays';

    protected static ?string $groupKey = 'Leaves';

    /**
     * Reached from the "Public holidays" tab of the leave types page, not from the sidebar.
     */
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name_ar')->label(__('Name (Arabic)'))->required()->maxLength(150),
            TextInput::make('name_en')->label(__('Name (English)'))->required()->maxLength(150),
            DatePicker::make('date')->label(__('From'))->required()->live(),
            DatePicker::make('end_date')->label(__('To'))
                ->helperText(__('Leave empty for a one-day holiday'))
                ->afterOrEqual('date')
                ->minDate(fn ($get) => $get('date')),
            Grid::make(1)->columnSpanFull()->extraAttributes(['class' => 'whiba-toggle-stack'])->schema([
                Toggle::make('is_paid')->label(__('Paid'))->default(true)
                    ->hint(__('An unpaid holiday is deducted from the salary')),
            ]),
            Textarea::make('description_ar')->label(__('Description (Arabic)'))->columnSpanFull(),
            Textarea::make('description_en')->label(__('Description (English)'))->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make(PublicHoliday::localizedColumn())->label(__('Name'))->searchable(['name_ar', 'name_en']),
                TextColumn::make('date')->label(__('From'))->date('D d/m/Y')->sortable()->width('15%'),
                TextColumn::make('end_date')->label(__('To'))->date('D d/m/Y')->placeholder('-')->width('15%'),
                TextColumn::make('days')->label(__('Days'))->getStateUsing(fn (PublicHoliday $record): int => $record->daysCount())->width('15%'),
                IconColumn::make('is_paid')->label(__('Paid'))->boolean()->width('15%'),
            ])
            ->defaultSort('date')
            ->filters([
                SelectFilter::make('year')->label(__('Year'))->default(now()->year)
                    ->options(fn (): array => collect(range(now()->year + 1, now()->year - 3))->mapWithKeys(fn (int $year): array => [$year => $year])->all())
                    ->query(fn ($query, array $data) => $query->when($data['value'] ?? null, fn ($query, $year) => $query->whereYear('date', $year))),
            ])
            ->headerActions([Exports::header(PublicHoliday::class, 'holidays')])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Tables\Actions\DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePublicHolidays::route('/')];
    }
}

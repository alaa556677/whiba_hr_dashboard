<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PublicHolidayResource\Pages;
use App\Filament\Support\Exports;
use App\Models\PublicHoliday;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Tables;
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

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name_ar')->label(__('Name (Arabic)'))->required()->maxLength(150),
            TextInput::make('name_en')->label(__('Name (English)'))->required()->maxLength(150),
            DatePicker::make('date')->label(__('Date'))->required(),
            Textarea::make('description_ar')->label(__('Description (Arabic)'))->columnSpanFull(),
            Textarea::make('description_en')->label(__('Description (English)'))->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('date')->label(__('Date'))->date('D d/m/Y')->sortable(),
                TextColumn::make(PublicHoliday::localizedColumn())->label(__('Name'))->searchable(['name_ar', 'name_en']),
                TextColumn::make('date_from_now')->label(__('In'))
                    ->getStateUsing(fn (PublicHoliday $record): string => $record->date->isPast() && ! $record->date->isToday() ? '—' : $record->date->diffForHumans(now()->startOfDay(), ['parts' => 1])),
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

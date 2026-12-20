<?php

namespace App\Filament\Resources;

use App\Enums\CustodyCategory;
use App\Enums\CustodyCondition;
use App\Filament\Resources\CustodyItemResource\Pages;
use App\Filament\Support\Exports;
use App\Filament\Support\Fields;
use App\Models\CustodyItem;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Custody (guide 2.1): hand an item to an employee, update its condition, record its return.
 */
class CustodyItemResource extends BaseResource
{
    protected static ?string $model = CustodyItem::class;

    protected static ?string $navigationIcon = 'heroicon-o-computer-desktop';

    protected static ?int $navigationSort = 15;

    protected static string $labelKey = 'Custody item';

    protected static string $pluralLabelKey = 'Custody';

    protected static ?string $groupKey = 'Organization';

    /**
     * @return list<Component>
     */
    public static function fields(bool $withEmployee = true): array
    {
        return array_values(array_filter([
            $withEmployee ? Fields::employeeSelect()->required() : null,
            TextInput::make('name_ar')->label(__('Name (Arabic)'))->required()->maxLength(150),
            TextInput::make('name_en')->label(__('Name (English)'))->required()->maxLength(150),
            Select::make('category')->label(__('Category'))->options(CustodyCategory::options())->default(CustodyCategory::Other->value)->required(),
            TextInput::make('serial_number')->label(__('Serial number'))->maxLength(100),
            DatePicker::make('received_at')->label(__('Handed over at'))->default(now())->required(),
            Select::make('condition')->label(__('Condition'))->options(CustodyCondition::options())->default(CustodyCondition::Good->value)->required(),
            Textarea::make('notes')->label(__('Notes'))->columnSpanFull(),
        ]));
    }

    /**
     * @return list<Column>
     */
    public static function columns(bool $withEmployee = true): array
    {
        return array_values(array_filter([
            $withEmployee ? Fields::employeeColumn()->sortable(false) : null,
            TextColumn::make(CustodyItem::localizedColumn('name'))->label(__('Item'))->searchable(['name_ar', 'name_en']),
            TextColumn::make('category')->label(__('Category'))->badge()->color('gray'),
            TextColumn::make('serial_number')->label(__('Serial number'))->searchable()->toggleable(),
            TextColumn::make('received_at')->label(__('Handed over at'))->date()->sortable(),
            TextColumn::make('returned_at')->label(__('Received back at'))->date()->sortable()->placeholder('—'),
            TextColumn::make('condition')->label(__('Condition'))->badge(),
            TextColumn::make('handedBy.name')->label(__('Handed by'))->toggleable(isToggledHiddenByDefault: true),
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fillHandedBy(array $data): array
    {
        $data['handed_by'] ??= Auth::id();

        return $data;
    }

    /**
     * @return list<Tables\Actions\Action>
     */
    public static function rowActions(): array
    {
        return [
            Tables\Actions\Action::make('return')
                ->label(__('Receive custody from employee'))
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('warning')
                ->visible(fn (CustodyItem $record): bool => ! $record->isReturned() && Gate::allows('update', $record))
                ->form([
                    DatePicker::make('returned_at')->label(__('Received back at'))->default(now())->required(),
                    Select::make('condition')->label(__('Condition'))->options(CustodyCondition::options())->required()
                        ->default(fn (CustodyItem $record): string => $record->condition->value),
                    Textarea::make('notes')->label(__('Notes'))->default(fn (CustodyItem $record): ?string => $record->notes),
                ])
                ->action(function (CustodyItem $record, array $data): void {
                    $record->update([...$data, 'returned_to' => Auth::id()]);
                    Notification::make()->success()->title(__('Custody returned'))->send();
                }),
            Tables\Actions\EditAction::make(),
            Tables\Actions\DeleteAction::make(),
        ];
    }

    public static function form(Form $form): Form
    {
        return $form->schema(static::fields());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns(static::columns())
            ->defaultSort('received_at', 'desc')
            ->filters([
                Fields::employeeFilter(),
                SelectFilter::make('category')->label(__('Category'))->options(CustodyCategory::options()),
                SelectFilter::make('condition')->label(__('Condition'))->options(CustodyCondition::options()),
                TernaryFilter::make('held')->label(__('Still with the employee'))->default(true)
                    ->queries(
                        true: fn (Builder $query) => $query->whereNull('returned_at'),
                        false: fn (Builder $query) => $query->whereNotNull('returned_at'),
                    ),
            ])
            ->headerActions([Exports::header(CustodyItem::class, 'custody')])
            ->actions(static::rowActions())
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Tables\Actions\DeleteBulkAction::make(), Exports::bulk(CustodyItem::class, 'custody')])]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageCustodyItems::route('/')];
    }
}

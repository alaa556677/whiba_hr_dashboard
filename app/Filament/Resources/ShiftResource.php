<?php

namespace App\Filament\Resources;

use App\Enums\ShiftPeriod;
use App\Filament\Resources\ShiftResource\Pages;
use App\Filament\Support\Exports;
use App\Models\Employee;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class ShiftResource extends BaseResource
{
    protected static ?string $model = Shift::class;

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static ?int $navigationSort = 22;

    protected static string $labelKey = 'Shift';

    protected static string $pluralLabelKey = 'Shifts';

    protected static ?string $groupKey = 'Organization';

    /**
     * @return array<int, string> Carbon day numbers => localized day names
     */
    public static function dayOptions(): array
    {
        $sunday = CarbonImmutable::parse('2026-01-04');

        return collect(range(0, 6))
            ->mapWithKeys(fn (int $day): array => [$day => $sunday->addDays($day)->locale(app()->getLocale())->translatedFormat('l')])
            ->all();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(100),
            ToggleButtons::make('period')->label(__('Shift period'))->options(ShiftPeriod::class)->inline()
                ->icons([ShiftPeriod::Morning->value => 'heroicon-o-sun', ShiftPeriod::Evening->value => 'heroicon-o-moon'])
                ->default(ShiftPeriod::Morning->value)->required(),
            TextInput::make('grace_minutes')->label(__('Grace minutes'))->numeric()->minValue(0)->default(0)->required(),
            TimePicker::make('start_time')->label(__('Start time'))->seconds(false)->default('09:00')->required()
                ->live(onBlur: true)
                ->afterStateUpdated(fn (?string $state, Set $set) => $set('period', ShiftPeriod::fromStartTime($state)->value)),
            TimePicker::make('end_time')->label(__('End time'))->seconds(false)->default('17:00')->required(),
            CheckboxList::make('work_days')->label(__('Work days'))
                ->options(fn (): array => static::dayOptions())
                ->default([0, 1, 2, 3, 4])
                ->columns(4)->required()->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('period')->label(__('Shift period'))->badge()
                    ->color(fn (ShiftPeriod $state): string => $state === ShiftPeriod::Morning ? 'warning' : 'info'),
                TextColumn::make('start_time')->label(__('Start time'))->formatStateUsing(fn ($state): string => substr((string) $state, 0, 5))->sortable(),
                TextColumn::make('end_time')->label(__('End time'))->formatStateUsing(fn ($state): string => substr((string) $state, 0, 5))->sortable(),
                TextColumn::make('work_days')->label(__('Work days'))
                    ->formatStateUsing(fn ($state, Shift $record): string => collect($record->workDays())->map(fn (int $day) => static::dayOptions()[$day] ?? $day)->join('، ')),
                TextColumn::make('grace_minutes')->label(__('Grace minutes')),
                TextColumn::make('employees_count')->label(__('Employees'))->counts('employees')->badge(),
            ])
            ->filters([SelectFilter::make('period')->label(__('Shift period'))->options(ShiftPeriod::options())])
            ->headerActions([Exports::header(Shift::class, 'shifts')])
            ->actions([
                Action::make('assign')
                    ->label(__('Assign to employees'))
                    ->icon('heroicon-o-user-group')
                    ->visible(fn (): bool => Gate::allows('employees.update'))
                    ->form([
                        Select::make('employee_ids')->label(__('Employees'))->multiple()->required()
                            ->options(fn (): array => Employee::query()->active()->orderBy('first_name')->get()->mapWithKeys(fn (Employee $employee) => [$employee->id => "{$employee->full_name} · {$employee->employee_code}"])->all())
                            ->searchable(),
                    ])
                    ->action(function (Shift $record, array $data): void {
                        $count = Employee::query()->whereIn('id', $data['employee_ids'])->update(['shift_id' => $record->id]);
                        Notification::make()->success()->title(__('Shift assigned to :count employees', ['count' => $count]))->send();
                    }),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Tables\Actions\DeleteBulkAction::make(), Exports::bulk(Shift::class, 'shifts')])]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageShifts::route('/')];
    }
}

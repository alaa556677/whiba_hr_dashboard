<?php

namespace App\Filament\Support;

use App\Models\Department;
use App\Models\Employee;
use App\Support\Settings;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;

/**
 * Form fields and columns repeated across resources.
 */
class Fields
{
    public static function employeeSelect(string $name = 'employee_id', string $relationship = 'employee'): Select
    {
        return Select::make($name)
            ->label(__('Employee'))
            ->relationship($relationship, 'first_name', fn ($query) => $query->orderBy('first_name'))
            ->getOptionLabelFromRecordUsing(fn (Employee $record): string => "{$record->full_name} · {$record->employee_code}")
            ->searchable(['first_name', 'last_name', 'employee_code', 'phone'])
            ->preload();
    }

    /**
     * Employee select without a model relationship (for action forms).
     */
    public static function employeePicker(string $name = 'employee_id', bool $onlyActive = true): Select
    {
        return Select::make($name)
            ->label(__('Employee'))
            ->options(fn (): array => Employee::query()
                ->when($onlyActive, fn ($query) => $query->active())
                ->orderBy('first_name')->get()
                ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->full_name} · {$employee->employee_code}"])
                ->all())
            ->searchable();
    }

    public static function employeeColumn(string $relationship = 'employee'): TextColumn
    {
        return TextColumn::make("{$relationship}.first_name")
            ->label(__('Employee'))
            ->formatStateUsing(fn ($state, $record): string => (string) $record->{$relationship}?->full_name)
            ->description(fn ($record): ?string => $record->{$relationship}?->employee_code)
            ->searchable(['first_name', 'last_name', 'employee_code'])
            ->sortable();
    }

    public static function employeeFilter(string $relationship = 'employee'): SelectFilter
    {
        return SelectFilter::make('employee_id')
            ->label(__('Employee'))
            ->relationship($relationship, 'first_name')
            ->getOptionLabelFromRecordUsing(fn (Employee $record): string => "{$record->full_name} · {$record->employee_code}")
            ->searchable()
            ->preload();
    }

    public static function departmentFilter(string $path = 'employee'): SelectFilter
    {
        return SelectFilter::make('department')
            ->label(__('Department'))
            ->options(fn (): array => Department::query()->pluck(Department::localizedColumn(), 'id')->all())
            ->query(fn ($query, array $data) => $query->when($data['value'] ?? null, fn ($query, $id) => $query->whereHas($path, fn ($query) => $query->where('department_id', $id))));
    }

    public static function money(string $name, ?string $label = null): TextColumn
    {
        return TextColumn::make($name)
            ->label($label ?? __(str($name)->headline()->toString()))
            ->numeric(2)
            ->suffix(' '.Settings::currency())
            ->sortable();
    }
}

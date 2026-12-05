<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DepartmentResource\Pages;
use App\Filament\Support\Exports;
use App\Models\Department;
use App\Models\Employee;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DepartmentResource extends BaseResource
{
    protected static ?string $model = Department::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?int $navigationSort = 20;

    protected static string $labelKey = 'Department';

    protected static string $pluralLabelKey = 'Departments';

    protected static ?string $groupKey = 'Organization';

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name_ar')->label(__('Name (Arabic)'))->required()->maxLength(150),
            TextInput::make('name_en')->label(__('Name (English)'))->required()->maxLength(150),
            Select::make('head_employee_id')
                ->label(__('Department head'))
                ->relationship('head', 'first_name')
                ->getOptionLabelFromRecordUsing(fn (Employee $record): string => $record->full_name)
                ->searchable(['first_name', 'last_name', 'employee_code'])
                ->preload(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name_ar')->label(__('Name (Arabic)'))->searchable()->sortable(),
                TextColumn::make('name_en')->label(__('Name (English)'))->searchable()->sortable(),
                TextColumn::make('head.first_name')->label(__('Department head'))
                    ->formatStateUsing(fn ($state, Department $record): ?string => $record->head?->full_name),
                TextColumn::make('employees_count')->label(__('Employees'))->counts('employees')->badge()->sortable(),
            ])
            ->headerActions([Exports::header(Department::class, 'departments')])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Tables\Actions\DeleteBulkAction::make(), Exports::bulk(Department::class, 'departments')])]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageDepartments::route('/')];
    }
}

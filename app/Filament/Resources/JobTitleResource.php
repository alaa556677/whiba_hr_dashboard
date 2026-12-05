<?php

namespace App\Filament\Resources;

use App\Filament\Resources\JobTitleResource\Pages;
use App\Filament\Support\Exports;
use App\Models\Department;
use App\Models\JobTitle;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class JobTitleResource extends BaseResource
{
    protected static ?string $model = JobTitle::class;

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?int $navigationSort = 21;

    protected static string $labelKey = 'Job title';

    protected static string $pluralLabelKey = 'Job titles';

    protected static ?string $groupKey = 'Organization';

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name_ar')->label(__('Name (Arabic)'))->required()->maxLength(150),
            TextInput::make('name_en')->label(__('Name (English)'))->required()->maxLength(150),
            Select::make('department_id')->label(__('Department'))
                ->relationship('department', Department::localizedColumn())->searchable()->preload(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name_ar')->label(__('Name (Arabic)'))->searchable()->sortable(),
                TextColumn::make('name_en')->label(__('Name (English)'))->searchable()->sortable(),
                TextColumn::make('department.'.Department::localizedColumn())->label(__('Department'))->sortable(),
                TextColumn::make('employees_count')->label(__('Employees'))->counts('employees')->badge(),
            ])
            ->filters([SelectFilter::make('department_id')->label(__('Department'))->relationship('department', Department::localizedColumn())])
            ->headerActions([Exports::header(JobTitle::class, 'job-titles')])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Tables\Actions\DeleteBulkAction::make(), Exports::bulk(JobTitle::class, 'job-titles')])]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageJobTitles::route('/')];
    }
}

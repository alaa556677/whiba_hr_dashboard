<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Support\Exports;
use App\Models\AttendanceSite;
use App\Models\Employee;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Hash;

/**
 * Dashboard users (spec 7.19). A manager user is linked to an employee so
 * the requests of their direct reports reach them; a company admin is tied to a company.
 */
class UserResource extends BaseResource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-circle';

    protected static ?int $navigationSort = 92;

    protected static string $labelKey = 'Admin user';

    protected static string $pluralLabelKey = 'Admin users';

    protected static ?string $groupKey = 'Administration';

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(150),
            TextInput::make('username')->label(__('Username'))
                ->minLength(3)->maxLength(50)
                ->regex('/^[A-Za-z0-9._-]+$/')
                ->validationMessages(['regex' => __('Use English letters, numbers, dots, dashes or underscores only.')])
                ->required(fn (Get $get): bool => blank($get('email')))
                ->unique(ignoreRecord: true)
                ->extraInputAttributes(['dir' => 'ltr']),
            TextInput::make('email')->label(__('Email'))->email()
                ->required(fn (Get $get): bool => blank($get('username')))
                ->unique(ignoreRecord: true),
            TextInput::make('password')->label(__('Password'))->password()->revealable()->minLength(8)
                ->required(fn (string $operation): bool => $operation === 'create')
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->dehydrateStateUsing(fn (string $state): string => Hash::make($state))
                ->helperText(fn (string $operation): ?string => $operation === 'edit' ? __('Leave empty to keep the current password.') : null),
            Select::make('roles')->label(__('Roles'))->relationship('roles', 'name')->multiple()->preload()
                ->getOptionLabelFromRecordUsing(fn ($record): string => __(str($record->name)->replace('_', ' ')->title()->toString()))
                ->disabled(fn (?User $record): bool => $record?->is(User::current()) ?? false),
            Select::make('employee_id')->label(__('Linked employee'))
                ->helperText(__('Needed for managers: requests of this employee\'s direct reports reach this user.'))
                ->relationship('employee', 'first_name')
                ->getOptionLabelFromRecordUsing(fn (Employee $record): string => "{$record->full_name} · {$record->employee_code}")
                ->searchable(['first_name', 'last_name', 'employee_code'])->preload(),
            Select::make('attendance_site_id')->label(__('Company'))
                ->helperText(__('A user tied to a company sees and manages only that company\'s employees.'))
                ->relationship('company', AttendanceSite::localizedColumn('name'))
                ->searchable()->preload(),
            Select::make('locale')->label(__('Dashboard language'))->options(['ar' => 'العربية', 'en' => 'English'])->default('ar'),
            Toggle::make('is_active')->label(__('Active'))->default(true)
                ->disabled(fn (?User $record): bool => $record?->is(User::current()) ?? false),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['roles', 'employee', 'company']))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->sortable(),
                TextColumn::make('username')->label(__('Username'))->prefix('@')->searchable()->placeholder('—'),
                TextColumn::make('email')->label(__('Email'))->searchable()->placeholder('—'),
                TextColumn::make('roles.name')->label(__('Roles'))->badge()
                    ->formatStateUsing(fn (string $state): string => __(str($state)->replace('_', ' ')->title()->toString())),
                TextColumn::make('employee.first_name')->label(__('Linked employee'))
                    ->formatStateUsing(fn (User $record): ?string => $record->employee?->full_name)->placeholder('—'),
                TextColumn::make('company.'.AttendanceSite::localizedColumn('name'))->label(__('Company'))->placeholder('—'),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
                TextColumn::make('created_at')->label(__('Created'))->date()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('roles')->label(__('Role'))->relationship('roles', 'name')])
            ->headerActions([Exports::header(User::class, 'admin-users')])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()->visible(fn (User $record): bool => ! $record->is(User::current())),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageUsers::route('/')];
    }
}

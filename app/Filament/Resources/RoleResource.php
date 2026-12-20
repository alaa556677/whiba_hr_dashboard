<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RoleResource\Pages;
use App\Models\User;
use App\Support\Permissions;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Roles and their permissions (spec 7.19). The super admin role always has every permission.
 */
class RoleResource extends BaseResource
{
    protected static ?string $model = Role::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?int $navigationSort = 93;

    protected static string $labelKey = 'Role';

    protected static string $pluralLabelKey = 'Roles';

    protected static ?string $groupKey = 'Administration';

    public static function form(Form $form): Form
    {
        $actions = collect(Permissions::Actions)->mapWithKeys(fn (string $action): array => [$action => __(ucfirst($action))]);

        $resourceSections = collect(Permissions::Resources)->map(fn (string $label, string $resource) => Section::make(__($label))
            ->compact()->collapsible()
            ->schema([
                CheckboxList::make("permissions_{$resource}")->hiddenLabel()->columns(6)->bulkToggleable()
                    ->options($actions->mapWithKeys(fn (string $actionLabel, string $action): array => ["{$resource}.{$action}" => $actionLabel])->all())
                    ->afterStateHydrated(fn (CheckboxList $component, ?Role $record) => $component->state(
                        $record?->permissions->pluck('name')->filter(fn (string $name): bool => str_starts_with($name, "{$resource}."))->values()->all() ?? [],
                    ))
                    ->dehydrated(false),
            ]))->values()->all();

        return $form->schema([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(100)->unique(ignoreRecord: true)
                ->disabled(fn (?Role $record): bool => $record?->name === User::RoleSuperAdmin),
            Section::make(__('Request workflow'))->compact()->schema([
                CheckboxList::make('permissions_special')->hiddenLabel()->columns(2)
                    ->options(collect(Permissions::Special)->map(fn (string $label): string => __($label))->all())
                    ->afterStateHydrated(fn (CheckboxList $component, ?Role $record) => $component->state(
                        $record?->permissions->pluck('name')->intersect(array_keys(Permissions::Special))->values()->all() ?? [],
                    ))
                    ->dehydrated(false),
            ]),
            ...$resourceSections,
        ])->columns(1);
    }

    /**
     * Collect the checked permissions of every section and sync them.
     *
     * @param  array<string, mixed>  $state  raw form state
     */
    public static function syncPermissions(Role $role, array $state): void
    {
        if ($role->name === User::RoleSuperAdmin) {
            return;
        }

        $names = collect($state)
            ->filter(fn ($value, string $key): bool => str_starts_with($key, 'permissions_'))
            ->flatten()
            ->filter(fn ($name): bool => in_array($name, Permissions::all(), true))
            ->values()
            ->all();

        foreach ($names as $name) {
            Permission::findOrCreate($name, 'web');
        }

        $role->syncPermissions($names);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))
                    ->formatStateUsing(fn (string $state): string => __(str($state)->replace('_', ' ')->title()->toString()))
                    ->searchable(),
                TextColumn::make('permissions_count')->label(__('Permissions'))->counts('permissions')->badge()
                    ->formatStateUsing(fn (int $state, Role $record): string => $record->name === User::RoleSuperAdmin ? __('All') : (string) $state),
                TextColumn::make('users_count')->label(__('Users'))->counts('users')->badge()->color('gray'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()->visible(fn (Role $record): bool => ! in_array($record->name, [User::RoleSuperAdmin, User::RoleHr, User::RoleFinance, User::RoleManager, User::RoleCompanyAdmin], true)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRoles::route('/'),
            'create' => Pages\CreateRole::route('/create'),
            'edit' => Pages\EditRole::route('/{record}/edit'),
        ];
    }
}

<?php

namespace App\Filament\Resources;

use App\Enums\EmployeeStatus;
use App\Enums\PaymentMethod;
use App\Filament\Resources\EmployeeResource\Pages;
use App\Filament\Resources\EmployeeResource\RelationManagers;
use App\Filament\Support\Exports;
use App\Filament\Support\Fields;
use App\Filament\Support\OliveAvatarProvider;
use App\Models\AttendanceSite;
use App\Models\CustodyItem;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobTitle;
use App\Models\Shift;
use App\Models\User;
use App\Services\Employees\EmployeeAccountService;
use App\Support\PhoneNumber;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Wizard\Step;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Infolists\Components\Actions\Action as InfolistAction;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Support\Enums\ActionSize;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Gate;

/**
 * Employees (spec 7.2): personal / job / salary tabs, account actions and
 * leave balances, documents, advances, attendance and requests on the profile.
 */
class EmployeeResource extends BaseResource
{
    protected static ?string $model = Employee::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 10;

    protected static string $labelKey = 'Employee';

    protected static string $pluralLabelKey = 'Employees';

    protected static ?string $groupKey = 'Organization';

    protected static ?string $recordTitleAttribute = 'first_name';

    /**
     * What the profile shows in place of the app password and salary values until the admin confirms their password.
     */
    public const HiddenValue = '••••••';

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return "{$record->full_name} · {$record->employee_code}";
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['first_name', 'last_name', 'employee_code', 'username', 'phone', 'email'];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Tabs::make('employee')->columnSpanFull()->persistTabInQueryString()->tabs([
                Tabs\Tab::make(__('Personal'))->icon('heroicon-o-user')->columns(2)->schema(static::personalFields()),
                Tabs\Tab::make(__('App account'))->icon('heroicon-o-device-phone-mobile')->columns(2)->schema(static::accountFields()),
                Tabs\Tab::make(__('Job'))->icon('heroicon-o-briefcase')->columns(2)->schema(static::jobFields()),
                Tabs\Tab::make(__('Salary'))->icon('heroicon-o-banknotes')->columns(2)
                    ->visible(fn (): bool => static::canManageSalary())
                    ->schema(static::salaryFields()),
            ]),
        ]);
    }

    /**
     * The add-employee wizard; editing opens the same steps filled with the employee's data.
     * Custody is handed over only while adding: afterwards it is managed from the profile.
     *
     * @return list<Step>
     */
    public static function wizardSteps(bool $withCustody = true): array
    {
        return array_values(array_filter([
            Step::make(__('Personal'))->icon('heroicon-o-user')->columns(2)->schema(static::personalFields()),
            Step::make(__('App account'))->icon('heroicon-o-device-phone-mobile')->columns(2)->schema(static::accountFields()),
            Step::make(__('Job'))->icon('heroicon-o-briefcase')->columns(2)->schema(static::jobFields()),
            Step::make(__('Salary'))->icon('heroicon-o-banknotes')->columns(2)
                ->visible(fn (): bool => static::canManageSalary())
                ->schema(static::salaryFields()),
            $withCustody ? Step::make(__('Custody'))->icon('heroicon-o-computer-desktop')
                ->visible(fn (): bool => Gate::allows('create', CustodyItem::class))
                ->schema([
                    Repeater::make('custodyItems')->hiddenLabel()
                        ->relationship()
                        ->schema(CustodyItemResource::fields(withEmployee: false))
                        ->columns(2)
                        ->defaultItems(0)
                        ->reorderable(false)
                        ->addActionLabel(__('Hand over custody to employee'))
                        ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => CustodyItemResource::fillHandedBy($data)),
                ]) : null,
        ]));
    }

    /**
     * The profile shows every part of the employee's data at once, in compact sections one under another.
     */
    public static function infolist(Infolist $infolist): Infolist
    {
        $columns = ['default' => 1, 'sm' => 2, 'lg' => 4];

        return $infolist->schema([
            ImageEntry::make('avatar_url')->hiddenLabel()->circular()->size(140)
                ->defaultImageUrl(fn (Employee $record): string => OliveAvatarProvider::forName($record->full_name, letters: 1))
                ->extraImgAttributes(['alt' => __('Photo'), 'class' => 'whiba-profile-photo']),
            Section::make(__('Personal'))->icon('heroicon-o-user')->compact()->columns($columns)->schema([
                TextEntry::make('full_name')->label(__('Name'))->weight('bold'),
                TextEntry::make('phone')->label(__('Phone'))->formatStateUsing(fn (?string $state): ?string => PhoneNumber::display($state))->placeholder('—')->extraAttributes(['class' => 'whiba-ltr']),
                TextEntry::make('email')->label(__('Email'))->placeholder('—'),
                TextEntry::make('language')->label(__('App language'))
                    ->formatStateUsing(fn (?string $state): string => $state === 'en' ? 'English' : 'العربية'),
                TextEntry::make('national_id')->label(__('National ID'))->placeholder('—'),
                TextEntry::make('national_id_expires_at')->label(__('National ID expiry'))->date()->placeholder('—'),
            ]),
            Section::make(__('App account'))->icon('heroicon-o-device-phone-mobile')->compact()->columns($columns)->schema([
                TextEntry::make('username')->label(__('Username'))->prefix('@')->extraAttributes(['class' => 'whiba-ltr']),
                TextEntry::make('password_encrypted')->label(__('Password'))->extraAttributes(['class' => 'whiba-ltr'])
                    ->state(fn (Employee $record, $livewire): string => match (true) {
                        ! $livewire->isPasswordRevealed => static::HiddenValue,
                        default => $record->readablePassword() ?? __('Not saved, reset the password to show it'),
                    })
                    ->suffixAction(fn ($livewire): InfolistAction => $livewire->togglePasswordAction())
                    ->visible(fn (Employee $record): bool => Gate::allows('update', $record)),
                TextEntry::make('status')->label(__('Status'))->badge(),
                TextEntry::make('last_login_at')->label(__('Last login'))->since()->placeholder('—'),
            ]),
            Section::make(__('Job'))->icon('heroicon-o-briefcase')->compact()->columns($columns)->schema([
                TextEntry::make('employee_code')->label(__('Employee code')),
                TextEntry::make('department.'.Department::localizedColumn())->label(__('Department'))->placeholder('—'),
                TextEntry::make('jobTitle.'.JobTitle::localizedColumn())->label(__('Job title'))->placeholder('—'),
                TextEntry::make('manager.first_name')->label(__('Direct manager'))
                    ->formatStateUsing(fn (Employee $record): string => (string) $record->manager?->full_name)->placeholder('—'),
                TextEntry::make('hire_date')->label(__('Hire date'))->date()->placeholder('—'),
                TextEntry::make('shift.name')->label(__('Shift'))->placeholder('—'),
                TextEntry::make('company.'.AttendanceSite::localizedColumn('name'))->label(__('Company'))->placeholder('—'),
            ]),
            Section::make(__('Salary'))->key('salary')->icon('heroicon-o-banknotes')->compact()->columns($columns)
                ->visible(fn (): bool => static::canManageSalary())
                ->headerActions([fn ($livewire): InfolistAction => $livewire->toggleSalaryAction()])
                ->schema([
                    TextEntry::make('basic_salary')->label(__('Basic salary'))
                        ->formatStateUsing(fn ($state, $livewire): string => $livewire->isSalaryRevealed ? number_format((float) $state, 2) : static::HiddenValue),
                    TextEntry::make('insured_wage')->label(__('Insured wage'))
                        ->formatStateUsing(fn ($state, $livewire): string => $livewire->isSalaryRevealed ? number_format((float) $state, 2) : static::HiddenValue),
                    TextEntry::make('payment_method')->label(__('Payment method'))->badge()->color('gray')
                        ->formatStateUsing(fn (PaymentMethod $state, $livewire): string => $livewire->isSalaryRevealed ? $state->getLabel() : static::HiddenValue),
                    TextEntry::make('bank_name')->label(__('Bank name'))->placeholder('—')
                        ->formatStateUsing(fn ($state, $livewire): string => $livewire->isSalaryRevealed ? (string) $state : static::HiddenValue),
                    TextEntry::make('bank_account_last4')->label(__('Account last 4 digits'))->placeholder('—')
                        ->formatStateUsing(fn ($state, $livewire): string => $livewire->isSalaryRevealed ? (string) $state : static::HiddenValue),
                    TextEntry::make('allowances')->label(__('Allowances'))->columnSpan(['default' => 1, 'sm' => 2, 'lg' => 3])
                        ->state(fn (Employee $record, $livewire): array => $livewire->isSalaryRevealed
                            ? collect($record->allowances ?? [])
                                ->filter(fn ($item): bool => is_array($item) && filled($item['amount'] ?? null))
                                ->map(fn (array $item): string => ($item[app()->getLocale() === 'en' ? 'name_en' : 'name_ar'] ?? $item['code'] ?? '').': '.number_format((float) $item['amount'], 2))
                                ->values()->all()
                            : [static::HiddenValue])
                        ->badge()->color('gray')->placeholder('—'),
                ]),
        ]);
    }

    /**
     * @return list<Component>
     */
    public static function personalFields(): array
    {
        return [
            TextInput::make('first_name')->label(__('First name'))->required()->maxLength(100),
            TextInput::make('last_name')->label(__('Last name'))->required()->maxLength(100),
            ...Fields::phoneFields(),
            TextInput::make('email')->label(__('Email'))->email()->maxLength(150)->unique(ignoreRecord: true),
            TextInput::make('national_id')->label(__('National ID'))->maxLength(30),
            DatePicker::make('national_id_expires_at')->label(__('National ID expiry')),
            Select::make('language')->label(__('App language'))->options(['ar' => 'العربية', 'en' => 'English'])->default('ar')->required(),
            Fields::uploadWithButton(
                FileUpload::make('avatar')->label(__('Photo'))->image()->avatar()->disk('public')->directory('avatars')->maxSize(2048)->grow(false),
                __('Upload photo'),
            ),
        ];
    }

    /**
     * @return list<Component>
     */
    public static function jobFields(): array
    {
        return [
            TextInput::make('employee_code')->label(__('Employee code'))->required()->maxLength(30)->unique(ignoreRecord: true),
            Select::make('status')->label(__('Status'))->options(EmployeeStatus::options())->default(EmployeeStatus::Active->value)->required()
                ->hint(fn (?Employee $record): ?string => static::custodyWarning($record))->hintColor('warning')->hintIcon(fn (?Employee $record): ?string => static::custodyWarning($record) ? 'heroicon-o-exclamation-triangle' : null),
            Select::make('department_id')->label(__('Department'))
                ->options(fn (): array => Department::query()->pluck(Department::localizedColumn(), 'id')->all())
                ->searchable()->live(),
            Select::make('job_title_id')->label(__('Job title'))
                ->options(fn (): array => JobTitle::query()->pluck(JobTitle::localizedColumn(), 'id')->all())
                ->searchable(),
            Select::make('manager_id')->label(__('Direct manager'))
                ->relationship('manager', 'first_name', fn (Builder $query, ?Employee $record) => $query->when($record, fn ($query) => $query->whereKeyNot($record->id)))
                ->getOptionLabelFromRecordUsing(fn (Employee $record): string => "{$record->full_name} · {$record->employee_code}")
                ->searchable(['first_name', 'last_name', 'employee_code']),
            DatePicker::make('hire_date')->label(__('Hire date')),
            Select::make('shift_id')->label(__('Shift'))->options(fn (): array => Shift::query()->pluck('name', 'id')->all()),
            Select::make('attendance_site_id')->label(__('Company'))
                ->helperText(__('The employee can only record attendance with this company\'s QR code.'))
                ->relationship('company', AttendanceSite::localizedColumn('name'))
                ->searchable()->preload()->required()
                // A company admin's employees always belong to their company.
                ->default(fn (): ?int => User::currentScopedCompanyId())
                ->disabled(fn (): bool => User::currentScopedCompanyId() !== null)
                ->dehydrated(),
        ];
    }

    /**
     * @return list<Component>
     */
    public static function salaryFields(): array
    {
        return [
            TextInput::make('basic_salary')->label(__('Basic salary'))->numeric()->minValue(0)->default(0)->required(),
            TextInput::make('insured_wage')->label(__('Insured wage'))->numeric()->minValue(0)->default(0)
                ->helperText(__('Social insurance is calculated on this amount.')),
            Repeater::make('allowances')->label(__('Allowances'))->columnSpanFull()->columns(4)
                ->schema([
                    TextInput::make('code')->label(__('Code'))->required()->default('allowance'),
                    TextInput::make('name_ar')->label(__('Name (Arabic)'))->required(),
                    TextInput::make('name_en')->label(__('Name (English)'))->required(),
                    TextInput::make('amount')->label(__('Amount'))->numeric()->minValue(0)->required(),
                ])
                ->defaultItems(0)->reorderable(false)->addable(false)
                ->extraFieldWrapperAttributes(['class' => 'whiba-label-with-action'])
                ->hintAction(FormAction::make('addAllowance')
                    ->label(__('Add allowance'))
                    ->icon('heroicon-o-plus')
                    ->button()->color('gray')->size(ActionSize::Small)
                    ->action(function (Repeater $component): void {
                        $newUuid = $component->generateUuid();
                        $items = $component->getState() ?? [];
                        $items[$newUuid] = [];
                        $component->state($items);
                        $component->getChildComponentContainer($newUuid)->fill();
                        $component->callAfterStateUpdated();
                    })),
            Select::make('payment_method')->label(__('Payment method'))->options(PaymentMethod::options())->default(PaymentMethod::BankTransfer->value)->required(),
            TextInput::make('bank_name')->label(__('Bank name'))->maxLength(100),
            TextInput::make('bank_account_last4')->label(__('Account last 4 digits'))->maxLength(4)->regex('/^\d{4}$/'),
        ];
    }

    public static function canManageSalary(): bool
    {
        return Gate::allows('payroll.view') || Gate::allows('employees.update');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('avatar_url')->label('')->circular()->size(36)
                    ->defaultImageUrl(fn (Employee $record): string => OliveAvatarProvider::forName($record->full_name, letters: 1)),
                TextColumn::make('first_name')->label(__('Name'))
                    ->formatStateUsing(fn (Employee $record): string => $record->full_name)
                    ->description(fn (Employee $record): string => $record->employee_code)
                    ->wrap()->extraAttributes(['class' => 'whiba-name-cell'])
                    ->searchable(['first_name', 'last_name', 'employee_code', 'username']),
                TextColumn::make('company.'.AttendanceSite::localizedColumn('name'))->label(__('Company'))->toggleable(),
                TextColumn::make('department.'.Department::localizedColumn())->label(__('Department'))->toggleable(),
                TextColumn::make('jobTitle.'.JobTitle::localizedColumn())->label(__('Job title'))->toggleable(),
                TextColumn::make('phone')->label(__('Phone'))->formatStateUsing(fn (?string $state): ?string => PhoneNumber::display($state))->searchable()->toggleable()
                    ->extraAttributes(['class' => 'whiba-ltr']),
                TextColumn::make('hire_date')->label(__('Hire date'))->date('d/m/Y')->toggleable(),
                TextColumn::make('status')->label(__('Status'))->badge(),
                TextColumn::make('username')->label(__('Username'))->prefix('@')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('email')->label(__('Email'))->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('shift.name')->label(__('Shift'))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('basic_salary')->label(__('Basic salary'))->numeric(2)->toggleable(isToggledHiddenByDefault: true)
                    ->visible(fn (): bool => Gate::allows('payroll.view')),
                TextColumn::make('last_login_at')->label(__('Last login'))->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('first_name')
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(EmployeeStatus::options()),
                SelectFilter::make('department_id')->label(__('Department'))->options(fn (): array => Department::query()->pluck(Department::localizedColumn(), 'id')->all()),
                SelectFilter::make('job_title_id')->label(__('Job title'))->options(fn (): array => JobTitle::query()->pluck(JobTitle::localizedColumn(), 'id')->all()),
                SelectFilter::make('attendance_site_id')->label(__('Company'))->options(fn (): array => AttendanceSite::query()->pluck(AttendanceSite::localizedColumn('name'), 'id')->all()),
                SelectFilter::make('shift_id')->label(__('Shift'))->options(fn (): array => Shift::query()->pluck('name', 'id')->all()),
                TrashedFilter::make(),
            ])
            ->headerActions([
                Exports::header(Employee::class, 'employees'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                ActionGroup::make(static::accountActions()),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    BulkAction::make('assign_shift')->label(__('Assign shift'))->icon('heroicon-o-clock')
                        ->visible(fn (): bool => Gate::allows('employees.update'))
                        ->form([Select::make('shift_id')->label(__('Shift'))->options(fn (): array => Shift::query()->pluck('name', 'id')->all())->required()])
                        ->action(function (Collection $records, array $data): void {
                            Employee::query()->whereKey($records->modelKeys())->update(['shift_id' => $data['shift_id']]);
                            Notification::make()->success()->title(__('Shift assigned to :count employees', ['count' => $records->count()]))->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('assign_department')->label(__('Move to department'))->icon('heroicon-o-building-office-2')
                        ->visible(fn (): bool => Gate::allows('employees.update'))
                        ->form([Select::make('department_id')->label(__('Department'))->options(fn (): array => Department::query()->pluck(Department::localizedColumn(), 'id')->all())->required()])
                        ->action(fn (Collection $records, array $data) => Employee::query()->whereKey($records->modelKeys())->update(['department_id' => $data['department_id']]))
                        ->deselectRecordsAfterCompletion(),
                    Exports::bulk(Employee::class, 'employees'),
                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\RestoreBulkAction::make(),
                ]),
            ]);
    }

    /**
     * The app login the admin sets: username and password (spec 4.1). On edit an empty
     * password keeps the current one.
     *
     * @return list<Component>
     */
    public static function accountFields(): array
    {
        return [
            TextInput::make('username')->label(__('Username'))
                ->helperText(__('The employee logs in to the app with this username (or the email or phone).'))
                ->required()->minLength(3)->maxLength(50)
                ->regex('/^[A-Za-z0-9._-]+$/')
                ->validationMessages(['regex' => __('Use English letters, numbers, dots, dashes or underscores only.')])
                ->unique(ignoreRecord: true)
                ->prefixIcon('heroicon-o-at-symbol')
                ->autocomplete('off'),
            TextInput::make('password')
                ->label(fn (string $operation): string => $operation === 'create' ? __('Password') : __('New password'))
                ->helperText(fn (string $operation): string => $operation === 'create'
                    ? __('At least 8 characters with an uppercase letter and a number.')
                    : __('Leave empty to keep the current password. Changing it logs the employee out of every device.'))
                ->password()->revealable()
                ->required(fn (string $operation): bool => $operation === 'create')
                ->minLength(8)->maxLength(100)
                ->rule('regex:/[A-Z]/')->rule('regex:/[0-9]/')
                ->validationMessages(['regex' => __('validation.password_rules')])
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->autocomplete('new-password')
                ->suffixAction(FormAction::make('generate_password')
                    ->icon('heroicon-o-sparkles')
                    ->tooltip(__('Generate a password'))
                    ->action(fn (Set $set) => $set('password', app(EmployeeAccountService::class)->temporaryPassword()))),
        ];
    }

    /**
     * Account actions shared by the list and the profile header.
     *
     * @return list<Action|\Filament\Actions\Action>
     */
    public static function accountActions(string $actionClass = Action::class): array
    {
        $canUpdate = fn (Employee $record): bool => Gate::allows('update', $record);

        return [
            static::deleteAccountAction($actionClass === Action::class ? Tables\Actions\DeleteAction::class : DeleteAction::class),
            $actionClass::make('suspend')->label(__('Suspend account'))->icon('heroicon-o-no-symbol')->color('danger')
                ->visible(fn (Employee $record): bool => $canUpdate($record) && $record->status === EmployeeStatus::Active)
                ->requiresConfirmation()
                ->modalDescription(fn (Employee $record): string => trim(__('The employee is logged out of every device and cannot use the app.').' '.static::custodyWarning($record)))
                ->action(function (Employee $record): void {
                    app(EmployeeAccountService::class)->suspend($record);
                    Notification::make()->success()->title(__('Account suspended'))->send();
                }),
            $actionClass::make('reactivate')->label(__('Reactivate account'))->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn (Employee $record): bool => $canUpdate($record) && $record->status !== EmployeeStatus::Active)
                ->requiresConfirmation()
                ->action(function (Employee $record): void {
                    app(EmployeeAccountService::class)->reactivate($record);
                    Notification::make()->success()->title(__('Account reactivated'))->send();
                }),
            $actionClass::make('logout_devices')->label(__('Log out of all devices'))->icon('heroicon-o-device-phone-mobile')
                ->visible($canUpdate)
                ->requiresConfirmation()
                ->action(function (Employee $record): void {
                    $count = app(EmployeeAccountService::class)->logoutAllDevices($record);
                    Notification::make()->success()->title(__(':count sessions ended', ['count' => $count]))->send();
                }),
        ];
    }

    /**
     * Deleting the account, after a confirmation: the employee is logged out of every device and moved to
     * the deleted employees (it can be restored from the list's "Deleted" filter).
     *
     * @param  class-string<Tables\Actions\DeleteAction|DeleteAction>  $deleteActionClass
     */
    public static function deleteAccountAction(string $deleteActionClass): Tables\Actions\DeleteAction|DeleteAction
    {
        return $deleteActionClass::make()
            ->label(__('Delete account'))
            ->modalHeading(fn (Employee $record): string => __('Delete :name\'s account?', ['name' => $record->full_name]))
            ->modalDescription(fn (Employee $record): string => trim(__('The employee is logged out of every device and can no longer use the app. You can restore the account later from the deleted employees.').' '.static::custodyWarning($record)))
            ->modalSubmitActionLabel(__('Delete account'))
            ->before(fn (Employee $record): int => app(EmployeeAccountService::class)->logoutAllDevices($record));
    }

    /**
     * Warning shown when an employee who still holds custody items is suspended or terminated (guide 2.1).
     */
    public static function custodyWarning(?Employee $employee): ?string
    {
        $count = $employee?->exists ? $employee->custodyItems()->held()->count() : 0;

        return $count > 0 ? __('Still holds :count custody items', ['count' => $count]) : null;
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\LeaveBalancesRelationManager::class,
            RelationManagers\DocumentsRelationManager::class,
            RelationManagers\LoansRelationManager::class,
            RelationManagers\CustodyItemsRelationManager::class,
            RelationManagers\AttendanceRecordsRelationManager::class,
            RelationManagers\RequestsRelationManager::class,
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['jobTitle', 'department', 'shift', 'company'])
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployees::route('/'),
            'create' => Pages\CreateEmployee::route('/create'),
            'view' => Pages\ViewEmployee::route('/{record}'),
            'edit' => Pages\EditEmployee::route('/{record}/edit'),
        ];
    }
}

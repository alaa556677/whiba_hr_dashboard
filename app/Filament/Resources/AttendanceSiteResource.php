<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AttendanceSiteResource\Pages;
use App\Filament\Support\Exports;
use App\Models\AttendanceSite;
use App\Services\Geocoding\PlaceGeocoder;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

/**
 * Companies (attendance sites, spec 7.6): location + radius, kiosk screen,
 * printable static QR and secret regeneration. Only the company's own employees may scan its QR code.
 */
class AttendanceSiteResource extends BaseResource
{
    protected static ?string $model = AttendanceSite::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?int $navigationSort = 11;

    protected static string $labelKey = 'Company';

    protected static string $pluralLabelKey = 'Companies';

    protected static ?string $groupKey = 'Organization';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make(__('Company'))->columns(2)->schema([
                TextInput::make('name_ar')->label(__('Name (Arabic)'))->required()->maxLength(150),
                TextInput::make('name_en')->label(__('Name (English)'))->required()->maxLength(150),
                Toggle::make('is_active')->label(__('Active'))->default(true),
                Select::make('timezone')->label(__('Timezone'))
                    ->options(fn (): array => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                    ->searchable()->default(config('app.timezone') === 'UTC' ? 'Africa/Cairo' : config('app.timezone'))->required(),
            ]),
            Section::make(__('Location'))->columns(3)->schema([
                TextInput::make('address')->label(__('Address'))->maxLength(255)->columnSpanFull()
                    ->placeholder(__('e.g. Al Dafniya, Kafr El Sheikh'))
                    ->helperText(__('Write the place, paste a Google Maps link or the coordinates, then press the search icon to fill the latitude and longitude.'))
                    ->suffixAction(FormAction::make('find_location')
                        ->icon('heroicon-o-magnifying-glass')
                        ->tooltip(__('Find location'))
                        ->action(function (?string $state, Set $set): void {
                            $location = app(PlaceGeocoder::class)->find((string) $state);

                            if ($location === null) {
                                Notification::make()->warning()->title(__('The place was not found. Enter the latitude and longitude yourself.'))->send();

                                return;
                            }

                            $set('latitude', $location['latitude']);
                            $set('longitude', $location['longitude']);
                            Notification::make()->success()->title(__('Location found'))->body($location['label'])->send();
                        })),
                TextInput::make('latitude')->label(__('Latitude'))->numeric()->required()->minValue(-90)->maxValue(90)->default(30.0444),
                TextInput::make('longitude')->label(__('Longitude'))->numeric()->required()->minValue(-180)->maxValue(180)->default(31.2357),
                TextInput::make('radius_meters')->label(__('Allowed radius (meters)'))->numeric()->required()->minValue(5)->maxValue(5000)->default(15),
            ]),
            static::adminAccountSection(),
        ]);
    }

    /**
     * The company admin's sign-in: a dashboard account that manages only this company's employees.
     * Its fields are not company columns; the create and edit pages hand them to CompanyAdminAccountService.
     */
    public static function adminAccountSection(): Section
    {
        $hasAccount = fn (?AttendanceSite $record): bool => $record?->adminUser()->exists() ?? false;

        return Section::make(__('Company admin account'))
            ->description(__('The company admin signs in to the dashboard with this username and password, and sees and manages only this company\'s employees.'))
            ->icon('heroicon-o-key')
            ->columns(2)
            ->visible(fn (): bool => Gate::allows('users.create'))
            ->schema([
                TextInput::make('admin_username')->label(__('Username'))
                    ->minLength(3)->maxLength(50)
                    ->regex('/^[A-Za-z0-9._-]+$/')
                    ->validationMessages(['regex' => __('Use English letters, numbers, dots, dashes or underscores only.')])
                    ->rule(fn (?AttendanceSite $record) => Rule::unique('users', 'username')->ignore($record?->adminUser()->value('id')))
                    ->required(fn (Get $get, ?AttendanceSite $record): bool => filled($get('admin_password')) || $hasAccount($record))
                    ->afterStateHydrated(fn (TextInput $component, ?AttendanceSite $record) => $component->state($record?->adminUser()->value('username')))
                    ->prefixIcon('heroicon-o-at-symbol')
                    ->extraInputAttributes(['dir' => 'ltr'])
                    ->autocomplete('off'),
                TextInput::make('admin_password')
                    ->label(fn (?AttendanceSite $record): string => $hasAccount($record) ? __('New password') : __('Password'))
                    ->helperText(fn (?AttendanceSite $record): string => $hasAccount($record)
                        ? __('Leave empty to keep the current password.')
                        : __('At least 8 characters with an uppercase letter and a number.'))
                    ->password()->revealable()
                    ->required(fn (Get $get, ?AttendanceSite $record): bool => filled($get('admin_username')) && ! $hasAccount($record))
                    ->minLength(8)->maxLength(100)
                    ->rule('regex:/[A-Z]/')->rule('regex:/[0-9]/')
                    ->validationMessages(['regex' => __('validation.password_rules')])
                    ->extraInputAttributes(['dir' => 'ltr'])
                    ->autocomplete('new-password'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make(AttendanceSite::localizedColumn('name'))->label(__('Name'))->searchable(['name_ar', 'name_en']),
                TextColumn::make('address')->label(__('Address'))->searchable()->limit(40)->toggleable(),
                TextColumn::make('radius_meters')->label(__('Radius'))->suffix(' '.__('m')),
                TextColumn::make('qr_mode')->label(__('QR mode'))->badge(),
                TextColumn::make('qr_version')->label(__('QR version'))->prefix('v'),
                TextColumn::make('employees_count')->label(__('Employees'))->counts('employees')->badge(),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->filters([TernaryFilter::make('is_active')->label(__('Active'))])
            ->headerActions([Exports::header(AttendanceSite::class, 'attendance-sites')])
            ->actions([
                ActionGroup::make([
                    Action::make('kiosk')->label(__('Open kiosk screen'))->icon('heroicon-o-tv')
                        ->url(fn (AttendanceSite $record): string => route('dashboard.sites.qr', $record), shouldOpenInNewTab: true),
                    Action::make('kiosk_link')->label(__('Tablet link (no login)'))->icon('heroicon-o-link')
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel(__('Close'))
                        ->form(fn (AttendanceSite $record): array => [
                            TextInput::make('link')->label(__('Signed kiosk link'))
                                ->default(URL::signedRoute('kiosk.show', ['site' => $record->uuid, 'v' => $record->qr_version]))
                                ->readOnly()
                                ->helperText(__('Open this link on the tablet at the door. Regenerating the secret disables it.')),
                        ]),
                    Action::make('static_png')->label(__('Download static QR (PNG)'))->icon('heroicon-o-photo')
                        ->url(fn (AttendanceSite $record): string => route('dashboard.sites.qr.png', $record)),
                    Action::make('static_pdf')->label(__('Print static QR (PDF)'))->icon('heroicon-o-printer')
                        ->url(fn (AttendanceSite $record): string => route('dashboard.sites.qr.pdf', $record)),
                    Action::make('regenerate')->label(__('Regenerate secret'))->icon('heroicon-o-arrow-path')->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription(__('Every printed QR code and kiosk link of this company will stop working.'))
                        ->visible(fn (AttendanceSite $record): bool => Gate::allows('update', $record))
                        ->action(function (AttendanceSite $record): void {
                            $record->regenerateSecret();
                            Notification::make()->success()->title(__('A new secret was generated.'))->send();
                        }),
                ])->label(__('QR'))->icon('heroicon-o-qr-code')->button()->color('gray'),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Tables\Actions\DeleteBulkAction::make(), Exports::bulk(AttendanceSite::class, 'attendance-sites')])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAttendanceSites::route('/'),
            'create' => Pages\CreateAttendanceSite::route('/create'),
            'edit' => Pages\EditAttendanceSite::route('/{record}/edit'),
        ];
    }
}

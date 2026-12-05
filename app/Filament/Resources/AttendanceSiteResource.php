<?php

namespace App\Filament\Resources;

use App\Enums\QrMode;
use App\Filament\Resources\AttendanceSiteResource\Pages;
use App\Filament\Support\Exports;
use App\Models\AttendanceSite;
use App\Models\Employee;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\URL;

/**
 * Attendance sites (spec 7.6): location + radius on a map, QR mode, kiosk screen,
 * printable static QR and secret regeneration.
 */
class AttendanceSiteResource extends BaseResource
{
    protected static ?string $model = AttendanceSite::class;

    protected static ?string $navigationIcon = 'heroicon-o-map-pin';

    protected static ?int $navigationSort = 23;

    protected static string $labelKey = 'Attendance site';

    protected static string $pluralLabelKey = 'Attendance sites';

    protected static ?string $groupKey = 'Organization';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make(__('Site'))->columns(2)->schema([
                TextInput::make('name_ar')->label(__('Name (Arabic)'))->required()->maxLength(150),
                TextInput::make('name_en')->label(__('Name (English)'))->required()->maxLength(150),
                Toggle::make('is_active')->label(__('Active'))->default(true),
                Select::make('timezone')->label(__('Timezone'))
                    ->options(fn (): array => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                    ->searchable()->default(config('app.timezone') === 'UTC' ? 'Africa/Cairo' : config('app.timezone'))->required(),
            ]),
            Section::make(__('Location'))->columns(3)->schema([
                TextInput::make('latitude')->label(__('Latitude'))->numeric()->required()->minValue(-90)->maxValue(90)->default(30.0444)->live(onBlur: true),
                TextInput::make('longitude')->label(__('Longitude'))->numeric()->required()->minValue(-180)->maxValue(180)->default(31.2357)->live(onBlur: true),
                TextInput::make('radius_meters')->label(__('Allowed radius (meters)'))->numeric()->required()->minValue(5)->maxValue(5000)->default(15)->live(onBlur: true),
                ViewField::make('map')->view('filament.forms.map-picker')->dehydrated(false)->columnSpanFull(),
            ]),
            Section::make(__('QR code'))->columns(2)->schema([
                Select::make('qr_mode')->label(__('QR mode'))->options(QrMode::options())->default(QrMode::Rotating->value)->required()->live(),
                TextInput::make('qr_rotation_seconds')->label(__('Rotation (seconds)'))->numeric()->minValue(10)->maxValue(3600)->default(30)
                    ->visible(fn (Get $get): bool => $get('qr_mode') !== QrMode::Static->value),
            ]),
            Section::make(__('Employees'))->schema([
                Select::make('employees')->label(__('Employees allowed at this site'))
                    ->helperText(__('Employees without any assigned site may use every active site.'))
                    ->relationship('employees', 'first_name')
                    ->getOptionLabelFromRecordUsing(fn (Employee $record): string => "{$record->full_name} · {$record->employee_code}")
                    ->multiple()->searchable(['first_name', 'last_name', 'employee_code'])->preload(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make(AttendanceSite::localizedColumn('name'))->label(__('Name'))->searchable(['name_ar', 'name_en'])->sortable(),
                TextColumn::make('radius_meters')->label(__('Radius'))->suffix(' '.__('m'))->sortable(),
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
                        ->modalDescription(__('Every printed QR code and kiosk link of this site will stop working.'))
                        ->visible(fn (AttendanceSite $record): bool => auth()->user()->can('update', $record))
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

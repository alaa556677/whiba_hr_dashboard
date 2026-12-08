<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AttendanceScanResource\Pages;
use App\Filament\Support\Exports;
use App\Filament\Support\Fields;
use App\Models\AttendanceScan;
use App\Models\AttendanceSite;
use App\Support\Settings;
use Filament\Infolists\Components\Grid;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Infolists\Infolist;
use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every scan attempt with its result, location and device (spec 7.7, audit).
 */
class AttendanceScanResource extends BaseResource
{
    protected static ?string $model = AttendanceScan::class;

    protected static ?string $navigationIcon = 'heroicon-o-qr-code';

    protected static ?int $navigationSort = 32;

    protected static string $labelKey = 'Scan';

    protected static string $pluralLabelKey = 'Scan log';

    protected static ?string $groupKey = 'Attendance';

    /**
     * @return array<string, string>
     */
    public static function resultOptions(): array
    {
        return [
            AttendanceScan::ResultAccepted => __('Accepted'),
            AttendanceScan::ResultIgnored => __('Ignored (duplicate)'),
            'invalid_code' => __('Invalid code'),
            'expired_code' => __('Expired code'),
            'fake_location' => __('Fake location'),
            'weak_location' => __('Weak location accuracy'),
            'outside_site' => __('Outside the site'),
            'site_not_allowed' => __('Site not allowed'),
            'already_checked_out' => __('Already checked out'),
        ];
    }

    public static function resultColor(string $result): string
    {
        return match ($result) {
            AttendanceScan::ResultAccepted => 'success',
            AttendanceScan::ResultIgnored => 'gray',
            'fake_location' => 'danger',
            default => 'warning',
        };
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Grid::make(3)->schema([
                TextEntry::make('employee.full_name')->label(__('Employee')),
                TextEntry::make('server_time')->label(__('Server time'))->dateTime('d/m/Y H:i:s', Settings::timezone()),
                TextEntry::make('client_time')->label(__('Device time')),
                TextEntry::make('result')->label(__('Result'))->badge()
                    ->formatStateUsing(fn (string $state): string => static::resultOptions()[$state] ?? $state)
                    ->color(fn (string $state): string => static::resultColor($state)),
                TextEntry::make('site.name')->label(__('Company')),
                TextEntry::make('distance_meters')->label(__('Distance'))->suffix(' '.__('m')),
                TextEntry::make('accuracy')->label(__('Accuracy'))->suffix(' '.__('m')),
                IconEntry::make('is_mocked')->label(__('Mocked location'))->boolean(),
                TextEntry::make('lat')->label(__('Coordinates'))->formatStateUsing(fn (AttendanceScan $record): string => "{$record->lat}, {$record->lng}"),
            ]),
            ViewEntry::make('map')->view('filament.infolists.scan-map')->columnSpanFull()
                ->visible(fn (AttendanceScan $record): bool => $record->lat !== null),
            KeyValueEntry::make('device_info')->label(__('Device'))->columnSpanFull()
                ->getStateUsing(fn (AttendanceScan $record): array => collect($record->device_info ?? [])->map(fn ($value) => is_scalar($value) ? (string) $value : json_encode($value))->all()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'site']))
            ->columns([
                TextColumn::make('server_time')->label(__('Time'))->dateTime('d/m/Y H:i:s', Settings::timezone())->sortable(),
                Fields::employeeColumn(),
                TextColumn::make('site.'.AttendanceSite::localizedColumn('name'))->label(__('Company')),
                TextColumn::make('result')->label(__('Result'))->badge()
                    ->formatStateUsing(fn (string $state): string => static::resultOptions()[$state] ?? $state)
                    ->color(fn (string $state): string => static::resultColor($state)),
                TextColumn::make('distance_meters')->label(__('Distance'))->suffix(' '.__('m'))->sortable(),
                TextColumn::make('accuracy')->label(__('Accuracy'))->suffix(' '.__('m'))->toggleable(),
                IconColumn::make('is_mocked')->label(__('Mocked'))->boolean()->trueColor('danger')->falseColor('gray'),
            ])
            ->defaultSort('server_time', 'desc')
            ->filters([
                SelectFilter::make('result')->label(__('Result'))->options(static::resultOptions())->multiple(),
                Fields::employeeFilter(),
                SelectFilter::make('site_id')->label(__('Company'))->options(fn (): array => AttendanceSite::query()->pluck(AttendanceSite::localizedColumn('name'), 'id')->all()),
                TernaryFilter::make('is_mocked')->label(__('Mocked location')),
                Filter::make('rejected')->label(__('Rejected only'))
                    ->query(fn (Builder $query) => $query->whereNotIn('result', [AttendanceScan::ResultAccepted, AttendanceScan::ResultIgnored])),
                Filter::make('today')->label(__('Today'))->query(fn (Builder $query) => $query->where('server_time', '>=', now(Settings::timezone())->startOfDay()->utc())),
            ])
            ->headerActions([Exports::header(AttendanceScan::class, 'scans')])
            ->actions([Tables\Actions\ViewAction::make()])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Exports::bulk(AttendanceScan::class, 'scans')])]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAttendanceScans::route('/')];
    }
}

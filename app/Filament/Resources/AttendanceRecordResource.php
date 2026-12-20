<?php

namespace App\Filament\Resources;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Filament\Resources\AttendanceRecordResource\Pages;
use App\Filament\Support\Exports;
use App\Filament\Support\Fields;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSite;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Form;
use Filament\Tables;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Attendance log (spec 7.7): one record per employee per day, filters, manual
 * punches with a required note, and the monthly sheet export.
 */
class AttendanceRecordResource extends BaseResource
{
    protected static ?string $model = AttendanceRecord::class;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?int $navigationSort = 31;

    protected static string $labelKey = 'Attendance record';

    protected static string $pluralLabelKey = 'Attendance log';

    protected static ?string $groupKey = 'Attendance';

    public static function form(Form $form): Form
    {
        return $form->schema([
            DateTimePicker::make('check_in_at')->label(__('Check in'))->seconds(false)->timezone(Settings::timezone()),
            DateTimePicker::make('check_out_at')->label(__('Check out'))->seconds(false)->timezone(Settings::timezone())->after('check_in_at'),
            Select::make('status')->label(__('Status'))->options(AttendanceStatus::options())
                ->helperText(__('Recalculated from the times unless it is leave, mission, holiday, weekend or absent.')),
            Select::make('leave_type_id')->label(__('Leave type'))->options(fn (): array => LeaveType::query()->pluck(LeaveType::localizedColumn(), 'id')->all()),
            Textarea::make('edit_note')->label(__('Reason for the change'))->required()->columnSpanFull(),
        ]);
    }

    /**
     * Save an admin edit: mark manual punches, append the note, recompute.
     *
     * @param  array<string, mixed>  $data
     */
    public static function saveEdit(AttendanceRecord $record, array $data): AttendanceRecord
    {
        $note = (string) ($data['edit_note'] ?? '');
        unset($data['edit_note']);

        $record->fill($data);

        if ($record->isDirty('check_in_at') && $record->check_in_at) {
            $record->check_in_method = AttendanceMethod::Manual;
        }

        if ($record->isDirty('check_out_at') && $record->check_out_at) {
            $record->check_out_method = AttendanceMethod::Manual;
        }

        $record->notes = trim(($record->notes ? $record->notes."\n" : '').$note);
        $record->edited_by = Auth::id();

        return app(AttendanceCalculator::class)->recompute($record);
    }

    /**
     * @return list<Column>
     */
    public static function columns(bool $withEmployee = true): array
    {
        $time = fn (string $column) => TextColumn::make($column)
            ->formatStateUsing(fn ($state, AttendanceRecord $record): string => $state ? CarbonImmutable::instance($state)->setTimezone($record->timezone())->format('H:i') : '—');

        return array_values(array_filter([
            TextColumn::make('date')->label(__('Date'))->date('l')->sortable()
                ->description(fn (AttendanceRecord $record): string => $record->date->format('d/m/Y')),
            $withEmployee ? Fields::employeeColumn()->sortable(false) : null,
            $time('check_in_at')->label(__('Check in'))
                ->description(fn (AttendanceRecord $record): ?string => $record->check_in_method?->label()),
            $time('check_out_at')->label(__('Check out'))
                ->description(fn (AttendanceRecord $record): ?string => $record->check_out_method?->label()),
            TextColumn::make('status')->label(__('Status'))->badge(),
            TextColumn::make('late_minutes')->label(__('Late (min)'))->color(fn (int $state): ?string => $state > 0 ? 'warning' : null),
            TextColumn::make('worked_minutes')->label(__('Worked'))->formatStateUsing(fn (int $state): string => sprintf('%d:%02d', intdiv($state, 60), $state % 60)),
            TextColumn::make('overtime_minutes')->label(__('Overtime (min)'))->toggleable(),
            TextColumn::make('checkInSite.'.AttendanceSite::localizedColumn('name'))->label(__('Company'))->toggleable(),
            TextColumn::make('notes')->label(__('Notes'))->limit(40)->tooltip(fn (AttendanceRecord $record): ?string => $record->notes)->toggleable(isToggledHiddenByDefault: true),
        ]));
    }

    /**
     * @return list<BaseFilter>
     */
    public static function filters(bool $withEmployee = true): array
    {
        return array_values(array_filter([
            Filter::make('date_range')->form([
                DatePicker::make('from')->label(__('From'))->default(fn (): string => now(Settings::timezone())->startOfMonth()->toDateString()),
                DatePicker::make('until')->label(__('Until'))->default(fn (): string => now(Settings::timezone())->toDateString()),
            ])
                ->indicateUsing(fn (array $data): array => array_values(array_filter([
                    filled($data['from'] ?? null) ? __('From').' '.CarbonImmutable::parse($data['from'])->format('d/m/Y') : null,
                    filled($data['until'] ?? null) ? __('Until').' '.CarbonImmutable::parse($data['until'])->format('d/m/Y') : null,
                ])))->query(fn (Builder $query, array $data) => $query
                ->when($data['from'] ?? null, fn ($query, $date) => $query->whereDate('date', '>=', $date))
                ->when($data['until'] ?? null, fn ($query, $date) => $query->whereDate('date', '<=', $date)))
                ->columns(2),
            SelectFilter::make('status')->label(__('Status'))->options(AttendanceStatus::options())->multiple(),
            $withEmployee ? Fields::employeeFilter() : null,
            $withEmployee ? Fields::departmentFilter() : null,
            SelectFilter::make('check_in_site_id')->label(__('Company'))->options(fn (): array => AttendanceSite::query()->pluck(AttendanceSite::localizedColumn('name'), 'id')->all()),
            Filter::make('manual')->label(__('Manual entries only'))->query(fn (Builder $query) => $query->where(fn ($query) => $query->where('check_in_method', AttendanceMethod::Manual)->orWhere('check_out_method', AttendanceMethod::Manual))),
        ]));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'checkInSite']))
            ->columns(static::columns())
            ->filters(static::filters())
            ->filtersFormColumns(3)
            ->defaultSort('date', 'desc')
            ->headerActions([Exports::header(AttendanceRecord::class, 'attendance')])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->using(fn (AttendanceRecord $record, array $data): AttendanceRecord => static::saveEdit($record, $data)),
            ])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Exports::bulk(AttendanceRecord::class, 'attendance')])]);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = User::current();

        if ($user && $user->isTeamScoped() && $user->employee_id) {
            $query->whereHas('employee', fn (Builder $query) => $query->where('manager_id', $user->employee_id));
        }

        return $query;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAttendanceRecords::route('/')];
    }
}

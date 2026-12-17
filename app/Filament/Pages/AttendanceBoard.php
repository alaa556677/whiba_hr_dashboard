<?php

namespace App\Filament\Pages;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PublicHoliday;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Live attendance board (spec 7.7): today's status of every active employee,
 * refreshed every 30 seconds.
 */
class AttendanceBoard extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-presentation-chart-bar';

    protected static ?int $navigationSort = 30;

    protected static string $view = 'filament.pages.attendance-board';

    public ?string $date = null;

    public ?string $departmentId = null;

    public string $filter = 'all';

    public static function getNavigationGroup(): ?string
    {
        return __('Attendance');
    }

    public static function getNavigationLabel(): string
    {
        return __('Attendance board');
    }

    public function getTitle(): string
    {
        return __('Attendance board');
    }

    public static function canAccess(): bool
    {
        return Gate::allows('attendance.view') ?? false;
    }

    public function mount(): void
    {
        $this->date = CarbonImmutable::now(Settings::timezone())->toDateString();
    }

    /**
     * @return array{rows: Collection<int, array<string, mixed>>, counts: array<string, int>, isHoliday: bool}
     */
    public function getBoardProperty(): array
    {
        $timezone = Settings::timezone();
        $date = CarbonImmutable::parse($this->date ?: 'today', $timezone);
        $now = CarbonImmutable::now($timezone);
        $user = User::current();

        $employees = Employee::query()
            ->active()
            ->with(['department', 'jobTitle', 'shift'])
            ->when($this->departmentId, fn ($query, $id) => $query->where('department_id', $id))
            ->when($user->isTeamScoped() && $user->employee_id, fn ($query) => $query->where('manager_id', $user->employee_id))
            ->orderBy('first_name')
            ->get();

        $records = AttendanceRecord::query()
            ->with('checkInSite')
            ->whereDate('date', $date->toDateString())
            ->whereIn('employee_id', $employees->modelKeys())
            ->get()
            ->keyBy('employee_id');

        $isHoliday = PublicHoliday::isHoliday($date->toDateString());

        $rows = $employees->map(function (Employee $employee) use ($records, $date, $now, $isHoliday): array {
            $record = $records->get($employee->id);
            $isWorkDay = $employee->shift ? $employee->shift->isWorkDay($date->dayOfWeek) : in_array($date->dayOfWeek, Settings::workDays(), true);

            $state = match (true) {
                $record?->status === AttendanceStatus::OnLeave => 'on_leave',
                $record?->status === AttendanceStatus::Mission => 'mission',
                $record?->check_out_at !== null => 'left',
                $record?->check_in_at !== null => $record->late_minutes > 0 ? 'late' : 'present',
                $record?->status === AttendanceStatus::Absent => 'absent',
                $isHoliday || ! $isWorkDay => 'off',
                default => 'not_in',
            };

            if ($state === 'not_in' && $employee->shift && $date->isSameDay($now)) {
                [$start] = app(AttendanceCalculator::class)->shiftBounds($employee->shift, $date);
                $state = $now->greaterThan($start->addMinutes($employee->shift->grace_minutes)) ? 'not_in_late' : 'not_in';
            }

            $tz = $record?->timezone() ?? Settings::timezone();

            return [
                'employee' => $employee,
                'state' => $state,
                'check_in' => $record?->check_in_at ? CarbonImmutable::instance($record->check_in_at)->setTimezone($tz)->format('H:i') : null,
                'check_out' => $record?->check_out_at ? CarbonImmutable::instance($record->check_out_at)->setTimezone($tz)->format('H:i') : null,
                'late' => $record?->late_minutes ?? 0,
                'site' => $record?->checkInSite?->name,
            ];
        });

        $counts = $rows->countBy('state')->all();

        return [
            'rows' => $this->filter === 'all' ? $rows : $rows->filter(fn (array $row): bool => str_starts_with($row['state'], $this->filter))->values(),
            'counts' => [
                'total' => $rows->count(),
                'present' => ($counts['present'] ?? 0) + ($counts['late'] ?? 0) + ($counts['left'] ?? 0),
                'late' => $counts['late'] ?? 0,
                'not_in' => ($counts['not_in'] ?? 0) + ($counts['not_in_late'] ?? 0),
                'absent' => $counts['absent'] ?? 0,
                'on_leave' => ($counts['on_leave'] ?? 0) + ($counts['mission'] ?? 0),
            ],
            'isHoliday' => $isHoliday,
        ];
    }

    /**
     * @return array<int|string, string>
     */
    public function getDepartmentsProperty(): array
    {
        return Department::query()->pluck(Department::localizedColumn(), 'id')->all();
    }

    /**
     * @return array<string, array{0: string, 1: string}> state => [label, css class]
     */
    public static function states(): array
    {
        return [
            'present' => [__('Present'), 'whiba-badge-success'],
            'late' => [__('Late'), 'whiba-badge-warning'],
            'left' => [__('Checked out'), 'whiba-badge-info'],
            'not_in' => [__('Not in yet'), 'whiba-badge-gray'],
            'not_in_late' => [__('Not in (late)'), 'whiba-badge-danger'],
            'absent' => [__('Absent'), 'whiba-badge-danger'],
            'on_leave' => [__('On leave'), 'whiba-badge-info'],
            'mission' => [__('Mission'), 'whiba-badge-info'],
            'off' => [__('Day off'), 'whiba-badge-gray'],
        ];
    }
}

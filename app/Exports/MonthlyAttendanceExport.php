<?php

namespace App\Exports;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Monthly attendance sheet (spec 7.7): one row per employee, one column per day
 * with a short status code, then the month's totals.
 */
class MonthlyAttendanceExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    private CarbonImmutable $month;

    public function __construct(int $year, int $month, private ?int $departmentId = null)
    {
        $this->month = CarbonImmutable::create($year, $month, 1);
    }

    public function title(): string
    {
        return $this->month->format('Y-m');
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        $days = collect(range(1, $this->month->daysInMonth))->map(fn (int $day): string => (string) $day)->all();

        return [
            __('Code'), __('Employee'), __('Department'),
            ...$days,
            __('Present'), __('Late'), __('Absent'), __('On leave'), __('Late minutes'), __('Overtime hours'),
        ];
    }

    /**
     * @return list<list<string|int|float>>
     */
    public function array(): array
    {
        $records = AttendanceRecord::query()
            ->whereBetween('date', [$this->month->toDateString(), $this->month->endOfMonth()->toDateString().' 23:59:59'])
            ->get()
            ->groupBy('employee_id');

        return Employee::query()
            ->with('department')
            ->when($this->departmentId, fn ($query, $id) => $query->where('department_id', $id))
            ->orderBy('employee_code')
            ->get()
            ->map(function (Employee $employee) use ($records): array {
                $days = ($records[$employee->id] ?? collect())->keyBy(fn (AttendanceRecord $record): int => (int) $record->date->format('j'));

                $row = [$employee->employee_code, $employee->full_name, (string) $employee->department?->translated('name')];

                foreach (range(1, $this->month->daysInMonth) as $day) {
                    $row[] = $days->has($day) ? self::code($days[$day]->status) : '';
                }

                $count = fn (AttendanceStatus ...$statuses): int => $days->filter(fn (AttendanceRecord $record): bool => in_array($record->status, $statuses, true))->count();

                return [
                    ...$row,
                    $count(AttendanceStatus::Regular, AttendanceStatus::Late, AttendanceStatus::Mission),
                    $count(AttendanceStatus::Late),
                    $count(AttendanceStatus::Absent),
                    $count(AttendanceStatus::OnLeave),
                    (int) $days->sum('late_minutes'),
                    round($days->sum('overtime_minutes') / 60, 2),
                ];
            })
            ->all();
    }

    public static function code(AttendanceStatus $status): string
    {
        return match ($status) {
            AttendanceStatus::Regular => 'P',
            AttendanceStatus::Late => 'L',
            AttendanceStatus::Absent => 'A',
            AttendanceStatus::OnLeave => 'V',
            AttendanceStatus::Holiday => 'H',
            AttendanceStatus::Mission => 'M',
            AttendanceStatus::Weekend => 'W',
            AttendanceStatus::NoRecord => '-',
        };
    }
}

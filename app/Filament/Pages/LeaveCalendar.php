<?php

namespace App\Filament\Pages;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\PublicHoliday;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;

/**
 * Team leave calendar (spec 7.9): approved and pending leaves per employee for a month.
 */
class LeaveCalendar extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-calendar';

    protected static ?int $navigationSort = 52;

    protected static string $view = 'filament.pages.leave-calendar';

    public string $month = '';

    public ?string $departmentId = null;

    public static function getNavigationGroup(): ?string
    {
        return __('Leaves');
    }

    public static function getNavigationLabel(): string
    {
        return __('Leave calendar');
    }

    public function getTitle(): string
    {
        return __('Leave calendar');
    }

    public static function canAccess(): bool
    {
        return Gate::allows('leave_balances.view') ?? false;
    }

    public function mount(): void
    {
        $this->month = now()->format('Y-m');
    }

    public function previousMonth(): void
    {
        $this->month = CarbonImmutable::parse($this->month.'-01')->subMonth()->format('Y-m');
    }

    public function nextMonth(): void
    {
        $this->month = CarbonImmutable::parse($this->month.'-01')->addMonth()->format('Y-m');
    }

    /**
     * @return array<string, mixed>
     */
    public function getCalendarProperty(): array
    {
        $start = CarbonImmutable::parse(($this->month ?: now()->format('Y-m')).'-01');
        $end = $start->endOfMonth();
        $user = User::current();
        $days = collect(range(1, $start->daysInMonth))->map(fn (int $day): CarbonImmutable => $start->setDay($day));

        $requests = EmployeeRequest::query()
            ->where('type', RequestType::Leave)
            ->whereIn('status', [RequestStatus::Approved, RequestStatus::Pending])
            ->get()
            ->filter(fn (EmployeeRequest $request): bool => $request->payloadValue('from_date') <= $end->toDateString()
                && $request->payloadValue('to_date') >= $start->toDateString())
            ->groupBy('employee_id');

        $employees = Employee::query()
            ->active()
            ->when($this->departmentId, fn ($query, $id) => $query->where('department_id', $id))
            ->when($user->isTeamScoped() && $user->employee_id, fn ($query) => $query->where('manager_id', $user->employee_id))
            ->orderBy('first_name')
            ->get();

        $holidays = PublicHoliday::query()
            ->whereBetween('date', [$start->toDateString(), $end->toDateString().' 23:59:59'])
            ->get()
            ->keyBy(fn (PublicHoliday $holiday): string => $holiday->date->toDateString());

        $rows = $employees->map(function (Employee $employee) use ($requests, $days): array {
            $cells = [];

            foreach ($days as $day) {
                $date = $day->toDateString();
                $leave = ($requests[$employee->id] ?? collect())->first(fn (EmployeeRequest $request): bool => $request->payloadValue('from_date') <= $date && $request->payloadValue('to_date') >= $date);
                $cells[$date] = $leave ? [
                    'code' => mb_substr((string) $leave->payloadValue('leave_type_name_'.(app()->getLocale() === 'en' ? 'en' : 'ar'), '•'), 0, 1),
                    'title' => $leave->title.' · '.$leave->status->label(),
                    'pending' => $leave->status === RequestStatus::Pending,
                ] : null;
            }

            return ['employee' => $employee, 'cells' => $cells, 'count' => count(array_filter($cells))];
        });

        return [
            'label' => $start->locale(app()->getLocale())->translatedFormat('F Y'),
            'days' => $days,
            'rows' => $rows,
            'holidays' => $holidays,
            'workDays' => Settings::workDays(),
        ];
    }

    /**
     * @return array<int|string, string>
     */
    public function getDepartmentsProperty(): array
    {
        return Department::query()->pluck(Department::localizedColumn(), 'id')->all();
    }
}

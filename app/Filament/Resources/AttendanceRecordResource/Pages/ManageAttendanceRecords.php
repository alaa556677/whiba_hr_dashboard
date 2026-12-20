<?php

namespace App\Filament\Resources\AttendanceRecordResource\Pages;

use App\Exports\MonthlyAttendanceExport;
use App\Filament\Resources\AttendanceRecordResource;
use App\Filament\Support\Fields;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Services\Attendance\ManualPunchService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ManageAttendanceRecords extends ManageRecords
{
    protected static string $resource = AttendanceRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('monthly_sheet')
                ->label(__('Export monthly sheet to Excel'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn (): bool => Gate::allows('export', AttendanceRecord::class))
                ->form([
                    TextInput::make('year')->label(__('Year'))->numeric()->default(now()->year)->required(),
                    Select::make('month')->label(__('Month'))->required()->default(now()->month)
                        ->options(collect(range(1, 12))->mapWithKeys(fn (int $month): array => [$month => CarbonImmutable::create(2026, $month)->locale(app()->getLocale())->translatedFormat('F')])->all()),
                    Select::make('department_id')->label(__('Department'))->options(fn (): array => Department::query()->pluck(Department::localizedColumn(), 'id')->all()),
                ])
                ->action(fn (array $data): BinaryFileResponse => Excel::download(
                    new MonthlyAttendanceExport((int) $data['year'], (int) $data['month'], $data['department_id'] ? (int) $data['department_id'] : null),
                    sprintf('attendance-%d-%02d.xlsx', $data['year'], $data['month']),
                )),
            Action::make('manual_punch')
                ->label(__('Manual punch'))
                ->icon('heroicon-o-hand-raised')
                ->visible(fn (): bool => Gate::allows('create', AttendanceRecord::class))
                ->form([
                    Fields::employeePicker()->required(),
                    DatePicker::make('date')->label(__('Date'))->default(now())->maxDate(now()->addDay())->required(),
                    TimePicker::make('check_in')->label(__('Check in'))->seconds(false),
                    TimePicker::make('check_out')->label(__('Check out'))->seconds(false),
                    Textarea::make('note')->label(__('Note'))->required(),
                ])
                ->action(function (array $data): void {
                    if (blank($data['check_in']) && blank($data['check_out'])) {
                        Notification::make()->danger()->title(__('Enter a check-in or check-out time.'))->send();

                        return;
                    }

                    app(ManualPunchService::class)->punch(
                        Employee::query()->findOrFail($data['employee_id']),
                        CarbonImmutable::parse($data['date']),
                        $data['check_in'] ? substr($data['check_in'], 0, 5) : null,
                        $data['check_out'] ? substr($data['check_out'], 0, 5) : null,
                        $data['note'],
                        User::current(),
                    );

                    Notification::make()->success()->title(__('Attendance saved'))->send();
                }),
        ];
    }
}

<?php

namespace App\Services\Payroll;

use App\Enums\IncentiveType;
use App\Enums\NotificationCategory;
use App\Models\Employee;
use App\Models\Incentive;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Incentives and bonuses (spec 7.11): bulk add, approve, notify the employee.
 */
class IncentiveService
{
    public function __construct(private NotificationService $notifications) {}

    /**
     * @param  list<int>  $employeeIds
     * @return Collection<int, Incentive>
     */
    public function bulkAdd(array $employeeIds, IncentiveType $type, string $titleAr, string $titleEn, float $amount, CarbonImmutable $month, User $user, bool $approve = false): Collection
    {
        return DB::transaction(function () use ($employeeIds, $type, $titleAr, $titleEn, $amount, $month, $user, $approve): Collection {
            return Employee::query()->whereKey($employeeIds)->get()->map(function (Employee $employee) use ($type, $titleAr, $titleEn, $amount, $month, $user, $approve): Incentive {
                $incentive = Incentive::query()->create([
                    'employee_id' => $employee->id,
                    'type' => $type,
                    'title_ar' => $titleAr,
                    'title_en' => $titleEn,
                    'amount' => $amount,
                    'month' => $month->startOfMonth()->toDateString(),
                    'created_by' => $user->id,
                ]);

                if ($approve) {
                    $this->approve($incentive, $user);
                }

                return $incentive;
            });
        });
    }

    public function approve(Incentive $incentive, User $user): Incentive
    {
        if ($incentive->isApproved()) {
            return $incentive;
        }

        $incentive->forceFill([
            'approved_by' => $user->id,
            'approved_by_name' => $user->name,
            'approved_at' => now(),
        ])->save();

        $month = CarbonImmutable::parse($incentive->month);

        $this->notifications->notify($incentive->employee, NotificationCategory::Pay, 'bonus_added', [
            'title' => ['ar' => $incentive->title_ar, 'en' => $incentive->title_en],
            'amount' => number_format((float) $incentive->amount, 2),
            'currency' => Settings::currency(),
            'month' => [
                'ar' => $month->locale('ar')->translatedFormat('F Y'),
                'en' => $month->locale('en')->translatedFormat('F Y'),
            ],
        ], ['incentive_id' => $incentive->id]);

        return $incentive;
    }
}

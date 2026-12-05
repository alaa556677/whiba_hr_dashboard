<?php

namespace App\Jobs;

use App\Models\Employee;
use App\Models\EmployeeNotification;
use App\Services\Notifications\FcmClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pushes an app notification by FCM to its employee (or to every employee for a broadcast),
 * in each employee's language, when they have notifications enabled.
 */
class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public int $notificationId) {}

    public function handle(FcmClient $fcm): void
    {
        $notification = EmployeeNotification::query()->find($this->notificationId);

        if ($notification === null || ! $fcm->isConfigured()) {
            return;
        }

        Employee::query()
            ->active()
            ->where('notifications_enabled', true)
            ->whereNotNull('fcm_token')
            ->when($notification->employee_id !== null, fn (Builder $query) => $query->whereKey($notification->employee_id))
            ->each(function (Employee $employee) use ($fcm, $notification): void {
                $fcm->send(
                    (string) $employee->fcm_token,
                    (string) $notification->translated('title', $employee->language),
                    $notification->translated('body', $employee->language),
                    ['notification_id' => (string) $notification->id, 'category' => $notification->category->value] + array_map('strval', array_filter((array) $notification->data, 'is_scalar')),
                );
            });
    }
}

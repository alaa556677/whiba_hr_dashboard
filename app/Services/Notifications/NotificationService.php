<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCategory;
use App\Jobs\SendPushNotification;
use App\Models\Employee;
use App\Models\EmployeeNotification;
use Illuminate\Support\Str;

/**
 * Creates the app notifications (stored in both languages) and queues the FCM push.
 */
class NotificationService
{
    /**
     * Send a notification whose texts come from lang/{ar,en}/notifications.php "{key}.title" / "{key}.body".
     *
     * @param  array<string, mixed>  $replace
     * @param  array<string, mixed>  $data
     */
    public function notify(Employee $employee, NotificationCategory $category, string $key, array $replace = [], array $data = []): EmployeeNotification
    {
        return $this->send($employee, $category, [
            'title_ar' => __("notifications.{$key}.title", $this->localizeReplace($replace, 'ar'), 'ar'),
            'title_en' => __("notifications.{$key}.title", $this->localizeReplace($replace, 'en'), 'en'),
            'body_ar' => __("notifications.{$key}.body", $this->localizeReplace($replace, 'ar'), 'ar'),
            'body_en' => __("notifications.{$key}.body", $this->localizeReplace($replace, 'en'), 'en'),
        ], $data + ['type' => $key]);
    }

    /**
     * @param  array{title_ar: string, title_en: string, body_ar?: string|null, body_en?: string|null}  $texts
     * @param  array<string, mixed>  $data
     */
    public function send(?Employee $employee, NotificationCategory $category, array $texts, array $data = [], ?int $sentBy = null, ?string $batch = null): EmployeeNotification
    {
        $notification = EmployeeNotification::query()->create([
            'employee_id' => $employee?->id,
            'category' => $category,
            'title_ar' => $texts['title_ar'],
            'title_en' => $texts['title_en'],
            'body_ar' => $texts['body_ar'] ?? null,
            'body_en' => $texts['body_en'] ?? null,
            'data' => $data ?: null,
            'sent_by' => $sentBy,
            'batch' => $batch,
        ]);

        SendPushNotification::dispatch($notification->id)->afterCommit();

        return $notification;
    }

    /**
     * Admin notification to everyone, the employees of one company, one department of a company,
     * or one employee (spec 7.15).
     *
     * @param  'all'|'company'|'department'|'employee'  $audience
     * @param  array{company_id?: int|string|null, department_id?: int|string|null, employee_id?: int|string|null}  $target
     * @param  array{title_ar: string, title_en: string, body_ar?: string|null, body_en?: string|null}  $texts
     * @return int Number of employees it reaches (0 when the chosen company or department has no active employees)
     */
    public function sendToAudience(string $audience, array $target, NotificationCategory $category, array $texts, ?int $sentBy): int
    {
        $batch = (string) Str::uuid();

        if ($audience === 'all') {
            $this->send(null, $category, $texts, [], $sentBy, $batch);

            return Employee::query()->active()->count();
        }

        $employees = match ($audience) {
            'company' => Employee::query()->active()
                ->where('attendance_site_id', $target['company_id'] ?? null)
                ->get(),
            'department' => Employee::query()->active()
                ->where('attendance_site_id', $target['company_id'] ?? null)
                ->where('department_id', $target['department_id'] ?? null)
                ->get(),
            default => Employee::query()->whereKey($target['employee_id'] ?? null)->get(),
        };

        foreach ($employees as $employee) {
            $this->send($employee, $category, $texts, [], $sentBy, $batch);
        }

        return $employees->count();
    }

    /**
     * Replacement values may be given per language: ['name' => ['ar' => '…', 'en' => '…']].
     *
     * @param  array<string, mixed>  $replace
     * @return array<string, string>
     */
    private function localizeReplace(array $replace, string $locale): array
    {
        return array_map(
            fn (mixed $value): string => is_array($value) ? (string) ($value[$locale] ?? reset($value)) : (string) $value,
            $replace,
        );
    }
}

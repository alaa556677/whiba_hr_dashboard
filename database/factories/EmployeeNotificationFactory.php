<?php

namespace Database\Factories;

use App\Enums\NotificationCategory;
use App\Models\Employee;
use App\Models\EmployeeNotification;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeNotification>
 */
class EmployeeNotificationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'category' => NotificationCategory::General,
            'title_ar' => 'إشعار',
            'title_en' => 'Notice',
            'body_ar' => 'نص الإشعار',
            'body_en' => 'Notice text',
        ];
    }
}

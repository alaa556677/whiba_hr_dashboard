<?php

namespace Database\Factories;

use App\Models\AttendanceScan;
use App\Models\AttendanceSite;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceScan>
 */
class AttendanceScanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'site_id' => AttendanceSite::factory(),
            'server_time' => now(),
            'lat' => 30.0444,
            'lng' => 31.2357,
            'accuracy' => 10,
            'is_mocked' => false,
            'result' => 'accepted',
        ];
    }
}

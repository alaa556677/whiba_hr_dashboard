<?php

namespace Database\Factories;

use App\Enums\RequestStatus;
use App\Enums\RequestStepName;
use App\Enums\RequestType;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeRequest>
 */
class EmployeeRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'type' => RequestType::Complaint,
            'status' => RequestStatus::Pending,
            'title' => fake()->sentence(3),
            'summary' => fake()->sentence(),
            'payload' => ['kind' => 'complaint', 'title' => 'Test', 'details' => 'Details'],
            'is_confidential' => false,
            'current_step' => RequestStepName::Hr,
        ];
    }
}

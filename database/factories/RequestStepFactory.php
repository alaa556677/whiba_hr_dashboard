<?php

namespace Database\Factories;

use App\Enums\RequestStepName;
use App\Enums\StepStatus;
use App\Models\EmployeeRequest;
use App\Models\RequestStep;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RequestStep>
 */
class RequestStepFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'request_id' => EmployeeRequest::factory(),
            'step' => RequestStepName::Hr,
            'sort' => 0,
            'status' => StepStatus::Pending,
        ];
    }
}

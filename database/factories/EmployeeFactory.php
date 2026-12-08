<?php

namespace Database\Factories;

use App\Enums\EmployeeStatus;
use App\Enums\PaymentMethod;
use App\Models\AttendanceSite;
use App\Models\Employee;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_code' => 'EMP-'.fake()->unique()->numerify('#####'),
            'username' => fake()->unique()->bothify('user.#####??'),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+2010'.fake()->unique()->numerify('########'),
            'password' => static::$password ??= Hash::make('Password1!'),
            'must_change_password' => false,
            'hire_date' => now()->subYears(2)->toDateString(),
            'status' => EmployeeStatus::Active,
            'basic_salary' => 10000,
            'allowances' => [],
            'payment_method' => PaymentMethod::BankTransfer,
            'bank_name' => 'CIB',
            'bank_account_last4' => fake()->numerify('####'),
            'national_id' => fake()->numerify('29##########'),
            'insured_wage' => 4000,
            'language' => 'ar',
            'notifications_enabled' => true,
        ];
    }

    protected static ?string $password = null;

    public function withShift(): static
    {
        return $this->state(fn (): array => ['shift_id' => Shift::factory()]);
    }

    /**
     * Assigned to a company (attendance site) whose QR code they may scan.
     */
    public function withCompany(?AttendanceSite $company = null): static
    {
        return $this->state(fn (): array => ['attendance_site_id' => $company ?? AttendanceSite::factory()]);
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => ['status' => EmployeeStatus::Suspended]);
    }

    public function mustChangePassword(): static
    {
        return $this->state(fn (): array => ['must_change_password' => true]);
    }
}

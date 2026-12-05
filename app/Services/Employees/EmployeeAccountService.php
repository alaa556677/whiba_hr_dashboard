<?php

namespace App\Services\Employees;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Services\Notifications\SmsSender;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Account actions admins take on employees (spec 2 and 7.2).
 */
class EmployeeAccountService
{
    public function __construct(private SmsSender $sms) {}

    /**
     * A readable temporary password that meets the API password rules.
     */
    public function temporaryPassword(): string
    {
        return Str::upper(Str::random(1)).Str::lower(Str::random(5)).random_int(10, 99).'!';
    }

    /**
     * Set a temporary password (typed or generated), require a change at next login,
     * log out every device and optionally send it by SMS and/or email.
     */
    public function resetPassword(Employee $employee, ?string $password = null, bool $sendSms = false, bool $sendEmail = false): string
    {
        $password = filled($password) ? $password : $this->temporaryPassword();

        $employee->forceFill(['password' => $password, 'must_change_password' => true])->save();
        $employee->revokeAllTokens();

        $this->sendCredentials($employee, $password, $sendSms, $sendEmail);

        return $password;
    }

    public function sendCredentials(Employee $employee, string $password, bool $sendSms, bool $sendEmail): void
    {
        $message = __('backoffice.employees.credentials_message', [
            'name' => $employee->first_name,
            'login' => $employee->phone ?? $employee->email,
            'password' => $password,
        ], $employee->language);

        if ($sendSms && $employee->phone) {
            $this->sms->send($employee->phone, $message);
        }

        if ($sendEmail && $employee->email) {
            Mail::raw($message, fn ($mail) => $mail->to($employee->email)->subject(config('app.name')));
        }
    }

    public function suspend(Employee $employee): void
    {
        $employee->forceFill(['status' => EmployeeStatus::Suspended])->save();
        $employee->revokeAllTokens();
    }

    public function reactivate(Employee $employee): void
    {
        $employee->forceFill(['status' => EmployeeStatus::Active])->save();
    }

    public function logoutAllDevices(Employee $employee): int
    {
        return $employee->tokens()->delete();
    }
}

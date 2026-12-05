<?php

namespace App\Services\Auth;

use App\Exceptions\ApiException;
use App\Models\Employee;
use App\Models\OtpCode;
use App\Services\Notifications\SmsSender;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * One-time codes for OTP login and password reset.
 */
class OtpService
{
    public function __construct(private SmsSender $sms) {}

    /**
     * Find an employee by username, email or phone.
     */
    public function findByLogin(string $login): ?Employee
    {
        $login = mb_strtolower(trim($login));

        if ($login === '') {
            return null;
        }

        return Employee::query()
            ->where(fn ($query) => $query
                ->where('username', $login)
                ->orWhere('email', $login)
                ->when($this->normalizePhone($login) !== '', fn ($query) => $query->orWhere('phone', $this->normalizePhone($login))))
            ->first();
    }

    public function normalizePhone(string $phone): string
    {
        return preg_replace('/[^\d+]/', '', $phone) ?? $phone;
    }

    /**
     * Create a code, invalidate the previous ones, and send it by SMS (phone) or email.
     */
    public function send(Employee $employee, string $purpose, string $channel): void
    {
        $code = (string) random_int(10 ** (config('hr.otp.length') - 1), 10 ** config('hr.otp.length') - 1);

        OtpCode::query()
            ->where('employee_id', $employee->id)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        OtpCode::query()->create([
            'employee_id' => $employee->id,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(config('hr.otp.ttl_minutes')),
        ]);

        $message = __('auth.otp_message', ['code' => $code, 'minutes' => config('hr.otp.ttl_minutes')], $employee->language);

        if ($channel === 'email' && $employee->email) {
            Mail::raw($message, fn ($mail) => $mail->to($employee->email)->subject(config('app.name')));

            return;
        }

        if ($employee->phone) {
            $this->sms->send($employee->phone, $message);
        }
    }

    /**
     * @throws ApiException invalid_otp
     */
    public function verify(Employee $employee, string $purpose, string $code): OtpCode
    {
        $otp = OtpCode::query()
            ->where('employee_id', $employee->id)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->whereNull('verified_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if ($otp === null || $otp->attempts >= config('hr.otp.max_attempts')) {
            throw new ApiException('invalid_otp');
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');

            throw new ApiException('invalid_otp');
        }

        $otp->forceFill(['verified_at' => now()])->save();

        return $otp;
    }

    /**
     * After a verified reset code: a short-lived token the app sends with the new password.
     */
    public function issueResetToken(OtpCode $otp): string
    {
        $token = Str::random(64);

        $otp->forceFill([
            'reset_token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes(config('hr.otp.reset_token_ttl_minutes')),
        ])->save();

        return $token;
    }

    /**
     * @throws ApiException invalid_reset_token
     */
    public function consumeResetToken(string $token): Employee
    {
        $otp = OtpCode::query()
            ->with('employee')
            ->where('purpose', OtpCode::PurposeReset)
            ->where('reset_token_hash', hash('sha256', $token))
            ->whereNotNull('verified_at')
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->first();

        if ($otp === null || $otp->employee === null) {
            throw new ApiException('invalid_reset_token');
        }

        $otp->forceFill(['consumed_at' => now()])->save();

        return $otp->employee;
    }
}

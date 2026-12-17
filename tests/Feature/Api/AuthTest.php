<?php

use App\Models\Employee;
use App\Models\OtpCode;
use App\Support\Settings;
use Illuminate\Support\Facades\Hash;

function otpFor(Employee $employee, string $purpose, string $code = '123456'): OtpCode
{
    return OtpCode::query()->create([
        'employee_id' => $employee->id,
        'purpose' => $purpose,
        'code_hash' => Hash::make($code),
        'expires_at' => now()->addMinutes(5),
    ]);
}

describe('login', function () {
    it('returns a bearer token for a phone and password', function () {
        $employee = Employee::factory()->create(['phone' => '+201000000001', 'password' => 'Secret123']);

        $this->postJson('/api/v1/auth/login', ['login' => '+20 100 000 0001', 'password' => 'Secret123', 'device_name' => 'Pixel'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.employee.id', $employee->id);

        expect($employee->tokens()->count())->toBe(1);
    });

    it('accepts the email as login', function () {
        Employee::factory()->create(['email' => 'ahmed@whiba.test', 'password' => 'Secret123']);

        $this->postJson('/api/v1/auth/login', ['login' => 'AHMED@whiba.test', 'password' => 'Secret123', 'device_name' => 'Pixel'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['token', 'must_change_password']]);
    });

    it('accepts the username set by the admin, in any case', function () {
        $employee = Employee::factory()->create(['username' => 'Ahmed.Mahmoud', 'password' => 'Secret123']);

        expect($employee->username)->toBe('ahmed.mahmoud');

        $this->postJson('/api/v1/auth/login', ['login' => ' AHMED.mahmoud ', 'password' => 'Secret123', 'device_name' => 'Pixel'])
            ->assertOk()
            ->assertJsonPath('data.employee.username', 'ahmed.mahmoud');
    });

    it('returns 401 invalid_credentials for a wrong password', function () {
        Employee::factory()->create(['phone' => '+201000000001', 'password' => 'Secret123']);

        $this->postJson('/api/v1/auth/login', ['login' => '+201000000001', 'password' => 'wrong', 'device_name' => 'Pixel'])
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'invalid_credentials');
    });

    it('returns 403 account_suspended for a suspended employee', function () {
        Employee::factory()->suspended()->create(['phone' => '+201000000001', 'password' => 'Secret123']);

        $this->postJson('/api/v1/auth/login', ['login' => '+201000000001', 'password' => 'Secret123', 'device_name' => 'Pixel'])
            ->assertForbidden()
            ->assertJsonPath('error_code', 'account_suspended');
    });

    it('returns 422 with the field errors when the body is empty', function () {
        $this->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'validation_error')
            ->assertJsonValidationErrors(['login', 'password', 'device_name'], 'data.errors');
    });

    it('answers in English when Accept-Language is en', function () {
        $this->postJson('/api/v1/auth/login', ['login' => 'x', 'password' => 'y', 'device_name' => 'z'], ['Accept-Language' => 'en'])
            ->assertUnauthorized()
            ->assertJsonPath('message', __('api.errors.invalid_credentials', [], 'en'));
    });
});

describe('otp', function () {
    it('answers the same whether or not the phone exists', function () {
        $this->postJson('/api/v1/auth/otp/send', ['phone' => '+201099999999'])->assertOk()->assertJsonPath('success', true);

        $employee = Employee::factory()->create(['phone' => '+201000000001']);
        $this->postJson('/api/v1/auth/otp/send', ['phone' => '+201000000001'])->assertOk();

        expect(OtpCode::query()->where('employee_id', $employee->id)->count())->toBe(1);
    });

    it('logs in with a valid code', function () {
        $employee = Employee::factory()->create(['phone' => '+201000000001']);
        otpFor($employee, OtpCode::PurposeLogin);

        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '+201000000001', 'code' => '123456', 'device_name' => 'Pixel'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['token']]);
    });

    it('rejects a wrong code with invalid_otp', function () {
        $employee = Employee::factory()->create(['phone' => '+201000000001']);
        otpFor($employee, OtpCode::PurposeLogin);

        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '+201000000001', 'code' => '000000', 'device_name' => 'Pixel'])
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'invalid_otp');
    });
});

describe('password reset', function () {
    it('resets the password with a verified code and logs out every device', function () {
        $employee = Employee::factory()->create(['phone' => '+201000000001']);
        $employee->createToken('old phone');

        $this->postJson('/api/v1/auth/forgot-password', ['login' => '+201000000001'])->assertOk();
        OtpCode::query()->delete();
        otpFor($employee, OtpCode::PurposeReset);

        $token = $this->postJson('/api/v1/auth/forgot-password/verify', ['login' => '+201000000001', 'code' => '123456'])
            ->assertOk()
            ->json('data.reset_token');

        $this->postJson('/api/v1/auth/reset-password', ['reset_token' => $token, 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'])
            ->assertOk();

        expect(Hash::check('NewPass123', $employee->fresh()->password))->toBeTrue()
            ->and($employee->tokens()->count())->toBe(0);
    });

    it('rejects an unknown reset token', function () {
        $this->postJson('/api/v1/auth/reset-password', ['reset_token' => 'nope', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'])
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'invalid_reset_token');
    });

    it('rejects a weak new password', function () {
        $this->postJson('/api/v1/auth/reset-password', ['reset_token' => 'x', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password'], 'data.errors');
    });
});

describe('change password and logout', function () {
    it('changes the password, clears must_change_password and keeps only this device', function () {
        $employee = Employee::factory()->mustChangePassword()->create(['password' => 'Temp1234']);
        $employee->createToken('other device');
        $token = $employee->createToken('this device')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'Temp1234', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123',
        ])->assertOk()->assertJsonPath('data.must_change_password', false);

        expect($employee->tokens()->count())->toBe(1);
    });

    it('rejects a wrong current password', function () {
        $employee = Employee::factory()->create(['password' => 'Temp1234']);
        $token = $employee->createToken('phone')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'nope', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123',
        ])->assertUnprocessable()->assertJsonPath('error_code', 'wrong_current_password');
    });

    it('blocks other endpoints until the temporary password is changed', function () {
        $employee = Employee::factory()->mustChangePassword()->create();
        $token = $employee->createToken('phone')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/home')->assertForbidden()->assertJsonPath('error_code', 'password_change_required');
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();
    });

    it('revokes the current token on logout', function () {
        $employee = Employee::factory()->create();
        $token = $employee->createToken('phone')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        expect($employee->tokens()->count())->toBe(0);
    });

    it('returns 401 without a token', function () {
        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('error_code', 'unauthenticated');
    });

    it('returns 403 and revokes tokens when the account was suspended', function () {
        $employee = Employee::factory()->create();
        $token = $employee->createToken('phone')->plainTextToken;
        $employee->update(['status' => 'suspended']);

        $this->withToken($token)->getJson('/api/v1/me')->assertForbidden()->assertJsonPath('error_code', 'account_suspended');
        expect($employee->tokens()->count())->toBe(0);
    });
});

it('returns the public app info without a token', function () {
    Settings::set(['privacy_policy_url' => 'https://whiba.test/privacy']);

    $this->getJson('/api/v1/app/info', ['Accept-Language' => 'ar'])
        ->assertOk()
        ->assertJsonPath('data.privacy_policy_url', 'https://whiba.test/privacy')
        ->assertJsonPath('data.company.name', 'وهيبة')
        ->assertJsonPath('data.currency', 'EGP');
});

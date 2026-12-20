<?php

use App\Models\Employee;
use App\Support\Settings;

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
            ->assertJsonStructure(['data' => ['token', 'employee']])
            ->assertJsonMissingPath('data.must_change_password');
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

    it('accepts the phone written as a local number', function () {
        $employee = Employee::factory()->create(['phone' => '+201093203745', 'password' => 'Secret123']);

        $this->postJson('/api/v1/auth/login', ['login' => '01093203745', 'password' => 'Secret123', 'device_name' => 'Pixel'])
            ->assertOk()
            ->assertJsonPath('data.employee.id', $employee->id);
    });

    it('answers in English when Accept-Language is en', function () {
        $this->postJson('/api/v1/auth/login', ['login' => 'x', 'password' => 'y', 'device_name' => 'z'], ['Accept-Language' => 'en'])
            ->assertUnauthorized()
            ->assertJsonPath('message', __('api.errors.invalid_credentials', [], 'en'));
    });
});

describe('session and logout', function () {
    it('lets a new employee use the app right after the first login', function () {
        $employee = Employee::factory()->create(['phone' => '+201000000001', 'password' => 'Secret123']);

        $token = $this->postJson('/api/v1/auth/login', ['login' => '+201000000001', 'password' => 'Secret123', 'device_name' => 'Pixel'])
            ->assertOk()
            ->json('data.token');

        $this->withToken($token)->getJson('/api/v1/home')->assertOk();
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonMissingPath('data.must_change_password');
    });

    it('has no password change, reset or OTP endpoints', function (string $uri) {
        $this->postJson($uri, [])->assertNotFound();
    })->with([
        '/api/v1/auth/change-password',
        '/api/v1/auth/forgot-password',
        '/api/v1/auth/forgot-password/verify',
        '/api/v1/auth/reset-password',
        '/api/v1/auth/otp/send',
        '/api/v1/auth/otp/verify',
    ]);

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

<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ChangePasswordRequest;
use App\Http\Requests\Api\ForgotPasswordRequest;
use App\Http\Requests\Api\ForgotPasswordVerifyRequest;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Requests\Api\OtpSendRequest;
use App\Http\Requests\Api\OtpVerifyRequest;
use App\Http\Requests\Api\ResetPasswordRequest;
use App\Http\Resources\Api\EmployeeResource;
use App\Http\Responses\ApiResponse;
use App\Models\Employee;
use App\Models\OtpCode;
use App\OpenApi\EnvelopeResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\LangHeader;
use App\Services\Auth\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use OpenApi\Attributes as OA;

/**
 * Employees are created by admins only: there is no register endpoint.
 */
class AuthController extends Controller
{
    public function __construct(private OtpService $otp) {}

    #[OA\Post(
        path: '/auth/login',
        operationId: 'login',
        description: 'تسجيل الدخول باسم المستخدم أو البريد الإلكتروني أو رقم الهاتف وكلمة المرور. Returns a bearer token; when must_change_password is true the app must call /auth/change-password before anything else.',
        summary: 'Log in with username, email or phone + password',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['login', 'password', 'device_name'], properties: [
            new OA\Property(property: 'login', description: 'Username (set by the admin), email or phone', type: 'string', example: 'ahmed.mahmoud'),
            new OA\Property(property: 'password', type: 'string', example: 'Password1'),
            new OA\Property(property: 'device_name', type: 'string', example: 'Pixel 8'),
            new OA\Property(property: 'fcm_token', type: 'string', nullable: true),
        ])),
        tags: ['Auth'],
        parameters: [new LangHeader],
        responses: [
            new EnvelopeResponse('AuthToken'),
            new OA\Response(response: 401, description: 'invalid_credentials', content: new OA\JsonContent(ref: '#/components/schemas/ErrorEnvelope')),
            new ErrorResponse('Forbidden', 'account_suspended'),
            new ErrorResponse('ValidationError'),
            new ErrorResponse('TooManyRequests'),
        ],
    )]
    public function login(LoginRequest $request): JsonResponse
    {
        $employee = $this->otp->findByLogin((string) $request->input('login'));

        if ($employee === null || ! Hash::check((string) $request->input('password'), $employee->password)) {
            throw new ApiException('invalid_credentials', 401);
        }

        return $this->issueToken($employee, (string) $request->input('device_name'), $request->input('fcm_token'));
    }

    #[OA\Post(
        path: '/auth/otp/send',
        operationId: 'otpSend',
        description: 'Sends a 6-digit SMS code to the phone of an active employee. The response is the same whether or not the phone exists.',
        summary: 'Send an OTP login code by SMS',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['phone'], properties: [
            new OA\Property(property: 'phone', type: 'string', example: '+201000000001'),
        ])),
        tags: ['Auth'],
        parameters: [new LangHeader],
        responses: [new EnvelopeResponse, new ErrorResponse('ValidationError'), new ErrorResponse('TooManyRequests')],
    )]
    public function otpSend(OtpSendRequest $request): JsonResponse
    {
        $employee = Employee::query()->where('phone', $this->otp->normalizePhone((string) $request->input('phone')))->first();

        if ($employee?->isActive()) {
            $this->otp->send($employee, OtpCode::PurposeLogin, 'sms');
        }

        return ApiResponse::success(null, __('api.messages.otp_sent'));
    }

    #[OA\Post(
        path: '/auth/otp/verify',
        operationId: 'otpVerify',
        summary: 'Log in with the SMS code',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['phone', 'code', 'device_name'], properties: [
            new OA\Property(property: 'phone', type: 'string', example: '+201000000001'),
            new OA\Property(property: 'code', type: 'string', example: '482913'),
            new OA\Property(property: 'device_name', type: 'string', example: 'Pixel 8'),
            new OA\Property(property: 'fcm_token', type: 'string', nullable: true),
        ])),
        tags: ['Auth'],
        parameters: [new LangHeader],
        responses: [
            new EnvelopeResponse('AuthToken'),
            new ErrorResponse('Forbidden', 'account_suspended'),
            new ErrorResponse('ValidationError', 'validation_error, invalid_otp'),
            new ErrorResponse('TooManyRequests'),
        ],
    )]
    public function otpVerify(OtpVerifyRequest $request): JsonResponse
    {
        $employee = Employee::query()->where('phone', $this->otp->normalizePhone((string) $request->input('phone')))->first();

        if ($employee === null) {
            throw new ApiException('invalid_otp');
        }

        $this->otp->verify($employee, OtpCode::PurposeLogin, (string) $request->input('code'))->forceFill(['consumed_at' => now()])->save();

        return $this->issueToken($employee, (string) $request->input('device_name'), $request->input('fcm_token'));
    }

    #[OA\Post(
        path: '/auth/forgot-password',
        operationId: 'forgotPassword',
        description: 'Sends a code by SMS (phone) or email. The response is the same whether or not the account exists.',
        summary: 'Request a password reset code',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['login'], properties: [
            new OA\Property(property: 'login', description: 'Email or phone', type: 'string', example: '+201000000001'),
        ])),
        tags: ['Auth'],
        parameters: [new LangHeader],
        responses: [new EnvelopeResponse, new ErrorResponse('ValidationError'), new ErrorResponse('TooManyRequests')],
    )]
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $login = (string) $request->input('login');
        $employee = $this->otp->findByLogin($login);

        if ($employee?->isActive()) {
            $this->otp->send($employee, OtpCode::PurposeReset, str_contains($login, '@') ? 'email' : 'sms');
        }

        return ApiResponse::success(null, __('api.messages.otp_sent'));
    }

    #[OA\Post(
        path: '/auth/forgot-password/verify',
        operationId: 'forgotPasswordVerify',
        summary: 'Verify the reset code and get a reset_token',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['login', 'code'], properties: [
            new OA\Property(property: 'login', type: 'string', example: '+201000000001'),
            new OA\Property(property: 'code', type: 'string', example: '482913'),
        ])),
        tags: ['Auth'],
        parameters: [new LangHeader],
        responses: [
            new EnvelopeResponse(properties: [new OA\Property(property: 'reset_token', type: 'string')]),
            new ErrorResponse('ValidationError', 'validation_error, invalid_otp'),
            new ErrorResponse('TooManyRequests'),
        ],
    )]
    public function forgotPasswordVerify(ForgotPasswordVerifyRequest $request): JsonResponse
    {
        $employee = $this->otp->findByLogin((string) $request->input('login'));

        if ($employee === null) {
            throw new ApiException('invalid_otp');
        }

        $otp = $this->otp->verify($employee, OtpCode::PurposeReset, (string) $request->input('code'));

        return ApiResponse::success(['reset_token' => $this->otp->issueResetToken($otp)], __('api.messages.code_verified'));
    }

    #[OA\Post(
        path: '/auth/reset-password',
        operationId: 'resetPassword',
        description: 'Password: 8+ characters, one uppercase letter, one number. Logs out every device.',
        summary: 'Set a new password with the reset_token',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['reset_token', 'password', 'password_confirmation'], properties: [
            new OA\Property(property: 'reset_token', type: 'string'),
            new OA\Property(property: 'password', type: 'string', example: 'NewPass123'),
            new OA\Property(property: 'password_confirmation', type: 'string', example: 'NewPass123'),
        ])),
        tags: ['Auth'],
        parameters: [new LangHeader],
        responses: [new EnvelopeResponse, new ErrorResponse('ValidationError', 'validation_error, invalid_reset_token')],
    )]
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $employee = $this->otp->consumeResetToken((string) $request->input('reset_token'));

        $employee->forceFill(['password' => (string) $request->input('password'), 'must_change_password' => false])->save();
        $employee->revokeAllTokens();

        return ApiResponse::success(null, __('api.messages.password_reset'));
    }

    #[OA\Post(
        path: '/auth/change-password',
        operationId: 'changePassword',
        description: 'Also used at first login to replace the temporary password (must_change_password).',
        summary: 'Change the password',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['current_password', 'password', 'password_confirmation'], properties: [
            new OA\Property(property: 'current_password', type: 'string'),
            new OA\Property(property: 'password', type: 'string', example: 'NewPass123'),
            new OA\Property(property: 'password_confirmation', type: 'string', example: 'NewPass123'),
        ])),
        tags: ['Auth'],
        parameters: [new LangHeader],
        responses: [
            new EnvelopeResponse('Employee'),
            new ErrorResponse('Unauthenticated'),
            new ErrorResponse('ValidationError', 'validation_error, wrong_current_password'),
        ],
    )]
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();

        if (! Hash::check((string) $request->input('current_password'), $employee->password)) {
            throw new ApiException('wrong_current_password');
        }

        $employee->forceFill(['password' => (string) $request->input('password'), 'must_change_password' => false])->save();

        // Log out the other devices, keep this one.
        $employee->tokens()->whereKeyNot($employee->currentAccessToken()->id)->delete();

        return ApiResponse::success(new EmployeeResource($employee), __('api.messages.password_changed'));
    }

    #[OA\Post(
        path: '/auth/logout',
        operationId: 'logout',
        summary: 'Log out (revoke the current token)',
        security: [['bearerAuth' => []]],
        tags: ['Auth'],
        parameters: [new LangHeader],
        responses: [new EnvelopeResponse, new ErrorResponse('Unauthenticated')],
    )]
    public function logout(Request $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();
        $employee->currentAccessToken()->delete();

        return ApiResponse::success(null, __('api.messages.logged_out'));
    }

    private function issueToken(Employee $employee, string $deviceName, ?string $fcmToken): JsonResponse
    {
        if (! $employee->isActive()) {
            $employee->revokeAllTokens();

            throw new ApiException('account_suspended', 403);
        }

        $employee->forceFill(array_filter([
            'last_login_at' => now(),
            'fcm_token' => $fcmToken,
        ], fn ($value) => $value !== null))->save();

        app()->setLocale(request()->header('Accept-Language') ? app()->getLocale() : $employee->language);

        return ApiResponse::success([
            'token' => $employee->createToken($deviceName)->plainTextToken,
            'token_type' => 'Bearer',
            'must_change_password' => $employee->must_change_password,
            'employee' => (new EmployeeResource($employee))->resolve(request()),
        ], __('api.messages.logged_in'));
    }
}

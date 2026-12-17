<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Resources\Api\EmployeeResource;
use App\Http\Responses\ApiResponse;
use App\Models\Employee;
use App\OpenApi\EnvelopeResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\LangHeader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use OpenApi\Attributes as OA;

/**
 * Employees are created by admins only: there is no register endpoint.
 * The app only logs in and out; the admin sets and resets passwords from the dashboard.
 */
class AuthController extends Controller
{
    #[OA\Post(
        path: '/auth/login',
        operationId: 'login',
        description: 'تسجيل الدخول باسم المستخدم أو البريد الإلكتروني أو رقم الهاتف وكلمة المرور. Returns a bearer token. Passwords are set by the admin only; the app has no password change or reset.',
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
        $employee = Employee::findByLogin((string) $request->input('login'));

        if ($employee === null || ! Hash::check((string) $request->input('password'), $employee->password)) {
            throw new ApiException('invalid_credentials', 401);
        }

        return $this->issueToken($employee, (string) $request->input('device_name'), $request->input('fcm_token'));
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
            'employee' => (new EmployeeResource($employee))->resolve(request()),
        ], __('api.messages.logged_in'));
    }
}

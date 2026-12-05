<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateSettingsRequest;
use App\Http\Resources\Api\EmployeeResource;
use App\Http\Responses\ApiResponse;
use App\Models\Employee;
use App\OpenApi\EnvelopeResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\LangHeader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class MeController extends Controller
{
    #[OA\Get(
        path: '/me',
        operationId: 'me',
        summary: 'The logged-in employee (profile, manager, shift, settings)',
        security: [['bearerAuth' => []]],
        tags: ['Home'],
        parameters: [new LangHeader],
        responses: [new EnvelopeResponse('Employee'), new ErrorResponse('Unauthenticated'), new ErrorResponse('Forbidden', 'account_suspended')],
    )]
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(new EmployeeResource($request->user()));
    }

    #[OA\Patch(
        path: '/me/settings',
        operationId: 'updateSettings',
        summary: 'Update language, notifications switch and FCM token',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'language', type: 'string', enum: ['ar', 'en']),
            new OA\Property(property: 'notifications_enabled', type: 'boolean'),
            new OA\Property(property: 'fcm_token', type: 'string', nullable: true),
        ])),
        tags: ['Home'],
        parameters: [new LangHeader],
        responses: [new EnvelopeResponse('Employee'), new ErrorResponse('Unauthenticated'), new ErrorResponse('ValidationError')],
    )]
    public function updateSettings(UpdateSettingsRequest $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();
        $employee->forceFill($request->validated())->save();

        return ApiResponse::success(new EmployeeResource($employee), __('api.messages.settings_saved'));
    }
}

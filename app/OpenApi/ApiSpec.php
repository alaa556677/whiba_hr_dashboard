<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    description: "REST API of the Whiba HR mobile app.\n\nEvery response uses the envelope `{success, message, error_code, data}`. Errors carry a stable `error_code` and a translated `message`; validation errors add `data.errors` (field → messages). Lists are paginated in `data.items` + `data.meta`. Send `Accept-Language: ar|en` (Arabic by default).\n\nواجهة برمجة تطبيق وهيبة للموارد البشرية.",
    title: 'Whiba HR mobile API',
)]
#[OA\Server(url: '/api/v1', description: 'API v1')]
#[OA\SecurityScheme(securityScheme: 'bearerAuth', type: 'http', description: 'Token from POST /auth/login or /auth/otp/verify', bearerFormat: 'Sanctum token', scheme: 'bearer')]
#[OA\Tag(name: 'Auth', description: 'Login, OTP, password')]
#[OA\Tag(name: 'Home')]
#[OA\Tag(name: 'Attendance', description: 'QR check-in / check-out')]
#[OA\Tag(name: 'Requests', description: 'Every request type in one inbox')]
#[OA\Tag(name: 'Leaves')]
#[OA\Tag(name: 'Salary')]
#[OA\Tag(name: 'Advances')]
#[OA\Tag(name: 'Documents')]
#[OA\Tag(name: 'Policy')]
#[OA\Tag(name: 'Notifications')]
#[OA\Tag(name: 'Custody', description: 'Items handed to the employee')]
#[OA\Tag(name: 'App', description: 'Public app info (no token)')]
#[OA\Parameter(
    parameter: 'AcceptLanguage',
    name: 'Accept-Language',
    description: 'Language of the texts: ar (default) or en',
    in: 'header',
    required: false,
    schema: new OA\Schema(type: 'string', default: 'ar', enum: ['ar', 'en']),
)]
#[OA\Response(response: 'Unauthenticated', description: 'Missing or invalid token (error_code: unauthenticated)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorEnvelope'))]
#[OA\Response(response: 'Forbidden', description: 'Not allowed: forbidden, account_suspended, password_change_required', content: new OA\JsonContent(ref: '#/components/schemas/ErrorEnvelope'))]
#[OA\Response(response: 'NotFound', description: 'Not found (error_code: not_found)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorEnvelope'))]
#[OA\Response(response: 'ValidationError', description: 'Validation error (error_code: validation_error, data.errors = field → messages) or a business rule refusal with its own error_code', content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorEnvelope'))]
#[OA\Response(response: 'TooManyRequests', description: 'Rate limited (error_code: too_many_requests)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorEnvelope'))]
class ApiSpec {}

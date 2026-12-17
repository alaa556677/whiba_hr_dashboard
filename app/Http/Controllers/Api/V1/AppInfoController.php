<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\OpenApi\EnvelopeResponse;
use App\OpenApi\LangHeader;
use App\Support\Settings;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use OpenApi\Attributes as OA;

/**
 * What the app shows before login: company name and logo, and the privacy policy link
 * at the bottom of the login screen (guide 3.1).
 */
class AppInfoController extends Controller
{
    #[OA\Get(
        path: '/app/info',
        operationId: 'appInfo',
        description: 'No token needed: the login screen reads it.',
        summary: 'Public app info (company, privacy policy link)',
        tags: ['App'],
        parameters: [new LangHeader],
        responses: [
            new EnvelopeResponse(properties: [
                new OA\Property(property: 'company', properties: [
                    new OA\Property(property: 'name', type: 'string', example: 'وهيبة'),
                    new OA\Property(property: 'logo_url', type: 'string', nullable: true),
                ], type: 'object'),
                new OA\Property(property: 'privacy_policy_url', type: 'string', example: 'https://example.com/privacy', nullable: true),
                new OA\Property(property: 'currency', type: 'string', example: 'EGP'),
                new OA\Property(property: 'languages', type: 'array', items: new OA\Items(type: 'string'), example: ['ar', 'en']),
            ]),
        ],
    )]
    public function __invoke(): JsonResponse
    {
        $logo = Settings::get('company_logo');

        /** @var FilesystemAdapter $publicDisk */
        $publicDisk = Storage::disk('public');

        return ApiResponse::success([
            'company' => [
                'name' => Settings::companyName(),
                'logo_url' => $logo ? $publicDisk->url($logo) : null,
            ],
            'privacy_policy_url' => Settings::get('privacy_policy_url') ?: null,
            'currency' => Settings::currency(),
            'languages' => ['ar', 'en'],
        ]);
    }
}

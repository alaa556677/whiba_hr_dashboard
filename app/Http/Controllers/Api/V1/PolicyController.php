<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PolicyTab;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\PenaltyRule;
use App\Models\PolicySection;
use App\OpenApi\EnvelopeResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\LangHeader;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

class PolicyController extends Controller
{
    #[OA\Get(
        path: '/policy',
        operationId: 'policy',
        summary: 'Company policy: internal regulations and the penalties table',
        security: [['bearerAuth' => []]],
        tags: ['Policy'],
        parameters: [new LangHeader],
        responses: [
            new EnvelopeResponse(properties: [
                new OA\Property(property: 'version', type: 'string', example: '3'),
                new OA\Property(property: 'updated_at', type: 'string', format: 'date', example: '2026-01-01'),
                new OA\Property(property: 'version_text', type: 'string', example: 'الإصدار 3 · آخر تحديث يناير 2026'),
                new OA\Property(property: 'internal', type: 'array', items: new OA\Items(properties: [
                    new OA\Property(property: 'id', type: 'integer'),
                    new OA\Property(property: 'title', type: 'string'),
                    new OA\Property(property: 'body', description: 'HTML', type: 'string'),
                ], type: 'object')),
                new OA\Property(property: 'penalties', properties: [
                    new OA\Property(property: 'table', type: 'array', items: new OA\Items(properties: [
                        new OA\Property(property: 'violation', type: 'string', example: 'التأخير بعد السماحية'),
                        new OA\Property(property: 'first', type: 'string', example: 'إنذار'),
                        new OA\Property(property: 'second', type: 'string', example: 'ربع يوم'),
                        new OA\Property(property: 'third', type: 'string', example: 'يوم'),
                    ], type: 'object')),
                    new OA\Property(property: 'repeat_window_months', type: 'integer', example: 6),
                    new OA\Property(property: 'notes', type: 'array', items: new OA\Items(properties: [
                        new OA\Property(property: 'title', type: 'string'),
                        new OA\Property(property: 'body', type: 'string'),
                    ], type: 'object')),
                ], type: 'object'),
            ]),
            new ErrorResponse('Unauthenticated'),
        ],
    )]
    public function __invoke(): JsonResponse
    {
        $sections = PolicySection::query()->orderBy('sort')->get();
        $updatedAt = CarbonImmutable::parse((string) Settings::get('policy_updated_at'));
        $section = fn (PolicySection $section): array => [
            'id' => $section->id,
            'title' => $section->translated('title'),
            'body' => $section->translated('body'),
        ];

        return ApiResponse::success([
            'version' => (string) Settings::get('policy_version'),
            'updated_at' => $updatedAt->toDateString(),
            'version_text' => __('api.policy_version', [
                'version' => Settings::get('policy_version'),
                'date' => $updatedAt->locale(app()->getLocale())->translatedFormat('F Y'),
            ]),
            'internal' => $sections->where('tab', PolicyTab::Internal)->map($section)->values()->all(),
            'penalties' => [
                'table' => PenaltyRule::query()->where('is_active', true)->orderBy('sort')->get()->map(fn (PenaltyRule $rule): array => [
                    'violation' => $rule->translated('violation'),
                    'first' => $rule->first_action->label(),
                    'second' => $rule->second_action->label(),
                    'third' => $rule->third_action->label(),
                ])->all(),
                'repeat_window_months' => Settings::int('penalty_repeat_window_months'),
                'notes' => $sections->where('tab', PolicyTab::Penalties)->map($section)->values()->all(),
            ],
        ]);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\CustodyItemResource;
use App\Http\Responses\ApiResponse;
use App\Models\Employee;
use App\OpenApi\EnvelopeResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\LangHeader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class CustodyController extends Controller
{
    #[OA\Get(
        path: '/custody',
        operationId: 'custody',
        description: 'Only items the employee still holds; returned items stay in the dashboard history. Handing over or reporting a problem is done with HR, not from the app.',
        summary: 'Items in my custody',
        security: [['bearerAuth' => []]],
        tags: ['Custody'],
        parameters: [new LangHeader],
        responses: [
            new EnvelopeResponse(properties: [
                new OA\Property(property: 'total', type: 'integer', example: 2),
                new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/CustodyItem')),
            ]),
            new ErrorResponse('Unauthenticated'),
        ],
    )]
    public function __invoke(Request $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();

        $items = $employee->custodyItems()->held()->orderByDesc('received_at')->get();

        return ApiResponse::success([
            'total' => $items->count(),
            'items' => CustodyItemResource::collection($items)->resolve($request),
        ]);
    }
}

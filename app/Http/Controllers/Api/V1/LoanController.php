<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\LoanResource;
use App\Http\Responses\ApiResponse;
use App\Models\Employee;
use App\OpenApi\EnvelopeResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\LangHeader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * New advances and early payments are sent through POST /requests (type advance / early_payment).
 */
class LoanController extends Controller
{
    #[OA\Get(
        path: '/loans/current',
        operationId: 'currentLoan',
        description: 'Remaining, total, paid amount and count, monthly installment, remaining installments, last installment month and the schedule. data is null when there is no open advance.',
        summary: 'The open advance',
        security: [['bearerAuth' => []]],
        tags: ['Advances'],
        parameters: [new LangHeader],
        responses: [new EnvelopeResponse('Loan'), new ErrorResponse('Unauthenticated')],
    )]
    public function current(Request $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user()->load('activeLoan.installments');

        return ApiResponse::success($employee->activeLoan ? new LoanResource($employee->activeLoan) : null);
    }

    #[OA\Get(
        path: '/loans',
        operationId: 'loans',
        summary: 'All my advances, open and closed',
        security: [['bearerAuth' => []]],
        tags: ['Advances'],
        parameters: [new LangHeader],
        responses: [new EnvelopeResponse('Loan', list: true), new ErrorResponse('Unauthenticated')],
    )]
    public function index(Request $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();

        return ApiResponse::success(LoanResource::collection($employee->loans()->with('installments')->latest()->get())->resolve($request));
    }
}

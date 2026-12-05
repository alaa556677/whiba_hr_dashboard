<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\Employee;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only employees use the mobile API. Suspended or terminated employees lose their tokens.
 */
class EnsureEmployeeIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $employee = $request->user();

        if (! $employee instanceof Employee) {
            throw new ApiException('unauthenticated', 401);
        }

        if (! $employee->isActive()) {
            $employee->revokeAllTokens();

            throw new ApiException('account_suspended', 403);
        }

        return $next($request);
    }
}

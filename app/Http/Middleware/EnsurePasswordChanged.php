<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\Employee;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An employee with a temporary password must change it before using the app.
 */
class EnsurePasswordChanged
{
    /** @var list<string> */
    private const ALLOWED_ROUTES = ['api.v1.auth.change-password', 'api.v1.auth.logout', 'api.v1.me', 'api.v1.me.settings'];

    public function handle(Request $request, Closure $next): Response
    {
        $employee = $request->user();

        if ($employee instanceof Employee
            && $employee->must_change_password
            && ! in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)) {
            throw new ApiException('password_change_required', 403);
        }

        return $next($request);
    }
}

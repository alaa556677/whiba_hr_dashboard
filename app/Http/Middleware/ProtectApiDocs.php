<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Swagger UI is open in local/staging and needs the dashboard login in production.
 */
class ProtectApiDocs
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('production') && ! Auth::guard('web')->check()) {
            return redirect()->guest(route('filament.admin.auth.login'));
        }

        return $next($request);
    }
}

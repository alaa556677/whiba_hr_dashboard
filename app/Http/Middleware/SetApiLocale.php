<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads "Accept-Language: ar|en" (default Arabic).
 */
class SetApiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = strtolower((string) $request->header('Accept-Language', 'ar'));
        $locale = str_starts_with(trim($header), 'en') ? 'en' : 'ar';

        app()->setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);

        return $response;
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyStaticApiToken
{
    /**
     * Validate the static bearer or X-API-Token header against services.ai_api.token.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('services.ai_api.token');

        if (! is_string($expected) || $expected === '') {
            return response()->json(['message' => 'API token is not configured.'], 503);
        }

        $provided = $request->bearerToken() ?? $request->header('X-API-Token');

        if (! is_string($provided) || $provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        return $next($request);
    }
}

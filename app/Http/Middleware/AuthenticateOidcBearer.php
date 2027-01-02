<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer authentication for the UserInfo endpoint (OIDC Core §5.3, RFC 6750):
 * the token comes in the Authorization header or, on POST, as a form field,
 * and failures are answered with WWW-Authenticate instead of a login redirect.
 */
class AuthenticateOidcBearer
{
    /**
     * @param  Closure(Request):Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $header = $request->bearerToken();
        $body = $request->isMethod('post') ? $request->request->get('access_token') : null;

        if ($header !== null && $body !== null) {
            // RFC 6750 §2: a client must not use more than one method
            return self::error('invalid_request', 400);
        }

        if ($header === null && is_string($body) && $body !== '') {
            // Passport's token guard only reads the header
            $request->headers->set('Authorization', 'Bearer '.$body);
        }

        if ($request->bearerToken() === null) {
            return self::error(null);
        }

        Auth::shouldUse('api');

        if (Auth::guard('api')->user() === null) {
            return self::error('invalid_token');
        }

        return $next($request);
    }

    /** RFC 6750 §3: without any token the challenge carries no error code. */
    public static function error(?string $error, int $status = 401): JsonResponse
    {
        $challenge = $error === null ? 'Bearer' : 'Bearer error="'.$error.'"';

        return response()
            ->json($error === null ? [] : ['error' => $error], $status)
            ->header('WWW-Authenticate', $challenge);
    }
}

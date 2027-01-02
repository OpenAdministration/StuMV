<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\Bridge\ClientRepository;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\RedirectUriValidators\RedirectUriValidator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Component\HttpFoundation\Response;

/**
 * RFC 6749 §4.1.2.1 / OIDC Core §3.1.2.6: once client and redirect_uri are
 * known to be valid, errors go back to the client by redirect. League answers
 * some of them (PKCE, response_type) with a JSON 400 in the browser instead,
 * and ignores request objects and registration without saying so.
 */
class RedirectAuthorizationErrors
{
    private const array UNSUPPORTED_PARAMETERS = [
        'request' => 'request_not_supported',
        'request_uri' => 'request_uri_not_supported',
        'registration' => 'registration_not_supported',
    ];

    /**
     * @param  Closure(Request):Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $redirectUri = $this->trustedRedirectUri($request);
        if ($redirectUri === null) {
            // no client to send it to: Passport shows the error itself
            return $next($request);
        }

        if ($request->query('response_type') !== 'code') {
            return $this->error($request, $redirectUri, 'unsupported_response_type', 'The authorization server does not support this response_type.');
        }

        foreach (self::UNSUPPORTED_PARAMETERS as $parameter => $error) {
            if ($request->query->has($parameter)) {
                return $this->error($request, $redirectUri, $error, "The {$parameter} parameter is not supported.");
            }
        }

        try {
            resolve(AuthorizationServer::class)->validateAuthorizationRequest(resolve(ServerRequestInterface::class));
        } catch (OAuthServerException $e) {
            if (! $e->hasRedirect()) {
                return $this->error($request, $redirectUri, $e->getErrorType(), $e->getMessage(), $e->getHint());
            }
        }

        return $next($request);
    }

    /** The redirect_uri the client registered and asked for, or its only one. */
    private function trustedRedirectUri(Request $request): ?string
    {
        $clientId = $request->query('client_id');
        if (! is_string($clientId) || $clientId === '') {
            return null;
        }

        // realm-checked, see App\Services\Oidc\LoggingClientRepository
        $client = resolve(ClientRepository::class)->getClientEntity($clientId);
        if ($client === null) {
            return null;
        }

        $registered = (array) $client->getRedirectUri();
        $requested = $request->query('redirect_uri');

        if ($requested === null) {
            return count($registered) === 1 ? (string) $registered[0] : null;
        }

        return is_string($requested) && new RedirectUriValidator($registered)->validateRedirectUri($requested) ? $requested : null;
    }

    private function error(Request $request, string $redirectUri, string $code, string $message, ?string $hint = null): Response
    {
        $state = $request->query('state');
        if (is_string($state) && $state !== '') {
            $redirectUri .= (str_contains($redirectUri, '?') ? '&' : '?').http_build_query(['state' => $state]);
        }

        $exception = new OAuthServerException($message, 3, $code, 400, $hint, $redirectUri);

        return (new HttpFoundationFactory)->createResponse($exception->generateHttpResponse(resolve(ResponseInterface::class)));
    }
}

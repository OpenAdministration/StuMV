<?php

namespace App\Http\Middleware;

use App\Ldap\Community;
use App\Ldap\Dn;
use App\Ldap\User as LdapUser;
use App\Models\User;
use App\Support\Auth\TwoFactorEnforcement;
use App\Support\TermsOfUse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException as LeagueException;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * OIDC Core §3.1.2.1: with prompt=none the OP must not show any page. In the
 * web group ahead of the lock/terms/2FA checks, so their pages become
 * login_required/interaction_required redirects to the client instead, and
 * nobody is logged out by a silent check. Guests and consent are left to
 * Passport, which already answers those with login_required/consent_required.
 */
class HandleOidcPromptNone
{
    /**
     * @param  Closure(Request):Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $request->routeIs('realm.passport.authorizations.authorize') || ! $this->promptsNone($request) || ! $user instanceof User) {
            return $next($request);
        }

        $authRequest = $this->validatedAuthRequest();
        if (! $authRequest instanceof AuthorizationRequestInterface) {
            // unknown client or redirect_uri: Passport shows the error, nothing may be redirected
            return $next($request);
        }

        $realm = $request->route('realm');

        if (($realm instanceof Community && $user->realm !== $realm->getShortCode())
            || $this->isLocked($user)
            || EnforceMaxAge::requiresLogin($request)) {
            return $this->error($authRequest, 'login_required', 'The authorization server requires end-user authentication.');
        }

        if (! $user->hasVerifiedEmail()
            || ($user->realm !== null && TermsOfUse::requiresAcceptance($user->realm, $user->username, $request->session()))
            || TwoFactorEnforcement::requiresEnrollment($user, $request->session())) {
            return $this->error($authRequest, 'interaction_required', 'The authorization server requires end-user interaction.');
        }

        $response = $next($request);

        // anything else that would still lead to one of our own pages
        if ($response instanceof RedirectResponse && ! $this->isRedirectToClient($response, $authRequest)) {
            return $this->error($authRequest, 'interaction_required', 'The authorization server requires end-user interaction.');
        }

        return $response;
    }

    private function promptsNone(Request $request): bool
    {
        return in_array('none', preg_split('/\s+/', trim($request->string('prompt')->toString())) ?: [], true);
    }

    private function validatedAuthRequest(): ?AuthorizationRequestInterface
    {
        try {
            return resolve(AuthorizationServer::class)->validateAuthorizationRequest(resolve(ServerRequestInterface::class));
        } catch (Throwable) {
            return null;
        }
    }

    private function isLocked(User $user): bool
    {
        $ldapUser = $user->ldapOrNull();

        return $ldapUser !== null && LdapUser::isLockedByUsername((string) $ldapUser->getFirstAttribute('uid'), Dn::parentOf($ldapUser));
    }

    private function redirectUri(AuthorizationRequestInterface $authRequest): string
    {
        return $authRequest->getRedirectUri() ?? Arr::wrap($authRequest->getClient()->getRedirectUri())[0];
    }

    private function isRedirectToClient(RedirectResponse $response, AuthorizationRequestInterface $authRequest): bool
    {
        $target = $this->redirectUri($authRequest);
        $location = $response->getTargetUrl();

        return $location === $target || str_starts_with($location, $target.'?') || str_starts_with($location, $target.'#');
    }

    /** Same shape as Passport's own login_required/consent_required errors. */
    private function error(AuthorizationRequestInterface $authRequest, string $code, string $message): Response
    {
        $exception = new LeagueException($message, 9, $code, 401, null, $this->redirectUri($authRequest));
        $state = $authRequest->getState();
        if ($state !== null) {
            $exception->setPayload(['state' => $state, ...$exception->getPayload()]);
        }

        $psrResponse = $exception->generateHttpResponse(resolve(ResponseInterface::class), $authRequest->getGrantTypeId() === 'implicit');

        return (new HttpFoundationFactory)->createResponse($psrResponse);
    }
}

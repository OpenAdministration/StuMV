<?php

namespace App\Support\Mailman;

use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Postorius, Mailman's web UI, driven like a browser: logged in as a list
 * owner, submitting its forms with their CSRF token.
 */
final class PostoriusSession
{
    private readonly CookieJar $cookies;

    private bool $loggedIn = false;

    public function __construct(
        private readonly string $url,
        private readonly string $user,
        private readonly string $password,
        private readonly bool|string $verifyTls = true,
    ) {
        $this->cookies = new CookieJar;
    }

    public function login(): void
    {
        if ($this->loggedIn) {
            return;
        }

        $url = $this->url('accounts/login/');
        $form = $this->request()->get($url)->throw()->body();

        $response = $this->request()
            ->withHeaders(['Referer' => $url])
            ->asForm()
            ->post($url, [
                'csrfmiddlewaretoken' => $this->csrfToken($form),
                'login' => $this->user,
                'password' => $this->password,
            ])
            ->throw();

        // Bad credentials re-render the login form with a 200.
        if (str_contains($response->body(), 'name="password"')) {
            throw new RuntimeException("Postorius login failed for {$this->user}");
        }

        $this->loggedIn = true;
    }

    /**
     * @param  array<string, string>  $fields
     * @return array<int, string> Postorius' non-success messages from the response
     */
    public function submitForm(string $path, array $fields, string $formMarker = 'name="emails"'): array
    {
        $this->login();

        $url = $this->url($path);
        $response = $this->request()->get($url);

        if ($response->forbidden()) {
            throw new RuntimeException("{$this->user} is not an owner of this list in Postorius");
        }

        $form = $response->throw()->body();

        // A lost session redirects to the login page instead.
        if (! str_contains($form, $formMarker)) {
            throw new RuntimeException("Postorius did not show the form at {$url} - session lost?");
        }

        $html = $this->request()
            ->withHeaders(['Referer' => $url])
            ->asForm()
            ->post($url, ['csrfmiddlewaretoken' => $this->csrfToken($form)] + $fields)
            ->throw()
            ->body();

        return $this->notices($html);
    }

    public function discardSubscription(string $listId, PendingSubscription $request): void
    {
        $this->login();

        $page = $this->url($request->owner === 'subscriber'
            ? "postorius/lists/{$listId}/pending_confirmation"
            : "postorius/lists/{$listId}/subscription_requests");
        $html = $this->request()->get($page)->throw()->body();
        $handleUrl = $this->url("postorius/lists/{$listId}/handle_subscription_request/{$request->token}/");
        $response = null;

        // Postorius >= 1.3.6 takes the action as a POSTed form field ...
        if (preg_match('/name="csrfmiddlewaretoken" value="([^"]+)"/', $html, $csrf)) {
            $response = $this->request()
                ->withHeaders(['Referer' => $page])
                ->asForm()
                ->post($handleUrl, [
                    'csrfmiddlewaretoken' => $csrf[1],
                    'discard' => '1',
                    'kind' => $request->owner === 'subscriber' ? 'confirmation' : 'subscription',
                ]);
        }

        // ... older ones (e.g. 1.3.4) only link to it as a GET path segment, without a form.
        if ($response === null || $response->notFound()) {
            $response = $this->request()->withHeaders(['Referer' => $page])->get($handleUrl.'discard');
        }

        $notices = $this->notices($response->throw()->body());
        if ($notices !== []) {
            throw new RuntimeException(implode(' | ', $notices));
        }
    }

    /**
     * Django flash messages other than successes, e.g. "HTTP Error 400:
     * Membership is banned" - Postorius reports failures this way with a 200.
     *
     * @return array<int, string>
     */
    private function notices(string $html): array
    {
        preg_match_all('/<div class="alert alert-(\w+)[^>]*>(.*?)<\/div>/s', $html, $alerts, PREG_SET_ORDER);

        return collect($alerts)
            ->reject(fn (array $alert): bool => $alert[1] === 'success')
            ->map(function (array $alert): string {
                $text = html_entity_decode(strip_tags((string) preg_replace('/<button\b.*?<\/button>/s', '', $alert[2])));

                // Collapse whitespace and drop a leftover "×" close mark.
                return trim((string) preg_replace(['/\s+/u', '/\s*×$/u'], [' ', ''], trim($text)));
            })
            ->filter()
            ->values()
            ->all();
    }

    private function request(): PendingRequest
    {
        // Generous: a mass form subscribes every address before it responds.
        return Http::withOptions(['verify' => $this->verifyTls, 'cookies' => $this->cookies])
            ->timeout(60);
    }

    private function url(string $path): string
    {
        return rtrim($this->url, '/').'/'.$path;
    }

    private function csrfToken(string $html): string
    {
        if (! preg_match('/name="csrfmiddlewaretoken" value="([^"]+)"/', $html, $matches)) {
            throw new RuntimeException('No CSRF token in Postorius response');
        }

        return $matches[1];
    }
}

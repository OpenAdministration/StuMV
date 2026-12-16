<?php

namespace App\Livewire\Settings\Oidc;

use App\Ldap\Community;
use App\Models\PassportClient;
use App\Rules\PublicHttpsUrl;
use App\Support\Auth\PostLogoutRedirectPattern;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Passport\ClientRepository;
use Livewire\Attributes\Locked;
use Livewire\Component;

class EditOidcClient extends Component
{
    #[Locked]
    public string $clientId;

    #[Locked]
    public string $uid = '';

    public string $name = '';

    public string $description = '';

    public string $serviceProvider = '';

    public string $imprintUrl = '';

    public string $termsUrl = '';

    public string $privacyPolicyUrl = '';

    public string $redirectUris = '';

    /** @var array<int, string> */
    public array $scopes = [];

    public bool $requiresConsent = false;

    public bool $disableClientAuthentication = false;

    public string $backChannelLogoutUri = '';

    public string $postLogoutRedirectUris = '';

    public ?string $regeneratedSecret = null;

    /**
     * Distinguishes the two ways $regeneratedSecret can end up set, so the
     * one-time reveal screen can explain *why* to the admin instead of
     * always claiming client authentication was just "re-enabled".
     */
    public string $regeneratedSecretReason = 'enabled';

    public function mount(Community $realm, PassportClient $client): void
    {
        abort_if($realm->isAdminRealm(), 404);
        $this->uid = $realm->getFirstAttribute('ou');

        abort_if($client->community_uid !== $this->uid || ! $client->hasGrantType('authorization_code'), 404);

        $this->clientId = $client->id;
        $this->name = $client->name;
        $this->description = $client->description ?? '';
        $this->serviceProvider = $client->service_provider ?? '';
        $this->imprintUrl = $client->imprint_url ?? '';
        $this->termsUrl = $client->terms_url ?? '';
        $this->privacyPolicyUrl = $client->privacy_policy_url ?? '';
        $this->redirectUris = implode("\n", $client->redirect_uris ?? []);
        $this->scopes = $client->scopes ?? [];
        $this->requiresConsent = $client->requires_consent;
        $this->disableClientAuthentication = ! $client->confidential();
        $this->backChannelLogoutUri = $client->back_channel_logout_uri ?? '';
        $this->postLogoutRedirectUris = implode("\n", $client->post_logout_redirect_uris ?? []);
    }

    /** @return array<int, string> */
    protected function redirectUriList(): array
    {
        return self::splitUriList($this->redirectUris);
    }

    /** @return array<int, string> */
    protected function postLogoutRedirectUriList(): array
    {
        return self::splitUriList($this->postLogoutRedirectUris);
    }

    /** @return array<int, string> */
    private static function splitUriList(string $value): array
    {
        return collect(preg_split('/\r\n|\r|\n/', $value) ?: [])
            ->map(fn ($uri): string => trim($uri))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $uris
     */
    private static function validateUriList(array $uris, callable $fail, bool $allowWildcard = false): void
    {
        foreach ($uris as $uri) {
            if (! $allowWildcard && str_contains($uri, '*')) {
                $fail(__('oidc_clients.redirect_uri_wildcard', ['uri' => $uri]));

                return;
            }

            if ($allowWildcard && ! PostLogoutRedirectPattern::isValid($uri)) {
                $fail(__('oidc_clients.post_logout_redirect_uri_invalid', ['uri' => $uri]));

                return;
            }

            if (! filter_var($uri, FILTER_VALIDATE_URL)) {
                $fail(__('oidc_clients.redirect_uri_invalid', ['uri' => $uri]));

                return;
            }
        }
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'name' => 'required|string|min:3|max:255',
            'description' => 'nullable|string|max:1000',
            'serviceProvider' => 'nullable|string|max:255',
            'imprintUrl' => 'nullable|url',
            'termsUrl' => 'nullable|url',
            'privacyPolicyUrl' => 'nullable|url',
            'redirectUris' => ['required', function ($attribute, $value, $fail): void {
                // 'required' already rejects a value of blank lines only
                self::validateUriList($this->redirectUriList(), $fail);
            }],
            'scopes' => 'required|array|min:1',
            'scopes.*' => Rule::in(NewOidcClient::AVAILABLE_SCOPES),
            'requiresConsent' => 'boolean',
            'disableClientAuthentication' => 'boolean',
            'backChannelLogoutUri' => ['nullable', 'url', new PublicHttpsUrl],
            'postLogoutRedirectUris' => [function ($attribute, $value, $fail): void {
                self::validateUriList($this->postLogoutRedirectUriList(), $fail, allowWildcard: true);
            }],
        ];
    }

    public function render(): View
    {
        return view('livewire.settings.oidc.edit-oidc-client')->title(__('oidc_clients.edit_title'));
    }

    public function save(ClientRepository $clients): void
    {
        $this->validate();

        $client = PassportClient::where('community_uid', $this->uid)->findOrFail($this->clientId);
        $scopesChanged = collect($client->scopes ?? [])->sort()->values()->all() !== collect($this->scopes)->sort()->values()->all();
        $wasConfidential = $client->confidential();
        $staysConfidential = ! $this->disableClientAuthentication;
        $before = $client->activityLogSnapshot();

        $clients->update($client, $this->name, $this->redirectUriList());

        $client->forceFill([
            'scopes' => array_values($this->scopes),
            'requires_consent' => $this->requiresConsent,
            'back_channel_logout_uri' => $this->backChannelLogoutUri ?: null,
            'post_logout_redirect_uris' => $this->postLogoutRedirectUriList() ?: null,
            'description' => $this->description ?: null,
            'service_provider' => $this->serviceProvider ?: null,
            'imprint_url' => $this->imprintUrl ?: null,
            'terms_url' => $this->termsUrl ?: null,
            'privacy_policy_url' => $this->privacyPolicyUrl ?: null,
        ]);

        // A hashed secret can't be recovered to show again if client
        // authentication is re-enabled - only a brand new one can be issued,
        // same as at creation time.
        if ($staysConfidential && ! $wasConfidential) {
            $client->secret = $newSecret = Str::random(40);
        } elseif (! $staysConfidential && $wasConfidential) {
            $client->secret = null;
        }

        $client->save();
        $client->recordAction('updated', $wasConfidential === $staysConfidential ? [] : [
            'client_authentication' => ['old' => $wasConfidential, 'new' => $staysConfidential],
        ], $before);

        // A user's prior approval is remembered for as long as they hold a
        // non-revoked token whose granted scopes already cover what's
        // requested (App\Models\PassportClient::skipsAuthorization()) -
        // revoking existing tokens here is what makes that memory expire as
        // soon as this client's scopes actually change, forcing everyone
        // back through the consent screen next time. Tokens issued before a
        // client authentication change are revoked too: a refresh token
        // minted while public would otherwise silently start requiring a
        // secret it was never given (or vice versa), failing cryptically
        // instead of just prompting a fresh login.
        if ($scopesChanged || $wasConfidential !== $staysConfidential) {
            $client->tokens()->with('refreshToken')->each(function ($token): void {
                $token->refreshToken?->revoke();
                $token->revoke();
            });
        }

        // A regenerated secret can only ever be shown this once - stay on
        // the page to reveal it instead of redirecting straight back to the
        // client list like every other save.
        if (isset($newSecret)) {
            $this->regeneratedSecret = $newSecret;

            return;
        }

        Flux::toast(variant: 'success', text: __('oidc_clients.edit_success'));

        $this->redirect(route('realms.oidc-clients', ['realm' => $this->uid]), navigate: true);
    }

    public function confirmRegenerateSecret(): void
    {
        Flux::modal('regenerate-secret')->show();
    }

    public function closeRegenerateSecretModal(): void
    {
        Flux::modal('regenerate-secret')->close();
    }

    /**
     * A standalone "rotate the secret" action, independent of save() and the
     * public/confidential toggle - unlike that toggle, this deliberately
     * does *not* revoke existing tokens: a leaked/rotated secret only
     * affects how the client authenticates for *future* requests (a new
     * token grant, a call to /oauth/token, /oauth/introspect or
     * /oauth/revoke), not the validity of access/refresh tokens already
     * issued, which remain good until they expire or are revoked on their
     * own terms.
     */
    public function regenerateSecret(): void
    {
        $client = PassportClient::where('community_uid', $this->uid)->findOrFail($this->clientId);

        abort_unless($client->confidential(), 400);

        $client->secret = $newSecret = Str::random(40);
        $client->save();
        $client->recordAction('secret_regenerated');

        Log::info('OIDC client secret rotated', ['client_id' => $client->id, 'realm' => $this->uid]);

        $this->closeRegenerateSecretModal();

        $this->regeneratedSecretReason = 'rotated';
        $this->regeneratedSecret = $newSecret;
    }
}

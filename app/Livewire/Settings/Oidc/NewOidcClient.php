<?php

namespace App\Livewire\Settings\Oidc;

use App\Ldap\Community;
use App\Models\PassportClient;
use App\Rules\PublicHttpsUrl;
use App\Support\Auth\PostLogoutRedirectPattern;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Laravel\Passport\ClientRepository;
use Livewire\Attributes\Locked;
use Livewire\Component;

class NewOidcClient extends Component
{
    public const AVAILABLE_SCOPES = ['openid', 'profile', 'email', 'phone', 'address', 'groups'];

    public string $name = '';

    public string $description = '';

    public string $redirectUris = '';

    /** @var array<int, string> */
    public array $scopes = ['openid', 'profile', 'email', 'groups'];

    public bool $requiresConsent = true;

    public bool $disableClientAuthentication = false;

    public string $backChannelLogoutUri = '';

    public string $postLogoutRedirectUris = '';

    #[Locked]
    public string $uid = '';

    public bool $created = false;

    public ?string $createdClientId = null;

    public ?string $createdClientSecret = null;

    public function mount(Community $realm): void
    {
        abort_if($realm->isAdminRealm(), 404);
        $this->uid = $realm->getFirstAttribute('ou');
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
            'redirectUris' => ['required', function ($attribute, $value, $fail): void {
                // 'required' already rejects a value of blank lines only
                self::validateUriList($this->redirectUriList(), $fail);
            }],
            'scopes' => 'required|array|min:1',
            'scopes.*' => Rule::in(self::AVAILABLE_SCOPES),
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
        return view('livewire.settings.oidc.new-oidc-client')->title(__('oidc_clients.new_title'));
    }

    public function save(ClientRepository $clients): void
    {
        $this->authorize('admin', Community::findOrFailByUid($this->uid));
        $this->validate();

        /** @var PassportClient $client */
        $client = $clients->createAuthorizationCodeGrantClient(
            $this->name,
            $this->redirectUriList(),
            confidential: ! $this->disableClientAuthentication,
        );
        // Service provider/imprint/terms/privacy links are deliberately not
        // part of this form - like the logo (see EditOidcClientLogo's doc
        // comment), they're set-up-later, edit-only fields rather than
        // required at creation time.
        $client->forceFill([
            'community_uid' => $this->uid,
            'scopes' => array_values($this->scopes),
            'requires_consent' => $this->requiresConsent,
            'back_channel_logout_uri' => $this->backChannelLogoutUri ?: null,
            'post_logout_redirect_uris' => $this->postLogoutRedirectUriList() ?: null,
            'description' => $this->description ?: null,
        ])->save();
        $client->recordAction('created');

        $this->created = true;
        $this->createdClientId = $client->id;
        $this->createdClientSecret = $client->plainSecret;
    }
}

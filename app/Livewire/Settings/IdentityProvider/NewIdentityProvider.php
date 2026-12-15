<?php

namespace App\Livewire\Settings\IdentityProvider;

use App\Ldap\Community;
use App\Models\RealmIdentityProvider;
use App\Rules\PublicHttpsUrl;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Livewire\Attributes\Locked;
use Livewire\Component;

class NewIdentityProvider extends Component
{
    #[Locked]
    public string $uid = '';

    public string $name = '';

    public string $issuer = '';

    public string $client_id = '';

    public string $client_secret = '';

    public string $scopes = 'openid email profile';

    public bool $enforce_email_verified = true;

    public string $groups_claim = 'groups';

    public bool $enabled = true;

    public function mount(Community $realm): void
    {
        abort_if($realm->isAdminRealm(), 404);
        $this->uid = $realm->getShortCode();
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'name' => 'required|string|min:2|max:255',
            'issuer' => ['required', 'url', 'max:255', new PublicHttpsUrl],
            'client_id' => 'required|string|max:255',
            'client_secret' => 'required|string|max:255',
            'scopes' => 'required|string|max:255',
            'enforce_email_verified' => 'boolean',
            'groups_claim' => 'required|string|max:255',
            'enabled' => 'boolean',
        ];
    }

    public function render(): View
    {
        return view('livewire.settings.identity-provider.new-identity-provider')->title(__('identity_providers.new_title'));
    }

    public function save(): RedirectResponse
    {
        $this->authorize('admin', Community::findOrFailByUid($this->uid));
        $this->validate();

        $provider = RealmIdentityProvider::create([
            'realm' => $this->uid,
            'name' => $this->name,
            'issuer' => rtrim($this->issuer, '/'),
            'client_id' => $this->client_id,
            'client_secret' => $this->client_secret,
            'scopes' => $this->scopes,
            'enforce_email_verified' => $this->enforce_email_verified,
            'groups_claim' => $this->groups_claim,
            'enabled' => $this->enabled,
        ]);
        $provider->recordAction('created');

        Flux::toast(variant: 'success', text: __('identity_providers.created_success'));

        return to_route('realms.identity-providers', ['realm' => $this->uid]);
    }
}

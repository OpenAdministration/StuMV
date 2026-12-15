<?php

namespace App\Livewire\Settings\Api;

use App\Ldap\Community;
use App\Models\PassportClient;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Laravel\Passport\ClientRepository;
use Livewire\Attributes\Locked;
use Livewire\Component;

class EditApiClient extends Component
{
    #[Locked]
    public string $clientId;

    #[Locked]
    public string $uid = '';

    public string $name = '';

    /** @var array<int, string> */
    public array $scopes = [];

    public function mount(Community $realm, PassportClient $client): void
    {
        abort_if($realm->isAdminRealm(), 404);
        $this->uid = $realm->getFirstAttribute('ou');

        // OIDC clients now also carry a community_uid - grant_types is what
        // actually distinguishes the two client kinds sharing this table.
        abort_if($client->community_uid !== $this->uid || ! $client->hasGrantType('client_credentials'), 404);

        $this->clientId = $client->id;
        $this->name = $client->name;
        $this->scopes = $client->scopes ?? [];
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'name' => 'required|string|min:3|max:255',
            'scopes' => 'required|array|min:1',
            'scopes.*' => Rule::in(NewApiClient::AVAILABLE_SCOPES),
        ];
    }

    public function render(): View
    {
        return view('livewire.settings.api.edit-api-client')->title(__('api_clients.edit_title'));
    }

    public function save(ClientRepository $clients): void
    {
        $this->validate();

        $client = PassportClient::where('community_uid', $this->uid)->findOrFail($this->clientId);
        abort_unless($client->hasGrantType('client_credentials'), 404);

        $before = $client->activityLogSnapshot();
        $scopesRemoved = array_diff($client->scopes ?? [], $this->scopes) !== [];
        $clients->update($client, $this->name, []);
        $client->forceFill([
            'scopes' => array_values($this->scopes),
        ])->save();
        $client->recordAction('updated', before: $before);

        // a withdrawn scope must not live on in tokens issued before; the client just fetches a new one
        if ($scopesRemoved) {
            $client->tokens()->each(fn ($token) => $token->revoke());
        }

        Flux::toast(variant: 'success', text: __('api_clients.edit_success'));

        $this->redirect(route('realms.api-clients', ['realm' => $this->uid]), navigate: true);
    }
}

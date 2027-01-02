<?php

namespace App\Livewire\Settings\Api;

use App\Ldap\Community;
use App\Models\PassportClient;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Laravel\Passport\ClientRepository;
use Livewire\Attributes\Locked;
use Livewire\Component;

class NewApiClient extends Component
{
    public const AVAILABLE_SCOPES = ['committees', 'groups', 'users', 'address'];

    public string $name = '';

    /** @var array<int, string> */
    public array $scopes = [];

    #[Locked]
    public string $uid = '';

    public ?string $createdClientId = null;

    public ?string $createdClientSecret = null;

    public function mount(Community $realm): void
    {
        abort_if($realm->isAdminRealm(), 404);
        $this->uid = $realm->getFirstAttribute('ou');
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'name' => 'required|string|min:3|max:255',
            'scopes' => 'required|array|min:1',
            'scopes.*' => Rule::in(self::AVAILABLE_SCOPES),
        ];
    }

    public function render(): View
    {
        return view('livewire.settings.api.new-api-client')->title(__('api_clients.new_title'));
    }

    public function save(ClientRepository $clients): void
    {
        $this->authorize('admin', Community::findOrFailByUid($this->uid));
        $this->validate();

        /** @var PassportClient $client */
        $client = $clients->createClientCredentialsGrantClient($this->name);
        $client->forceFill([
            'community_uid' => $this->uid,
            'scopes' => array_values($this->scopes),
        ])->save();
        $client->recordAction('created');

        $this->createdClientId = $client->id;
        $this->createdClientSecret = $client->plainSecret;
    }
}

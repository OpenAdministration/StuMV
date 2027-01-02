<?php

namespace App\Livewire\Settings\IdentityProvider;

use App\Ldap\Community;
use App\Livewire\Concerns\SortsColumns;
use App\Models\RealmIdentityProvider;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ListIdentityProviders extends Component
{
    use SortsColumns;
    use WithPagination;

    #[Locked]
    public string $uid;

    #[Url]
    public string $sortField = 'name';

    #[Url]
    /** @var 'asc'|'desc' */
    public string $sortDirection = 'asc';

    public ?string $deleteProviderId = null;

    public string $deleteProviderName = '';

    public function mount(Community $realm): void
    {
        abort_if($realm->isAdminRealm(), 404);
        $this->uid = $realm->getShortCode();
    }

    protected function sortableColumns(): array
    {
        return ['name', 'enabled'];
    }

    public function render(): View
    {
        $providers = RealmIdentityProvider::where('realm', $this->uid)
            ->orderBy($this->sortColumn(), $this->sortOrder())
            ->paginate(10);

        return view('livewire.settings.identity-provider.list-identity-providers', ['providers' => $providers])
            ->title(__('identity_providers.list_title'));
    }

    public function deletePrepare(string $providerId): void
    {
        $provider = RealmIdentityProvider::where('realm', $this->uid)->findOrFail($providerId);
        $this->deleteProviderId = $provider->id;
        $this->deleteProviderName = $provider->name;
        Flux::modal('delete')->show();
    }

    public function deleteCommit(): void
    {
        $provider = RealmIdentityProvider::where('realm', $this->uid)->findOrFail($this->deleteProviderId);
        $mappings = $provider->mappingsForActivityLog();
        $provider->delete();
        if ($provider->logo_id) {
            Storage::disk('public')->delete('identity-provider-logos/'.$provider->logo_id);
        }
        $provider->recordAction('deleted', $mappings);

        Flux::toast(variant: 'success', text: __('identity_providers.deleted_success'));
        $this->closeDelete();
    }

    public function closeDelete(): void
    {
        Flux::modal('delete')->close();
        $this->reset('deleteProviderId', 'deleteProviderName');
    }
}

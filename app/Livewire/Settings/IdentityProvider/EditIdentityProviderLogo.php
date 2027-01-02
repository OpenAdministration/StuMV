<?php

namespace App\Livewire\Settings\IdentityProvider;

use App\Ldap\Community;
use App\Livewire\Concerns\StoresLogo;
use App\Models\RealmIdentityProvider;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Its own component, like EditOidcClientLogo: an upload sharing a form with deferred fields wipes them. */
class EditIdentityProviderLogo extends Component
{
    use StoresLogo;
    use WithFileUploads;

    #[Locked]
    public string $providerId;

    #[Locked]
    public string $realmUid;

    /** @var TemporaryUploadedFile|null */
    #[Validate(['file', 'mimes:svg,png,jpg,jpeg,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000'])]
    public $logo = null;

    public function mount(string $providerId, string $realmUid): void
    {
        $this->providerId = $providerId;
        $this->realmUid = $realmUid;
        $this->authorizeAdmin();
    }

    public function render(): View
    {
        return view('livewire.settings.identity-provider.edit-identity-provider-logo', [
            'logoId' => $this->provider()->logo_id,
        ]);
    }

    public function updatedLogo(): void
    {
        $this->validateOnly('logo');
        $this->authorizeAdmin();
        /** @var TemporaryUploadedFile $logo */
        $logo = $this->logo;

        $provider = $this->provider();
        $filename = $this->storeLogo($logo, 'identity-provider-logos');
        $this->deleteLogo($provider->logo_id, 'identity-provider-logos');
        $provider->forceFill(['logo_id' => $filename])->save();
        $provider->recordAction('updated');
        $this->reset('logo');

        Flux::toast(variant: 'success', text: __('identity_providers.logo_saved'));
    }

    public function removeLogo(): void
    {
        $this->authorizeAdmin();

        $provider = $this->provider();
        $this->deleteLogo($provider->logo_id, 'identity-provider-logos');
        $provider->forceFill(['logo_id' => null])->save();
        $provider->recordAction('updated');

        Flux::toast(variant: 'success', text: __('identity_providers.logo_removed'));
    }

    private function provider(): RealmIdentityProvider
    {
        return RealmIdentityProvider::where('realm', $this->realmUid)->findOrFail($this->providerId);
    }

    /** Mirrors App\Http\Middleware\CommunityAdmin: this component has no route of its own. */
    private function authorizeAdmin(): void
    {
        $user = auth()->user();
        $community = Community::findByUid($this->realmUid);
        abort_unless($user?->can('admin', $community) || $user?->ldap()->isSuperAdmin(), 403);
    }
}

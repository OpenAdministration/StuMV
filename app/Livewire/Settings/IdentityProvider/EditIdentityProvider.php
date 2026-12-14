<?php

namespace App\Livewire\Settings\IdentityProvider;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Dn;
use App\Ldap\Group;
use App\Ldap\Role;
use App\Models\IdentityProviderGroupMapping;
use App\Models\IdentityProviderRoleMapping;
use App\Models\RealmIdentityProvider;
use App\Rules\PublicHttpsUrl;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Livewire\Attributes\Locked;
use Livewire\Component;

class EditIdentityProvider extends Component
{
    #[Locked]
    public string $providerId;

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

    // "Add mapping" mini-form.
    public string $new_external_group = '';

    public string $new_committee_dn = '';

    public string $new_role_cn = '';

    // Bumped on committee change so Flux rebuilds the role field and re-checks its "no results" hint.
    public int $roleFieldKey = 0;

    public ?int $deleteMappingId = null;

    public string $deleteMappingLabel = '';

    // "Add group mapping" mini-form.
    public string $new_group_external_group = '';

    public string $new_group_dn = '';

    public ?int $deleteGroupMappingId = null;

    public string $deleteGroupMappingLabel = '';

    public function mount(Community $realm, RealmIdentityProvider $provider): void
    {
        abort_if($realm->isAdminRealm(), 404);
        $this->uid = $realm->getShortCode();

        abort_if($provider->realm !== $this->uid, 404);

        $this->providerId = $provider->id;
        $this->name = $provider->name;
        $this->issuer = $provider->issuer;
        $this->client_id = $provider->client_id;
        $this->scopes = $provider->scopes;
        $this->enforce_email_verified = $provider->enforce_email_verified;
        $this->groups_claim = $provider->groups_claim;
        $this->enabled = $provider->enabled;
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'name' => 'required|string|min:2|max:255',
            'issuer' => ['required', 'url', 'max:255', new PublicHttpsUrl],
            'client_id' => 'required|string|max:255',
            // Left blank on mount (see mount()) so the stored secret's length
            // never leaks through the password field's dot count - nullable
            // here means "leave the current secret unchanged".
            'client_secret' => 'nullable|string|max:255',
            'scopes' => 'required|string|max:255',
            'enforce_email_verified' => 'boolean',
            'groups_claim' => 'required|string|max:255',
            'enabled' => 'boolean',
        ];
    }

    private function provider(): RealmIdentityProvider
    {
        return RealmIdentityProvider::where('realm', $this->uid)->findOrFail($this->providerId);
    }

    public function updatedNewCommitteeDn(): void
    {
        $this->roleFieldKey++;
    }

    public function render(): View
    {
        $committees = Committee::fromCommunity($this->uid)->recursive()->get()
            ->filter(fn (Committee $committee): bool => $committee->roles()->exists());
        $roles = collect();

        if (! empty($this->new_committee_dn)) {
            $roles = Committee::findInRealm($this->uid, $this->new_committee_dn)?->roles()->get() ?? collect();
        }

        $mappingRows = $this->provider()->roleMappings()->orderBy('external_group')->get()
            ->map(function (IdentityProviderRoleMapping $mapping): array {
                $committee = Committee::find($mapping->committee_dn);

                return [
                    'mapping' => $mapping,
                    'committee' => $committee,
                    'role' => $committee ? Role::find('cn='.$mapping->role_cn.','.$mapping->committee_dn) : null,
                ];
            });

        $groups = Group::fromCommunity($this->uid)->get();

        $groupMappingRows = $this->provider()->groupMappings()->orderBy('external_group')->get()
            ->map(fn (IdentityProviderGroupMapping $mapping): array => [
                'mapping' => $mapping,
                'group' => Group::find($mapping->group_dn),
            ]);

        return view('livewire.settings.identity-provider.edit-identity-provider', [
            'mappingRows' => $mappingRows,
            'committees' => $committees,
            'roles' => $roles,
            'groups' => $groups,
            'groupMappingRows' => $groupMappingRows,
        ])->title(__('identity_providers.edit_title'));
    }

    public function save(): RedirectResponse
    {
        $this->validate();

        $provider = $this->provider();
        $provider->update(array_filter([
            'name' => $this->name,
            'issuer' => rtrim($this->issuer, '/'),
            'client_id' => $this->client_id,
            'client_secret' => $this->client_secret !== '' ? $this->client_secret : null,
            'scopes' => $this->scopes,
            'enforce_email_verified' => $this->enforce_email_verified,
            'groups_claim' => $this->groups_claim,
            'enabled' => $this->enabled,
        ], fn (string|bool|null $value): bool => $value !== null));
        $provider->recordAction('updated');

        Flux::toast(variant: 'success', text: __('identity_providers.edit_success'));

        return to_route('realms.identity-providers', ['realm' => $this->uid]);
    }

    public function addMapping(): void
    {
        $this->validate([
            'new_external_group' => 'required|string|max:255',
            'new_committee_dn' => 'required|string',
            'new_role_cn' => 'required|string',
        ]);

        $role = Committee::findRoleInRealm($this->uid, $this->new_committee_dn, $this->new_role_cn);
        if ($role === null) {
            $this->addError('new_role_cn', __('tools.invalid_role_selection'));

            return;
        }

        $mapping = $this->provider()->roleMappings()->create([
            'external_group' => $this->new_external_group,
            'committee_dn' => Dn::parentOf($role),
            'role_cn' => (string) $role->getFirstAttribute('cn'),
        ]);
        $this->provider()->recordAction('role_mapping_added', $mapping->only('external_group', 'committee_dn', 'role_cn'));

        $this->reset('new_external_group', 'new_committee_dn', 'new_role_cn');

        Flux::toast(variant: 'success', text: __('identity_providers.mapping_added_success'));
    }

    public function deleteMappingPrepare(int $mappingId): void
    {
        $mapping = $this->provider()->roleMappings()->findOrFail($mappingId);
        $this->deleteMappingId = $mapping->id;
        $this->deleteMappingLabel = $mapping->external_group;
        Flux::modal('delete-mapping')->show();
    }

    public function deleteMappingCommit(): void
    {
        $mapping = $this->provider()->roleMappings()->findOrFail($this->deleteMappingId);
        $mapping->delete();
        $this->provider()->recordAction('role_mapping_removed', $mapping->only('external_group', 'committee_dn', 'role_cn'));

        Flux::toast(variant: 'success', text: __('identity_providers.mapping_deleted_success'));
        $this->closeDeleteMapping();
    }

    public function closeDeleteMapping(): void
    {
        Flux::modal('delete-mapping')->close();
        $this->reset('deleteMappingId', 'deleteMappingLabel');
    }

    public function addGroupMapping(): void
    {
        $this->validate([
            'new_group_external_group' => 'required|string|max:255',
            'new_group_dn' => 'required|string',
        ]);

        $group = Group::findInRealm($this->uid, $this->new_group_dn);
        if ($group === null) {
            $this->addError('new_group_dn', __('tools.invalid_role_selection'));

            return;
        }

        $mapping = $this->provider()->groupMappings()->create([
            'external_group' => $this->new_group_external_group,
            'group_dn' => Dn::of($group),
        ]);
        $this->provider()->recordAction('group_mapping_added', $mapping->only('external_group', 'group_dn'));

        $this->reset('new_group_external_group', 'new_group_dn');

        Flux::toast(variant: 'success', text: __('identity_providers.group_mapping_added_success'));
    }

    public function deleteGroupMappingPrepare(int $mappingId): void
    {
        $mapping = $this->provider()->groupMappings()->findOrFail($mappingId);
        $this->deleteGroupMappingId = $mapping->id;
        $this->deleteGroupMappingLabel = $mapping->external_group;
        Flux::modal('delete-group-mapping')->show();
    }

    public function deleteGroupMappingCommit(): void
    {
        $mapping = $this->provider()->groupMappings()->findOrFail($this->deleteGroupMappingId);
        $mapping->delete();
        $this->provider()->recordAction('group_mapping_removed', $mapping->only('external_group', 'group_dn'));

        Flux::toast(variant: 'success', text: __('identity_providers.group_mapping_deleted_success'));
        $this->closeDeleteGroupMapping();
    }

    public function closeDeleteGroupMapping(): void
    {
        Flux::modal('delete-group-mapping')->close();
        $this->reset('deleteGroupMappingId', 'deleteGroupMappingLabel');
    }
}

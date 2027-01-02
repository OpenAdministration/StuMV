<?php

namespace App\Livewire\Profile;

use App\Ldap\Community;
use App\Ldap\User;
use App\Livewire\Concerns\SortsColumns;
use App\Models\IdentityProviderLink;
use App\Models\IdentityProviderSession;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The external identities that can sign in to an account, see IdentityProviderLink. */
class LinkedAccounts extends Component
{
    use SortsColumns;

    #[Locked]
    public string $realm_uid;

    #[Locked]
    public string $currentUsername;

    #[Locked]
    public ?int $unlinkId = null;

    #[Locked]
    public string $unlinkName = '';

    public string $sortField = 'provider_name';

    /** @var 'asc'|'desc' */
    public string $sortDirection = 'asc';

    public function mount(Community $realm, string $username): void
    {
        $this->authorize('manageProfile', [User::class, $realm, $username]);
        $this->realm_uid = $realm->getShortCode();
        $this->currentUsername = $username;
    }

    protected function sortableColumns(): array
    {
        return ['provider_name', 'created_at'];
    }

    public function render(): View
    {
        $user = $this->ldapUser();

        return view('livewire.profile.linked-accounts', [
            'links' => $this->links()->withAggregate('provider', 'name')->orderBy($this->sortColumn(), $this->sortOrder())->get(),
            'givenName' => $user->getFirstAttribute('givenName'),
            'sn' => $user->getFirstAttribute('sn'),
        ])->title(__('profile.linked_accounts'));
    }

    public function unlinkPrepare(int $linkId): void
    {
        $link = $this->links()->with('provider')->findOrFail($linkId);
        $this->unlinkId = $link->id;
        $this->unlinkName = (string) $link->provider?->name;
        Flux::modal('unlink')->show();
    }

    public function unlinkCommit(): void
    {
        $this->authorize('manageProfile', [User::class, Community::findOrFailByUid($this->realm_uid), $this->currentUsername]);

        $link = $this->links()->with(['provider', 'user'])->findOrFail($this->unlinkId);
        $link->delete();
        $this->endSessionsOf($link);
        $this->ldapUser()->recordAction('member.identity_provider_unlinked', $this->realm_uid, ['identity_provider' => $link->provider?->name]);

        Flux::toast(variant: 'success', text: __('profile.unlink_account_success'));
        $this->closeUnlink();
    }

    public function closeUnlink(): void
    {
        Flux::modal('unlink')->close();
        $this->reset('unlinkId', 'unlinkName');
    }

    /** Whoever signed in through the link must not stay signed in; the visitor's own session is kept. */
    private function endSessionsOf(IdentityProviderLink $link): void
    {
        $sessions = IdentityProviderSession::where('provider_id', $link->provider_id)
            ->where('external_sub', $link->external_sub)
            ->where('session_id', '!=', session()->getId())
            ->get();

        foreach ($sessions as $session) {
            resolve('session')->getHandler()->destroy($session->session_id);
        }

        IdentityProviderSession::whereKey($sessions->modelKeys())->delete();
    }

    /** @return Builder<IdentityProviderLink> */
    private function links(): Builder
    {
        return IdentityProviderLink::whereHas('user', fn (Builder $query) => $query
            ->where('username', $this->currentUsername)
            ->where('realm', $this->realm_uid));
    }

    private function ldapUser(): User
    {
        return User::query()
            ->in(Community::findOrFailByUid($this->realm_uid)->peopleDn())
            ->where('uid', '=', $this->currentUsername)
            ->first() ?? abort(404);
    }
}

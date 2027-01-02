<?php

namespace App\Livewire\Realm;

use App\Ldap\Community;
use App\Ldap\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use LdapRecord\LdapRecordException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Rule;
use Livewire\Component;

class NewAdmin extends Component
{
    /** @var array<int, string> */
    #[Rule('required|array')]
    public array $dn = [];

    #[Locked]
    public string $realm_uid = '';

    public function mount(Community $realm): void
    {
        $this->realm_uid = $realm->getFirstAttribute('ou');
    }

    public function render(): View
    {
        $community = Community::findOrFailByUid($this->realm_uid);
        $userList = User::query()->in($community->peopleDn())->select(['cn', 'uid'])->get();
        $admins = $community->adminsGroup()->members()->get();
        $adminDns = $admins->modelDns()->toBase();
        $selectable_users = $userList->filter(fn ($user) => $adminDns->doesntContain($user->getDn()))
            ->sortBy(fn ($user): string => mb_strtolower((string) $user->getFirstAttribute('cn')), SORT_NATURAL)
            ->values();

        return view('livewire.realm.new-admin', [
            'selectable_users' => $selectable_users,
            'community' => $community,
        ])->title(__('realms.admins_new_title', ['realm' => $this->realm_uid]));
    }

    /** @return false|RedirectResponse */
    public function save()
    {
        $this->validate();
        $realm = Community::findOrFailByUid($this->realm_uid);
        $this->authorize('add_admin', $realm);
        foreach ($this->dn as $dn) {
            try {
                $user = User::findOrFail($dn);
                // dn is client state; only this realm's own members qualify
                abort_unless(Community::membershipFor($user) === $realm->getShortCode(), 404);
                $realm->adminsGroup()->members()->attach($user);
                $user->recordAction('realm_admin.added', $realm->getShortCode());

                Flux::toast(variant: 'success', text: __('realms.added_new_admin'));
            } catch (LdapRecordException $exception) {
                Flux::toast(variant: 'danger', text: $exception->getMessage());

                return false;
            }
        }

        return to_route('realms.admins', ['realm' => $this->realm_uid]);
    }
}

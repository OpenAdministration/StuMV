<?php

namespace App\Livewire\Realm;

use App\Ldap\Community;
use App\Ldap\User;
use Flux\Flux;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use LdapRecord\LdapRecordException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Rule;
use Livewire\Component;

class NewModerator extends Component
{
    /** @var array<int, string> */
    #[Rule('required')]
    public array $dn = [];

    #[Locked]
    public string $realm_uid = '';

    public function mount(Community $realm): void
    {
        $this->realm_uid = $realm->getFirstAttribute('ou');
    }

    public function render(): Factory|View|Application
    {
        $c = Community::findOrFailByUid($this->realm_uid);
        $userList = User::query()->in($c->peopleDn())->get();
        $moderators = $c->moderatorsGroup()->members()->get();
        // baseCollection does like strings in contains, ldapCollection does not...
        $moderatorDns = $moderators->modelDns()->toBase();
        $selectable_users = $userList->filter(fn ($user) => $moderatorDns->doesntContain($user->getDn()))
            ->sortBy(fn ($user): string => mb_strtolower((string) $user->getFirstAttribute('cn')), SORT_NATURAL)
            ->values();

        return view('livewire.realm.new-moderator', [
            'community' => $c,
            'selectable_users' => $selectable_users,
        ]);
    }

    /** @return false|RedirectResponse */
    public function save()
    {
        $this->validate();
        $realm = Community::findOrFailByUid($this->realm_uid);
        $this->authorize('add_moderator', $realm);
        foreach ($this->dn as $dn) {
            try {
                $user = User::findOrFail($dn);
                // dn is client state; only this realm's own members qualify
                abort_unless(Community::membershipFor($user) === $realm->getShortCode(), 404);
                $realm->moderatorsGroup()->members()->attach($user);
                $user->recordAction('realm_moderator.added', $realm->getShortCode());

                Flux::toast(variant: 'success', text: __('common.added_new_moderator'));
            } catch (LdapRecordException $exception) {
                $this->addError('dn', $exception->getMessage());

                return false;
            }
        }

        return to_route('realms.mods', ['realm' => $this->realm_uid]);
    }
}

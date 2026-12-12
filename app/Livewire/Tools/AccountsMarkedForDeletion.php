<?php

namespace App\Livewire\Tools;

use App\Ldap\Community;
use App\Ldap\User as LdapUser;
use App\Models\AccountDeletionMark;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class AccountsMarkedForDeletion extends Component
{
    #[Locked]
    public string $uid;

    public function mount(Community $realm): void
    {
        $this->uid = $realm->getShortCode();
    }

    public function render(): View
    {
        $community = Community::findOrFailByUid($this->uid);
        $marks = AccountDeletionMark::where('realm', $this->uid)->orderBy('delete_after')->orderBy('username')->get();

        $names = $marks->isEmpty()
            ? collect()
            : LdapUser::query()->in($community->peopleDn())->whereIn('uid', $marks->pluck('username')->all())->get()
                ->mapWithKeys(fn (LdapUser $user): array => [(string) $user->getFirstAttribute('uid') => (string) $user->getFirstAttribute('cn')]);

        return view('livewire.tools.accounts-marked-for-deletion', [
            'marks' => $marks,
            'names' => $names,
            'isAdmin' => User::current()->can('admin', $community),
            'configured' => config('accounts.inactive_after_days') !== null,
        ])->title(__('tools.marked_for_deletion_headline'));
    }
}

<?php

namespace App\Livewire\Profile;

use App\Ldap\Community;
use App\Ldap\User;
use App\Providers\RouteServiceProvider;
use App\Support\LdapPassword;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

class ChangePassword extends Component
{
    #[Validate]
    public string $password;

    #[Validate]
    public string $password_confirmation;

    #[Locked]
    public string $realm_uid;

    /** @var string */
    #[Locked]
    public $currentUsername;

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'password' => [
                'required',
                Password::default(),
                'confirmed',
            ],
        ];
    }

    public function mount(Community $realm, string $username): void
    {
        $this->authorize('manageProfile', [User::class, $realm, $username]);
        $this->realm_uid = $realm->getShortCode();
        $this->currentUsername = $username;
    }

    protected function findLdapUser(): User
    {
        return User::query()
            ->in(Community::findOrFailByUid($this->realm_uid)->peopleDn())
            ->where('uid', '=', $this->currentUsername)
            ->first() ?? abort(404);
    }

    public function render(): View
    {
        $user = $this->findLdapUser();
        $givenName = $user->getFirstAttribute('givenName');
        $sn = $user->getFirstAttribute('sn');

        return view('livewire.profile.change-password', [
            'givenName' => $givenName,
            'sn' => $sn,
        ])->title(__('profile.change_password_title'));
    }

    public function save(): Redirector|RedirectResponse
    {
        $this->validate();
        $ldapUser = $this->findLdapUser();
        $ldapUser->setAttribute('userPassword', LdapPassword::hash($this->password));
        $ldapUser->save();
        $ldapUser->recordAction('profile.password_changed', $this->realm_uid);

        Flux::toast(variant: 'success', text: __('profile.password_changed'));

        return redirect(RouteServiceProvider::home());
    }
}

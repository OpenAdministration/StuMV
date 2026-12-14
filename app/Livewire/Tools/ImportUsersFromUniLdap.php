<?php

namespace App\Livewire\Tools;

use App\Ldap\Community;
use App\Ldap\Uni\User as UniLdapUser;
use App\Ldap\User;
use App\Livewire\Concerns\LowercasesIdentifiers;
use App\Rules\UniqueEmail;
use App\Support\Accounts\DatabaseUserProvisioner;
use App\Support\Auth\LdapPassword;
use Flux\Flux;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use LdapRecord\LdapRecordException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

class ImportUsersFromUniLdap extends Component
{
    use LowercasesIdentifiers;

    #[Locked]
    public string $uid;

    public bool $searchCompleted = false;

    public bool $userNotFound = false;

    public string $email = '';

    #[Validate('required|string|min:3|max:255|regex:/^[0-9a-z_\-\.]*$/')]
    public string $username = '';

    #[Validate('required|string|max:255')]
    public string $firstname = '';

    #[Validate('required|string|max:255')]
    public string $lastname = '';

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'email' => [
                'required',
                'email',
                new UniqueEmail(Community::findByOrFail('ou', $this->uid)),
            ],
        ];
    }

    public function mount(Community $realm): void
    {
        abort_unless(filled(config('ldap.connections.uni.base_dn')), 404);

        $this->uid = $realm->getFirstAttribute('ou');
    }

    public function render(): Factory|View
    {
        return view('livewire.tools.import-users-from-uni-ldap');
    }

    public function getUserData(): void
    {
        $this->searchCompleted = false;

        try {
            $matches = UniLdapUser::where('mail', '=', $this->email)->get();
        } catch (LdapRecordException) {
            $matches = collect();
        }

        if ($matches->count() === 1) {
            $entry = $matches->first();
            $this->firstname = $entry->getFirstAttribute('givenname');
            $this->lastname = $entry->getFirstAttribute('sn');

            $split = explode('@', $this->email);
            $this->username = str_replace(['-', '_', '.'], '', $split[0]);
        } else {
            $this->userNotFound = true;
        }

        $this->searchCompleted = true;
    }

    public function createUser(): void
    {
        $this->validate();

        $community = Community::findByOrFail('ou', $this->uid);

        // Add user to LDAP
        $user = new User([
            'uid' => $this->username,
            'cn' => trim($this->firstname.' '.$this->lastname),
            'sn' => $this->lastname,
            'givenName' => $this->firstname,
            'mail' => $this->email,
            'userPassword' => LdapPassword::hash((string) Str::uuid()),
            // usually ldap SHOULD hash it itself - did not work
        ]);
        $user->setDn("uid=$this->username,".$community->peopleDn());
        try {
            $user->save();
            // entryUUID is server-assigned, the database row links to it
            $user->refresh();
            $user->recordAction('member.imported', $this->uid);

            DatabaseUserProvisioner::ensure($community, $user)->markEmailAsVerified();

            Flux::toast(variant: 'success', text: __('tools.userCreatedSuccessfully'));

            $this->searchCompleted = false;
            $this->email = '';
            $this->username = '';
            $this->firstname = '';
            $this->lastname = '';
        } catch (LdapRecordException $ldapRecordException) {
            report($ldapRecordException);
            $this->addError('username', $ldapRecordException->getDetailedError()?->getErrorMessage() ?? __('user.error.registration_failed'));
        }
    }
}

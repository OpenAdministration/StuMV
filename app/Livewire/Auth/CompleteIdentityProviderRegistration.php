<?php

namespace App\Livewire\Auth;

use App\Ldap\Community;
use App\Ldap\User;
use App\Livewire\Concerns\AsksForTermsOnRegistration;
use App\Models\IdentityProviderLink;
use App\Models\IdentityProviderSession;
use App\Models\RealmBranding;
use App\Models\RealmIdentityProvider;
use App\Providers\RouteServiceProvider;
use App\Support\Accounts\Username;
use App\Support\Auth\LdapPassword;
use App\Support\Auth\RealmContext;
use App\Support\Auth\TwoFactorEnforcement;
use App\Support\Sync\IdentityProviderGroupRoleSync;
use App\Support\Sync\IdentityProviderGroupSync;
use App\Support\TermsOfUse;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use LdapRecord\LdapRecordException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

class CompleteIdentityProviderRegistration extends Component
{
    use AsksForTermsOnRegistration;

    #[Locked]
    public string $realm_uid;

    #[Locked]
    public ?string $provider_id = null;

    #[Locked]
    public string $email = '';

    #[Validate(Username::RULES, message: Username::MESSAGES)]
    public string $username = '';

    #[Validate('required|string|max:255')]
    public string $first_name = '';

    #[Validate('required|string|max:255')]
    public string $last_name = '';

    public function mount(Community $realm): void
    {
        abort_if($realm->isAdminRealm(), 404);
        $this->realm_uid = $realm->getShortCode();

        $pending = $this->pending();

        $this->provider_id = $pending['provider_id'];
        $this->email = $pending['email'];
        $this->first_name = $pending['given_name'] ?? '';
        $this->last_name = $pending['family_name'] ?? '';
        $this->rememberTermsVersion();
    }

    /** @return array<string, mixed> */
    protected function pending(): array
    {
        $pending = session('identity_provider_pending');

        abort_unless(
            is_array($pending) && ($pending['realm'] ?? null) === $this->realm_uid,
            404
        );

        return $pending;
    }

    public function render(): View
    {
        $branding = RealmBranding::forRealm($this->realm_uid);

        return view('livewire.auth.complete-identity-provider-registration', ['branding' => $branding, 'termsContent' => $this->termsContent()])
            ->layout('layouts.guest', ['branding' => $branding])
            ->title(__('identity_providers.complete_registration_title'));
    }

    public function save(): ?RedirectResponse
    {
        $this->validate();
        $this->validateTerms();

        $pending = $this->pending();
        $community = Community::findOrFailByUid($this->realm_uid);
        $randomPassword = Str::random(40);

        $user = new User([
            'uid' => $this->username,
            'cn' => $this->first_name.' '.$this->last_name,
            'sn' => $this->last_name,
            'givenName' => $this->first_name,
            'mail' => $pending['email'],
            'userPassword' => LdapPassword::hash($randomPassword),
        ]);
        $user->setDn("uid=$this->username,".$community->peopleDn());

        try {
            $user->save();
            $user->refresh();

            resolve(RealmContext::class)->set($community);
            Auth::validate(['uid' => $this->username, 'password' => $randomPassword]);

            $eloquentUser = \App\Models\User::where('uid', $user->getConvertedGuid())->firstOrFail();
            $eloquentUser->forceFill([
                'realm' => $community->getFirstAttribute('ou'),
                // only an address the provider explicitly vouches for; otherwise StuMV asks
                'email_verified_at' => ($pending['email_verified'] ?? false) === true ? now() : null,
            ])->save();
            $provider = is_string($pending['provider_id'] ?? null) ? RealmIdentityProvider::find($pending['provider_id']) : null;
            $user->recordAction('member.registered', $this->realm_uid, $provider ? ['identity_provider' => $provider->name] : [], $eloquentUser);

            Auth::login($eloquentUser);
            session()->regenerate();
            session()->put('auth_time', time());
            TwoFactorEnforcement::markIdentityProviderLogin(session()->driver());
            $this->recordTermsAcceptance($this->username);
            TermsOfUse::markChecked(session()->driver());
            session()->forget('identity_provider_pending');

            if (! $eloquentUser->hasVerifiedEmail()) {
                // Deferred - QUEUE_CONNECTION is "sync" with no worker.
                dispatch(fn () => event(new Registered($eloquentUser)))->afterResponse();
            }

            if ($provider) {
                if (! empty($pending['claims']['sub'])) {
                    IdentityProviderLink::create([
                        'provider_id' => $provider->id,
                        'external_sub' => $pending['claims']['sub'],
                        'user_id' => $eloquentUser->id,
                    ]);
                }

                resolve(IdentityProviderGroupRoleSync::class)->apply($provider, $this->username, $pending['claims'] ?? []);
                resolve(IdentityProviderGroupSync::class)->apply($provider, $this->username, $pending['claims'] ?? []);

                if (! empty($pending['claims']['sub'])) {
                    IdentityProviderSession::create([
                        'provider_id' => $provider->id,
                        'external_sub' => $pending['claims']['sub'],
                        'session_id' => session()->getId(),
                    ]);
                }
            }

            return redirect()->intended(RouteServiceProvider::home($this->realm_uid));
        } catch (LdapRecordException $ldapRecordException) {
            report($ldapRecordException);
            $this->addError('username', $ldapRecordException->getDetailedError()?->getErrorMessage() ?? __('user.error.registration_failed'));
        }

        return null;
    }
}

<?php

namespace App\Livewire\Profile;

use App\Jobs\SyncPeopleToMailmanLists;
use App\Ldap\Community;
use App\Ldap\User;
use App\Models\AccountDeletionMark;
use App\Models\GroupMailmanList;
use App\Models\User as DbUser;
use App\Support\Accounts\AccountPurger;
use App\Support\Accounts\DatabaseUserProvisioner;
use App\Support\Auth\EndsAuthenticatedSession;
use App\Support\Auth\EndsUserSessions;
use App\Support\Auth\LdapPassword;
use App\Support\LocalUrl;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Account extends Component
{
    #[Locked]
    public string $realm_uid;

    #[Locked]
    public string $currentUsername;

    #[Locked]
    public string $afterDeleteUrl;

    public bool $userIsActive = true;

    public bool $keepWhenInactive = false;

    public bool $keepOnListsWhenLocked = false;

    public string $deleteConfirmation = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $current_password = '';

    public string $current_code = '';

    public function mount(Community $realm, string $username): void
    {
        $this->authorize('manageProfile', [User::class, $realm, $username]);
        $this->realm_uid = $realm->getShortCode();
        $this->currentUsername = $username;
        $user = $this->findUserWithLockStatus();
        $this->userIsActive = ! $this->isLocked($user);
        $account = DbUser::where('uid', $user->getConvertedGuid())->first(['keep_when_inactive', 'keep_on_lists_when_locked']);
        $this->keepWhenInactive = (bool) $account?->keep_when_inactive;
        $this->keepOnListsWhenLocked = (bool) $account?->keep_on_lists_when_locked;
        $this->afterDeleteUrl = $this->resolveAfterDeleteUrl();
    }

    /** The page the account was opened from, unless it belongs to the profile that is about to disappear. */
    protected function resolveAfterDeleteUrl(): string
    {
        $fallback = route('realms.members', ['realm' => $this->realm_uid]);
        $previous = LocalUrl::previous($fallback);
        $profilePath = parse_url(route('profile', ['realm' => $this->realm_uid, 'username' => $this->currentUsername]), PHP_URL_PATH);
        $previousPath = (string) parse_url($previous, PHP_URL_PATH);

        return $previousPath === $profilePath || str_starts_with($previousPath, $profilePath.'/') ? $fallback : $previous;
    }

    public function render(): View
    {
        $user = $this->findUserWithLockStatus();

        return view('livewire.profile.account', [
            'givenName' => $user->getFirstAttribute('givenName'),
            'sn' => $user->getFirstAttribute('sn'),
            'canToggleActive' => DbUser::current()->can('admin', $this->community()),
            'inactiveCleanup' => config('accounts.inactive_after_days') !== null,
            'hasMailingLists' => GroupMailmanList::where('realm', $this->realm_uid)->exists(),
            'canDelete' => $this->canDelete(),
            'confirmsCurrentPassword' => $this->isOwnAccount(),
            'confirmsCurrentCode' => $this->isOwnAccount() && $user->hasTotp(),
            'community' => $this->community(),
        ])->title(__('profile.account'));
    }

    public function updatedUserIsActive(): void
    {
        $this->authorize('admin', $this->community());

        $user = $this->findUserWithLockStatus();
        if ($this->userIsActive !== $user->hasAttribute('pwdAccountLockedTime')) {
            return;
        }

        if ($this->userIsActive) {
            $user->removeAttribute('pwdAccountLockedTime');
        } else {
            $user->setAttribute('pwdAccountLockedTime', '00000101000000Z');
        }
        $user->save();

        // sessions and tokens issued before the lock would otherwise keep working
        $account = $this->userIsActive ? null : DbUser::where('uid', $user->getConvertedGuid())->first();
        if ($account !== null) {
            resolve(EndsUserSessions::class)->end($account);
        }

        $user->recordAction($this->userIsActive ? 'member.unlocked' : 'member.locked', $this->realm_uid);
        $this->syncMailmanListsAfterResponse($user);
        Flux::toast(variant: 'success', text: __('common.saved'));
    }

    public function updatedKeepWhenInactive(): void
    {
        $this->authorize('admin', $this->community());

        $user = $this->findUserWithLockStatus();
        DatabaseUserProvisioner::ensure($this->community(), $user)
            ->forceFill(['keep_when_inactive' => $this->keepWhenInactive])
            ->save();
        if ($this->keepWhenInactive) {
            AccountDeletionMark::where('ldap_uid', $user->getConvertedGuid())->delete();
        }

        $user->recordAction($this->keepWhenInactive ? 'member.kept_when_inactive' : 'member.not_kept_when_inactive', $this->realm_uid);
        Flux::toast(variant: 'success', text: __('common.saved'));
    }

    public function updatedKeepOnListsWhenLocked(): void
    {
        $this->authorize('admin', $this->community());

        $user = $this->findUserWithLockStatus();
        DatabaseUserProvisioner::ensure($this->community(), $user)
            ->forceFill(['keep_on_lists_when_locked' => $this->keepOnListsWhenLocked])
            ->save();

        $user->recordAction($this->keepOnListsWhenLocked ? 'member.kept_on_lists_when_locked' : 'member.not_kept_on_lists_when_locked', $this->realm_uid);
        $this->syncMailmanListsAfterResponse($user);
        Flux::toast(variant: 'success', text: __('common.saved'));
    }

    public function changePassword(): void
    {
        $this->authorize('manageProfile', [User::class, $this->community(), $this->currentUsername]);
        $this->validate(['password' => ['required', Password::default(), 'confirmed']]);

        $user = $this->findUserWithLockStatus();
        if ($this->isOwnAccount() && ! $this->currentPasswordConfirmed($user)) {
            return;
        }
        $user->setAttribute('userPassword', LdapPassword::hash($this->password));
        $user->save();
        $user->recordAction('profile.password_changed', $this->realm_uid);

        $account = DbUser::where('username', $this->currentUsername)->where('realm', $this->realm_uid)->first();
        if ($account !== null) {
            resolve(EndsUserSessions::class)->end($account, keepCurrent: $this->isOwnAccount());
        }

        $this->reset('password', 'password_confirmation', 'current_password', 'current_code');
        Flux::modal('change-password')->close();
        Flux::toast(variant: 'success', text: __('profile.password_changed'));
    }

    public function deleteAccount(EndsAuthenticatedSession $session): void
    {
        abort_unless($this->canDelete(), 403);

        $this->validate(
            ['deleteConfirmation' => ['required', 'in:'.$this->currentUsername]],
            ['deleteConfirmation.in' => __('profile.delete_account_confirmation_mismatch')],
        );

        if ($this->isOwnAccount()) {
            $session->end();
            AccountPurger::purge($this->community(), $this->currentUsername);

            $this->redirect(route('realm.login', ['realm' => $this->realm_uid]));

            return;
        }

        AccountPurger::purge($this->community(), $this->currentUsername);
        Flux::toast(variant: 'success', text: __('profile.delete_account_success'));

        $this->redirect($this->afterDeleteUrl, navigate: true);
    }

    // A taken-over session alone must not be enough to lock the owner out; the otp overlay expects password and code together
    private function currentPasswordConfirmed(User $user): bool
    {
        $throttleKey = 'password-change:'.$this->realm_uid.'|'.$this->currentUsername;
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $this->addError('current_password', __('profile.two_factor.throttle', ['seconds' => RateLimiter::availableIn($throttleKey)]));

            return false;
        }

        if (! $user->checkPassword($this->current_password.($user->hasTotp() ? $this->current_code : ''))) {
            RateLimiter::hit($throttleKey);
            $this->addError('current_password', __($user->hasTotp() ? 'auth.two_factor_failed' : 'auth.password'));

            return false;
        }

        RateLimiter::clear($throttleKey);

        return true;
    }

    private function canDelete(): bool
    {
        return $this->isOwnAccount() || DbUser::current()->can('remove_member', $this->community());
    }

    private function isOwnAccount(): bool
    {
        $user = DbUser::current();

        return $user->username === $this->currentUsername && $user->realm === $this->realm_uid;
    }

    private function community(): Community
    {
        return Community::findOrFailByUid($this->realm_uid);
    }

    private function isLocked(User $user): bool
    {
        return $user->getFirstAttribute('pwdAccountLockedTime') === '00000101000000Z';
    }

    /** pwdAccountLockedTime is operational, so it has to be selected explicitly. */
    private function syncMailmanListsAfterResponse(User $user): void
    {
        $sync = SyncPeopleToMailmanLists::onAllLists($this->realm_uid, (string) $user->getFirstAttribute('uid'));
        app()->terminating(fn () => rescue(fn () => dispatch_sync($sync), report: true));
    }

    private function findUserWithLockStatus(): User
    {
        return User::query()
            ->in($this->community()->peopleDn())
            ->select(['*', 'pwdAccountLockedTime'])
            ->where('uid', '=', $this->currentUsername)
            ->first() ?? abort(404);
    }
}

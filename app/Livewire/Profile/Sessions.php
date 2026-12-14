<?php

namespace App\Livewire\Profile;

use App\Ldap\Community;
use App\Ldap\User;
use App\Models\User as EloquentUser;
use App\Support\Auth\UserAgentParser;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Sessions extends Component
{
    #[Locked]
    public string $realm_uid;

    /** @var string */
    #[Locked]
    public $currentUsername;

    public string $sortField = 'last_activity';

    /** @var 'asc'|'desc' */
    public string $sortDirection = 'desc';

    public function mount(Community $realm, string $username): void
    {
        $this->authorize('manageProfile', [User::class, $realm, $username]);
        $this->realm_uid = $realm->getShortCode();
        $this->currentUsername = $username;
    }

    public function sortBy(string $field): void
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortDirection = 'asc';
            $this->sortField = $field;
        }
    }

    private function eloquentUser(): EloquentUser
    {
        return EloquentUser::where('username', $this->currentUsername)
            ->where('realm', $this->realm_uid)
            ->firstOrFail();
    }

    public function render(): View
    {
        $peopleDn = Community::findOrFailByUid($this->realm_uid)->peopleDn();

        $ldapUser = User::query()
            ->in($peopleDn)
            ->select(['*', 'pwdLastSuccess'])
            ->where('uid', '=', $this->currentUsername)
            ->first() ?? abort(404);

        $lastLogin = $ldapUser->lastLogin(
            EloquentUser::where('realm', $this->realm_uid)->where('username', $this->currentUsername)->value('last_login_at')
        );

        // The "device" column is displayed as a parsed description
        // (UserAgentParser), but sorted by the raw user_agent column it's
        // derived from - same grouping in practice, without needing to sort
        // the collection in PHP after the map() below.
        $sortColumn = $this->sortField === 'device' ? 'user_agent' : $this->sortField;

        $sessions = DB::table('sessions')
            ->where('user_id', $this->eloquentUser()->id)
            ->orderBy($sortColumn, $this->sortDirection)
            ->get()
            ->map(function ($session) {
                $session->device_description = UserAgentParser::describe($session->user_agent) ?? '—';
                $session->current = $session->id === session()->getId();
                // the page only ever sees a hash of the id
                $session->key = self::keyOf($session->id);
                unset($session->id, $session->payload);

                return $session;
            });

        return view('livewire.profile.sessions', [
            'sessions' => $sessions,
            'givenName' => $ldapUser->getFirstAttribute('givenName'),
            'sn' => $ldapUser->getFirstAttribute('sn'),
            'lastLogin' => $lastLogin,
        ])->title(__('profile.sessions'));
    }

    /**
     * Ends one specific session, never the visitor's own current one - that
     * always goes through the normal logout flow instead (which also tears
     * down the auth guard and back-channel-notifies OIDC clients, not just
     * the session store - see App\Support\Auth\EndsAuthenticatedSession).
     */
    public function logoutSession(string $key): void
    {
        $this->authorize('manageProfile', [User::class, Community::findOrFailByUid($this->realm_uid), $this->currentUsername]);

        // only among this account's own sessions
        $sessionId = DB::table('sessions')
            ->where('user_id', $this->eloquentUser()->id)
            ->pluck('id')
            ->first(fn (string $id): bool => hash_equals(self::keyOf($id), $key));

        abort_if($sessionId === null, 404);
        abort_if($sessionId === session()->getId(), 403);

        resolve('session')->getHandler()->destroy($sessionId);
        $this->rotateRememberToken();

        Flux::toast(variant: 'success', text: __('profile.session_logged_out_success'));
    }

    /** "Remember me" cookies would sign ended devices straight back in; this device keeps its own. */
    private function rotateRememberToken(): void
    {
        $user = $this->eloquentUser();
        $user->setRememberToken(Str::random(60));
        $user->save();

        $guard = Auth::guard();
        if ($guard->id() === $user->id && request()->cookies->has($guard->getRecallerName())) {
            (fn () => $this->queueRecallerCookie($user))->call($guard);
        }
    }

    private static function keyOf(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    /**
     * Ends every session for this user except the visitor's own current one.
     */
    public function logoutOtherSessions(): void
    {
        $this->authorize('manageProfile', [User::class, Community::findOrFailByUid($this->realm_uid), $this->currentUsername]);

        $otherSessionIds = DB::table('sessions')
            ->where('user_id', $this->eloquentUser()->id)
            ->where('id', '!=', session()->getId())
            ->pluck('id');

        foreach ($otherSessionIds as $sessionId) {
            resolve('session')->getHandler()->destroy($sessionId);
        }
        $this->rotateRememberToken();

        Flux::toast(variant: 'success', text: __('profile.other_sessions_logged_out_success'));
        $this->closeLogoutOtherSessionsModal();
    }

    public function closeLogoutOtherSessionsModal(): void
    {
        Flux::modal('logout-other-sessions')->close();
    }
}

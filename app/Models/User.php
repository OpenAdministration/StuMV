<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use LdapRecord\Laravel\Auth\AuthenticatesWithLdap;
use LdapRecord\Laravel\Auth\LdapAuthenticatable;
use LdapRecord\Models\ModelNotFoundException;

/**
 * @property ?string $uid LDAP entryUUID; added by a loop migration Larastan cannot read.
 * @property ?Carbon $last_login_at
 * @property bool $keep_when_inactive never marked for deletion as an inactive account
 * @property bool $keep_on_lists_when_locked stays on mailing lists while locked
 */
#[Fillable([
    'full_name',
    'username',
    'email',
    'password',
    'realm',
])]
#[Hidden([
    'password',
    'remember_token',
])]
#[Table(name: 'user')]
class User extends Authenticatable implements LdapAuthenticatable, MustVerifyEmail, OAuthenticatable
{
    use AuthenticatesWithLdap;
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;

    /**
     * {@inheritDoc}
     */
    public function getLdapGuidColumn(): string
    {
        // openLdap specific
        return 'uid';
    }

    /**
     * @return \App\Ldap\User Returns the equivalent LDAP user
     */
    public function ldap(): \App\Ldap\User
    {
        // $this->uid actually stores the LDAP entryUUID (see getLdapGuidColumn()
        // above), not the uid attribute - a GUID lookup anchors to this specific
        // physical entry, unlike a username search which is ambiguous once the
        // same username can belong to independent accounts in different realms.
        if ($this->uid === null) {
            throw new ModelNotFoundException("User {$this->username} has no LDAP entry.");
        }

        return \App\Ldap\User::query()->findByGuidOrFail($this->uid);
    }

    /** For code behind the auth middleware; a guest here is sent to the login. */
    public static function current(): self
    {
        $user = Auth::user();
        if (! $user instanceof self) {
            throw new AuthenticationException;
        }

        return $user;
    }

    /**
     * Same as ldap(), but returns null instead of aborting when this account
     * has no matching LDAP entry (e.g. mid-registration/email-verification).
     */
    public function ldapOrNull(): ?\App\Ldap\User
    {
        return $this->uid ? \App\Ldap\User::query()->findByGuid($this->uid) : null;
    }

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    #[\Override]
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'keep_when_inactive' => 'boolean',
            'keep_on_lists_when_locked' => 'boolean',
        ];
    }
}

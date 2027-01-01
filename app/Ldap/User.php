<?php

namespace App\Ldap;

use App\Ldap\Scopes\AddMemberOfAttributeScope;
use App\Ldap\Traits\SearchScopeTrait;
use App\Models\User as DbUser;
use App\Support\Accounts\RegistrationLock;
use App\Support\ActivityLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use LdapRecord\Models\Collection;
use LdapRecord\Models\ModelDoesNotExistException;
use LdapRecord\Models\OpenLDAP\Group;
use LdapRecord\Models\Relations\HasMany;

class User extends \LdapRecord\Models\OpenLDAP\User
{
    use SearchScopeTrait;

    /**
     * The "booting" method of the model.
     */
    #[\Override]
    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope(new AddMemberOfAttributeScope);
    }

    public static function findInRealm(string $realm, string $username): ?static
    {
        return self::query()->in(Community::peopleDnFor($realm))->where('uid', '=', $username)->first();
    }

    /**
     * Queried in batches: LdapRecord silently returns a cut-off result once the server's size limit (OpenLDAP: 500) is hit.
     *
     * @param  array<int, string>  $values
     * @param  array<int, string>  $columns
     * @return Collection<int, static>
     */
    public static function findManyIn(string $peopleDn, array $values, array $columns = ['*'], string $attribute = 'uid'): Collection
    {
        $users = new Collection;
        foreach (array_chunk(array_values(array_unique($values)), max(1, (int) config('ldap.batch_size', 100))) as $chunk) {
            $users = $users->concat(self::query()->in($peopleDn)->select($columns)->whereIn($attribute, $chunk)->get());
        }

        return $users;
    }

    /**
     * "mail" is multi-valued in inetOrgPerson. The first value is this
     * account's primary address - the immutable one everything outside
     * identity-provider account matching reads (the account dropdown,
     * notifications, password resets, Mailman) via getFirstAttribute('mail')
     * and the "email" column synced from it. Any further values are
     * additional addresses, which exist purely so a login through an external
     * identity provider can find the right account when the provider asserts
     * one of them instead of the primary.
     *
     * LDAP itself gives an attribute's values no defined order, so that
     * "first value" convention only holds because every write here puts the
     * primary back in front - which is why additional addresses must be
     * changed through the two methods below rather than by setting "mail"
     * directly.
     *
     * @return array<int, string>
     */
    public function additionalEmails(): array
    {
        return array_slice($this->emailValues(), 1);
    }

    public function addAdditionalEmail(string $address): void
    {
        $values = $this->emailValues();

        if (in_array($address, $values, true)) {
            return;
        }

        $this->setAttribute('mail', [...$values, $address]);
    }

    /** @return array<int, string> */
    private function emailValues(): array
    {
        return array_values(array_filter((array) $this->getAttribute('mail'), fn ($value): bool => is_string($value) && $value !== ''));
    }

    /**
     * pwdAccountLockedTime is an operational attribute: the LDAP server only
     * returns it when explicitly named in a select (never via a plain "*"
     * fetch, and not even via a base-scoped find() by DN), so it must always
     * be checked through a fresh, explicit where()-based query like this one.
     *
     * $peopleDn scopes the search to the one People branch this specific
     * account actually lives under (its own getParentDn()) - required now
     * that the same uid can independently exist in more than one realm.
     */
    public static function isLockedByUsername(string $username, string $peopleDn): bool
    {
        $fresh = self::query()
            ->in($peopleDn)
            ->select(['*', 'pwdAccountLockedTime'])
            ->where('uid', '=', $username)
            ->first();

        return (bool) $fresh?->hasAttribute('pwdAccountLockedTime');
    }

    /**
     * The last LDAP bind, from slapd's core last-bind tracking
     * (olcLastBind/olcLastBindPrecision, OpenLDAP 2.6+ - not the ppolicy
     * overlay). pwdLastSuccess is operational, so it must have been selected
     * explicitly.
     */
    /**
     * OIDC address claim (Core §5.1.1), without empty parts; null without any.
     *
     * @return ?array<string, string>
     */
    public function addressClaim(): ?array
    {
        $address = array_filter([
            'street_address' => $this->getFirstAttribute('street'),
            'postal_code' => $this->getFirstAttribute('postalCode'),
            'locality' => $this->getFirstAttribute('l'),
        ], fn (mixed $value): bool => $value !== null && $value !== '');

        return $address === [] ? null : $address;
    }

    public function lastSuccessfulLogin(): ?Carbon
    {
        $value = $this->getFirstAttribute('pwdLastSuccess');

        return $value ? Date::createFromFormat('YmdHis\Z', $value, 'UTC') : null;
    }

    /**
     * The later of the last LDAP bind and the last StuMV login ($appLogin,
     * user.last_login_at): logins via an identity provider never bind.
     */
    public function lastLogin(?CarbonInterface $appLogin): ?Carbon
    {
        $bind = $this->lastSuccessfulLogin();
        $app = $appLogin === null ? null : Date::instance($appLogin);

        if ($bind === null || ($app !== null && $app->greaterThan($bind))) {
            return $app;
        }

        return $bind;
    }

    /**
     * Whether OpenLDAP's otp overlay demands a TOTP code appended to this
     * account's password on every bind.
     */
    /** pwdAccountLockedTime is operational, so it has to be selected explicitly. */
    public function isLocked(): bool
    {
        return $this->hasAttribute('pwdAccountLockedTime');
    }

    /** Unlike isLocked(), ignores timestamps such as the lock of an unconfirmed registration. */
    public function isLockedByAdmin(): bool
    {
        return $this->getFirstAttribute('pwdAccountLockedTime') === RegistrationLock::ADMIN_LOCK;
    }

    public function hasTotp(): bool
    {
        return in_array('oathtotpuser', array_map(strtolower(...), (array) $this->getAttribute('objectClass')), true);
    }

    /**
     * The entry is its own token (oathTOTPToken pointing at itself). Written in
     * one modify, so a bind never sees a half-enrolled entry.
     */
    public function enableTotp(string $secret): void
    {
        $dn = $this->existingDn();

        $this->newQuery()->add($dn, [
            'objectClass' => ['oathTOTPToken', 'oathTOTPUser'],
            'oathTOTPParams' => [self::totpParamsDn()],
            'oathSecret' => [$secret],
            'oathTOTPToken' => [$dn],
        ]);

        $this->refresh();
    }

    /**
     * A replace without values deletes an attribute if present and is a no-op
     * otherwise - needed because the service account may write, but not read,
     * oathSecret and the overlay's own bookkeeping attributes.
     */
    public function disableTotp(): void
    {
        $objectClasses = array_values(array_filter(
            (array) $this->getAttribute('objectClass'),
            fn (string $class): bool => ! in_array(strtolower($class), ['oathtotpuser', 'oathtotptoken'], true),
        ));

        $this->newQuery()->replace($this->existingDn(), [
            'objectClass' => $objectClasses,
            'oathTOTPToken' => [],
            'oathTOTPParams' => [],
            'oathSecret' => [],
            'oathTOTPLastTimeStep' => [],
            'oathTOTPTimeStepDrift' => [],
        ]);

        $this->refresh();
    }

    /** Binds as this person; with a TOTP token, $password must end in a current code. */
    public function checkPassword(string $password): bool
    {
        if ($password === '') {
            return false;
        }

        return $this->getConnection()->auth()->attempt($this->existingDn(), $password);
    }

    private function existingDn(): string
    {
        return $this->getDn() ?? throw ModelDoesNotExistException::forModel($this);
    }

    public static function totpParamsDn(): string
    {
        return 'cn=totp,ou=Policies,'.config('ldap.connections.default.base_dn');
    }

    /**
     * Logs $action with this person as subject, e.g. becoming a moderator.
     *
     * @param  array<string, mixed>  $details
     * @param  ?DbUser  $actor  for actions without a login, e.g. a password reset
     */
    public function recordAction(string $action, string $realm, array $details = [], ?DbUser $actor = null): void
    {
        resolve(ActivityLogger::class)->record($action, $realm, $this, $details, $this->getFirstAttribute('cn'), $actor);
    }

    #[\Override]
    public function groups(): HasMany
    {
        return $this->hasMany(Group::class, 'uniqueMember');
    }

    public function isSuperAdmin(): bool
    {
        return Community::membershipFor($this) === Community::ADMIN_REALM_UID;
    }
}

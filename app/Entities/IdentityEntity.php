<?php

namespace App\Entities;

use App\Ldap\Dn;
use App\Ldap\Group;
use App\Models\ProfilePicture;
use App\Models\User;
use League\OAuth2\Server\Entities\Traits\EntityTrait;
use OpenIDConnect\Claims\Traits\WithClaims;
use OpenIDConnect\Entities\Traits\WithCustomPermittedFor;
use OpenIDConnect\Interfaces\IdentityEntityInterface;

class IdentityEntity implements IdentityEntityInterface
{
    use EntityTrait;
    use WithClaims;
    use WithCustomPermittedFor;

    protected User $user;

    public function setIdentifier(string $identifier): void
    {
        $this->user = User::findOrFail($identifier);

        // `sub` should identify the physical LDAP entry, not this row's own
        // local auto-increment id - $this->user->uid holds the LDAP
        // entryUUID (see User::getLdapGuidColumn()/User::ldap()), stable
        // across e.g. a MoveUserToRealm relocation. App\Http\Controllers\Oidc\UserInfoController
        // must agree with this same value for the userinfo endpoint's `sub`.
        $uid = $this->user->uid;
        if ($uid === null || $uid === '') {
            throw new \RuntimeException("Account {$this->user->username} has no LDAP entryUUID to use as subject.");
        }
        $this->identifier = $uid;

        // The local `user` table only holds full_name/email/username (synced
        // from LDAP on login) - the rest of the standard OIDC claims live
        // only in LDAP.
        $ldapUser = $this->user->ldap();

        $address = array_filter([
            'street_address' => $ldapUser->getFirstAttribute('street'),
            'postal_code' => $ldapUser->getFirstAttribute('postalCode'),
            'locality' => $ldapUser->getFirstAttribute('l'),
        ], fn (mixed $value): bool => $value !== null && $value !== '');

        // Core §5.3.2: claims without a value are omitted, not sent as null
        $this->setClaims(array_filter([
            'name' => $this->user->full_name,
            'given_name' => $ldapUser->getFirstAttribute('givenName'),
            'family_name' => $ldapUser->getFirstAttribute('sn'),
            'preferred_username' => $this->user->username,
            'picture' => ProfilePicture::urlFor($this->user->username, $this->user->realm),

            'email' => $this->user->email,
            'email_verified' => $this->user->email_verified_at !== null,

            'phone_number' => $ldapUser->getFirstAttribute('telephoneNumber'),

            'address' => $address === [] ? null : $address,

            // Only surfaced to clients granted the "groups" scope (see the
            // matching custom claim set in config/openid.php) - same source
            // as the Directory API's Users::groups().
            'groups' => $this->user->realm === null ? [] : Group::query()->in(Group::dnRoot($this->user->realm))
                ->where('uniqueMember', '=', Dn::of($ldapUser))
                ->get()
                ->map(fn (Group $group): string => $group->getFirstAttribute('cn'))
                ->values()
                ->all(),
        ], fn (mixed $value): bool => $value !== null && $value !== ''));
    }
}

<?php

namespace App\Support\Sync;

use App\Models\IdentityProviderRoleMapping;
use App\Models\RealmIdentityProvider;
use App\Models\RoleMembership;
use App\Support\CommitteeWelcomeMailer;
use Illuminate\Support\Collection;

/**
 * Grants StuMV committee roles based on the "groups" claim an external OIDC
 * provider sends back, per an admin-configured mapping
 * (IdentityProviderRoleMapping: external group -> committee + role), and
 * reconciles them on every subsequent login: a role this sync itself granted
 * (RoleMembership.identity_provider_id = this provider) is revoked, effective
 * the day before this login (`until` = yesterday, so it's already inactive
 * today - the access is gone at the IdP now, not as of some future effective
 * date), once its mapped external group is no longer in the claim, and
 * reactivated (until cleared) if it later reappears. A role that was already
 * there for some other reason - manually granted, or granted by a different
 * provider - is never touched, since it's never stamped with this provider's
 * id in the first place. Safe to run on every login (idempotent either way).
 */
class IdentityProviderGroupRoleSync
{
    public function __construct(private readonly RoleMembershipLdapSync $ldapSync) {}

    /** @param array<string, mixed> $claims */
    public function apply(RealmIdentityProvider $provider, string $username, array $claims): void
    {
        $claimKey = $provider->groups_claim ?: 'groups';

        if (! array_key_exists($claimKey, $claims)) {
            // The provider didn't send a groups claim at all this login (e.g.
            // a missing scope or a transient hiccup) - treat that as "we don't
            // know", not "the user is in no groups", so a one-off missing
            // claim can never revoke every role this sync has ever granted.
            return;
        }

        $externalGroups = (array) $claims[$claimKey];
        $mappings = $provider->roleMappings()->whereIn('external_group', $externalGroups)->get();

        $this->revokeStaleGrants($provider, $username, $mappings);
        $this->grantMappedRoles($provider, $username, $mappings);
    }

    /** @param Collection<int, IdentityProviderRoleMapping> $mappings */
    private function revokeStaleGrants(RealmIdentityProvider $provider, string $username, Collection $mappings): void
    {
        $grantedByThisProvider = RoleMembership::where('username', $username)
            ->where('identity_provider_id', $provider->id)
            ->get()
            ->filter(fn (RoleMembership $membership): bool => $membership->isActive());

        foreach ($grantedByThisProvider as $membership) {
            $stillMapped = $mappings->contains(
                fn ($mapping): bool => $mapping->committee_dn === $membership->committee_dn && $mapping->role_cn === $membership->role_cn
            );

            if (! $stillMapped) {
                $wasCurrent = $membership->isActive();
                if ($membership->from->isToday()) {
                    // "Ended the day before" would mean until < from, and a grant without an active day has no history worth keeping.
                    $membership->delete();
                    $membership->recordAction('deleted', actor: $provider);
                } else {
                    $before = $membership->activityLogAttributes();
                    $membership->update(['until' => now()->subDay()->toDateString()]);
                    $membership->recordAction('updated', $before, $provider);
                }
                $this->ldapSync->sync($membership, $wasCurrent);
            }
        }
    }

    /** @param Collection<int, IdentityProviderRoleMapping> $mappings */
    private function grantMappedRoles(RealmIdentityProvider $provider, string $username, Collection $mappings): void
    {
        foreach ($mappings as $mapping) {
            $membership = RoleMembership::firstOrNew([
                'role_cn' => $mapping->role_cn,
                'committee_dn' => $mapping->committee_dn,
                'username' => $username,
            ]);

            if (! $membership->exists) {
                $membership->forceFill([
                    'realm' => $provider->realm,
                    'from' => now()->toDateString(),
                    'until' => null,
                    'decided' => now()->toDateString(),
                    'comment' => __('identity_providers.auto_assigned_comment', ['provider' => $provider->name]),
                    'identity_provider_id' => $provider->id,
                ])->save();
                $membership->recordAction('created', actor: $provider);
                $this->ldapSync->sync($membership);
                resolve(CommitteeWelcomeMailer::class)->send($membership);

                continue;
            }

            // Clear a previous revoke's `until` whenever the mapping is
            // reconfirmed, regardless of isActive() - a membership revoked
            // moments ago on an earlier day is already inactive, but should
            // still reactivate here rather than staying revoked forever.
            if ($membership->identity_provider_id === $provider->id && $membership->until !== null) {
                $wasCurrent = $membership->isActive();
                $before = $membership->activityLogAttributes();
                $membership->update(['until' => null]);
                $membership->recordAction('updated', $before, $provider);
                $this->ldapSync->sync($membership, $wasCurrent);
            }
        }
    }
}

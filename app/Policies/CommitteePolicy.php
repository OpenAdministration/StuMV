<?php

namespace App\Policies;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Models\User;

class CommitteePolicy
{
    /**
     * Whether $user moderates this committee (directly, or via an ancestor
     * committee): roles, role memberships, sub-committees and the committee's own settings.
     */
    public function moderator(User $user, Committee $committee, Community $community): bool
    {
        return $user->can('moderator', $community) || $committee->hasModerator($user);
    }

    /** Opening the new-committee form; committee moderators may only pick a parent they moderate. */
    public function create(User $user, Community $community): bool
    {
        return $user->can('moderator', $community)
            || Committee::directlyModeratedDns($community->getShortCode(), $user) !== [];
    }

    /** A committee with $parent as parent, or a top-level one for $parent === null. */
    public function createIn(User $user, ?Committee $parent, Community $community): bool
    {
        if ($user->can('moderator', $community)) {
            return $parent === null || $this->belongsToCommunity($parent, $community);
        }

        return $parent instanceof Committee
            && $this->belongsToCommunity($parent, $community)
            && $parent->hasModerator($user);
    }

    public function edit(User $user, Committee $committee, Community $community): bool
    {
        return $this->belongsToCommunity($committee, $community)
            && $user->can('moderator', [$committee, $community]);
    }

    /** Community moderators, and committee moderators for sub-committees (not the committee they were assigned). */
    public function delete(User $user, Committee $committee, Community $community): bool
    {
        if (! $this->belongsToCommunity($committee, $community)) {
            return false;
        }

        if ($user->can('moderator', $community)) {
            return true;
        }

        return $committee->parentCommittee()?->hasModerator($user) ?? false;
    }

    /**
     * $community is derived from the current route while $committee is
     * commonly resolved from a client-supplied DN - without this check, a
     * moderator of $community could edit/delete a committee belonging to a
     * completely different realm.
     */
    protected function belongsToCommunity(Committee $committee, Community $community): bool
    {
        return str_ends_with((string) $committee->getDn(), ','.Committee::dnRootResolved($community->getShortCode()));
    }
}

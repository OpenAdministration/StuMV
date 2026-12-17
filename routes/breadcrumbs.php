<?php

// Closures receive the current route's parameters positionally; {realm} is a bound Community.
use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\User;
use App\Models\MembershipExportTemplate;
use App\Models\PassportClient;
use App\Models\RealmIdentityProvider;
use Diglactic\Breadcrumbs\Breadcrumbs;
use Diglactic\Breadcrumbs\Generator as BreadcrumbTrail;

Breadcrumbs::for('realms.pick', function (BreadcrumbTrail $trail): void {
    $trail->push(__('realms.pick_breadcrumb'), null, ['truncate' => true]);
});

Breadcrumbs::for('realms.new', function (BreadcrumbTrail $trail): void {
    $trail->push(__('realms.new_breadcrumb'), route('realms.new'), ['truncate' => true]);
});

Breadcrumbs::for('realms', function (BreadcrumbTrail $trail, Community $realm): void {
    $name = $realm->getFirstAttribute('description') ?: $realm->getShortCode();
    $trail->push($name, route('realms.dashboard', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.dashboard', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms', $realm);
});

// The error code crumb is appended by components/header.blade.php.
Breadcrumbs::for('realms.fallback', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms', $realm);
});

// Profile

Breadcrumbs::for('profile', function (BreadcrumbTrail $trail, Community $realm, string $username): void {
    $trail->parent('realms', $realm);
    $person = User::query()->in($realm->peopleDn())->where('uid', '=', $username)->first();
    $trail->push($person?->getFirstAttribute('cn') ?: __('profile.breadcrumb'), route('profile', [$realm, $username]), ['truncate' => true]);
});

Breadcrumbs::for('profile.memberships', function (BreadcrumbTrail $trail, Community $realm, string $username): void {
    $trail->parent('profile', $realm, $username);
    $trail->push(__('profile.memberships'), route('profile.memberships', [$realm, $username]), ['truncate' => true]);
});

Breadcrumbs::for('profile.memberships.export', function (BreadcrumbTrail $trail, Community $realm, string $username): void {
    $trail->parent('profile.memberships', $realm, $username);
    $trail->push(__('profile.export_memberships_title'), route('profile.memberships.export', [$realm, $username]), ['truncate' => true]);
});

Breadcrumbs::for('profile.picture', function (BreadcrumbTrail $trail, Community $realm, string $username): void {
    $trail->parent('profile', $realm, $username);
    $trail->push(__('profile.picture'), route('profile.picture', [$realm, $username]), ['truncate' => true]);
});

Breadcrumbs::for('profile.sessions', function (BreadcrumbTrail $trail, Community $realm, string $username): void {
    $trail->parent('profile', $realm, $username);
    $trail->push(__('profile.sessions'), route('profile.sessions', [$realm, $username]), ['truncate' => true]);
});

Breadcrumbs::for('profile.account', function (BreadcrumbTrail $trail, Community $realm, string $username): void {
    $trail->parent('profile', $realm, $username);
    $trail->push(__('profile.account'), route('profile.account', [$realm, $username]), ['truncate' => true]);
});

Breadcrumbs::for('profile.linked-accounts', function (BreadcrumbTrail $trail, Community $realm, string $username): void {
    $trail->parent('profile', $realm, $username);
    $trail->push(__('profile.linked_accounts'), route('profile.linked-accounts', [$realm, $username]), ['truncate' => true]);
});

// Members, moderators, admins

Breadcrumbs::for('realms.members', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms', $realm);
    $trail->push(__('realms.members_breadcrumb'), route('realms.members', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.members.new', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms.members', $realm);
    $trail->push(__('common.new'), route('realms.members.new', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.mods', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms', $realm);
    $trail->push(__('realms.mods_breadcrumb'), route('realms.mods', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.mods.new', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms.mods', $realm);
    $trail->push(__('common.new'), route('realms.mods.new', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.admins', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms', $realm);
    $trail->push(__('realms.admins_breadcrumb'), route('realms.admins', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.admins.new', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms.admins', $realm);
    $trail->push(__('common.new'), route('realms.admins.new', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.activity-log', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms', $realm);
    $trail->push(__('activity_log.title'), route('realms.activity-log', $realm), ['truncate' => true]);
});

// Groups

Breadcrumbs::for('realms.groups', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms', $realm);
    $trail->push(__('groups.breadcrumb_title'), route('realms.groups', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.groups.new', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms.groups', $realm);
    $trail->push(__('groups.new_button'), route('realms.groups.new', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.groups.edit', function (BreadcrumbTrail $trail, Community $realm, string $cn): void {
    $trail->parent('realms.groups', $realm);
    $trail->push(__('common.edit'), route('realms.groups.edit', [$realm, $cn]), ['truncate' => true]);
});

Breadcrumbs::for('realms.groups.roles', function (BreadcrumbTrail $trail, Community $realm, string $cn): void {
    $trail->parent('realms.groups', $realm);
    $trail->push($cn, route('realms.groups.roles', [$realm, $cn]), ['truncate' => true]);
});

Breadcrumbs::for('realms.groups.roles.add', function (BreadcrumbTrail $trail, Community $realm, string $cn): void {
    $trail->parent('realms.groups.roles', $realm, $cn);
    $trail->push(__('common.add'), route('realms.groups.roles.add', [$realm, $cn]), ['truncate' => true]);
});

Breadcrumbs::for('realms.groups.members', function (BreadcrumbTrail $trail, Community $realm, string $cn): void {
    $trail->parent('realms.groups', $realm);
    $trail->push($cn, route('realms.groups.members', [$realm, $cn]), ['truncate' => true]);
});

// Mailing lists

Breadcrumbs::for('realms.group-mailman-lists', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms', $realm);
    $trail->push(__('group_mailman_lists.list_title'), route('realms.group-mailman-lists', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.group-mailman-lists.new', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms.group-mailman-lists', $realm);
    $trail->push(__('group_mailman_lists.new'), route('realms.group-mailman-lists.new', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.group-mailman-lists.edit', function (BreadcrumbTrail $trail, Community $realm, string $listId): void {
    $trail->parent('realms.group-mailman-lists', $realm);
    $trail->push($listId, route('realms.group-mailman-lists.edit', [$realm, $listId]), ['truncate' => true]);
});

Breadcrumbs::for('realms.group-mailman-lists.members', function (BreadcrumbTrail $trail, Community $realm, string $listId): void {
    $trail->parent('realms.group-mailman-lists', $realm);
    $trail->push($listId, route('realms.group-mailman-lists.members', [$realm, $listId]), ['truncate' => true]);
});

// Committees and roles

Breadcrumbs::for('committees.list', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms', $realm);
    $trail->push(__('committees.breadcrumb_title'), route('committees.list', $realm), ['truncate' => true]);
});

Breadcrumbs::for('committees.new', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('committees.list', $realm);
    $trail->push(__('committees.new_button'), route('committees.new', $realm), ['truncate' => true]);
});

// One crumb per committee from the top-level parent down to $ou.
Breadcrumbs::for('committees.details', function (BreadcrumbTrail $trail, Community $realm, string $ou): void {
    $trail->parent('committees.list', $realm);
    $path = Committee::findByName($realm->getShortCode(), $ou)?->committeePath() ?? [$ou];
    foreach ($path as $pathOu) {
        $fullName = Committee::findByName($realm->getShortCode(), $pathOu)?->getFirstAttribute('description');
        $trail->push($fullName ?: $pathOu, route('committees.roles', [$realm, $pathOu]), ['truncate' => true]);
    }
});

Breadcrumbs::for('committees.edit', function (BreadcrumbTrail $trail, Community $realm, string $ou): void {
    $trail->parent('committees.details', $realm, $ou);
    $trail->push(__('common.edit'), route('committees.edit', [$realm, $ou]), ['truncate' => true]);
});

Breadcrumbs::for('committees.moderators', function (BreadcrumbTrail $trail, Community $realm, string $ou): void {
    $trail->parent('committees.details', $realm, $ou);
    $trail->push(__('committees.link_moderators'), route('committees.moderators', [$realm, $ou]), ['truncate' => true]);
});

Breadcrumbs::for('committees.moderators.new', function (BreadcrumbTrail $trail, Community $realm, string $ou): void {
    $trail->parent('committees.moderators', $realm, $ou);
    $trail->push(__('common.new'), route('committees.moderators.new', [$realm, $ou]), ['truncate' => true]);
});

Breadcrumbs::for('committees.roles', function (BreadcrumbTrail $trail, Community $realm, string $ou): void {
    $trail->parent('committees.details', $realm, $ou);
});

Breadcrumbs::for('committees.roles.new', function (BreadcrumbTrail $trail, Community $realm, string $ou): void {
    $trail->parent('committees.roles', $realm, $ou);
    $trail->push(__('roles.new_button'), route('committees.roles.new', [$realm, $ou]), ['truncate' => true]);
});

Breadcrumbs::for('committees.roles.members', function (BreadcrumbTrail $trail, Community $realm, string $ou, string $cn): void {
    $trail->parent('committees.roles', $realm, $ou);
    $role = Committee::findByName($realm->getShortCode(), $ou)?->roles()->where('cn', $cn)->first();
    $trail->push($role?->getFirstAttribute('description') ?: $cn, route('committees.roles.members', [$realm, $ou, $cn]), ['truncate' => true]);
});

Breadcrumbs::for('committees.roles.edit', function (BreadcrumbTrail $trail, Community $realm, string $ou, string $cn): void {
    $trail->parent('committees.roles.members', $realm, $ou, $cn);
    $trail->push(__('common.edit'), route('committees.roles.edit', [$realm, $ou, $cn]), ['truncate' => true]);
});

Breadcrumbs::for('committees.roles.add-member', function (BreadcrumbTrail $trail, Community $realm, string $ou, string $cn): void {
    $trail->parent('committees.roles.members', $realm, $ou, $cn);
    $trail->push(__('roles.new_membership_breadcrumb'), route('committees.roles.add-member', [$realm, $ou, $cn]), ['truncate' => true]);
});

Breadcrumbs::for('committees.roles.members.edit', function (BreadcrumbTrail $trail, Community $realm, string $ou, string $cn, int|string $id): void {
    $trail->parent('committees.roles.members', $realm, $ou, $cn);
    $trail->push(__('roles.edit_membership_breadcrumb'), route('committees.roles.members.edit', [$realm, $ou, $cn, $id]), ['truncate' => true]);
});

Breadcrumbs::for('committees.roles.terminate-memberships', function (BreadcrumbTrail $trail, Community $realm, string $ou, string $cn): void {
    $trail->parent('committees.roles.members', $realm, $ou, $cn);
    $trail->push(__('roles.members.terminate_memberships'), route('committees.roles.terminate-memberships', [$realm, $ou, $cn]), ['truncate' => true]);
});

// Tools

Breadcrumbs::for('tools.dashboard', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms', $realm);
    $trail->push(__('tools.tools'), route('tools.dashboard', $realm), ['truncate' => true]);
});

Breadcrumbs::for('tools.compare-email-list', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('tools.dashboard', $realm);
    $trail->push(__('tools.compare_email_list_headline'), route('tools.compare-email-list', $realm), ['truncate' => true]);
});

Breadcrumbs::for('tools.import-user-uni-ldap', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('tools.dashboard', $realm);
    $trail->push(__('tools.import_users_from_uni_ldap_headline'), route('tools.import-user-uni-ldap', $realm), ['truncate' => true]);
});

Breadcrumbs::for('tools.users-not-in-uni-ldap', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('tools.dashboard', $realm);
    $trail->push(__('tools.users_not_in_uni_ldap_headline'), route('tools.users-not-in-uni-ldap', $realm), ['truncate' => true]);
});

Breadcrumbs::for('tools.invitations', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('tools.dashboard', $realm);
    $trail->push(__('tools.pending_invitations_headline'), route('tools.invitations', $realm), ['truncate' => true]);
});

Breadcrumbs::for('tools.invite-user', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('tools.invitations', $realm);
    $trail->push(__('tools.invite_user_headline'), route('tools.invite-user', $realm), ['truncate' => true]);
});

Breadcrumbs::for('tools.unused-roles', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('tools.dashboard', $realm);
    $trail->push(__('tools.unused_roles_headline'), route('tools.unused-roles', $realm), ['truncate' => true]);
});

Breadcrumbs::for('tools.marked-for-deletion', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('tools.dashboard', $realm);
    $trail->push(__('tools.marked_for_deletion_headline'), route('tools.marked-for-deletion', $realm), ['truncate' => true]);
});

// Settings

Breadcrumbs::for('settings.dashboard', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms', $realm);
    $trail->push(__('realms.settings'), route('settings.dashboard', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.edit', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('settings.dashboard', $realm);
    $trail->push(__('common.edit'), route('realms.edit', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.branding', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('settings.dashboard', $realm);
    $trail->push(__('realms.branding.headline'), route('realms.branding', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.terms', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('settings.dashboard', $realm);
    $trail->push(__('terms.title'), route('realms.terms', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.membership-export', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('settings.dashboard', $realm);
    $trail->push(__('realms.membership_export.headline'), route('realms.membership-export', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.membership-export.new', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms.membership-export', $realm);
    $trail->push(__('realms.membership_export.new'), route('realms.membership-export.new', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.membership-export.edit', function (BreadcrumbTrail $trail, Community $realm, MembershipExportTemplate|string $template): void {
    $trail->parent('realms.membership-export', $realm);
    $trail->push(__('common.edit'), route('realms.membership-export.edit', [$realm, $template]), ['truncate' => true]);
});

Breadcrumbs::for('realms.mailman-domains', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('settings.dashboard', $realm);
    $trail->push(__('mailman_domains.title'), route('realms.mailman-domains', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.domains', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('settings.dashboard', $realm);
    $trail->push(__('realms.domains_breadcrumb'), route('realms.domains', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.domains.new', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms.domains', $realm);
    $trail->push(__('domain.new_button'), route('realms.domains.new', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.api-clients', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('settings.dashboard', $realm);
    $trail->push(__('api_clients.list_title'), route('realms.api-clients', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.api-clients.new', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms.api-clients', $realm);
    $trail->push(__('api_clients.new'), route('realms.api-clients.new', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.api-clients.edit', function (BreadcrumbTrail $trail, Community $realm, PassportClient|string $client): void {
    $trail->parent('realms.api-clients', $realm);
    $trail->push(__('common.edit'), route('realms.api-clients.edit', [$realm, $client]), ['truncate' => true]);
});

Breadcrumbs::for('realms.oidc-clients', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('settings.dashboard', $realm);
    $trail->push(__('oidc_clients.list_title'), route('realms.oidc-clients', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.oidc-clients.new', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms.oidc-clients', $realm);
    $trail->push(__('oidc_clients.new'), route('realms.oidc-clients.new', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.oidc-clients.edit', function (BreadcrumbTrail $trail, Community $realm, PassportClient|string $client): void {
    $trail->parent('realms.oidc-clients', $realm);
    $trail->push(__('common.edit'), route('realms.oidc-clients.edit', [$realm, $client]), ['truncate' => true]);
});

Breadcrumbs::for('realms.identity-providers', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('settings.dashboard', $realm);
    $trail->push(__('identity_providers.list_title'), route('realms.identity-providers', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.identity-providers.new', function (BreadcrumbTrail $trail, Community $realm): void {
    $trail->parent('realms.identity-providers', $realm);
    $trail->push(__('identity_providers.new'), route('realms.identity-providers.new', $realm), ['truncate' => true]);
});

Breadcrumbs::for('realms.identity-providers.edit', function (BreadcrumbTrail $trail, Community $realm, RealmIdentityProvider|string $provider): void {
    $trail->parent('realms.identity-providers', $realm);
    $trail->push(__('common.edit'), route('realms.identity-providers.edit', [$realm, $provider]), ['truncate' => true]);
});

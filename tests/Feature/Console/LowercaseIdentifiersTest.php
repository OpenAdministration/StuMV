<?php

use App\Ldap\User as LdapUser;
use App\Models\Invitation;
use App\Models\RoleMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

/** Mixed-case LDAP user in a group, with its database row and a role membership. */
function mixedCaseMember(): array
{
    $community = newCommunity();
    $uid = 'MixedCase'.bin2hex(random_bytes(3));
    $ldap = TestLdap::makeUser($uid, $community);
    $ldap->setAttribute('mail', [$uid.'@Example.TEST', 'Second.'.$uid.'@example.test']);
    $ldap->save();

    $group = TestLdap::makeGroup($community);
    TestLdap::attach($group, $ldap);

    $user = TestLdap::databaseUser($ldap->fresh(), $community);
    $committee = TestLdap::makeCommittee($community);
    $role = TestLdap::makeRole($committee);
    RoleMembership::withoutEvents(fn () => RoleMembership::create([
        'role_cn' => $role->getFirstAttribute('cn'),
        'committee_dn' => $committee->getDn(),
        'realm' => $community->getShortCode(),
        'username' => $uid,
        'from' => today(),
    ]));

    return [$community, $ldap, $group, $user, $uid];
}

test('mail values and uid are lowercased in LDAP, keeping the primary address first', function (): void {
    [$community, $ldap, $group, , $uid] = mixedCaseMember();
    $lower = strtolower($uid);

    $this->artisan('app:lowercase-identifiers')->assertExitCode(0);

    $fresh = LdapUser::query()->in($community->peopleDn())->where('uid', '=', $lower)->first();

    expect($fresh->getFirstAttribute('uid'))->toBe($lower)
        ->and($fresh->getDn())->toBe("uid={$lower},".$community->peopleDn())
        ->and($fresh->getAttribute('mail'))->toBe([$lower.'@example.test', 'second.'.$lower.'@example.test'])
        ->and($fresh->getConvertedGuid())->toBe($ldap->getConvertedGuid())
        ->and($group->fresh()->getAttribute('uniqueMember'))->toContain($fresh->getDn());
});

test('usernames and addresses are lowercased in the database', function (): void {
    [$community, , , $user, $uid] = mixedCaseMember();
    $invitation = Invitation::create(['realm' => $community->getShortCode(), 'email' => 'x@example.test', 'expires_at' => now()->addDay()]);
    DB::table('invitations')->where('id', $invitation->id)->update(['email' => 'Invitee@Example.TEST', 'invited_by_username' => $uid]);

    $this->artisan('app:lowercase-identifiers')->assertExitCode(0);

    $lower = strtolower($uid);

    expect(DB::table('user')->where('id', $user->id)->first(['username', 'email']))
        ->username->toBe($lower)
        ->email->toBe($lower.'@example.test')
        ->and(DB::table('role_user_relation')->pluck('username')->all())->toBe([$lower])
        ->and(DB::table('invitations')->where('id', $invitation->id)->first(['email', 'invited_by_username']))
        ->email->toBe('invitee@example.test')
        ->invited_by_username->toBe($lower);
});

test('--dry-run reports but writes nothing', function (): void {
    [$community, , , $user, $uid] = mixedCaseMember();

    $this->artisan('app:lowercase-identifiers', ['--dry-run' => true])->assertExitCode(0);

    expect(LdapUser::query()->in($community->peopleDn())->where('uid', '=', $uid)->first()->getFirstAttribute('uid'))->toBe($uid)
        ->and(DB::table('user')->where('id', $user->id)->value('username'))->toBe($uid)
        ->and(User::whereKey($user->id)->value('email'))->toBe($uid.'@Example.TEST');
});

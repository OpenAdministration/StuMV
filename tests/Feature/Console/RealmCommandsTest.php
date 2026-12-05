<?php

use App\Ldap\Community;
use App\Ldap\Domain;
use App\Ldap\User as LdapUser;
use App\Models\PassportClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

describe('app:move-user-to-realm', function (): void {
    test('moves the LDAP entry and keeps its entryUUID', function (): void {
        $source = newCommunity();
        $target = newCommunity();
        $user = TestLdap::makeUser(null, $source);
        $uid = $user->getFirstAttribute('uid');

        $this->artisan('app:move-user-to-realm', ['uid' => $uid, 'from' => $source->getShortCode(), 'to' => $target->getShortCode()])
            ->assertExitCode(0);

        $moved = LdapUser::query()->in($target->peopleDn())->where('uid', '=', $uid)->first();
        expect(LdapUser::query()->in($source->peopleDn())->where('uid', '=', $uid)->exists())->toBeFalse()
            ->and($moved)->not->toBeNull()
            ->and($moved->getConvertedGuid())->toBe($user->getConvertedGuid());

        TestLdap::track($moved);
    });

    test('fails for unknown realms, identical realms and unknown users', function (array $arguments, string $error): void {
        $source = newCommunity('tmvsrc');
        newCommunity('tmvdst');
        TestLdap::makeUser('tmvuser', $source);

        $this->artisan('app:move-user-to-realm', $arguments)
            ->expectsOutputToContain($error)
            ->assertExitCode(1);
    })->with([
        'unknown source' => [['uid' => 'tmvuser', 'from' => 'tmvnone', 'to' => 'tmvdst'], 'Realm "tmvnone" does not exist.'],
        'unknown target' => [['uid' => 'tmvuser', 'from' => 'tmvsrc', 'to' => 'tmvnone'], 'Realm "tmvnone" does not exist.'],
        'same realm' => [['uid' => 'tmvuser', 'from' => 'tmvsrc', 'to' => 'tmvsrc'], 'The source and destination realms are the same.'],
        'unknown user' => [['uid' => 'tmvnobody', 'from' => 'tmvsrc', 'to' => 'tmvdst'], 'tmvnobody was not found'],
    ]);
});

test('community:new creates a community with its skeleton', function (): void {
    $uid = 'tnew'.bin2hex(random_bytes(3));

    $this->artisan('community:new', ['uid' => $uid])->assertExitCode(0);

    $community = Community::findByUid($uid);
    expect($community)->not->toBeNull();
    TestLdap::track($community);

    expect($community->moderatorsGroup()->exists)->toBeTrue()
        ->and($community->adminsGroup()->exists)->toBeTrue();
});

test('community:domain:new adds a domain to the community', function (): void {
    $community = newCommunity();

    $this->artisan('community:domain:new', ['community-uid' => $community->getShortCode(), 'fqdn' => 'stud.example.org'])
        ->assertExitCode(0);

    expect(Domain::query()->in(Domain::dnRoot($community->getShortCode()))->where('dc', '=', 'stud.example.org')->exists())->toBeTrue();
});

describe('directory-api:client', function (): void {
    test('registers a client-credentials client bound to the community', function (): void {
        $community = newCommunity();

        $this->artisan('directory-api:client', ['community' => $community->getShortCode(), 'name' => 'Wiki'])
            ->expectsOutputToContain('client_secret:')
            ->assertExitCode(0);

        $client = PassportClient::where('name', 'Wiki')->sole();
        expect($client->community_uid)->toBe($community->getShortCode())
            ->and($client->grant_types)->toContain('client_credentials');
    });

    test('refuses an unknown community', function (): void {
        $this->artisan('directory-api:client', ['community' => 'no-such-realm', 'name' => 'Wiki'])
            ->expectsOutputToContain('No community found')
            ->assertExitCode(1);

        expect(PassportClient::where('name', 'Wiki')->exists())->toBeFalse();
    });
});

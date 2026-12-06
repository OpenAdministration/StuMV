<?php

use App\Support\MailmanClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

function postoriusClient(string $password = 'owner-pass'): MailmanClient
{
    return new MailmanClient('http://api.test/3.1', 'restadmin', 'key', true, 'https://web.test', 'owner', $password);
}

/**
 * @param  array<int, string>  $roster
 */
function fakePostorius(array $roster, int $formStatus = 200, string $postResponse = '<p>done</p>', array $pending = []): void
{
    $csrfInput = fn (string $token): string => '<input type="hidden" name="csrfmiddlewaretoken" value="'.$token.'">';

    Http::fake([
        'web.test/accounts/login/' => fn (Request $request) => $request->method() === 'GET'
            ? Http::response($csrfInput('login-token').'<input name="password">')
            : Http::response($request['password'] === 'owner-pass' ? '<h1>Lists</h1>' : '<input name="password">'),
        'web.test/postorius/lists/*' => fn (Request $request) => $request->method() === 'GET'
            ? Http::response($csrfInput('form-token').'<textarea name="emails"></textarea>', $formStatus)
            : Http::response($postResponse),
        'api.test/3.1/lists/*/requests' => Http::response([
            'entries' => array_map(fn (string $email): array => ['type' => 'subscription', 'email' => $email, 'token' => 'tok-'.md5($email), 'token_owner' => 'subscriber'], $pending),
        ]),
        'api.test/3.1/lists/*/roster/member' => Http::response([
            'entries' => array_map(fn (string $email): array => ['email' => $email, 'self_link' => 'http://api.test/3.1/members/1'], $roster),
        ]),
    ]);
}

test('subscribe sends all addresses in one Postorius mass subscribe form', function (): void {
    fakePostorius(['a@example.org', 'b@example.org']);

    $failed = postoriusClient()->subscribe('team.lists.example.org', ['a@example.org', 'b@example.org']);

    expect($failed)->toBe([]);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://web.test/accounts/login/'
        && $request['csrfmiddlewaretoken'] === 'login-token'
        && $request['login'] === 'owner');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://web.test/postorius/lists/team.lists.example.org/mass_subscribe/'
        && $request['csrfmiddlewaretoken'] === 'form-token'
        && $request['emails'] === "a@example.org\nb@example.org"
        && $request['pre_approved'] === 'on'
        && $request->header('Referer') === ['https://web.test/postorius/lists/team.lists.example.org/mass_subscribe/']);
    expect(Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
        && str_ends_with($request->url(), '/mass_subscribe/')))->toHaveCount(1);
    Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), 'http://api.test/3.1/members'));
});

test('unsubscribe posts the mass removal form and logs in only once per client', function (): void {
    fakePostorius([]);
    $client = postoriusClient();

    $client->unsubscribe('team.lists.example.org', [['email' => 'a@example.org', 'self_link' => 'http://api.test/3.1/members/1']]);
    $client->unsubscribe('team.lists.example.org', [['email' => 'b@example.org', 'self_link' => 'http://api.test/3.1/members/2']]);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://web.test/postorius/lists/team.lists.example.org/mass_removal/'
        && $request['emails'] === 'b@example.org');
    expect(Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://web.test/accounts/login/'))->toHaveCount(1);
});

test('addresses missing from the roster afterwards are reported as failed', function (): void {
    fakePostorius(['a@example.org']);

    $failed = postoriusClient()->subscribe('team.lists.example.org', ['a@example.org', 'b@example.org']);

    expect($failed)->toBe(['b@example.org' => 'still not subscribed after the Postorius request']);
});

test('a list the Postorius user does not own fails every address with a clear message', function (): void {
    fakePostorius([], formStatus: 403);

    $failed = postoriusClient()->subscribe('team.lists.example.org', ['a@example.org', 'b@example.org']);

    expect($failed)->toBe([
        'a@example.org' => 'owner is not an owner of this list in Postorius',
        'b@example.org' => 'owner is not an owner of this list in Postorius',
    ]);
});

test('wrong Postorius credentials fail the login', function (): void {
    fakePostorius([]);

    $failed = postoriusClient('wrong')->subscribe('team.lists.example.org', ['new@example.org']);

    expect($failed)->toBe(['new@example.org' => 'Postorius login failed for owner']);
});

test('without Postorius each address is subscribed via REST and failures are reported per address', function (): void {
    Http::fake([
        'api.test/3.1/members' => fn (Request $request) => Http::response('', $request['subscriber'] === 'bad@example.org' ? 400 : 201),
    ]);
    $client = new MailmanClient('http://api.test/3.1', 'restadmin', 'key');

    $failed = $client->subscribe('team.lists.example.org', ['good@example.org', 'bad@example.org']);

    expect(array_keys($failed))->toBe(['bad@example.org']);
    Http::assertSentCount(2);
});

test('large Postorius batches are sent in chunks of 25', function (): void {
    $emails = array_map(fn (int $i): string => "user{$i}@example.org", range(1, 30));
    fakePostorius($emails);

    $failed = postoriusClient()->subscribe('team.lists.example.org', $emails);

    expect($failed)->toBe([]);
    $posts = Http::recorded(fn (Request $request): bool => $request->method() === 'POST' && str_ends_with($request->url(), '/mass_subscribe/'))->values();
    expect($posts)->toHaveCount(2)
        ->and(substr_count($posts[0][0]['emails'], "\n") + 1)->toBe(25)
        ->and(substr_count($posts[1][0]['emails'], "\n") + 1)->toBe(5);
});

test('a failure reason includes Postorius\' own error message', function (): void {
    $alerts = '<div class="alert alert-danger fade show" role="alert">HTTP Error 400: Membership is banned <button></button></div>'
        .'<div class="alert alert-success fade show" role="alert">The address ok@example.org has been subscribed.</div>';
    fakePostorius(['ok@example.org'], postResponse: $alerts);

    $failed = postoriusClient()->subscribe('team.lists.example.org', ['banned@example.org', 'ok@example.org']);

    expect($failed)->toBe(['banned@example.org' => 'still not subscribed after the Postorius request; Postorius: HTTP Error 400: Membership is banned']);
});

test('a failure reason mentions a pending Mailman request', function (): void {
    fakePostorius([], pending: ['waiting@example.org']);

    $failed = postoriusClient()->subscribe('team.lists.example.org', ['waiting@example.org']);

    expect($failed['waiting@example.org'])->toContain('pending in Mailman, waiting for subscriber');
});

test('a failed removal of a user-account membership says so, without the close button text', function (): void {
    $alert = '<div class="alert alert-danger" role="alert">a.b@example.org is not a member address of team@example.org <button type="button" class="close">×</button></div>';
    fakePostorius(['a.b@example.org'], postResponse: $alert);

    $failed = postoriusClient()->unsubscribe('team.lists.example.org', [
        ['email' => 'a.b@example.org', 'self_link' => 'http://api.test/3.1/members/1', 'as_user' => true],
    ]);

    expect($failed['a.b@example.org'])->toBe('still subscribed after the Postorius request; Postorius: a.b@example.org is not a member address of team@example.org; the membership belongs to a Mailman user account, which some Mailman versions cannot remove by address');
});

test('a stale pending request is discarded via Postorius before subscribing', function (): void {
    fakePostorius(['old@example.org'], pending: ['old@example.org', 'unrelated@example.org']);

    $failed = postoriusClient()->subscribe('team.lists.example.org', ['old@example.org']);

    expect($failed)->toBe([]);
    $posts = Http::recorded(fn (Request $request): bool => $request->method() === 'POST' && str_contains($request->url(), '/postorius/'))
        ->map(fn (array $pair): string => $pair[0]->url())->values()->all();
    expect($posts)->toBe([
        'https://web.test/postorius/lists/team.lists.example.org/handle_subscription_request/tok-'.md5('old@example.org').'/',
        'https://web.test/postorius/lists/team.lists.example.org/mass_subscribe/',
    ]);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/handle_subscription_request/')
        && $request['discard'] === '1' && $request['kind'] === 'confirmation');
});

test('a failed discard of a pending request is part of the failure reason', function (): void {
    // Registered first so it wins over fakePostorius()' catch-all for the list pages.
    Http::fake(['web.test/postorius/lists/*/handle_subscription_request/*' => Http::response('Not Found', 404)]);
    fakePostorius([], pending: ['old@example.org']);

    $failed = postoriusClient()->subscribe('team.lists.example.org', ['old@example.org']);

    expect($failed['old@example.org'])->toContain('discarding the pending request failed: HTTP request returned status code 404');
});

test('on old Postorius (no CSRF form on the request pages) a pending request is discarded via GET', function (): void {
    // Registered first so they win over fakePostorius()' catch-all for the list pages.
    Http::fake([
        'web.test/postorius/lists/*/pending_confirmation' => Http::response('<a href="handle_subscription_request/x/discard">Discard</a>'),
        'web.test/postorius/lists/*/handle_subscription_request/*' => Http::response('<div class="alert alert-success">The request has been discarded.</div>'),
    ]);
    fakePostorius(['old@example.org'], pending: ['old@example.org']);

    $failed = postoriusClient()->subscribe('team.lists.example.org', ['old@example.org']);

    expect($failed)->toBe([]);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->url() === 'https://web.test/postorius/lists/team.lists.example.org/handle_subscription_request/tok-'.md5('old@example.org').'/discard');
    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST' && str_contains($request->url(), '/handle_subscription_request/'));
});

test('listMembersMany fetches several rosters and isolates failures per list', function (): void {
    Http::fake([
        'api.test/3.1/lists/ok.lists.example.org/roster/member' => Http::response(['entries' => [['email' => 'a@example.org', 'self_link' => 'http://api.test/3.1/members/1']]]),
        'api.test/3.1/lists/broken.lists.example.org/roster/member' => Http::response(status: 500),
    ]);

    $result = postoriusClient()->listMembersMany(['ok.lists.example.org', 'broken.lists.example.org']);

    expect($result['ok.lists.example.org'])->toBe([['email' => 'a@example.org', 'self_link' => 'http://api.test/3.1/members/1', 'as_user' => false]])
        ->and($result['broken.lists.example.org'])->toBeInstanceOf(Throwable::class);
    Http::assertSentCount(2);
});

test('addRole and removeRole go through the Postorius role forms one address at a time', function (): void {
    $csrf = '<input type="hidden" name="csrfmiddlewaretoken" value="tok">';
    $moderators = ['old@example.org'];
    Http::fake([
        'web.test/accounts/login/' => fn (Request $request) => $request->method() === 'GET'
            ? Http::response($csrf.'<input name="password">')
            : Http::response('<h1>Lists</h1>'),
        'web.test/postorius/lists/team.lists.example.org/members/moderator/' => function (Request $request) use (&$moderators, $csrf) {
            if ($request->method() === 'POST') {
                $moderators[] = $request['email'];
            }

            return Http::response($csrf.'<input name="email">');
        },
        'web.test/postorius/lists/team.lists.example.org/remove/moderator/*' => function (Request $request) use (&$moderators, $csrf) {
            if ($request->method() === 'POST') {
                $moderators = array_values(array_diff($moderators, [urldecode(basename($request->url()))]));
            }

            return Http::response($csrf.'<form method="post"></form>');
        },
        'api.test/3.1/lists/team.lists.example.org/roster/moderator' => function () use (&$moderators) {
            return Http::response(['entries' => array_map(fn (string $email): array => ['email' => $email, 'self_link' => 'x'], $moderators)]);
        },
    ]);

    $client = postoriusClient();

    expect($client->addRole('team.lists.example.org', 'moderator', ['new@example.org']))->toBe([])
        ->and($client->removeRole('team.lists.example.org', 'moderator', [['email' => 'old@example.org', 'self_link' => 'x', 'as_user' => false]]))->toBe([])
        ->and($moderators)->toBe(['new@example.org']);
});

function restClient(): MailmanClient
{
    return new MailmanClient('http://api.test/3.1', 'restadmin', 'key');
}

function fakePostoriusRole(string $formHtml, int $rosterStatus = 200, array $roster = []): void
{
    $csrf = '<input type="hidden" name="csrfmiddlewaretoken" value="tok">';
    Http::fake([
        'web.test/accounts/login/' => fn (Request $request) => $request->method() === 'GET'
            ? Http::response($csrf.'<input name="password">')
            : Http::response('<h1>Lists</h1>'),
        'web.test/postorius/lists/*' => Http::response($csrf.$formHtml),
        'api.test/3.1/lists/*/roster/moderator' => Http::response(
            ['entries' => array_map(fn (string $email): array => ['email' => $email, 'self_link' => 'x'], $roster)],
            $rosterStatus,
        ),
    ]);
}

describe('REST mode', function (): void {
    test('a list is still created when its owner cannot be added', function (): void {
        Http::fake([
            'api.test/3.1/lists' => Http::response('', 201, ['Location' => 'http://api.test/3.1/lists/team.lists.example.org']),
            'api.test/3.1/members' => Http::response('', 400),
        ]);
        Log::spy();

        expect(restClient()->createList('team', 'lists.example.org', 'owner@example.org'))->toBe('team.lists.example.org');
        Log::shouldHaveReceived('warning')->once();
    });

    test('unsubscribe, addRole and removeRole report failures per address', function (): void {
        Http::fake([
            'api.test/3.1/members/bad' => Http::response('', 404),
            'api.test/3.1/members/good' => Http::response('', 204),
            'api.test/3.1/members' => fn (Request $request) => Http::response('', $request['subscriber'] === 'bad@example.org' ? 400 : 201),
        ]);
        $members = [
            ['email' => 'good@example.org', 'self_link' => 'http://api.test/3.1/members/good', 'as_user' => false],
            ['email' => 'bad@example.org', 'self_link' => 'http://api.test/3.1/members/bad', 'as_user' => false],
        ];

        expect(array_keys(restClient()->unsubscribe('team.lists.example.org', $members)))->toBe(['bad@example.org'])
            ->and(array_keys(restClient()->addRole('team.lists.example.org', 'moderator', ['good@example.org', 'bad@example.org'])))->toBe(['bad@example.org'])
            ->and(array_keys(restClient()->removeRole('team.lists.example.org', 'moderator', $members)))->toBe(['bad@example.org']);
    });

    test('empty batches send no request', function (): void {
        Http::fake();

        expect(postoriusClient()->unsubscribe('team.lists.example.org', []))->toBe([])
            ->and(postoriusClient()->addRole('team.lists.example.org', 'moderator', []))->toBe([])
            ->and(postoriusClient()->removeRole('team.lists.example.org', 'moderator', []))->toBe([]);
        Http::assertNothingSent();
    });

    test('a pending subscription is discarded through the REST API', function (): void {
        Http::fake(['api.test/3.1/lists/team.lists.example.org/requests/tok' => Http::response('', 204)]);

        restClient()->discardPendingSubscription('team.lists.example.org', 'tok', 'moderator');

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request['action'] === 'discard');
    });
});

describe('Postorius failures', function (): void {
    test('a lost session fails the whole batch', function (): void {
        fakePostoriusRole('<a href="/accounts/login/">Anmelden</a>');

        expect(postoriusClient()->subscribe('team.lists.example.org', ['a@example.org']))
            ->toHaveKey('a@example.org')
            ->and(postoriusClient()->subscribe('team.lists.example.org', ['a@example.org'])['a@example.org'])->toContain('session lost');
    });

    test('a login page without CSRF token fails every address', function (): void {
        Http::fake(['web.test/accounts/login/' => Http::response('<form></form>')]);

        expect(postoriusClient()->addRole('team.lists.example.org', 'moderator', ['a@example.org']))
            ->toBe(['a@example.org' => 'No CSRF token in Postorius response']);
    });

    test('a role change fails when the roster cannot be read afterwards', function (): void {
        fakePostoriusRole('<input name="email">', rosterStatus: 500);

        expect(postoriusClient()->addRole('team.lists.example.org', 'moderator', ['a@example.org']))->toHaveKey('a@example.org');
    });

    test('a role change Postorius ignored is reported with its messages', function (): void {
        fakePostoriusRole('<input name="email"><div class="alert alert-danger">Nicht erlaubt</div>');

        expect(postoriusClient()->addRole('team.lists.example.org', 'moderator', ['a@example.org'])['a@example.org'])
            ->toStartWith('still not moderator after the Postorius request; Postorius: ');
    });

    test('a role form the owner may not open fails that address only', function (): void {
        Http::fake(['web.test/postorius/lists/*/remove/moderator/*' => Http::response(status: 403)]);
        fakePostoriusRole('<input name="email">', roster: ['b@example.org']);

        $failed = postoriusClient()->removeRole('team.lists.example.org', 'moderator', [
            ['email' => 'a@example.org', 'self_link' => 'x', 'as_user' => false],
            ['email' => 'b@example.org', 'self_link' => 'x', 'as_user' => false],
        ]);

        expect($failed['a@example.org'])->toBe('owner is not an owner of this list in Postorius')
            ->and($failed['b@example.org'])->toBe('owner is not an owner of this list in Postorius');
    });

    test('subscribing still works when the pending requests cannot be read', function (): void {
        fakePostorius(['a@example.org']);
        Http::fake(['api.test/3.1/lists/*/requests' => Http::response(status: 500)]);

        expect(postoriusClient()->subscribe('team.lists.example.org', ['a@example.org']))->toBe([]);
    });

    test('a subscribe fails when the roster cannot be read afterwards', function (): void {
        Http::fake(['api.test/3.1/lists/*/roster/member' => Http::response(status: 500)]);
        fakePostorius([]);

        expect(postoriusClient()->subscribe('team.lists.example.org', ['a@example.org']))->toHaveKey('a@example.org');
    });

    test('a pending moderator request is discarded on the subscription requests page', function (): void {
        fakePostorius([]);

        postoriusClient()->discardPendingSubscription('team.lists.example.org', 'tok', 'moderator');

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/subscription_requests'));
    });
});

test('listMembersMany records a connection failure for that list only', function (): void {
    Http::fake([
        'api.test/3.1/lists/ok.lists.example.org/roster/member' => Http::response(['entries' => []]),
        'api.test/3.1/lists/down.lists.example.org/roster/member' => fn () => throw new ConnectionException('unreachable'),
    ]);

    $result = postoriusClient()->listMembersMany(['ok.lists.example.org', 'down.lists.example.org']);

    expect($result['ok.lists.example.org'])->toBe([])
        ->and($result['down.lists.example.org'])->toBeInstanceOf(ConnectionException::class);
});

test('a discard that Postorius answers with an error notice fails', function (): void {
    fakePostorius([], postResponse: '<div class="alert alert-danger">Token unknown</div><div class="alert alert-warning">Try again</div>');

    expect(fn () => postoriusClient()->discardPendingSubscription('team.lists.example.org', 'tok', 'subscriber'))
        ->toThrow(RuntimeException::class, 'Token unknown | Try again');
});

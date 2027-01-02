<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config(['services.mailman.api_url' => 'http://mailman.test/3.1']);
});

function fakePendingRequests(): void
{
    Http::fake([
        'mailman.test/3.1/lists/team.lists.example.org/requests/*' => Http::response('', 204),
        'mailman.test/3.1/lists/team.lists.example.org/requests' => Http::response(['entries' => [
            ['type' => 'subscription', 'email' => 'unconfirmed@example.org', 'token' => 'tok-sub', 'token_owner' => 'subscriber'],
            ['type' => 'subscription', 'email' => 'awaiting@example.org', 'token' => 'tok-mod', 'token_owner' => 'moderator'],
        ]]),
    ]);
}

test('only requests waiting for the subscriber are discarded by default', function (): void {
    fakePendingRequests();

    $this->artisan('mailman:discard-pending', ['list_id' => 'team.lists.example.org'])->assertExitCode(0);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'http://mailman.test/3.1/lists/team.lists.example.org/requests/tok-sub'
        && $request['action'] === 'discard');
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/requests/tok-mod'));
});

test('--moderator also discards requests waiting for a moderator', function (): void {
    fakePendingRequests();

    $this->artisan('mailman:discard-pending', ['list_id' => 'team.lists.example.org', '--moderator' => true])->assertExitCode(0);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/requests/tok-sub'));
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/requests/tok-mod'));
});

test('--dry-run only lists what would be discarded', function (): void {
    fakePendingRequests();

    $this->artisan('mailman:discard-pending', ['list_id' => 'team.lists.example.org', '--dry-run' => true])
        ->expectsOutputToContain('unconfirmed@example.org')
        ->assertExitCode(0);

    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
});

test('a failing discard is reported and fails the command', function (): void {
    // Registered first so it wins over the catch-all in fakePendingRequests().
    Http::fake(['mailman.test/3.1/lists/team.lists.example.org/requests/tok-sub' => Http::response('', 500)]);
    fakePendingRequests();

    $this->artisan('mailman:discard-pending', ['list_id' => 'team.lists.example.org'])->assertExitCode(1);
});

test('it refuses to run without a Mailman API', function (): void {
    config(['services.mailman.api_url' => null]);

    $this->artisan('mailman:discard-pending', ['list_id' => 'team.lists.example.org'])
        ->expectsOutput('MAILMAN_API_URL is not configured.')
        ->assertExitCode(1);
});

test('an unreadable request list fails the command', function (): void {
    Http::fake(['mailman.test/3.1/lists/*/requests' => Http::response(status: 500)]);

    $this->artisan('mailman:discard-pending', ['list_id' => 'team.lists.example.org'])
        ->expectsOutputToContain('Could not read the pending requests')
        ->assertExitCode(1);
});

test('nothing to discard is a success', function (): void {
    Http::fake(['mailman.test/3.1/lists/*/requests' => Http::response(['entries' => []])]);

    $this->artisan('mailman:discard-pending', ['list_id' => 'team.lists.example.org'])
        ->expectsOutputToContain('No matching pending subscriptions')
        ->assertExitCode(0);
});

test('a failed discard is counted and fails the command', function (): void {
    Http::fake([
        'mailman.test/3.1/lists/team.lists.example.org/requests/*' => Http::response(status: 500),
        'mailman.test/3.1/lists/team.lists.example.org/requests' => Http::response(['entries' => [
            ['type' => 'subscription', 'email' => 'unconfirmed@example.org', 'token' => 'tok-sub', 'token_owner' => 'subscriber'],
        ]]),
    ]);

    $this->artisan('mailman:discard-pending', ['list_id' => 'team.lists.example.org'])
        ->expectsOutputToContain('Discarded: 0, failed: 1')
        ->assertExitCode(1);
});

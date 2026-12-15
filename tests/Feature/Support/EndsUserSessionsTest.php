<?php

use App\Support\Auth\EndsUserSessions;
use Illuminate\Support\Facades\Log;
use Tests\Support\TestLdap;

test('ending sessions with a non-database session driver is logged instead of failing silently', function (): void {
    config(['session.driver' => 'file']);
    $user = TestLdap::member(newCommunity());
    Log::spy();

    resolve(EndsUserSessions::class)->end($user);

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'SESSION_DRIVER'))->once();
});

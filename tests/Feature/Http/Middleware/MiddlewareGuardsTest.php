<?php

use App\Enums\TwoFactorMode;
use App\Http\Middleware\CommunityMember;
use App\Http\Middleware\CommunityModerator;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\LogOidcConsentDecision;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\RealmSecuritySetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

test('the community guards answer 404 on a route without a realm', function (string $middleware): void {
    actingAsMember(newCommunity());
    Route::get('/_test/no-realm', fn (): string => 'ok')->middleware(['web', $middleware]);

    $this->get('/_test/no-realm')->assertNotFound();
})->with([CommunityMember::class, CommunityModerator::class]);

test('the email gate also works on a route whose realm is not bound', function (): void {
    $community = newCommunity();
    $user = User::factory()->create(['realm' => $community->getShortCode(), 'email_verified_at' => null]);
    Route::get('/_test/{realm}/unbound', fn (): string => 'ok')->middleware(['auth', EnsureEmailIsVerified::class]);

    $this->actingAs($user)->get("/_test/{$community->getShortCode()}/unbound")
        ->assertRedirect(route('verification.notice', ['realm' => $community->getShortCode()]));
});

test('a JSON request without login gets a 401 instead of a redirect', function (): void {
    $community = newCommunity();

    $this->getJson(route('realms.dashboard', ['realm' => $community->getShortCode()]))->assertUnauthorized();
});

test('a JSON request is refused while two-factor enrolment is pending', function (): void {
    $community = newCommunity();
    RealmSecuritySetting::updateOrCreate(['realm' => $community->getShortCode()], ['two_factor_mode' => TwoFactorMode::Required]);
    actingAsMember($community);

    $this->getJson(route('realms.dashboard', ['realm' => $community->getShortCode()]))->assertForbidden();
});

test('a consent decision without a readable pending request is logged without client', function (mixed $authRequest): void {
    Log::spy();
    Route::post('/_test/{realm}/approve', fn (): string => 'ok')->middleware(['web', LogOidcConsentDecision::class])->name('_test.approve');

    $this->withoutMiddleware(VerifyCsrfToken::class)
        ->withSession(array_filter(['authRequest' => $authRequest]))
        ->post('/_test/demo/approve')
        ->assertOk();

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'OIDC consent approved' && $context['client_id'] === null)->once();
})->with([
    'none' => [null],
    'garbage' => ['not serialized'],
]);

<?php

use App\Models\User;
use App\Notifications\InactiveAccountNotice;
use App\Notifications\VerifyAdditionalEmail;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;

uses(RefreshDatabase::class);

test('the password reset mail links to the reset form of the user\'s realm', function (): void {
    $user = User::factory()->create(['realm' => 'demo', 'email' => 'max@example.test']);

    $mail = new ResetPassword('tok')->toMail($user);

    expect($mail->subject)->toBe(__('passwords.reset_mail_subject'))
        ->and($mail->actionUrl)->toBe(url('/demo/reset-password/tok?mail=max%40example.test'));
});

test('the inactivity notice names the last login or says there was none', function (?string $lastLogin, string $line): void {
    $notice = new InactiveAccountNotice('Max', 'max', 'StuRa', 'https://stumv.test/demo/login', $lastLogin ? Date::parse($lastLogin) : null, Date::parse('2027-01-31'));

    $mail = $notice->toMail(new stdClass);

    expect($notice->via(new stdClass))->toBe(['mail'])
        ->and($mail->actionUrl)->toBe('https://stumv.test/demo/login')
        ->and($mail->introLines)->toContain($line, __('accounts.inactive_mail_deadline', ['date' => '31.01.2027']));
})->with([
    'logged in before' => ['2025-03-01', fn () => __('accounts.inactive_mail_last_login', ['username' => 'max', 'realm' => 'StuRa', 'date' => '01.03.2025'])],
    'never logged in' => [null, fn () => __('accounts.inactive_mail_never_logged_in', ['username' => 'max', 'realm' => 'StuRa'])],
]);

test('the additional address mail links to the confirmation url', function (): void {
    $notification = new VerifyAdditionalEmail('https://stumv.test/verify', 'StuRa');

    $mail = $notification->toMail(new stdClass);

    expect($notification->via(new stdClass))->toBe(['mail'])
        ->and($mail->subject)->toBe(__('profile.emails_mail_subject', ['community' => 'StuRa']))
        ->and($mail->actionUrl)->toBe('https://stumv.test/verify');
});

<?php

use App\Models\ProfilePicture;
use App\Models\Realm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('public');
});

function storedPicture(string $user, ?string $realm, string $extension = 'webp'): ProfilePicture
{
    if ($realm !== null) {
        Realm::ensure($realm);
    }
    $picture = ProfilePicture::create(['user' => $user, 'realm' => $realm, 'file_id' => (string) Str::uuid()]);
    Storage::disk('public')->put(
        "avatars/{$picture->file_id}.$extension",
        UploadedFile::fake()->image("avatar.$extension", 10, 10)->getContent(),
    );

    return $picture;
}

describe('app:convert-avatars-to-webp', function (): void {
    test('re-encodes JPEG avatars as WebP and removes the JPEG', function (): void {
        $picture = storedPicture('someone', 'demo', 'jpg');

        $this->artisan('app:convert-avatars-to-webp')
            ->expectsOutput('Converted: 1, skipped: 0.')
            ->assertExitCode(0);

        $webp = Storage::disk('public')->get("avatars/{$picture->file_id}.webp");
        expect(Storage::disk('public')->exists("avatars/{$picture->file_id}.jpg"))->toBeFalse()
            ->and(substr((string) $webp, 8, 4))->toBe('WEBP');
    });

    test('skips avatars that are already WebP or have no file', function (): void {
        storedPicture('converted', 'demo');
        ProfilePicture::create(['user' => 'missing', 'realm' => 'demo', 'file_id' => (string) Str::uuid()]);

        $this->artisan('app:convert-avatars-to-webp')
            ->expectsOutput('Converted: 0, skipped: 2.')
            ->assertExitCode(0);
    });

    test('a dry run writes and deletes nothing', function (): void {
        $picture = storedPicture('someone', 'demo', 'jpg');

        $this->artisan('app:convert-avatars-to-webp', ['--dry-run' => true])
            ->expectsOutput('Converted: 1, skipped: 0.')
            ->assertExitCode(0);

        expect(Storage::disk('public')->exists("avatars/{$picture->file_id}.jpg"))->toBeTrue()
            ->and(Storage::disk('public')->exists("avatars/{$picture->file_id}.webp"))->toBeFalse();
    });
});

describe('app:delete-orphaned-profile-pictures', function (): void {
    test('deletes pictures whose LDAP entry is gone and keeps the rest', function (): void {
        $community = newCommunity();
        $user = TestLdap::makeUser(null, $community);
        $kept = storedPicture($user->getFirstAttribute('uid'), $community->getShortCode());
        $orphan = storedPicture('gone', $community->getShortCode());

        $this->artisan('app:delete-orphaned-profile-pictures')
            ->expectsOutput('Deleted: 1, skipped: 0.')
            ->assertExitCode(0);

        expect($kept->fresh())->not->toBeNull()
            ->and($orphan->fresh())->toBeNull()
            ->and(Storage::disk('public')->exists("avatars/{$orphan->file_id}.webp"))->toBeFalse();
    });

    test('skips pictures without a realm or with an unknown realm', function (): void {
        storedPicture('someone', null);
        storedPicture('someone', 'no-such-realm');

        $this->artisan('app:delete-orphaned-profile-pictures')
            ->expectsOutput('Deleted: 0, skipped: 2.')
            ->assertExitCode(0);

        expect(ProfilePicture::count())->toBe(2);
    });

    test('a dry run deletes nothing', function (): void {
        $community = newCommunity();
        $orphan = storedPicture('gone', $community->getShortCode());

        $this->artisan('app:delete-orphaned-profile-pictures', ['--dry-run' => true])
            ->expectsOutput('Deleted: 1, skipped: 0.')
            ->assertExitCode(0);

        expect($orphan->fresh())->not->toBeNull()
            ->and(Storage::disk('public')->exists("avatars/{$orphan->file_id}.webp"))->toBeTrue();
    });
});

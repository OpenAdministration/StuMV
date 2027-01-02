<?php

use App\Livewire\Profile\Memberships;
use App\Livewire\Profile\Picture;
use App\Models\ActivityLog;
use App\Models\ProfilePicture;
use App\Models\RoleMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\TestLdap;

uses(RefreshDatabase::class);

test('the memberships page lists a users active role memberships', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    $user = actingAsMember($community);

    RoleMembership::create([
        'realm' => $community->getShortCode(),
        'role_cn' => 'mitglied',
        'committee_dn' => $committee->getDn(),
        'username' => $user->username,
        'from' => today()->subMonth(),
    ]);

    Livewire::test(Memberships::class, ['realm' => $community, 'username' => $user->username])
        ->assertStatus(200)
        ->assertSee('Role mitglied'); // the role description set by the factory
});

test('role and committee names link to their pages', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    $user = actingAsMember($community);
    $realm = $community->getShortCode();

    RoleMembership::create([
        'realm' => $realm,
        'role_cn' => 'mitglied',
        'committee_dn' => $committee->getDn(),
        'username' => $user->username,
        'from' => today()->subMonth(),
    ]);

    Livewire::test(Memberships::class, ['realm' => $community, 'username' => $user->username])
        ->assertSeeHtml('href="'.route('committees.roles.members', ['realm' => $realm, 'ou' => 'fsr', 'cn' => 'mitglied']).'"')
        ->assertSeeHtml('href="'.route('committees.roles', ['realm' => $realm, 'ou' => 'fsr']).'"');
});

test('the memberships page can be sorted by role', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    TestLdap::makeRole($committee, 'sprecher');
    $user = actingAsMember($community);

    foreach (['mitglied', 'sprecher'] as $cn) {
        RoleMembership::create([
            'realm' => $community->getShortCode(),
            'role_cn' => $cn,
            'committee_dn' => $committee->getDn(),
            'username' => $user->username,
            'from' => today()->subMonth(),
        ]);
    }

    $html = Livewire::test(Memberships::class, ['realm' => $community, 'username' => $user->username])
        ->call('sortBy', 'role')
        ->call('sortBy', 'role')
        ->html();

    expect(strpos($html, 'Role sprecher'))->toBeLessThan(strpos($html, 'Role mitglied'));
});

test('the memberships page shows a callout when there are no memberships', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);

    Livewire::test(Memberships::class, ['realm' => $community, 'username' => $user->username])
        ->assertSee(__('profile.no_memberships_found'));
});

test('the export button is disabled without any memberships', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);
    $exportUrl = route('profile.memberships.export', ['realm' => $community->getShortCode(), 'username' => $user->username]);

    $html = Livewire::test(Memberships::class, ['realm' => $community, 'username' => $user->username])->html();

    expect($html)->not->toContain('href="'.$exportUrl.'"');
});

test('the export button stays enabled when only ended memberships exist', function (): void {
    $community = newCommunity();
    $committee = TestLdap::makeCommittee($community, 'fsr');
    TestLdap::makeRole($committee, 'mitglied');
    $user = actingAsMember($community);

    RoleMembership::create([
        'realm' => $community->getShortCode(),
        'role_cn' => 'mitglied',
        'committee_dn' => $committee->getDn(),
        'username' => $user->username,
        'from' => today()->subYear(),
        'until' => today()->subMonth(),
    ]);
    $exportUrl = route('profile.memberships.export', ['realm' => $community->getShortCode(), 'username' => $user->username]);

    Livewire::test(Memberships::class, ['realm' => $community, 'username' => $user->username])
        ->assertSet('showOnlyActive', true)
        ->assertSeeHtml('href="'.$exportUrl.'"');
});

test('a user cannot view someone else memberships', function (): void {
    $community = newCommunity();
    actingAsMember($community);
    $someoneElse = TestLdap::makeUser();

    Livewire::test(Memberships::class, ['realm' => $community, 'username' => $someoneElse->getFirstAttribute('uid')])
        ->assertForbidden();
});

test('a realm admin can view another users memberships in their own realm', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    actingAsAdmin($community);

    Livewire::test(Memberships::class, ['realm' => $community, 'username' => $target->username])
        ->assertStatus(200);
});

test('a realm admin cannot view memberships in a different realm', function (): void {
    $adminRealm = newCommunity();
    $otherRealm = newCommunity();
    $target = TestLdap::member($otherRealm);
    actingAsAdmin($adminRealm);

    Livewire::test(Memberships::class, ['realm' => $otherRealm, 'username' => $target->username])
        ->assertForbidden();
});

test('the profile picture page renders for the owner', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);

    Livewire::test(Picture::class, ['realm' => $community, 'username' => $user->username])
        ->assertStatus(200);
});

test('a user cannot open someone else picture page', function (): void {
    $community = newCommunity();
    actingAsMember($community);
    $someoneElse = TestLdap::makeUser();

    Livewire::test(Picture::class, ['realm' => $community, 'username' => $someoneElse->getFirstAttribute('uid')])
        ->assertForbidden();
});

test('a realm admin can open another users picture page in their own realm', function (): void {
    $community = newCommunity();
    $target = TestLdap::member($community);
    actingAsAdmin($community);

    Livewire::test(Picture::class, ['realm' => $community, 'username' => $target->username])
        ->assertStatus(200);
});

test('a realm admin cannot open a picture page in a different realm', function (): void {
    $adminRealm = newCommunity();
    $otherRealm = newCommunity();
    $target = TestLdap::member($otherRealm);
    actingAsAdmin($adminRealm);

    Livewire::test(Picture::class, ['realm' => $otherRealm, 'username' => $target->username])
        ->assertForbidden();
});

test('uploading and cropping a picture saves it, without a separate save-canvas upload step', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);

    Livewire::test(Picture::class, ['realm' => $community, 'username' => $user->username])
        ->set('upload', UploadedFile::fake()->image('face.jpg', 200, 200))
        ->assertHasNoErrors()
        ->set('cropX', 10)
        ->set('cropY', 10)
        ->set('cropWidth', 100)
        ->set('cropHeight', 100)
        ->call('savePicture')
        ->assertRedirect(route('profile.picture', ['realm' => $community->getShortCode(), 'username' => $user->username]));

    expect(ProfilePicture::where('user', $user->username)->where('realm', $community->getShortCode())->exists())->toBeTrue()
        ->and(ActivityLog::sole()->only(['action', 'subject_id']))->toBe(['action' => 'profile.picture_changed', 'subject_id' => $user->uid]);
});

test('an invalid file type is rejected and never reaches storage', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);

    Livewire::test(Picture::class, ['realm' => $community, 'username' => $user->username])
        ->set('upload', UploadedFile::fake()->create('not-an-image.pdf', 10, 'application/pdf'))
        ->assertHasErrors(['upload']);

    expect(ProfilePicture::where('user', $user->username)->where('realm', $community->getShortCode())->exists())->toBeFalse();
});

test('the current picture is shown and can be deleted from LDAP, storage and the database', function (): void {
    Storage::fake('public');
    $community = newCommunity();
    $user = actingAsMember($community);

    Livewire::test(Picture::class, ['realm' => $community, 'username' => $user->username])
        ->set('upload', UploadedFile::fake()->image('face.jpg', 200, 200))
        ->set('cropWidth', 100)
        ->set('cropHeight', 100)
        ->call('savePicture');
    $fileId = ProfilePicture::where('user', $user->username)->value('file_id');

    Livewire::test(Picture::class, ['realm' => $community, 'username' => $user->username])
        ->assertViewHas('avatarID', $fileId)
        ->call('deletePicture')
        ->assertRedirect(route('profile.picture', [$community, $user->username]));

    expect(ProfilePicture::where('user', $user->username)->exists())->toBeFalse()
        ->and(Storage::disk('public')->exists("avatars/$fileId.webp"))->toBeFalse()
        ->and($user->ldap()->fresh()->hasAttribute('jpegPhoto'))->toBeFalse()
        ->and(ActivityLog::latest('id')->value('action'))->toBe('profile.picture_removed');
});

test('cancelling discards the pending upload', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);

    Livewire::test(Picture::class, ['realm' => $community, 'username' => $user->username])
        ->set('upload', UploadedFile::fake()->image('face.jpg', 200, 200))
        ->call('cancelUpload')
        ->assertSet('upload', null);
});

test('a picture beyond 6000 pixels is rejected before it is decoded', function (): void {
    $community = newCommunity();
    $user = actingAsMember($community);

    Livewire::test(Picture::class, ['realm' => $community, 'username' => $user->username])
        ->set('upload', UploadedFile::fake()->image('huge.png', 6001, 10))
        ->assertHasErrors(['upload' => 'dimensions']);
});

test('a crop box reaching beyond the picture is cut to the picture', function (): void {
    Storage::fake('public');
    $community = newCommunity();
    $user = actingAsMember($community);

    Livewire::test(Picture::class, ['realm' => $community, 'username' => $user->username])
        ->set('upload', UploadedFile::fake()->image('face.jpg', 200, 200))
        ->set('cropX', -50)
        ->set('cropY', 150)
        ->set('cropWidth', 1_000_000)
        ->set('cropHeight', 1_000_000)
        ->call('savePicture')
        ->assertHasNoErrors();

    $file = ProfilePicture::where('user', $user->username)->where('realm', $community->getShortCode())->value('file_id');
    expect(getimagesizefromstring(Storage::disk('public')->get("avatars/$file.webp")))->toMatchArray([0 => 400, 1 => 400]);
});

test('an uploaded svg gets no preview url, a raster image does', function (string $name, string $content, bool $preview): void {
    $community = newCommunity();
    $user = actingAsMember($community);

    $html = Livewire::test(Picture::class, ['realm' => $community, 'username' => $user->username])
        ->set('upload', UploadedFile::fake()->createWithContent($name, $content))
        ->html();

    expect(str_contains($html, 'preview-file'))->toBe($preview);
})->with([
    'svg' => ['x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', false],
    'png' => ['x.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='), true],
]);

test('an existing picture is replaced in one step without leaving the old file behind', function (): void {
    Storage::fake('public');
    $community = newCommunity();
    $user = actingAsMember($community);
    $picture = fn () => ProfilePicture::where('user', $user->username)->where('realm', $community->getShortCode())->sole();

    $component = Livewire::test(Picture::class, ['realm' => $community, 'username' => $user->username])
        ->set('upload', UploadedFile::fake()->image('old.jpg', 200, 200))
        ->set('cropWidth', 100)
        ->set('cropHeight', 100)
        ->call('savePicture');
    $oldId = $picture()->file_id;

    $component
        ->call('$refresh')
        ->assertSee(__('profile.change_picture'))
        ->call('startChange')
        ->assertSet('changing', true)
        ->assertDontSee(__('profile.remove_picture'))
        ->set('upload', UploadedFile::fake()->image('new.jpg', 300, 300))
        ->set('cropWidth', 150)
        ->set('cropHeight', 150)
        ->call('savePicture')
        ->assertHasNoErrors();

    $newId = $picture()->file_id;
    expect($newId)->not->toBe($oldId)
        ->and(Storage::disk('public')->files('avatars'))->toBe(['avatars/'.$newId.'.webp']);
});

test('cancelling a change keeps and shows the current picture', function (): void {
    Storage::fake('public');
    $community = newCommunity();
    $user = actingAsMember($community);

    $component = Livewire::test(Picture::class, ['realm' => $community, 'username' => $user->username])
        ->set('upload', UploadedFile::fake()->image('old.jpg', 200, 200))
        ->set('cropWidth', 100)
        ->set('cropHeight', 100)
        ->call('savePicture');
    $fileId = ProfilePicture::where('user', $user->username)->sole()->file_id;

    $component
        ->call('startChange')
        ->set('upload', UploadedFile::fake()->image('new.jpg', 300, 300))
        ->call('cancelUpload')
        ->assertSet('changing', false)
        ->assertSet('upload', null)
        ->assertSee('avatars/'.$fileId.'.webp')
        ->assertSee(__('profile.remove_picture'));

    expect(Storage::disk('public')->exists('avatars/'.$fileId.'.webp'))->toBeTrue();
});

test('a failing crop leaves the existing picture in place', function (): void {
    Storage::fake('public');
    $community = newCommunity();
    $user = actingAsMember($community);

    $component = Livewire::test(Picture::class, ['realm' => $community, 'username' => $user->username])
        ->set('upload', UploadedFile::fake()->image('old.jpg', 200, 200))
        ->set('cropWidth', 100)
        ->set('cropHeight', 100)
        ->call('savePicture');
    $fileId = ProfilePicture::where('user', $user->username)->sole()->file_id;

    $component
        ->call('startChange')
        ->set('upload', UploadedFile::fake()->image('new.jpg', 300, 300))
        ->set('cropWidth', 0)
        ->call('savePicture')
        ->assertHasErrors('cropWidth');

    expect(ProfilePicture::where('user', $user->username)->sole()->file_id)->toBe($fileId)
        ->and(Storage::disk('public')->files('avatars'))->toBe(['avatars/'.$fileId.'.webp']);
});

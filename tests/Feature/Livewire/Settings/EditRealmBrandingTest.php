<?php

use App\Ldap\Community;
use App\Livewire\Settings\EditRealmBranding;
use App\Models\RealmBranding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

afterEach(function (): void {
    RealmBranding::where('realm', 'demo')->delete();
});

test('an admin can upload a logo and it saves immediately, without an explicit save action', function (): void {
    actingAsAdmin('demo');

    Livewire::test(EditRealmBranding::class, ['realm' => Community::findByUid('demo')])
        ->set('logo', UploadedFile::fake()->image('logo.png', 100, 100))
        ->assertHasNoErrors();

    expect(RealmBranding::where('realm', 'demo')->value('logo_id'))->not->toBeNull();
});

test('a raster logo is scaled down and stored losslessly for print', function (): void {
    Storage::fake('public');
    actingAsAdmin('demo');

    Livewire::test(EditRealmBranding::class, ['realm' => Community::findByUid('demo')])
        ->set('logo', UploadedFile::fake()->image('logo.png', 3000, 1000))
        ->assertHasNoErrors();

    $stored = Storage::disk('public')->get('realm-branding/'.RealmBranding::where('realm', 'demo')->value('logo_id'));

    // VP8L is the lossless WebP bitstream
    expect(getimagesizefromstring($stored))->toMatchArray([0 => 2048, 1 => 683])
        ->and(substr($stored, 12, 4))->toBe('VP8L');
});

test('an invalid file type is rejected and never reaches storage', function (): void {
    actingAsAdmin('demo');

    Livewire::test(EditRealmBranding::class, ['realm' => Community::findByUid('demo')])
        ->set('logo', UploadedFile::fake()->create('not-an-image.pdf', 10))
        ->assertHasErrors(['logo']);

    expect(RealmBranding::where('realm', 'demo')->exists())->toBeFalse();
});

test('an admin can save and enable a login notice', function (): void {
    actingAsAdmin('demo');

    Livewire::test(EditRealmBranding::class, ['realm' => Community::findByUid('demo')])
        ->set('login_notice_enabled', true)
        ->set('login_notice', '<p>Hallo <em>Welt</em></p><script>alert(1)</script>')
        ->call('saveLoginNotice')
        ->assertHasNoErrors();

    $branding = RealmBranding::forRealm('demo');
    expect($branding->login_notice_enabled)->toBeTrue()
        ->and($branding->login_notice)->toBe('<p>Hallo <em>Welt</em></p>');

    Livewire::test(EditRealmBranding::class, ['realm' => Community::findByUid('demo')])
        ->assertSet('login_notice_enabled', true)
        ->assertSet('login_notice', '<p>Hallo <em>Welt</em></p>');
});

test('toggling the login notice switch saves immediately', function (): void {
    actingAsAdmin('demo');

    $component = Livewire::test(EditRealmBranding::class, ['realm' => Community::findByUid('demo')])
        ->set('login_notice', '<p>Ungespeichert</p>')
        ->set('login_notice_enabled', true)
        ->assertHasNoErrors();

    expect(RealmBranding::forRealm('demo')->login_notice_enabled)->toBeTrue()
        ->and(RealmBranding::forRealm('demo')->login_notice)->toBeNull();

    $component->set('login_notice_enabled', false);

    expect(RealmBranding::forRealm('demo')->login_notice_enabled)->toBeFalse();
});

test('an SVG logo is stored and replaces the previous logo', function (): void {
    Storage::fake('public');
    actingAsAdmin('demo');
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>';

    $component = Livewire::test(EditRealmBranding::class, ['realm' => Community::findByUid('demo')])
        ->set('logo', UploadedFile::fake()->image('logo.png', 100, 100));
    $previous = RealmBranding::forRealm('demo')->logo_id;

    $component->set('logo', UploadedFile::fake()->createWithContent('logo.svg', $svg))
        ->assertHasNoErrors();

    $logo = RealmBranding::forRealm('demo')->logo_id;
    expect($logo)->toEndWith('.svg')
        ->and(Storage::disk('public')->get("realm-branding/$logo"))->toContain('<svg', 'width="10"')
        ->and(Storage::disk('public')->exists("realm-branding/$previous"))->toBeFalse();
});

test('an SVG logo loses its scripts, and one that is no SVG is rejected', function (): void {
    Storage::fake('public');
    actingAsAdmin('demo');
    $component = Livewire::test(EditRealmBranding::class, ['realm' => Community::findByUid('demo')]);

    $component->set('logo', UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><rect width="5" height="5"/></svg>'))
        ->assertHasNoErrors();
    $logo = RealmBranding::forRealm('demo')->logo_id;
    expect(Storage::disk('public')->get("realm-branding/$logo"))->toContain('<rect')->not->toContain('alert');

    $component->set('logo', UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect'))
        ->assertHasErrors('logo');
    expect(RealmBranding::forRealm('demo')->logo_id)->toBe($logo);
});

test('an SVG named like a raster image is still sanitized', function (): void {
    Storage::fake('public');
    actingAsAdmin('demo');

    Livewire::test(EditRealmBranding::class, ['realm' => Community::findByUid('demo')])
        ->set('logo', UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script><rect width="5" height="5"/></svg>')->mimeType('image/svg+xml'))
        ->assertHasNoErrors();

    $logo = RealmBranding::forRealm('demo')->logo_id;
    expect($logo)->toEndWith('.svg')
        ->and(Storage::disk('public')->get("realm-branding/$logo"))->toContain('<rect')->not->toContain('alert');
});

test('an SVG logo keeps only internal and inline image references', function (): void {
    Storage::fake('public');
    actingAsAdmin('demo');
    $png = 'data:image/png;base64,iVBORw0KGgo=';

    Livewire::test(EditRealmBranding::class, ['realm' => Community::findByUid('demo')])
        ->set('logo', UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
            .'<defs><rect id="r" width="5" height="5"/></defs><use href="#r"/>'
            .'<image href="/etc/passwd" width="5" height="5"/><image xlink:href="/var/www/.env" width="5" height="5"/>'
            .'<image href="'.$png.'" width="5" height="5"/></svg>'));

    $stored = Storage::disk('public')->get('realm-branding/'.RealmBranding::forRealm('demo')->logo_id);
    expect($stored)->toContain('href="#r"', $png)->not->toContain('/etc/passwd', '.env');
});

test('a background image is scaled to 1920 pixels wide and can be removed again', function (): void {
    Storage::fake('public');
    actingAsAdmin('demo');

    $component = Livewire::test(EditRealmBranding::class, ['realm' => Community::findByUid('demo')])
        ->set('background', UploadedFile::fake()->image('bg.jpg', 3840, 2160))
        ->assertHasNoErrors();

    $background = RealmBranding::forRealm('demo')->background_id;
    expect(getimagesizefromstring(Storage::disk('public')->get("realm-branding/$background")))->toMatchArray([0 => 1920, 1 => 1080]);

    $component->call('deleteBackground');

    expect(RealmBranding::forRealm('demo')->background_id)->toBeNull()
        ->and(Storage::disk('public')->exists("realm-branding/$background"))->toBeFalse();
});

test('removing the logo deletes the file, and removing a missing logo does nothing', function (): void {
    Storage::fake('public');
    actingAsAdmin('demo');

    $component = Livewire::test(EditRealmBranding::class, ['realm' => Community::findByUid('demo')])
        ->call('deleteLogo')
        ->set('logo', UploadedFile::fake()->image('logo.png', 100, 100));
    $logo = RealmBranding::forRealm('demo')->logo_id;

    $component->call('deleteLogo');

    expect(RealmBranding::forRealm('demo')->logo_id)->toBeNull()
        ->and(Storage::disk('public')->exists("realm-branding/$logo"))->toBeFalse();
});

test('a logo or background beyond 6000 pixels is rejected, an SVG logo has no pixel size', function (): void {
    Storage::fake('public');
    actingAsAdmin('demo');

    Livewire::test(EditRealmBranding::class, ['realm' => Community::findByUid('demo')])
        ->set('logo', UploadedFile::fake()->image('logo.png', 6001, 10))
        ->assertHasErrors(['logo' => 'dimensions'])
        ->set('background', UploadedFile::fake()->image('background.jpg', 10, 6001))
        ->assertHasErrors(['background' => 'dimensions'])
        ->set('logo', UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="9000" height="9000"/>'))
        ->assertHasNoErrors('logo');
});

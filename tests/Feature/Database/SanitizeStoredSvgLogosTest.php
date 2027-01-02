<?php

use App\Models\RealmBranding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('stored SVG logos lose their scripts, one that is no SVG is dropped', function (): void {
    Storage::fake('public');
    $disk = Storage::disk('public');
    $disk->put('realm-branding/script.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect width="5" height="5"/></svg>');
    $disk->put('realm-branding/broken.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect');
    $disk->put('realm-branding/photo.webp', 'bytes');
    RealmBranding::create(['realm' => 'demo', 'logo_id' => 'broken.svg']);

    (require database_path('migrations/2026_12_14_000000_sanitize_stored_svg_logos.php'))->up();

    expect($disk->get('realm-branding/script.svg'))->toContain('<rect')->not->toContain('alert')
        ->and($disk->exists('realm-branding/broken.svg'))->toBeFalse()
        ->and(RealmBranding::forRealm('demo')->logo_id)->toBeNull()
        ->and($disk->get('realm-branding/photo.webp'))->toBe('bytes');
});

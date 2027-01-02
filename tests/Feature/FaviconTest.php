<?php

test('pages link the favicon in every format and the files exist', function (): void {
    $response = $this->get(route('login'))->assertOk();

    foreach (['favicon.ico', 'img/logo.svg', 'img/apple-touch-icon.png', 'site.webmanifest'] as $file) {
        $response->assertSee(asset($file), false);
        expect(public_path($file))->toBeFile();
    }

    $manifest = json_decode((string) file_get_contents(public_path('site.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
    foreach ($manifest['icons'] as $icon) {
        expect(public_path($icon['src']))->toBeFile();
    }
});

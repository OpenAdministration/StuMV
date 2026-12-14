<?php

namespace App\Support;

use enshrined\svgSanitize\Sanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Uploaded SVGs are served from the app's own domain, so they lose scripts, handlers and remote references. */
final class SafeSvg
{
    /** null if it is no usable SVG */
    public static function sanitize(string $svg): ?string
    {
        $sanitizer = new Sanitizer;
        $sanitizer->removeRemoteReferences(true);
        $clean = $sanitizer->sanitize($svg);

        return is_string($clean) && trim($clean) !== '' ? $clean : null;
    }

    /** @throws ValidationException for the field if the file is no usable SVG */
    public static function store(UploadedFile $upload, string $path, string $field): void
    {
        $clean = self::sanitize((string) file_get_contents($upload->getRealPath()));
        if ($clean === null) {
            throw ValidationException::withMessages([$field => __('validation.svg_invalid')]);
        }

        Storage::disk('public')->put($path, $clean);
    }
}

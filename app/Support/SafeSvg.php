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
        if (! is_string($clean) || trim($clean) === '') {
            return null;
        }

        return self::withoutExternalHrefs($clean);
    }

    /** The sanitizer keeps paths like /etc/…, which the PDF renderer and Imagick would read from disk. */
    private static function withoutExternalHrefs(string $svg): ?string
    {
        $dom = new \DOMDocument;
        if (! @$dom->loadXML($svg, LIBXML_NONET)) {
            return null;
        }

        foreach (iterator_to_array(new \DOMXPath($dom)->query('//@*[local-name()="href"]') ?: []) as $href) {
            if ($href instanceof \DOMAttr && ! preg_match('~^\s*(#|data:image/(png|gif|jpe?g);)~i', $href->value)) {
                $href->ownerElement?->removeAttributeNode($href);
            }
        }

        $clean = $dom->saveXML($dom->documentElement);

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

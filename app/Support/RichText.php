<?php

namespace App\Support;

use Illuminate\Support\Str;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** HTML from the Flux editor, reduced to what it can produce. */
class RichText
{
    /** @param  list<string>  $extraElements */
    public static function sanitize(?string $html, array $extraElements = []): string
    {
        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->forceAttribute('a', 'target', '_blank')
            ->forceAttribute('a', 'rel', 'noopener noreferrer');

        foreach (['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', ...$extraElements] as $element) {
            $config = $config->allowElement($element);
        }

        $config = $config->allowElement('a', ['href']);

        return new HtmlSanitizer($config)->sanitize((string) $html);
    }

    /**
     * Gives the h2/h3 of sanitized HTML anchors and lists them for a table of contents.
     *
     * @return array{html: string, headings: list<array{id: string, level: int, text: string}>}
     */
    public static function withHeadingAnchors(string $html): array
    {
        $headings = [];
        $html = (string) preg_replace_callback('/<h([23])>(.*?)<\/h\1>/s', function (array $match) use (&$headings): string {
            $text = trim(html_entity_decode(strip_tags($match[2]), ENT_QUOTES | ENT_HTML5));
            $base = Str::slug($text) ?: 'abschnitt';
            $id = $base;
            for ($i = 2; in_array($id, array_column($headings, 'id'), true); $i++) {
                $id = $base.'-'.$i;
            }

            $headings[] = ['id' => $id, 'level' => (int) $match[1], 'text' => $text];

            return "<h{$match[1]} id=\"{$id}\">{$match[2]}</h{$match[1]}>";
        }, $html);

        return ['html' => $html, 'headings' => $headings];
    }

    public static function isEmpty(string $html): bool
    {
        return trim(strip_tags($html)) === '';
    }
}

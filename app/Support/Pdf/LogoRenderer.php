<?php

namespace App\Support\Pdf;

use Illuminate\Support\Facades\Storage;

/**
 * Places the realm logo from the public disk: SVGs as vector graphic where the
 * library can paint them, everything else as image.
 */
final readonly class LogoRenderer
{
    private const float MAX_WIDTH = 60.0;

    private const int DPI = 1200;

    public function __construct(private PdfCanvas $canvas) {}

    /**
     * Draws the logo right-aligned at $right with its bottom on $bottom and
     * returns its width. A logo that cannot be read must never break the
     * export, so it is reported and left out.
     */
    public function draw(?string $path, float $right, float $bottom, float $height): float
    {
        $disk = Storage::disk('public');
        if ($path === null || ! $disk->exists($path)) {
            return 0.0;
        }

        try {
            $raw = (string) $disk->get($path);

            if (str_contains(strtolower(substr($raw, 0, 1024)), '<svg')) {
                $width = $this->drawSvg($raw, $right, $bottom, $height);
                if ($width !== null) {
                    return $width;
                }

                // the library's own SVG parser paints nothing for some logos, these get rasterized
                if (! class_exists(\Imagick::class)) {
                    return 0.0;
                }
                $raw = $this->rasterizeSvg($raw, $height);
            } elseif (str_ends_with(strtolower($path), '.webp')) {
                $raw = $this->webpToPng($raw);
            }

            $size = @getimagesizefromstring($raw);
            if ($size === false || $size[1] <= 0) {
                return 0.0;
            }

            $width = min(self::MAX_WIDTH, $height * $size[0] / $size[1]);
            $imageHeight = $width * $size[1] / $size[0];
            $iid = $this->canvas->pdf->image->add('@'.$raw);

            // decorative: the realm name is printed beside it
            $this->canvas->artifact($this->canvas->pdf->image->getSetImage(
                $iid,
                $right - $width,
                $bottom - $imageHeight,
                $width,
                $imageHeight,
                $this->canvas->pageHeight,
            ));

            return $width;
        } catch (\Throwable $e) {
            report($e);

            return 0.0;
        }
    }

    /** Embeds an SVG logo as vector graphic; null when the library paints nothing of it. */
    private function drawSvg(string $raw, float $right, float $bottom, float $height): ?float
    {
        $dom = new \DOMDocument;
        if (! @$dom->loadXML($raw, LIBXML_NONET) || ! $dom->documentElement instanceof \DOMElement) {
            return null;
        }

        $root = $dom->documentElement;
        $box = preg_split('/[\s,]+/', trim($root->getAttribute('viewBox'))) ?: [];
        [$naturalWidth, $naturalHeight] = count($box) === 4
            ? [(float) $box[2], (float) $box[3]]
            : [(float) $root->getAttribute('width'), (float) $root->getAttribute('height')];
        if ($naturalWidth <= 0 || $naturalHeight <= 0) {
            return null;
        }

        $this->splitStrokeFirst($dom);

        $width = min(self::MAX_WIDTH, $height * $naturalWidth / $naturalHeight);
        $svgHeight = $width * $naturalHeight / $naturalWidth;
        $content = $this->canvas->svg((string) $dom->saveXML(), $right - $width, $bottom - $svgHeight, $width, $svgHeight);

        // without a fill or stroke operator nothing would show
        if (! preg_match('/(^|\s)(f\*?|F|S|s|B\*?|b\*?)(\s|$)/', $content)) {
            return null;
        }

        // decorative: the realm name is printed beside it
        $this->canvas->artifact($content);

        return $width;
    }

    /**
     * The library ignores paint-order, so an outline meant to lie behind the fill
     * (e.g. a halo for dark backgrounds) would cover it. Such elements become two:
     * the outline alone, then the fill alone on top.
     */
    private function splitStrokeFirst(\DOMDocument $dom): void
    {
        $xpath = new \DOMXPath($dom);
        foreach (iterator_to_array($xpath->query('//*[@style or @paint-order]') ?: []) as $element) {
            if (! $element instanceof \DOMElement) {
                continue;
            }

            $style = $element->getAttribute('style');
            $order = preg_match('/paint-order\s*:\s*([^;]+)/', $style, $match) ? $match[1] : $element->getAttribute('paint-order');
            if (! str_starts_with(trim($order), 'stroke')) {
                continue;
            }

            $style = trim((string) preg_replace('/paint-order\s*:[^;]*;?/', '', $style), '; ');
            $element->removeAttribute('paint-order');

            $outline = $element->cloneNode(true);
            if ($outline instanceof \DOMElement) {
                $outline->removeAttribute('id');
                $outline->setAttribute('style', ltrim($style.';fill:none', ';'));
                $element->parentNode?->insertBefore($outline, $element);
            }

            $element->setAttribute('style', ltrim($style.';stroke:none', ';'));
        }
    }

    private function rasterizeSvg(string $raw, float $height): string
    {
        $target = (int) round($height / 25.4 * self::DPI);

        // read once for the natural size, then again at the density that yields the target height
        $probe = new \Imagick;
        $probe->setResolution(72, 72);
        $probe->readImageBlob($raw);
        $density = 72 * $target / max(1, $probe->getImageHeight());

        $image = new \Imagick;
        $image->setBackgroundColor(new \ImagickPixel('transparent'));
        $image->setResolution($density, $density);
        $image->readImageBlob($raw);
        $image->setImageFormat('png');
        $image->resizeImage(0, $target, \Imagick::FILTER_LANCZOS, 1);

        return $image->getImageBlob();
    }

    private function webpToPng(string $raw): string
    {
        $image = @imagecreatefromstring($raw);
        if ($image === false) {
            throw new \RuntimeException('Unreadable logo');
        }

        imagesavealpha($image, true);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}

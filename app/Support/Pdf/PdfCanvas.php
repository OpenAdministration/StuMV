<?php

namespace App\Support\Pdf;

use Com\Tecnick\Pdf\Graph\Base;
use Illuminate\Support\Facades\Cache;

/**
 * A tagged A4 PDF/UA-2 document with a cursor running down the page, and the
 * drawing primitives the certificate and its cover letter share.
 *
 * @phpstan-import-type StyleDataOpt from Base
 */
final class PdfCanvas
{
    /** Base unit of the vertical rhythm, in mm (5pt). */
    public const float SPACE = 1.75;

    public const float MARGIN_LEFT = 25.0;

    public const float MARGIN_RIGHT = 20.0;

    public const float MARGIN_TOP = 20.0;

    public const float MARGIN_BOTTOM = 25.0;

    /** Distance from the bottom paper edge to the bottom of the page number. */
    public const float FOOTER_EDGE_GAP = 10.0;

    public const float PAGE_NUMBER_FONT_SIZE = 10.0;

    public const float LINE_SPACING = 0.8;

    public const string FONT = 'adwaitasans';

    /** Headings and the letterhead. */
    public const string FONT_HEADING = 'merriweather';

    /** Tabular figures, for dates, addresses and phone numbers. */
    public const string FONT_TABULAR = 'adwaitasanstabular';

    public const string COLOR_BLACK = '#000000';

    public const string COLOR_ZINC_500 = '#71717b';

    public const string COLOR_ZINC_600 = '#52525c';

    public const string RULE_COLOR = self::COLOR_ZINC_500;

    /** TeX patterns from hyph-utf8 in resources/hyphenation, by locale. */
    private const array HYPHENATION_PATTERNS = [
        'de' => 'hyph-de-1996.tex',
        'en' => 'hyph-en-us.tex',
    ];

    public readonly TaggedPdf $pdf;

    public readonly float $pageWidth;

    public readonly float $pageHeight;

    public readonly float $contentWidth;

    public float $cursorY = self::MARGIN_TOP;

    /** Where content has to end instead of the bottom margin, e.g. above a footer. */
    public ?float $contentBottom = null;

    /** @var array<string, string> */
    private readonly array $hyphenPatterns;

    public function __construct(string $title)
    {
        if (! defined('K_PATH_FONTS')) {
            define('K_PATH_FONTS', resource_path('fonts/pdf'));
        }

        // PHP only defines it when built with zlib, but tc-lib-pdf-image uses it unconditionally.
        if (! defined('IMAGETYPE_SWC')) {
            define('IMAGETYPE_SWC', 13);
        }

        // allowedPaths replaces the library's defaults, so the fonts are listed too
        $this->pdf = new TaggedPdf('mm', true, true, true, 'pdfua2', null, [
            'allowedPaths' => [resource_path('fonts/pdf'), resource_path('hyphenation')],
        ]);
        $this->hyphenPatterns = $this->hyphenationPatterns();
        $this->hyphenate(true);
        $this->pdf->setCreator((string) config('app.name'));
        $this->pdf->setTitle($title);
        $this->pdf->setLanguage(str_replace('_', '-', app()->getLocale()));

        [$this->pageWidth, $this->pageHeight] = $this->pdf->page->getPageFormatSize('A4', 'P', 'mm');
        $this->contentWidth = $this->pageWidth - self::MARGIN_LEFT - self::MARGIN_RIGHT;
        $this->newPage();
    }

    public function hasSpace(float $need): bool
    {
        return $this->cursorY + $need <= ($this->contentBottom ?? $this->pageHeight - self::MARGIN_BOTTOM);
    }

    /** Starts a page; its margins also bound the pages the HTML renderer adds after it. */
    public function newPage(): void
    {
        $bottom = $this->contentBottom ?? $this->pageHeight - self::MARGIN_BOTTOM;
        $this->pdf->addPage(['format' => 'A4', 'margin' => [
            'PL' => self::MARGIN_LEFT,
            'PR' => self::MARGIN_RIGHT,
            'CT' => self::MARGIN_TOP,
            'CB' => $this->pageHeight - $bottom,
        ]]);
        $this->cursorY = self::MARGIN_TOP;
    }

    /** Swaps the last, still empty page for one with the current margins. */
    public function renewPage(): void
    {
        $this->pdf->page->pop();
        $this->newPage();
    }

    public function font(string $style, float $size, string $family = self::FONT): void
    {
        $this->pdf->font->insert($this->pdf->pon, $family, $style, $size);
    }

    public function hyphenate(bool $enabled): void
    {
        $this->pdf->setTexHyphenPatterns($enabled ? $this->hyphenPatterns : []);
    }

    public function text(string $txt, float $x, float $y, float $width, string $color = self::COLOR_BLACK, string $halign = 'L', float $linespace = self::LINE_SPACING): void
    {
        if ($txt === '') {
            return;
        }

        // addTextCellXY takes the glyph colour from the graphics style stack
        $this->pushStyle(['fillColor' => $color]);
        $this->pdf->addTextCellXY(
            $txt,
            posx: $x,
            posy: $y,
            width: $width,
            linespace: $linespace,
            halign: $halign,
            jlast: false,
            drawcell: false,
        );
        $this->popStyle();
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.2, string $color = self::RULE_COLOR): string
    {
        return $this->pdf->graph->getLine($x1, $y1, $x2, $y2, ['lineWidth' => $width, 'lineColor' => $color]);
    }

    /** A rule across the content width. */
    public function rule(float $y, float $width): void
    {
        $this->artifact($this->line(self::MARGIN_LEFT, $y, $this->pageWidth - self::MARGIN_RIGHT, $y, $width));
    }

    /**
     * @param  array<string, string>  $attr
     */
    public function beginTag(string $role, array $attr = [], bool $required = false): void
    {
        $this->pdf->beginStructElem($role, $this->pdf->page->getPageId(), null, $attr, $required);
    }

    public function endTag(): void
    {
        $this->pdf->endStructElem();
    }

    /** Purely visual content, which assistive technology has to skip. */
    public function artifact(string $content): void
    {
        $this->pdf->addArtifactContent($content, $this->pdf->page->getPageId());
    }

    /**
     * @param  StyleDataOpt  $style
     */
    public function pushStyle(array $style): void
    {
        $this->pdf->page->addContent($this->pdf->graph->add($style));
    }

    public function popStyle(): void
    {
        $this->pdf->page->addContent($this->pdf->graph->pop());
    }

    /** Height the text would need in the given width, without drawing it. */
    public function measure(string $txt, float $width): float
    {
        if ($txt === '') {
            return 0.0;
        }

        $this->pdf->getTextCell($txt, 0, 0, $width, 0, linespace: self::LINE_SPACING, drawcell: false);

        return $this->pdf->getLastCellBBox()['h'];
    }

    public function measureWidth(string $txt): float
    {
        $this->pdf->getTextCell($txt, 0, 0, $this->contentWidth, 0, linespace: self::LINE_SPACING, drawcell: false);

        return $this->pdf->getLastTextBBox()['w'];
    }

    public function lastHeight(): float
    {
        return $this->pdf->getLastCellBBox()['h'];
    }

    /** Draws an SVG as an artifact and returns its content. */
    public function svg(string $svg, float $x, float $y, float $width, float $height): string
    {
        // an SVG names no font, so the importer would register the current one again
        $this->font('', 9.0);
        $oid = $this->pdf->addSVG('@'.$svg, $x, $y, $width, $height);

        return $this->pdf->getSetSVG($oid);
    }

    /**
     * Patterns for the current locale, or none. Parsing takes a few
     * milliseconds and never changes, so it is cached per file version.
     *
     * @return array<string, string>
     */
    private function hyphenationPatterns(): array
    {
        $locale = strtolower(explode('_', str_replace('-', '_', app()->getLocale()))[0]);
        $file = self::HYPHENATION_PATTERNS[$locale] ?? null;
        $path = $file !== null ? resource_path('hyphenation/'.$file) : null;

        if ($path === null || ! is_file($path)) {
            return [];
        }

        return Cache::rememberForever(
            'pdf.hyphenation.'.$locale.'.'.filemtime($path),
            fn (): array => $this->pdf->loadTexHyphenPatterns($path),
        );
    }
}

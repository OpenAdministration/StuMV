<?php

namespace App\Support\Pdf;

use App\Enums\ExportDateFormat;
use App\Models\RealmContact;
use Illuminate\Support\Facades\Date;

/** Draws a cover letter after DIN 5008 form B, with the same footer on each of its pages. */
final readonly class CoverLetterRenderer
{
    /** Left edge of the letterhead and the address field. */
    private const float LETTERHEAD_LEFT = 20.0;

    private const float LETTER_FONT_SIZE = 11.0;

    /** Line height of the letter text, relative to the font size. */
    private const float LETTER_LINE_HEIGHT = 1.4;

    private const float ADDRESS_FONT_SIZE = 10.0;

    private const float DATE_FONT_SIZE = 10.0;

    /** Six lines fill the 27.3mm address zone. */
    private const float ADDRESS_LINE_PITCH = 27.3 / 6;

    private const float INFO_FONT_SIZE = 9.0;

    private const float RETURN_FONT_SIZE = 7.0;

    private const float SENDER_FONT_SIZE = 16.0;

    private const float HEADER_SUBTITLE_SIZE = self::LETTER_FONT_SIZE;

    /** DIN 5008 form B, in mm from the top left paper corner. */
    private const float LETTERHEAD_RULE_Y = 33.0;

    /** Name baseline and logo bottom both sit this far above the letterhead rule. */
    private const float LETTERHEAD_GAP = 3.0;

    /** Zusatz- und Vermerkzone of DIN 5008 form B, 45 to 62.7mm. */
    private const float NOTES_ZONE_Y = 45.0;

    private const float RECIPIENT_Y = 62.7;

    private const float ADDRESS_WIDTH = 85.0;

    private const float INFO_X = 125.0;

    private const float INFO_Y = 50.0;

    /** Two blank lines (4.23mm each) below the 90mm address field. */
    private const float SUBJECT_Y = 98.46;

    /** One line in DIN 5008 terms. */
    private const float DIN_LINE = 4.23;

    /** Minimum space between the sender name and the logo. */
    private const float LOGO_GAP = 8.0;

    private const float ICON_SIZE = 3.2;

    /** Room for a handwritten signature, three blank lines in DIN 5008. */
    private const float SIGNATURE_SPACE = 15.0;

    private const float SIGNATURE_LINE_WIDTH = 75.0;

    private const float FOOTER_FONT_SIZE = 8.0;

    /** Space between the footer and the rule above it. */
    private const float FOOTER_RULE_GAP = 3.0;

    /** Between the address, contact and bank columns of the letter footer. */
    private const float FOOTER_COLUMN_GAP = 3.0;

    public function __construct(
        private PdfCanvas $canvas,
        private ExportDateFormat $dateFormat,
    ) {}

    /**
     * Draws the letter onto the first page and as many following pages as it
     * needs, and returns where their page numbers go: above the footer.
     */
    public function draw(CoverLetter $letter): float
    {
        $footer = $this->footer($letter);
        $footerTop = $this->canvas->pageHeight - PdfCanvas::FOOTER_EDGE_GAP - $this->footerHeight($footer);
        $this->canvas->font('', PdfCanvas::PAGE_NUMBER_FONT_SIZE, PdfCanvas::FONT_TABULAR);
        $pageNumberTop = $footerTop - self::FOOTER_RULE_GAP - PdfCanvas::SPACE - $this->canvas->measure('X', $this->canvas->contentWidth);

        $this->canvas->contentBottom = $pageNumberTop - self::DIN_LINE;
        $this->canvas->renewPage();
        $this->drawLetter($letter);
        $this->drawFooter($footer, $footerTop);
        $this->canvas->contentBottom = null;

        return $pageNumberTop;
    }

    private function drawLetter(CoverLetter $letter): void
    {
        $canvas = $this->canvas;
        $right = $canvas->pageWidth - PdfCanvas::MARGIN_RIGHT;
        $contact = $letter->contact;

        $this->drawFoldMarks();

        // a hyphen inserted into a name, an address or a contact detail reads as part of it
        $canvas->hyphenate(false);

        $logoWidth = new LogoRenderer($canvas)->draw($letter->logoPath, $right, self::LETTERHEAD_RULE_Y - self::LETTERHEAD_GAP, $this->letterheadHeight());
        $nameWidth = $right - self::LETTERHEAD_LEFT - ($logoWidth > 0 ? $logoWidth + self::LOGO_GAP : 0);
        $halign = $letter->fromPerson ? 'R' : 'L';
        $baseline = self::LETTERHEAD_RULE_Y - self::LETTERHEAD_GAP;
        $subtitleLine = 0.0;
        if ($letter->headerSubtitle !== null) {
            $canvas->font('', self::HEADER_SUBTITLE_SIZE, PdfCanvas::FONT_HEADING);
            $baseline = $this->textAbove($letter->headerSubtitle, $baseline, $nameWidth, $halign);
            $subtitleLine = $canvas->measure('X', $nameWidth);
        }

        // without either the sender name stands in, so the letterhead is never empty
        $title = $letter->headerTitle ?? ($letter->headerSubtitle === null ? $letter->senderName : null);
        if ($title !== null) {
            $canvas->font('B', self::SENDER_FONT_SIZE, PdfCanvas::FONT_HEADING);
            // spaced by the subtitle's line, as the title's would leave a gap
            if ($letter->headerSubtitle !== null) {
                $baseline -= $subtitleLine + PdfCanvas::SPACE;
            }

            $this->textAbove($title, $baseline, $nameWidth, $halign);
        }
        $canvas->artifact($canvas->line(self::LETTERHEAD_LEFT, self::LETTERHEAD_RULE_Y, $right, self::LETTERHEAD_RULE_Y));

        $canvas->font('', self::RETURN_FONT_SIZE, PdfCanvas::FONT_TABULAR);
        $returnAddress = $this->returnAddress(array_filter([$letter->senderName, $contact?->streetLine(), $contact?->cityLine()]));
        $canvas->beginTag('P');
        // top line of the notes zone; notes like "Einschreiben" would go below it, above the address
        $canvas->text($returnAddress, self::LETTERHEAD_LEFT, self::NOTES_ZONE_Y, self::ADDRESS_WIDTH, PdfCanvas::COLOR_ZINC_600);
        $canvas->endTag();

        $canvas->font('', self::ADDRESS_FONT_SIZE, PdfCanvas::FONT_TABULAR);
        $canvas->beginTag('P');
        $linespace = self::ADDRESS_LINE_PITCH - $canvas->measure('X', self::ADDRESS_WIDTH);
        $canvas->text(trim($letter->recipient), self::LETTERHEAD_LEFT, self::RECIPIENT_Y, self::ADDRESS_WIDTH, linespace: $linespace);
        $canvas->endTag();

        $infoBottom = $this->drawInfoBlock($letter, $right);
        $canvas->hyphenate(true);

        $date = $this->dateFormat->forDay()->format(Date::now());
        // right-aligned on the line above the subject, unless the info block reaches further down
        $canvas->font('', self::DATE_FONT_SIZE, PdfCanvas::FONT_TABULAR);
        $dateY = max(self::SUBJECT_Y - 2 * self::DIN_LINE, $infoBottom + PdfCanvas::SPACE);
        $canvas->beginTag('P');
        $canvas->text(implode(', ', array_filter([$contact?->city, $date])), self::INFO_X, $dateY, $right - self::INFO_X, halign: 'R');
        $canvas->endTag();
        $canvas->cursorY = max(self::SUBJECT_Y, $dateY + $canvas->lastHeight() + self::DIN_LINE);

        // DIN 5008: bold, without a "Subject:" label, followed by two blank lines
        if ($letter->subject !== null) {
            $canvas->font('B', self::LETTER_FONT_SIZE);
            $canvas->beginTag('P');
            $canvas->text($letter->subject, PdfCanvas::MARGIN_LEFT, $canvas->cursorY, $canvas->contentWidth);
            $canvas->endTag();
            $canvas->cursorY += $canvas->lastHeight() + 2 * self::DIN_LINE;
        }

        // Rich text from the editor; the HTML renderer tags paragraphs and lists itself.
        foreach (LetterPlaceholders::splitAtSignatures(CoverLetter::sanitizeBody($letter->body)) as [$part, $signature]) {
            if (! CoverLetter::bodyIsEmpty($part)) {
                $canvas->font('', self::LETTER_FONT_SIZE);
                $html = '<style>p, li { text-align: justify; line-height: '.self::LETTER_LINE_HEIGHT.'; } hr { color: '.PdfCanvas::COLOR_ZINC_600.'; }</style>'.$part;
                $canvas->pdf->addHTMLCell($html, PdfCanvas::MARGIN_LEFT, $canvas->cursorY, $canvas->contentWidth);
                $canvas->cursorY = $canvas->pdf->getLastHTMLCellEnd()['y'];
            }

            if ($signature !== null) {
                $this->drawSignature($signature);
            }
        }
    }

    /**
     * Room for a handwritten signature, a line, and the lines below it - kept together on one page.
     *
     * @param  list<string>  $lines
     */
    private function drawSignature(array $lines): void
    {
        $canvas = $this->canvas;
        $canvas->font('', self::LETTER_FONT_SIZE);
        $canvas->hyphenate(false);
        $lineHeight = self::LETTER_FONT_SIZE * self::LETTER_LINE_HEIGHT * 25.4 / 72;
        $heights = array_map(fn (string $line): float => $canvas->measure($line, self::SIGNATURE_LINE_WIDTH), $lines);
        // without lines below, the line of text after it comes along
        $below = $lines === [] ? $lineHeight : array_sum($heights) + (count($lines) - 1) * ($lineHeight - $canvas->measure('X', $canvas->contentWidth));
        if (! $canvas->hasSpace(self::SIGNATURE_SPACE + PdfCanvas::SPACE + $below)) {
            $canvas->newPage();
        }

        $canvas->cursorY += self::SIGNATURE_SPACE;
        $canvas->artifact($canvas->line(
            PdfCanvas::MARGIN_LEFT,
            $canvas->cursorY,
            PdfCanvas::MARGIN_LEFT + self::SIGNATURE_LINE_WIDTH,
            $canvas->cursorY,
            color: PdfCanvas::COLOR_ZINC_600,
        ));
        $canvas->cursorY += PdfCanvas::SPACE;

        foreach ($lines as $line) {
            $canvas->beginTag('P');
            $canvas->text($line, PdfCanvas::MARGIN_LEFT, $canvas->cursorY, self::SIGNATURE_LINE_WIDTH);
            $canvas->endTag();
            $canvas->cursorY += $canvas->lastHeight() + $lineHeight - $canvas->measure('X', $canvas->contentWidth);
        }

        $canvas->hyphenate(true);
    }

    /**
     * Address, contact and bank columns, each a list of [style, text, link] entries set one below the other.
     *
     * @return list<list<array{string, string, ?string}>>
     */
    private function footer(CoverLetter $letter): array
    {
        $contact = $letter->contact;
        $column = function (string $heading, array $lines): array {
            $lines = array_values(array_filter($lines, fn (array $line): bool => (string) $line[0] !== ''));

            return [
                ...($heading !== '' && $lines !== [] ? [['B', $heading, null]] : []),
                ...array_map(fn (array $line): array => ['', (string) $line[0], $line[1] ?? null], $lines),
            ];
        };

        // the realm's own details, not the ones a letter overrides
        $phone = (string) $contact?->phone;
        $email = (string) $contact?->email;

        $office = implode(', ', array_filter([
            $contact?->office_building,
            $contact?->office_room ? __('profile.cover_letter_office_room', ['room' => $contact->office_room]) : null,
        ], fn ($value): bool => is_string($value) && $value !== ''));

        // a column left out moves the ones after it to the left
        return array_values(array_filter([
            [['B', $letter->senderName, null], ...$column('', [[$office], [$contact?->streetLine()], [$contact?->cityLine()]])],
            ! $letter->fromPerson ? $column(__('profile.cover_letter_footer_contact'), [
                [$phone, 'tel:'.preg_replace('/[^\d+]/', '', $phone)],
                [$email, 'mailto:'.$email],
                [$contact?->websiteLabel(), $contact?->website],
            ]) : [],
            $contact?->iban ? $column(__('profile.cover_letter_footer_bank'), [
                [$contact->bank_name],
                ['IBAN: '.$contact->ibanLabel()],
                [$contact->bic ? 'BIC: '.$contact->bic : null],
            ]) : [],
        ]));
    }

    private function footerColumnWidth(): float
    {
        return ($this->canvas->contentWidth - 2 * self::FOOTER_COLUMN_GAP) / 3;
    }

    /**
     * Height of an entry plus the gap a line break would leave, so all entries share one pitch.
     *
     * @param  array{string, string, ?string}  $entry
     */
    private function footerEntryHeight(array $entry): float
    {
        $this->footerFont($entry[0]);

        return $this->canvas->measure($entry[1], $this->footerColumnWidth()) + PdfCanvas::LINE_SPACING;
    }

    /** @param  list<list<array{string, string, ?string}>>  $columns */
    private function footerHeight(array $columns): float
    {
        $this->canvas->hyphenate(false);

        return max(0.0, ...array_map(
            fn (array $entries): float => array_sum(array_map($this->footerEntryHeight(...), $entries)),
            $columns,
        )) - PdfCanvas::LINE_SPACING;
    }

    /**
     * The same footer on every page of the letter, below a rule.
     *
     * @param  list<list<array{string, string, ?string}>>  $columns
     */
    private function drawFooter(array $columns, float $top): void
    {
        $canvas = $this->canvas;
        $pdf = $canvas->pdf;
        $canvas->hyphenate(false);
        $width = $this->footerColumnWidth();

        foreach ($pdf->page->getPages() as $page) {
            $pid = (int) $page['pid'];
            // links go on the current page
            $pdf->setCurrentPage($pid);
            $pdf->addArtifactContent($canvas->line(
                PdfCanvas::MARGIN_LEFT,
                $top - self::FOOTER_RULE_GAP,
                $canvas->pageWidth - PdfCanvas::MARGIN_RIGHT,
                $top - self::FOOTER_RULE_GAP,
            ), $pid, 'Pagination', 'Footer');

            foreach ($columns as $index => $entries) {
                $x = PdfCanvas::MARGIN_LEFT + $index * ($width + self::FOOTER_COLUMN_GAP);
                $y = $top;
                foreach ($entries as $entry) {
                    [$style, $text, $link] = $entry;
                    $this->footerFont($style);
                    // the colour goes into the content, as the style stack only reaches the current page
                    $content = $pdf->graph->add(['fillColor' => PdfCanvas::COLOR_ZINC_600])
                        .$pdf->getTextCell($text, $x, $y, $width, linespace: PdfCanvas::LINE_SPACING, halign: 'L', drawcell: false)
                        .$pdf->graph->pop();
                    $box = $pdf->getLastTextBBox();
                    $pdf->addArtifactContent($content, $pid, 'Pagination', 'Footer');
                    // the text is an artifact, so the link becomes a structure element of its own
                    if ($link !== null) {
                        $pdf->addTaggedLink($box['x'], $box['y'], $box['w'], $box['h'], $link);
                    }

                    $y += $this->footerEntryHeight($entry);
                }
            }
        }

        $canvas->hyphenate(true);
    }

    /**
     * Sender details in the right column of the letterhead, each with an icon
     * behind a vertical rule. Returns where the block ends.
     */
    private function drawInfoBlock(CoverLetter $letter, float $right): float
    {
        if ($letter->fromPerson) {
            return self::INFO_Y;
        }

        $canvas = $this->canvas;
        $items = array_filter([
            'network' => array_filter([$letter->senderUnit]),
            // the postal address is in the return address and the footer already
            'house' => array_filter([
                $letter->building,
                $letter->room ? __('profile.cover_letter_office_room', ['room' => $letter->room]) : null,
            ], fn ($value): bool => is_string($value) && $value !== ''),
            'phone' => array_filter([$letter->phone]),
            'mail' => array_filter([$letter->email]),
            'globe' => array_filter([RealmContact::urlLabel((string) $letter->website)]),
        ]);

        if ($items === []) {
            return self::INFO_Y;
        }

        $links = [
            'phone' => 'tel:'.preg_replace('/[^\d+]/', '', (string) $letter->phone),
            'mail' => 'mailto:'.$letter->email,
            'globe' => (string) $letter->website,
        ];

        $ruleX = $right - self::ICON_SIZE - 2.0;
        $textRight = $ruleX - 2.0;
        $y = self::INFO_Y;

        foreach ($items as $icon => $lines) {
            $canvas->font($icon === 'network' ? 'B' : '', self::INFO_FONT_SIZE, $icon === 'network' ? PdfCanvas::FONT : PdfCanvas::FONT_TABULAR);
            $lineHeight = $canvas->measure('X', $canvas->contentWidth);

            $link = $links[$icon] ?? null;
            $canvas->beginTag('P');
            if ($link !== null) {
                $canvas->beginTag('Link');
            }

            $canvas->text(implode("\n", $lines), self::INFO_X, $y, $textRight - self::INFO_X, PdfCanvas::COLOR_ZINC_600, 'R');
            $height = $canvas->lastHeight();
            if ($link !== null) {
                $box = $canvas->pdf->getLastTextBBox();
                $canvas->pdf->addTaggedLink($box['x'], $box['y'], $box['w'], $box['h'], $link);
                $canvas->endTag();
            }

            $canvas->endTag();

            $this->drawIcon($icon, $right - self::ICON_SIZE, $y + ($lineHeight - self::ICON_SIZE) / 2);
            $y += $height + PdfCanvas::SPACE;
        }

        $canvas->artifact($canvas->line($ruleX, self::INFO_Y, $ruleX, $y - PdfCanvas::SPACE));

        return $y - PdfCanvas::SPACE;
    }

    /**
     * Parts joined on one line while they fit, otherwise broken between parts.
     *
     * @param  array<int, string>  $parts
     */
    private function returnAddress(array $parts): string
    {
        $lines = [];
        foreach ($parts as $part) {
            $last = array_key_last($lines);
            if ($last !== null && $this->canvas->measureWidth($lines[$last].' | '.$part) <= self::ADDRESS_WIDTH) {
                $lines[$last] .= ' | '.$part;
            } else {
                $lines[] = $part;
            }
        }

        return implode("\n", $lines);
    }

    /** Two lines of the letterhead, measured as drawLetter() sets them, whether or not there is a subtitle. */
    private function letterheadHeight(): float
    {
        $this->canvas->font('', self::HEADER_SUBTITLE_SIZE, PdfCanvas::FONT_HEADING);
        $subtitleLine = $this->canvas->measure('X', $this->canvas->contentWidth);
        $this->canvas->font('B', self::SENDER_FONT_SIZE, PdfCanvas::FONT_HEADING);
        $metrics = $this->canvas->pdf->font->getCurrentFont();

        return $subtitleLine + PdfCanvas::SPACE + $metrics['capheight'] * $metrics['usize'] / $metrics['size'];
    }

    /**
     * A paragraph whose last line sits on $baseline; lines a long text wraps to grow upwards.
     * Returns the baseline of its first line.
     */
    private function textAbove(string $text, float $baseline, float $width, string $halign = 'L'): float
    {
        $metrics = $this->canvas->pdf->font->getCurrentFont();
        $ascent = $metrics['ascent'] * $metrics['usize'] / $metrics['size'];
        $top = $baseline - $ascent - ($this->canvas->measure($text, $width) - $this->canvas->measure('X', $width));

        $this->canvas->beginTag('P');
        $this->canvas->text($text, self::LETTERHEAD_LEFT, $top, $width, halign: $halign);
        $this->canvas->endTag();

        return $top + $ascent;
    }

    /** DIN 5008 fold marks at 105mm and 210mm, hole mark at 148.5mm. */
    private function drawFoldMarks(): void
    {
        foreach ([[105.0, 4.0], [148.5, 6.0], [210.0, 4.0]] as [$y, $length]) {
            $this->canvas->artifact($this->canvas->line(5.0, $y, 5.0 + $length, $y));
        }
    }

    /** Draws a Lucide icon of the project as an artifact - the text beside it says the same. */
    private function drawIcon(string $name, float $x, float $y): void
    {
        $blade = (string) file_get_contents(resource_path("views/flux/icon/{$name}.blade.php"));
        preg_match_all('#<(path|rect|circle|line|polyline)\b([^>]*)/>#', $blade, $matches, PREG_SET_ORDER);

        $body = '';
        foreach ($matches as $element) {
            $body .= '<'.$element[1].$element[2].' fill="none" stroke="'.PdfCanvas::COLOR_ZINC_600
                .'" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>';
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24">'.$body.'</svg>';
        $this->canvas->artifact($this->canvas->svg($svg, $x, $y, self::ICON_SIZE, self::ICON_SIZE));
    }

    private function footerFont(string $style): void
    {
        // Tabular figures for phone numbers and IBAN; there is no bold tabular cut.
        $this->canvas->font($style, self::FOOTER_FONT_SIZE, $style === '' ? PdfCanvas::FONT_TABULAR : PdfCanvas::FONT);
    }
}

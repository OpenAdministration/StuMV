<?php

namespace App\Support\Pdf;

use App\Enums\ExportDateFormat;

/**
 * Draws the membership certificate, optionally behind a cover letter, directly
 * onto the page as tagged PDF/UA-2, following the layout of ref-it/helga's
 * PlanPdfRenderer (DIN 5008 margins, zinc rules, one table font size). Every
 * text run sits in a structure element and every rule is an artifact, so
 * screen readers get heading and table semantics and skip the decoration.
 */
final class MembershipCertificatePdf
{
    /**
     * @param  array<int, array{role: mixed, from: mixed, until: mixed}>  $memberships
     */
    public function render(string $title, string $fullName, ?string $community, array $memberships, ?CoverLetter $letter = null, ExportDateFormat $dateFormat = ExportDateFormat::Iso): string
    {
        $canvas = new PdfCanvas($title.' – '.$fullName);
        $letterPages = 0;
        $letterPageNumberTop = 0.0;

        if ($letter !== null) {
            $letterPageNumberTop = new CoverLetterRenderer($canvas, $dateFormat)->draw($letter);
            $letterPages = count($canvas->pdf->page->getPages());
            $canvas->newPage();
        }

        $tables = new MembershipTableRenderer($canvas, $dateFormat);
        // the cover letter carries the date already
        $tables->drawHeader($title, $fullName, $community, withDate: $letter === null);
        $tables->drawTables($memberships);
        $this->drawPageNumbers($canvas, $letterPages, $letterPageNumberTop);

        return $canvas->pdf->getOutPDFString();
    }

    /** On the letter pages the page number sits above the footer, elsewhere at the bottom. */
    private function drawPageNumbers(PdfCanvas $canvas, int $letterPages, float $letterPageNumberTop): void
    {
        $pdf = $canvas->pdf;
        $pages = $pdf->page->getPages();
        $total = count($pages);

        $canvas->font('', PdfCanvas::PAGE_NUMBER_FONT_SIZE, PdfCanvas::FONT_TABULAR);
        $height = $canvas->measure('X', $canvas->contentWidth);

        foreach (array_values($pages) as $index => $page) {
            $pid = (int) $page['pid'];
            $pdf->setCurrentPage($pid);

            $canvas->pushStyle(['fillColor' => PdfCanvas::COLOR_ZINC_600]);
            $content = $pdf->getTextCell(
                ($index + 1).' / '.$total,
                PdfCanvas::MARGIN_LEFT,
                $index < $letterPages ? $letterPageNumberTop : $canvas->pageHeight - PdfCanvas::FOOTER_EDGE_GAP - $height,
                $canvas->contentWidth,
                halign: 'R',
                drawcell: false,
            );
            $pdf->addArtifactContent($content, $pid, 'Pagination', 'Footer');
            $canvas->popStyle();
        }
    }
}

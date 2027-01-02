<?php

namespace App\Support\Pdf;

use App\Enums\ExportDateFormat;
use Collator;
use Illuminate\Support\Facades\Date;

/** The certificate itself: a heading, then one table of roles per committee. */
final readonly class MembershipTableRenderer
{
    private const float CELL_PADDING = 2.0;

    private const float HEAD_PADDING_BOTTOM = 1.2;

    /** Head and body cells alike, so a row never reads louder than its head. */
    private const float TABLE_FONT_SIZE = 10.0;

    private const float HEADING_SIZE = 15.0;

    /** Committee headings above their table. */
    private const float GROUP_HEADING_SIZE = 12.0;

    /** Distance from a committee heading down to the rule under it. */
    private const float GROUP_HEADING_RULE_GAP = 1.0;

    private const float GROUP_HEADING_RULE_WIDTH = 0.18;

    private const float META_FONT_SIZE = 10.0;

    /** Table columns holding dates. */
    private const array DATE_COLUMNS = [1, 2];

    public function __construct(
        private PdfCanvas $canvas,
        private ExportDateFormat $dateFormat,
    ) {}

    public function drawHeader(string $title, string $fullName, ?string $community, bool $withDate): void
    {
        $canvas = $this->canvas;
        $canvas->font('B', self::HEADING_SIZE, PdfCanvas::FONT_HEADING);
        $canvas->beginTag('H1');
        $canvas->text($title, PdfCanvas::MARGIN_LEFT, $canvas->cursorY, $canvas->contentWidth);
        $canvas->endTag();
        $canvas->cursorY += $canvas->lastHeight() + PdfCanvas::SPACE;

        $meta = implode(' | ', array_filter([$fullName, $community, $withDate ? $this->dateFormat->format(Date::now()) : null]));
        $canvas->font('', self::META_FONT_SIZE, PdfCanvas::FONT_TABULAR);
        $canvas->beginTag('P');
        $canvas->text($meta, PdfCanvas::MARGIN_LEFT, $canvas->cursorY, $canvas->contentWidth, PdfCanvas::COLOR_ZINC_600);
        $canvas->endTag();
        $canvas->cursorY += $canvas->lastHeight() + 4 * PdfCanvas::SPACE;
    }

    /**
     * One table per committee under its name; committees alphabetically,
     * each committee's roles by start.
     *
     * @param  array<int, array{role: mixed, from: mixed, until: mixed}>  $memberships
     */
    public function drawTables(array $memberships): void
    {
        $columns = $this->columnLayout();

        if ($memberships === []) {
            // still a table head, so it is not an empty Table
            $this->canvas->beginTag('Table');
            $this->drawTableHead($columns, true);
            $this->canvas->endTag();

            return;
        }

        $start = fn (array $row): string => Date::parse($row['from'])->format('Y-m-d');
        $collator = new Collator(app()->getLocale());
        // "Fachschaft 2" before "Fachschaft 10"
        $collator->setAttribute(Collator::NUMERIC_COLLATION, Collator::ON);
        $groups = collect($memberships)
            ->sortBy($start)
            ->groupBy(fn (array $row): string => (string) $row['role']->committee()->getFirstAttribute('description'))
            ->sortKeysUsing(fn (string $a, string $b): int => (int) $collator->compare($a, $b));

        foreach ($groups as $committee => $rows) {
            $this->drawTable((string) $committee, $rows->values()->all(), $columns);
            $this->canvas->cursorY += 3 * PdfCanvas::SPACE;
        }
    }

    /**
     * @param  array<int, array{role: mixed, from: mixed, until: mixed}>  $rows
     * @param  list<array{x: float, width: float, label: string}>  $columns
     */
    private function drawTable(string $committee, array $rows, array $columns): void
    {
        $canvas = $this->canvas;
        $canvas->font('B', self::GROUP_HEADING_SIZE, PdfCanvas::FONT_HEADING);
        $headingHeight = $canvas->measure($committee, $canvas->contentWidth) + self::GROUP_HEADING_RULE_GAP + PdfCanvas::SPACE;

        // the heading never stays behind alone without its head and first row
        if (! $canvas->hasSpace($headingHeight + $this->tableHeadHeight() + $this->rowHeight($this->cells($rows[0]), $columns))) {
            $canvas->newPage();
        }

        $this->drawGroupHeading($committee, true);
        $canvas->beginTag('Table');

        // The head waits for the first row of each page, so it never ends up
        // alone at the foot of a page.
        $headPending = true;
        $headTagged = false;

        foreach ($rows as $row) {
            $cells = $this->cells($row);
            $rowHeight = $this->rowHeight($cells, $columns);

            if (! $canvas->hasSpace(($headPending ? $this->tableHeadHeight() : 0.0) + $rowHeight)) {
                $canvas->newPage();
                $this->drawGroupHeading($committee, false);
                $headPending = true;
            }

            if ($headPending) {
                $this->drawTableHead($columns, ! $headTagged);
                $headPending = false;
                $headTagged = true;
            }

            $top = $canvas->cursorY;
            $canvas->beginTag('TR');
            foreach ($columns as $i => $column) {
                $this->cellFont($i);
                $canvas->beginTag('TD', [], true);
                $canvas->text(
                    $cells[$i],
                    $column['x'] + $this->inset($i),
                    $top + self::CELL_PADDING,
                    $column['width'] - $this->inset($i) - self::CELL_PADDING,
                );
                $canvas->endTag();
            }
            $canvas->endTag();

            $canvas->cursorY = $top + $rowHeight;
            $canvas->rule($canvas->cursorY, 0.1);
            $this->columnRules($columns, $top, $canvas->cursorY);
        }

        $canvas->endTag();
    }

    /** Repeated on a continuation page as an artifact, like the table head. */
    private function drawGroupHeading(string $committee, bool $tagged): void
    {
        $canvas = $this->canvas;
        $canvas->font('B', self::GROUP_HEADING_SIZE, PdfCanvas::FONT_HEADING);

        if ($tagged) {
            $canvas->beginTag('H2');
            $canvas->text($committee, PdfCanvas::MARGIN_LEFT, $canvas->cursorY, $canvas->contentWidth);
            $canvas->endTag();
        } else {
            $canvas->artifact($canvas->pdf->getTextCell($committee, PdfCanvas::MARGIN_LEFT, $canvas->cursorY, $canvas->contentWidth, linespace: PdfCanvas::LINE_SPACING, halign: 'L', drawcell: false));
        }

        $canvas->cursorY += $canvas->lastHeight() + self::GROUP_HEADING_RULE_GAP;
        $canvas->rule($canvas->cursorY, self::GROUP_HEADING_RULE_WIDTH);
        $canvas->cursorY += PdfCanvas::SPACE;
    }

    /**
     * @param  array{role: mixed, from: mixed, until: mixed}  $row
     * @return list<string>
     */
    private function cells(array $row): array
    {
        return [
            (string) $row['role']->getFirstAttribute('description'),
            $this->dateFormat->format($row['from']),
            $row['until'] != '' ? $this->dateFormat->format($row['until']) : __('profile.today'),
        ];
    }

    /**
     * @param  list<string>  $cells
     * @param  list<array{x: float, width: float, label: string}>  $columns
     */
    private function rowHeight(array $cells, array $columns): float
    {
        $height = 0.0;
        foreach ($columns as $i => $column) {
            $this->cellFont($i);
            $height = max($height, $this->canvas->measure($cells[$i], $column['width'] - $this->inset($i) - self::CELL_PADDING));
        }

        return $height + 2 * self::CELL_PADDING;
    }

    /**
     * Both date columns are as wide as the widest date plus padding; the role
     * takes the rest.
     *
     * @return list<array{x: float, width: float, label: string}>
     */
    private function columnLayout(): array
    {
        $this->canvas->font('', self::TABLE_FONT_SIZE, PdfCanvas::FONT_TABULAR);
        $widest = max(array_map(
            fn (int $month): float => $this->canvas->measureWidth($this->dateFormat->format(Date::create(2000, $month, 28))),
            range(1, 12),
        ));
        $dateWidth = ceil($widest) + 2 * self::CELL_PADDING + 1.0;
        $labels = [
            [__('profile.role'), $this->canvas->contentWidth - 2 * $dateWidth],
            [__('profile.from'), $dateWidth],
            [__('profile.until'), $dateWidth],
        ];

        $columns = [];
        $x = PdfCanvas::MARGIN_LEFT;
        foreach ($labels as [$label, $width]) {
            $columns[] = ['x' => $x, 'width' => $width, 'label' => $label];
            $x += $width;
        }

        return $columns;
    }

    private function tableHeadHeight(): float
    {
        $this->canvas->font('B', self::TABLE_FONT_SIZE);

        return $this->canvas->measure('Xg', $this->canvas->contentWidth) + self::HEAD_PADDING_BOTTOM;
    }

    /**
     * Repeats on later pages are artifacts, so screen readers announce the
     * column labels once instead of reading them as content on every page.
     *
     * @param  list<array{x: float, width: float, label: string}>  $columns
     */
    private function drawTableHead(array $columns, bool $tagged): void
    {
        $canvas = $this->canvas;
        $top = $canvas->cursorY;
        $height = $this->tableHeadHeight();

        if ($tagged) {
            $canvas->beginTag('TR');
        }

        foreach ($columns as $i => $column) {
            $x = $column['x'] + $this->inset($i);
            $width = $column['width'] - $this->inset($i);

            if (! $tagged) {
                $canvas->pushStyle(['fillColor' => PdfCanvas::COLOR_ZINC_600]);
                $canvas->artifact($canvas->pdf->getTextCell($column['label'], $x, $top, $width, linespace: PdfCanvas::LINE_SPACING, halign: 'L', drawcell: false));
                $canvas->popStyle();

                continue;
            }

            // Scope is a Table attribute, so its owner has to be declared too -
            // without /O veraPDF cannot determine the column headers.
            $canvas->beginTag('TH', ['O' => 'Table', 'Scope' => 'Column'], true);
            $canvas->text($column['label'], $x, $top, $width, PdfCanvas::COLOR_ZINC_600);
            $canvas->endTag();
        }

        if ($tagged) {
            $canvas->endTag();
        }

        $canvas->cursorY = $top + $height;
        $canvas->rule($canvas->cursorY, 0.18);
        $this->columnRules($columns, $top, $canvas->cursorY);
    }

    /**
     * Separators between columns; the outer edges stay open.
     *
     * @param  list<array{x: float, width: float, label: string}>  $columns
     */
    private function columnRules(array $columns, float $top, float $bottom): void
    {
        foreach (array_slice($columns, 1) as $column) {
            $this->canvas->artifact($this->canvas->line($column['x'], $top, $column['x'], $bottom, 0.1));
        }
    }

    /** The first column lines up with the committee heading above. */
    private function inset(int $column): float
    {
        return $column === 0 ? 0.0 : self::CELL_PADDING;
    }

    private function cellFont(int $column): void
    {
        $this->canvas->font('', self::TABLE_FONT_SIZE, in_array($column, self::DATE_COLUMNS, true) ? PdfCanvas::FONT_TABULAR : PdfCanvas::FONT);
    }
}

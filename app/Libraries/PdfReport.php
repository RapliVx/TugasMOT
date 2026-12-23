<?php

namespace App\Libraries;

/**
 * Minimal dependency-free PDF 1.4 writer for tabular reports.
 * Uses the built-in Helvetica family so no external library is required.
 */
final class PdfReport
{
    private const PAGE_WIDTH  = 842.0; // A4 landscape (pt)
    private const PAGE_HEIGHT = 595.0;
    private const MARGIN      = 28.0;

    /**
     * @param list<string> $headers
     * @param list<list<string>> $rows
     * @param array<string, float> $widths relative column weights
     * @param array<string, string> $meta
     */
    public static function table(string $title, array $meta, array $headers, array $rows, array $widths): string
    {
        $pages   = [];
        $pageRows = [];
        $availableWidth = self::PAGE_WIDTH - (self::MARGIN * 2);
        $totalWeight = array_sum($widths);
        $colWidths = [];
        foreach ($headers as $index => $header) {
            $weight = $widths[$header] ?? 1.0;
            $colWidths[$index] = ($weight / max($totalWeight, 0.0001)) * $availableWidth;
        }

        $fontSize  = 7.2;
        $lineHeight = 9.2;
        $maxLines = 3;

        $firstPage = true;
        $batches = [];
        $current = [];
        $currentHeight = $firstPage ? 150.0 : 96.0;
        $maxHeight = self::PAGE_HEIGHT - self::MARGIN;

        foreach ($rows as $row) {
            $cellLines = [];
            $maxRowLines = 1;
            foreach ($row as $index => $value) {
                $lines = self::wrap((string) ($value ?? ''), $colWidths[$index] ?? 60.0, $fontSize);
                $lines = array_slice($lines, 0, $maxLines);
                if (count($lines) > $maxLines) {
                    $lines[$maxLines - 1] = mb_substr($lines[$maxLines - 1], 0, max(1, mb_strlen($lines[$maxLines - 1]) - 1)) . '…';
                }
                $cellLines[$index] = $lines;
                $maxRowLines = max($maxRowLines, count($lines));
            }
            $rowHeight = ($maxRowLines * $lineHeight) + 5.0;
            if ($current !== [] && ($currentHeight + $rowHeight) > $maxHeight) {
                $batches[] = ['rows' => $current, 'first' => $firstPage];
                $firstPage = false;
                $current = [];
                $currentHeight = 96.0;
            }
            $current[] = ['cells' => $cellLines, 'height' => $rowHeight];
            $currentHeight += $rowHeight;
        }
        $batches[] = ['rows' => $current, 'first' => $firstPage];

        $objects = [];
        $pageIds = [];
        // Reserve object numbers: 1 Catalog, 2 Pages, 3 Helvetica, 4 Helvetica-Bold
        $nextId = 5;
        foreach ($batches as $batchIndex => $batch) {
            $content = self::buildPageContent($title, $meta, $headers, $colWidths, $batch['rows'], $batch['first'], $batchIndex + 1, count($batches), $fontSize, $lineHeight);
            $contentId = $nextId++;
            $pageId = $nextId++;
            $objects[$contentId] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::PAGE_WIDTH . ' ' . self::PAGE_HEIGHT . '] '
                . '/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $contentId . ' 0 R >>';
            $pageIds[] = $pageId;
        }

        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', array_map(static fn (int $id): string => $id . ' 0 R', $pageIds)) . '] /Count ' . count($pageIds) . ' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xrefPos = strlen($pdf);
        $maxId = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($maxId + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxId; $i++) {
            $pdf .= isset($offsets[$i]) ? sprintf("%010d 00000 n \n", $offsets[$i]) : "0000000000 65535 f \n";
        }
        $pdf .= "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefPos}\n%%EOF\n";

        return $pdf;
    }

    /**
     * @param array<string, string> $meta
     * @param list<string> $headers
     * @param array<int, float> $colWidths
     * @param list<array{cells: array<int, list<string>>, height: float}> $rows
     */
    private static function buildPageContent(
        string $title,
        array $meta,
        array $headers,
        array $colWidths,
        array $rows,
        bool $isFirst,
        int $pageNo,
        int $pageCount,
        float $fontSize,
        float $lineHeight
    ): string {
        $out = [];
        $y = self::PAGE_HEIGHT - self::MARGIN;

        if ($isFirst) {
            $out[] = 'BT /F2 16 Tf ' . self::x(self::MARGIN) . ' ' . self::y($y - 10) . ' Td (' . self::escape($title) . ') Tj ET';
            $y -= 22;
            foreach ($meta as $label => $value) {
                $out[] = 'BT /F1 8.5 Tf ' . self::x(self::MARGIN) . ' ' . self::y($y - 8) . ' Td (' . self::escape($label . ': ' . $value) . ') Tj ET';
                $y -= 12;
            }
            $y -= 8;
        } else {
            $out[] = 'BT /F2 10 Tf ' . self::x(self::MARGIN) . ' ' . self::y($y - 9) . ' Td (' . self::escape($title) . ') Tj ET';
            $y -= 18;
        }

        // Header row background
        $tableTop = $y;
        $headerHeight = 20;
        $out[] = self::rect(self::MARGIN, $y - $headerHeight, self::PAGE_WIDTH - self::MARGIN * 2, $headerHeight, '0.90 0.94 0.96');
        $x = self::MARGIN;
        foreach ($headers as $index => $header) {
            $out[] = 'BT /F2 ' . $fontSize . ' Tf ' . self::x($x + 4) . ' ' . self::y($y - 13) . ' Td (' . self::escape($header) . ') Tj ET';
            $x += $colWidths[$index];
        }
        $y -= $headerHeight;

        foreach ($rows as $rowIndex => $row) {
            if ($rowIndex % 2 === 1) {
                $out[] = self::rect(self::MARGIN, $y - $row['height'], self::PAGE_WIDTH - self::MARGIN * 2, $row['height'], '0.97 0.98 0.99');
            }
            $x = self::MARGIN;
            foreach ($row['cells'] as $index => $lines) {
                $lineY = $y - 11;
                foreach ($lines as $line) {
                    $out[] = 'BT /F1 ' . $fontSize . ' Tf ' . self::x($x + 4) . ' ' . self::y($lineY) . ' Td (' . self::escape($line) . ') Tj ET';
                    $lineY -= $lineHeight;
                }
                $x += $colWidths[$index];
            }
            // Row separator
            $out[] = '0.82 0.86 0.88 RG 0.4 w ' . self::x(self::MARGIN) . ' ' . self::y($y - $row['height']) . ' m '
                . self::x(self::PAGE_WIDTH - self::MARGIN) . ' ' . self::y($y - $row['height']) . ' l S';
            $y -= $row['height'];
        }

        $out[] = 'BT /F1 7.5 Tf ' . self::x(self::MARGIN) . ' ' . self::y(self::MARGIN - 6) . ' Td (' . self::escape('TugasMOT | Halaman ' . $pageNo . ' dari ' . $pageCount . ' | Dicetak ' . date('d/m/Y H:i') . ' WIB') . ') Tj ET';

        return implode("\n", $out) . "\n";
    }

    /**
     * @return list<string>
     */
    private static function wrap(string $text, float $width, float $fontSize): array
    {
        $clean = preg_replace('/\s+/u', ' ', trim($text)) ?? '';
        if ($clean === '') {
            return [''];
        }
        $avgCharWidth = $fontSize * 0.50;
        $maxChars = max(4, (int) floor(($width - 8) / $avgCharWidth));
        $words = preg_split('/ /u', $clean) ?: [$clean];
        $lines = [];
        $current = '';
        foreach ($words as $word) {
            if ($current === '') {
                $current = $word;
                continue;
            }
            if (mb_strlen($current . ' ' . $word) <= $maxChars) {
                $current .= ' ' . $word;
            } else {
                $lines[] = $current;
                $current = $word;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }
        $wrapped = [];
        foreach ($lines as $line) {
            while (mb_strlen($line) > $maxChars) {
                $wrapped[] = mb_substr($line, 0, $maxChars);
                $line = mb_substr($line, $maxChars);
            }
            $wrapped[] = $line;
        }

        return $wrapped === [] ? [''] : $wrapped;
    }

    private static function escape(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        if ($converted === false) {
            $converted = $text;
        }
        $converted = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $converted);

        return $converted;
    }

    private static function x(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    private static function y(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    private static function rect(float $x, float $y, float $w, float $h, string $rgb): string
    {
        return $rgb . ' rg ' . self::x($x) . ' ' . self::y($y) . ' ' . self::x($w) . ' ' . self::y($h) . ' re f 0 0 0 rg';
    }
}

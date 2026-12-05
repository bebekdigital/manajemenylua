<?php

namespace App\Services;

class ModulAjarPdfService
{
    private const MARGIN_X = 16.0;

    private const CONTENT_WIDTH = 178.0;

    private const PAGE_BOTTOM_Y = 278.0;

    private const LINE_HEIGHT = 4.9;

    /**
     * Generate binary PDF bytes for a Modul Ajar document using zero-dependency SimplePdfWriter.
     *
     * @param  array<string, mixed>  $plan
     */
    public function generatePdf(array $plan, ?string $academicYearLabel = null): string
    {
        $pdf = new SimplePdfWriter;
        $pdf->addPage();

        $y = $this->renderHeader($pdf, $plan);
        $y = $this->renderMetadataTable($pdf, $plan, $academicYearLabel ?: '-', $y);

        foreach (ModulAjarContentParser::sectionDefinitions() as [$title, $field]) {
            $body = trim((string) ($plan[$field] ?? ''));
            if ($body === '') {
                continue;
            }

            $y = $this->renderSection($pdf, $title, $body, $y);
        }

        $this->renderSignatures($pdf, $plan, $y);

        return $pdf->output();
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function renderHeader(SimplePdfWriter $pdf, array $plan): float
    {
        $y = 16.0;

        $pdf->setTextColor(6, 78, 59);
        $pdf->textAligned(self::MARGIN_X, $y, self::CONTENT_WIDTH, 'YAYASAN LI ULIL ALBAB KARANGANYAR', 'F2', 10.5, 'C');
        $y += 5.5;

        $pdf->setTextColor(15, 23, 42);
        $unitTitle = strtoupper(trim((string) ($plan['unit'] ?? 'SATUAN PENDIDIKAN')));
        $pdf->textAligned(self::MARGIN_X, $y, self::CONTENT_WIDTH, $unitTitle, 'F2', 12.5, 'C');
        $y += 5.5;

        $pdf->textAligned(self::MARGIN_X, $y, self::CONTENT_WIDTH, 'MODUL AJAR KURIKULUM MERDEKA', 'F2', 11.5, 'C', true);
        $y += 4.0;

        $pdf->setDrawColor(6, 78, 59);
        $pdf->setLineWidth(0.6);
        $pdf->line(self::MARGIN_X, $y, self::MARGIN_X + self::CONTENT_WIDTH, $y);
        $pdf->setLineWidth(0.25);
        $pdf->line(self::MARGIN_X, $y + 1.0, self::MARGIN_X + self::CONTENT_WIDTH, $y + 1.0);

        return $y + 6.0;
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function renderMetadataTable(SimplePdfWriter $pdf, array $plan, string $tahunAjaran, float $y): float
    {
        $kelasText = trim((string) ($plan['kelas'] ?? '-'));
        $fase = trim((string) ($plan['fase'] ?? ''));
        if ($fase !== '') {
            $kelasText .= " ({$fase})";
        }

        $rows = [
            ['Mata Pelajaran', (string) ($plan['mapel'] ?? '-'), 'Tahun Ajaran', $tahunAjaran],
            ['Kelas / Fase', $kelasText, 'Alokasi Waktu', (string) ($plan['alokasi_waktu'] ?? '-')],
            ['Topik / Materi', (string) ($plan['topik_materi'] ?? '-'), 'Model Belajar', (string) ($plan['model_pembelajaran'] ?? '-')],
            ['Penyusun', (string) ($plan['guru_name'] ?? '-'), 'Unit', (string) ($plan['unit'] ?? '-')],
        ];

        $colWidths = [32.0, 57.0, 32.0, 57.0];

        foreach ($rows as $row) {
            $leftLines = $pdf->wrapText($row[1], $colWidths[1] - 4.0, 'F1', 9.5);
            $rightLines = $pdf->wrapText($row[3], $colWidths[3] - 4.0, 'F1', 9.5);
            $maxLines = max(1, count($leftLines), count($rightLines));
            $rowHeight = max(6.8, ($maxLines * 4.4) + 2.6);

            $x = self::MARGIN_X;
            $pdf->setDrawColor(203, 213, 225);

            // Left label + value
            $pdf->setFillColor(248, 250, 252);
            $pdf->rect($x, $y, $colWidths[0], $rowHeight, 'B');
            $pdf->setTextColor(51, 65, 85);
            $pdf->textAligned($x + 2.0, $y + 4.5, $colWidths[0] - 4.0, $row[0], 'F2', 9.0, 'L');
            $x += $colWidths[0];

            $pdf->setFillColor(255, 255, 255);
            $pdf->rect($x, $y, $colWidths[1], $rowHeight, 'D');
            $pdf->setTextColor(15, 23, 42);
            foreach ($leftLines as $idx => $line) {
                $pdf->textAligned($x + 2.0, $y + 4.5 + ($idx * 4.4), $colWidths[1] - 4.0, $line, 'F1', 9.5, 'L');
            }
            $x += $colWidths[1];

            // Right label + value
            $pdf->setFillColor(248, 250, 252);
            $pdf->rect($x, $y, $colWidths[2], $rowHeight, 'B');
            $pdf->setTextColor(51, 65, 85);
            $pdf->textAligned($x + 2.0, $y + 4.5, $colWidths[2] - 4.0, $row[2], 'F2', 9.0, 'L');
            $x += $colWidths[2];

            $pdf->setFillColor(255, 255, 255);
            $pdf->rect($x, $y, $colWidths[3], $rowHeight, 'D');
            $pdf->setTextColor(15, 23, 42);
            foreach ($rightLines as $idx => $line) {
                $pdf->textAligned($x + 2.0, $y + 4.5 + ($idx * 4.4), $colWidths[3] - 4.0, $line, 'F1', 9.5, 'L');
            }

            $y += $rowHeight;
        }

        return $y + 6.0;
    }

    private function renderSection(SimplePdfWriter $pdf, string $title, string $body, float $y): float
    {
        $blocks = $this->parseBlocks($body);
        if (empty($blocks)) {
            return $y;
        }

        // Start on a new page if the heading + first few lines cannot fit
        if ($y + 18.0 > self::PAGE_BOTTOM_Y) {
            $pdf->addPage();
            $y = 18.0;
        }

        // Section banner
        $pdf->setFillColor(236, 253, 245);
        $pdf->rect(self::MARGIN_X, $y, self::CONTENT_WIDTH, 6.5, 'F');
        $pdf->setFillColor(6, 95, 70);
        $pdf->rect(self::MARGIN_X, $y, 1.4, 6.5, 'F');
        $pdf->setTextColor(6, 78, 59);
        $pdf->textAligned(self::MARGIN_X + 3.5, $y + 4.6, self::CONTENT_WIDTH - 5.0, strtoupper($title), 'F2', 9.5, 'L');
        $y += 10.5;

        foreach ($blocks as $block) {
            if ($block['type'] === 'table') {
                $y = $this->renderMarkdownTable($pdf, $block['headers'], $block['rows'], $y);
            } elseif ($block['type'] === 'image') {
                $y = $this->renderImageBlock($pdf, (string) ($block['src'] ?? ''), (string) ($block['alt'] ?? ''), $y);
            } else {
                $readable = $this->toPdfReadableText($block['content']);
                $lines = $pdf->wrapText($readable, self::CONTENT_WIDTH - 6.0, 'F1', 10.0);

                $pdf->setTextColor(15, 23, 42);
                foreach ($lines as $line) {
                    $hasFrac = str_contains($line, SimplePdfWriter::FRAC_START);
                    $topPad = $hasFrac ? 1.5 : 0.0;
                    $lineStep = self::LINE_HEIGHT + ($hasFrac ? 3.3 : 0.0);

                    if ($y + $topPad + 2.0 > self::PAGE_BOTTOM_Y) {
                        $pdf->addPage();
                        $y = 18.0;
                        $pdf->setTextColor(15, 23, 42);
                    }

                    $y += $topPad;
                    if ($line !== '') {
                        $pdf->textAligned(self::MARGIN_X + 3.0, $y, self::CONTENT_WIDTH - 6.0, $line, 'F1', 10.0, 'L');
                    }
                    $y += ($lineStep - $topPad);
                }
            }
        }

        return $y + 3.5;
    }

    private function renderImageBlock(SimplePdfWriter $pdf, string $src, string $alt, float $y): float
    {
        $filePath = ModulAjarImageService::resolveLocalPath($src);
        if ($filePath === null) {
            return $y;
        }

        $info = @getimagesize($filePath);
        $srcW = is_array($info) ? max(1, (int) $info[0]) : 900;
        $srcH = is_array($info) ? max(1, (int) $info[1]) : 600;

        $maxW = 122.0;
        $maxH = 72.0;
        $ratio = $srcW / $srcH;
        if (($maxW / $maxH) > $ratio) {
            $drawH = $maxH;
            $drawW = $maxH * $ratio;
        } else {
            $drawW = $maxW;
            $drawH = $maxW / $ratio;
        }

        $captionText = trim($alt);
        $neededH = $drawH + ($captionText !== '' ? 8.0 : 4.0);
        if ($y + $neededH > self::PAGE_BOTTOM_Y) {
            $pdf->addPage();
            $y = 18.0;
        }

        $drawX = self::MARGIN_X + ((self::CONTENT_WIDTH - $drawW) / 2.0);
        $added = $pdf->addImage($filePath, $drawX, $y, $drawW, $drawH, false, false);
        if (! $added) {
            return $y;
        }

        $pdf->setDrawColor(203, 213, 225);
        $pdf->setLineWidth(0.25);
        $pdf->rect($drawX, $y, $drawW, $drawH, 'D');
        $y += $drawH + 4.2;

        if ($captionText !== '') {
            $pdf->setTextColor(71, 85, 105);
            $pdf->textAligned(self::MARGIN_X, $y, self::CONTENT_WIDTH, $captionText, 'F3', 8.5, 'C');
            $pdf->setTextColor(15, 23, 42);
            $y += 5.0;
        }

        return $y + 1.5;
    }

    /**
     * Parse raw section body into alternating 'text' and 'table' blocks.
     *
     * @return array<int, array<string, mixed>>
     */
    private function parseBlocks(string $rawText): array
    {
        $blocks = ModulAjarContentParser::parseBlocks($rawText);

        foreach ($blocks as &$block) {
            if ($block['type'] === 'table') {
                $block['headers'] = array_map(
                    fn (string $cell): string => $this->toPdfReadableText($cell),
                    $block['headers']
                );
                $block['rows'] = array_map(
                    fn (array $row): array => array_map(
                        fn (string $cell): string => $this->toPdfReadableText($cell),
                        $row
                    ),
                    $block['rows']
                );
            }
        }
        unset($block);

        return $blocks;
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string>>  $rows
     */
    private function renderMarkdownTable(SimplePdfWriter $pdf, array $headers, array $rows, float $y): float
    {
        $colCount = count($headers);
        if ($colCount === 0) {
            return $y;
        }

        $tableX = self::MARGIN_X + 2.0;
        $tableW = self::CONTENT_WIDTH - 4.0;

        // Calculate proportional column widths clamped so narrow columns stay readable
        $weights = [];
        for ($c = 0; $c < $colCount; $c++) {
            $maxLen = max(8, mb_strlen($headers[$c]));
            foreach ($rows as $row) {
                $maxLen = max($maxLen, mb_strlen((string) ($row[$c] ?? '')));
            }
            $weights[$c] = min(90, max(12, $maxLen));
        }

        $totalWeight = max(1, array_sum($weights));
        $colWidths = [];
        foreach ($weights as $w) {
            $colWidths[] = ($w / $totalWeight) * $tableW;
        }

        $drawTableRow = function (array $cells, bool $isHeader) use ($pdf, $tableX, $colWidths, &$y): void {
            $fontKey = $isHeader ? 'F2' : 'F1';
            $fontSize = 8.5;
            $lineStep = 3.9;
            $wrappedCols = [];
            $lineExtra = [];
            $maxLines = 1;

            foreach ($colWidths as $cIdx => $colW) {
                $cellText = (string) ($cells[$cIdx] ?? '');
                $lines = $pdf->wrapText($cellText, max(8.0, $colW - 3.6), $fontKey, $fontSize);
                if (empty($lines)) {
                    $lines = [''];
                }
                $wrappedCols[$cIdx] = $lines;
                $maxLines = max($maxLines, count($lines));
                foreach ($lines as $lIdx => $lineText) {
                    if (str_contains($lineText, SimplePdfWriter::FRAC_START)) {
                        $lineExtra[$lIdx] = true;
                    }
                }
            }

            $fracLineCount = count($lineExtra);
            $rowHeight = max(6.2, ($maxLines * $lineStep) + ($fracLineCount * 2.8) + 2.6);

            if ($y + $rowHeight > self::PAGE_BOTTOM_Y) {
                $pdf->addPage();
                $y = 18.0;
            }

            $x = $tableX;
            $pdf->setDrawColor(203, 213, 225);
            $pdf->setLineWidth(0.2);

            foreach ($colWidths as $cIdx => $colW) {
                if ($isHeader) {
                    $pdf->setFillColor(236, 253, 245);
                    $pdf->rect($x, $y, $colW, $rowHeight, 'B');
                    $pdf->setTextColor(6, 78, 59);
                } else {
                    $pdf->setFillColor(255, 255, 255);
                    $pdf->rect($x, $y, $colW, $rowHeight, 'D');
                    $pdf->setTextColor(15, 23, 42);
                }

                $lineY = $y + 4.1;
                foreach ($wrappedCols[$cIdx] as $lIdx => $line) {
                    $hasFrac = isset($lineExtra[$lIdx]);
                    if ($hasFrac) {
                        $lineY += 1.3;
                    }
                    if ($line !== '') {
                        $pdf->textAligned(
                            $x + 1.8,
                            $lineY,
                            max(6.0, $colW - 3.6),
                            $line,
                            $fontKey,
                            $fontSize,
                            'L'
                        );
                    }
                    $lineY += $lineStep + ($hasFrac ? 1.5 : 0.0);
                }

                $x += $colW;
            }

            $y += $rowHeight;
        };

        $drawTableRow($headers, true);
        foreach ($rows as $row) {
            $drawTableRow($row, false);
        }

        return $y + 3.0;
    }

    /**
     * Normalize Markdown emphasis and LaTeX math into clean WinAnsi-safe text for PDF output.
     */
    private function toPdfReadableText(string $text): string
    {
        $clean = str_replace('\$', '__ESCAPED_DOLLAR__', $text);

        // Convert $$...$$, $...$, \[...\], and \(...\) math segments
        $clean = preg_replace_callback('/\$\$([\s\S]+?)\$\$|\$(?!\s)([^\n$]+?)(?<!\s)\$|\\\\\[([\s\S]+?)\\\\\]|\\\\\(([\s\S]+?)\\\\\)/', function (array $matches): string {
            foreach ([1, 2, 3, 4] as $groupIdx) {
                if (isset($matches[$groupIdx]) && $matches[$groupIdx] !== '') {
                    return $this->latexToPlainMath($matches[$groupIdx]);
                }
            }

            return '';
        }, $clean) ?? $clean;

        // Also handle bare LaTeX commands written without $...$ delimiters (e.g. "\int 6x² dx")
        if (str_contains($clean, '\\')) {
            $clean = $this->replaceBareLatex($clean);
        }

        $clean = str_replace('__ESCAPED_DOLLAR__', '$', $clean);
        $clean = preg_replace('/^\s*#{1,4}\s+/m', '', $clean) ?? $clean;
        $clean = preg_replace('/\*\*([^*\n]+?)\*\*/', '$1', $clean) ?? $clean;
        $clean = preg_replace('/__([^_\n]+?)__/', '$1', $clean) ?? $clean;
        $clean = preg_replace('/`([^`\n]+?)`/', '$1', $clean) ?? $clean;

        return trim($clean);
    }

    private function replaceBareLatex(string $text): string
    {
        $out = $text;
        $out = $this->formatFractionsForPdf($out);

        for ($pass = 0; $pass < 3; $pass++) {
            $out = preg_replace('/\\\\sqrt\s*\[([^\]]+)\]\s*\{([^{}]+)\}/', '$1√($2)', $out) ?? $out;
            $out = preg_replace('/\\\\sqrt\s*\{([^{}]+)\}/', '√($1)', $out) ?? $out;
        }

        $out = strtr($out, $this->latexSymbolMap());
        $out = preg_replace('/\\\\(lim|sin|cos|tan|cot|sec|csc|log|ln|exp)\b/', '$1', $out) ?? $out;

        return $this->formatScriptsForPdf($out);
    }

    /**
     * Format \frac{a}{b} and parenthesized equation fractions like a/(n+1) into
     * SimplePdfWriter stacked vertical fraction markers (FRAC_START..FRAC_END).
     */
    private function formatFractionsForPdf(string $text): string
    {
        $fStart = SimplePdfWriter::FRAC_START;
        $fMid = SimplePdfWriter::FRAC_MID;
        $fEnd = SimplePdfWriter::FRAC_END;

        $flattenNested = static function (string $part) use ($fStart, $fMid, $fEnd): string {
            if (! str_contains($part, $fStart)) {
                return trim($part);
            }

            return trim(str_replace([$fStart, $fMid, $fEnd], ['(', ')/(', ')'], $part));
        };

        $out = $text;

        for ($pass = 0; $pass < 4; $pass++) {
            $out = preg_replace_callback('/\\\\d?frac\s*\{([^{}]+)\}\s*\{([^{}]+)\}/', static function (array $m) use ($fStart, $fMid, $fEnd, $flattenNested): string {
                return $fStart.$flattenNested($m[1]).$fMid.$flattenNested($m[2]).$fEnd;
            }, $out) ?? $out;
        }

        // Convert equation fractions written linearly with parenthesized terms: (a)/(n+1), a/(n+1), (x+1)/2
        // without touching normal prose slashes like "Topik / Materi", dates "12/04", or URLs.
        $out = preg_replace_callback('/(?<![:\/A-Za-z0-9])\(([^()\n]{1,40})\)\/\(([^()\n]{1,40})\)/', static fn (array $m): string => $fStart.trim($m[1]).$fMid.trim($m[2]).$fEnd, $out) ?? $out;
        $out = preg_replace_callback('/(?<![:\/A-Za-z0-9])([A-Za-z0-9²³]+)\/\(([^()\n]{1,40})\)/', static fn (array $m): string => $fStart.trim($m[1]).$fMid.trim($m[2]).$fEnd, $out) ?? $out;
        $out = preg_replace_callback('/(?<![:\/A-Za-z0-9])\(([^()\n]{1,40})\)\/([A-Za-z0-9²³]+)/', static fn (array $m): string => $fStart.trim($m[1]).$fMid.trim($m[2]).$fEnd, $out) ?? $out;

        // Add subtle spacing between a stacked fraction and an adjacent variable like x^(n+1)
        $out = preg_replace('/\x{E007}(?!\s|[,.;:)])/u', $fEnd.' ', $out) ?? $out;

        return $out;
    }

    /**
     * Convert ^exp and _sub notation into SimplePdfWriter SUP/SUB script markers.
     */
    private function formatScriptsForPdf(string $text): string
    {
        $supS = SimplePdfWriter::SUP_START;
        $supE = SimplePdfWriter::SUP_END;
        $subS = SimplePdfWriter::SUB_START;
        $subE = SimplePdfWriter::SUB_END;

        // Braced ^{...}, parenthesized ^(...), and single-token ^n / ^2
        $out = preg_replace('/\^\s*\{([^{}]+)\}/', $supS.'$1'.$supE, $text) ?? $text;
        $out = preg_replace('/\^\s*\(([^()]+)\)/', $supS.'$1'.$supE, $out) ?? $out;
        $out = preg_replace('/([A-Za-z0-9)\]])\^([A-Za-z0-9])/', '$1'.$supS.'$2'.$supE, $out) ?? $out;

        // Subscripts _{...} or base followed by _i / _0..9
        $out = preg_replace('/_\s*\{([^{}]+)\}/', $subS.'$1'.$subE, $out) ?? $out;
        $out = preg_replace('/([A-Za-z0-9)\]\x{222B}\x{2211}\x{220F}])_([A-Za-z0-9])(?![A-Za-z0-9])/u', '$1'.$subS.'$2'.$subE, $out) ?? $out;

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private function latexSymbolMap(): array
    {
        return ModulAjarContentParser::latexSymbolMap();
    }

    private function latexToPlainMath(string $expr): string
    {
        $out = trim($expr);
        $out = str_replace(['\\left', '\\right'], '', $out);
        $out = preg_replace('/\\\\(?:text|mathrm|textbf|mathbf)\s*\{([^{}]*)\}/', '$1', $out) ?? $out;

        $out = $this->formatFractionsForPdf($out);

        for ($pass = 0; $pass < 4; $pass++) {
            $out = preg_replace('/\\\\sqrt\s*\[([^\]]+)\]\s*\{([^{}]+)\}/', SimplePdfWriter::SUP_START.'$1'.SimplePdfWriter::SUP_END.'√($2)', $out) ?? $out;
            $out = preg_replace('/\\\\sqrt\s*\{([^{}]+)\}/', '√($1)', $out) ?? $out;
        }

        $out = strtr($out, $this->latexSymbolMap());
        $out = preg_replace('/\\\\(lim|sin|cos|tan|cot|sec|csc|log|ln|exp)\b/', '$1', $out) ?? $out;
        $out = $this->formatScriptsForPdf($out);
        $out = preg_replace('/\{([^{}]+)\}/', '$1', $out) ?? $out;

        return trim($out);
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function renderSignatures(SimplePdfWriter $pdf, array $plan, float $y): void
    {
        if ($y + 36.0 > self::PAGE_BOTTOM_Y) {
            $pdf->addPage();
            $y = 24.0;
        } else {
            $y += 6.0;
        }

        $halfW = self::CONTENT_WIDTH / 2.0;
        $unit = trim((string) ($plan['unit'] ?? 'Sekolah'));
        $guru = trim((string) ($plan['guru_name'] ?? '')) ?: '(.......................................)';

        $pdf->setTextColor(15, 23, 42);
        $pdf->textAligned(self::MARGIN_X, $y, $halfW, 'Mengetahui,', 'F1', 10.0, 'C');
        $pdf->textAligned(self::MARGIN_X + $halfW, $y, $halfW, 'Karanganyar, ..............................', 'F1', 10.0, 'C');
        $y += 5.0;

        $pdf->textAligned(self::MARGIN_X, $y, $halfW, "Kepala {$unit}", 'F1', 10.0, 'C');
        $pdf->textAligned(self::MARGIN_X + $halfW, $y, $halfW, 'Guru Mata Pelajaran', 'F1', 10.0, 'C');
        $y += 22.0;

        $pdf->textAligned(self::MARGIN_X, $y, $halfW, '(.......................................)', 'F2', 10.0, 'C');
        $pdf->textAligned(self::MARGIN_X + $halfW, $y, $halfW, $guru, 'F2', 10.0, 'C');
    }
}

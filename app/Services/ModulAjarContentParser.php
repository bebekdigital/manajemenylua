<?php

namespace App\Services;

/**
 * Shared parser for Modul Ajar Markdown content (sections, pipe tables, and LaTeX symbol mappings).
 */
class ModulAjarContentParser
{
    /**
     * Ordered list of Modul Ajar section labels and corresponding payload keys.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function sectionDefinitions(): array
    {
        return [
            ['Capaian Pembelajaran (CP)', 'capaian_pembelajaran'],
            ['Tujuan Pembelajaran (TP)', 'tujuan_pembelajaran'],
            ['Profil Pelajar & Nilai Keislaman', 'profil_pelajar'],
            ['Pemahaman Bermakna', 'pemahaman_bermakna'],
            ['Pertanyaan Pemantik', 'pertanyaan_pemantik'],
            ['Sarana & Prasarana', 'sarana_prasarana'],
            ['Kegiatan Pendahuluan', 'kegiatan_pendahuluan'],
            ['Kegiatan Inti', 'kegiatan_inti'],
            ['Kegiatan Penutup', 'kegiatan_penutup'],
            ['Asesmen & Penilaian', 'asesmen'],
            ['LKPD Ringkas', 'lkpd_ringkas'],
            ['Refleksi Guru', 'refleksi_guru'],
        ];
    }

    /**
     * Parse raw section text into alternating 'text' and 'table' blocks.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function parseBlocks(string $rawText): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $rawText);
        if (trim($normalized) === '') {
            return [];
        }

        $lines = explode("\n", $normalized);
        $blocks = [];
        $textBuffer = [];
        $count = count($lines);
        $i = 0;

        $flushText = static function () use (&$textBuffer, &$blocks): void {
            if (empty($textBuffer)) {
                return;
            }
            $joined = trim(implode("\n", $textBuffer), "\n");
            if ($joined !== '') {
                $blocks[] = ['type' => 'text', 'content' => $joined];
            }
            $textBuffer = [];
        };

        while ($i < $count) {
            $line = $lines[$i];
            $nextLine = $i + 1 < $count ? $lines[$i + 1] : '';

            if (preg_match('/^!\[([^\]]*)\]\(([^)\s]+)\)$/', trim($line), $imgMatch)) {
                $flushText();
                $blocks[] = [
                    'type' => 'image',
                    'alt' => trim($imgMatch[1]),
                    'src' => trim($imgMatch[2]),
                ];
                $i++;

                continue;
            }

            if (str_contains($line, '|') && self::isSeparatorLine($nextLine)) {
                $flushText();

                $headers = array_map(
                    static fn (string $cell): string => trim(str_ireplace(['<br>', '<br/>', '<br />'], "\n", $cell)),
                    self::splitPipeRow($line)
                );
                $sepCount = count(self::splitPipeRow($nextLine));
                $colCount = max(count($headers), $sepCount);
                while (count($headers) < $colCount) {
                    $headers[] = 'Kolom '.(count($headers) + 1);
                }

                $rows = [];
                $i += 2;

                while ($i < $count) {
                    $rowLine = $lines[$i];
                    if (trim($rowLine) === '' || ! str_contains($rowLine, '|')) {
                        break;
                    }
                    if ($i + 1 < $count && self::isSeparatorLine($lines[$i + 1])) {
                        break;
                    }
                    $cells = array_map(
                        static fn (string $cell): string => trim(str_ireplace(['<br>', '<br/>', '<br />'], "\n", $cell)),
                        self::splitPipeRow($rowLine)
                    );
                    while (count($cells) < $colCount) {
                        $cells[] = '';
                    }
                    $rows[] = array_slice($cells, 0, $colCount);
                    $i++;
                }

                $blocks[] = [
                    'type' => 'table',
                    'headers' => $headers,
                    'rows' => $rows,
                ];

                continue;
            }

            $textBuffer[] = $line;
            $i++;
        }

        $flushText();

        return $blocks;
    }

    public static function isSeparatorLine(string $line): bool
    {
        $trimmed = trim($line);
        if ($trimmed === '' || (! str_contains($trimmed, '|') && ! preg_match('/^:?-{2,}:?$/', $trimmed))) {
            return false;
        }

        $cells = self::splitPipeRow($trimmed);
        if (empty($cells)) {
            return false;
        }

        foreach ($cells as $cell) {
            if (! preg_match('/^:?-{2,}:?$/', trim($cell))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Split a Markdown pipe row into cells without breaking escaped pipes (\|) or pipes inside math ($|x|$).
     *
     * @return array<int, string>
     */
    public static function splitPipeRow(string $line): array
    {
        $trimmed = trim($line);
        if (str_starts_with($trimmed, '|')) {
            $trimmed = substr($trimmed, 1);
        }
        if (str_ends_with($trimmed, '|') && ! str_ends_with($trimmed, '\\|')) {
            $trimmed = substr($trimmed, 0, -1);
        }

        $cells = [];
        $current = '';
        $inInlineMath = false;
        $inDisplayMath = false;
        $len = strlen($trimmed);

        for ($i = 0; $i < $len; $i++) {
            $ch = $trimmed[$i];
            $next = $trimmed[$i + 1] ?? '';

            if ($ch === '\\' && $next === '|') {
                $current .= '|';
                $i++;

                continue;
            }

            if ($ch === '\\' && $next === '$') {
                $current .= '\\$';
                $i++;

                continue;
            }

            if ($ch === '$' && $next === '$') {
                $inDisplayMath = ! $inDisplayMath;
                $current .= '$$';
                $i++;

                continue;
            }

            if ($ch === '$' && ! $inDisplayMath) {
                $inInlineMath = ! $inInlineMath;
                $current .= '$';

                continue;
            }

            if ($ch === '|' && ! $inInlineMath && ! $inDisplayMath) {
                $cells[] = trim($current);
                $current = '';

                continue;
            }

            $current .= $ch;
        }

        $cells[] = trim($current);

        return $cells;
    }

    /**
     * Standard LaTeX symbol commands mapped to UTF-8 Unicode math/Greek characters.
     *
     * @return array<string, string>
     */
    public static function latexSymbolMap(): array
    {
        return [
            '\\int' => '∫',
            '\\sum' => '∑',
            '\\prod' => '∏',
            '\\times' => '×',
            '\\cdot' => '·',
            '\\div' => '÷',
            '\\pm' => '±',
            '\\mp' => '+/-',
            '\\leq' => '≤',
            '\\le' => '≤',
            '\\geq' => '≥',
            '\\ge' => '≥',
            '\\neq' => '≠',
            '\\ne' => '≠',
            '\\approx' => '≈',
            '\\equiv' => '≡',
            '\\cong' => '≅',
            '\\propto' => '∝',
            '\\infty' => '∞',
            '\\partial' => '∂',
            '\\nabla' => '∇',
            '\\forall' => '∀',
            '\\exists' => '∃',
            '\\notin' => '∉',
            '\\in' => '∈',
            '\\subseteq' => '⊆',
            '\\subset' => '⊂',
            '\\supseteq' => '⊇',
            '\\supset' => '⊃',
            '\\cup' => '∪',
            '\\cap' => '∩',
            '\\emptyset' => '∅',
            '\\angle' => '∠',
            '\\triangle' => '△',
            '\\perp' => '⊥',
            '\\parallel' => '∥',
            '\\leftrightarrow' => '↔',
            '\\rightarrow' => '→',
            '\\to' => '→',
            '\\leftarrow' => '←',
            '\\Leftrightarrow' => '⇔',
            '\\Rightarrow' => '⇒',
            '\\Leftarrow' => '⇐',
            '\\alpha' => 'α',
            '\\beta' => 'β',
            '\\gamma' => 'γ',
            '\\delta' => 'δ',
            '\\varepsilon' => 'ε',
            '\\epsilon' => 'ε',
            '\\theta' => 'θ',
            '\\lambda' => 'λ',
            '\\mu' => 'μ',
            '\\pi' => 'π',
            '\\rho' => 'ρ',
            '\\sigma' => 'σ',
            '\\varphi' => 'φ',
            '\\phi' => 'φ',
            '\\omega' => 'ω',
            '\\Delta' => 'Δ',
            '\\Theta' => 'Θ',
            '\\Sigma' => 'Σ',
            '\\Omega' => 'Ω',
            '\\Phi' => 'Φ',
            '\\degree' => '°',
            '\\circ' => '°',
            '\\ldots' => '...',
            '\\cdots' => '...',
            '\\dots' => '...',
            '\\quad' => ' ',
            '\\qquad' => '  ',
            '\\;' => ' ',
            '\\,' => ' ',
            '\\%' => '%',
        ];
    }
}

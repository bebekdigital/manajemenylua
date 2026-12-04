<?php

namespace App\Services;

/**
 * Lightweight zero-dependency PDF 1.4 generator supporting A4 layout,
 * Base-14 Times fonts (Times-Roman, Times-Bold, Times-Italic),
 * vector shapes, accurate text wrapping, and deduplicated JPEG image XObjects.
 */
class SimplePdfWriter
{
    public const SUP_START = "\u{E001}";

    public const SUP_END = "\u{E002}";

    public const SUB_START = "\u{E003}";

    public const SUB_END = "\u{E004}";

    public const FRAC_START = "\u{E005}";

    public const FRAC_MID = "\u{E006}";

    public const FRAC_END = "\u{E007}";

    private const SCRIPT_SCALE = 0.68;

    private const PT_PER_MM = 72.0 / 25.4;

    private const PAGE_WIDTH_MM = 210.0;

    private const PAGE_HEIGHT_MM = 297.0;

    /** @var array<int, string> */
    private array $pages = [];

    private int $currentPage = -1;

    /** @var array<string, array{index: int, name: string, w: int, h: int, data: string}> */
    private array $images = [];

    private string $currentFont = 'F1';

    private float $currentFontSize = 10.0;

    private string $fillColorCmd = '0 0 0 rg';

    private string $drawColorCmd = '0 0 0 RG';

    private float $lineWidthPt = 0.5;

    /**
     * Standard Adobe AFM character widths (1/1000 em) for Times-Roman (ASCII 32-126).
     *
     * @var array<int, int>
     */
    private const WIDTHS_TIMES = [
        32 => 250, 33 => 333, 34 => 408, 35 => 500, 36 => 500, 37 => 833, 38 => 778, 39 => 333,
        40 => 333, 41 => 333, 42 => 500, 43 => 564, 44 => 250, 45 => 333, 46 => 250, 47 => 278,
        48 => 500, 49 => 500, 50 => 500, 51 => 500, 52 => 500, 53 => 500, 54 => 500, 55 => 500,
        56 => 500, 57 => 500, 58 => 278, 59 => 278, 60 => 564, 61 => 564, 62 => 564, 63 => 444,
        64 => 921, 65 => 722, 66 => 667, 67 => 667, 68 => 722, 69 => 611, 70 => 556, 71 => 722,
        72 => 722, 73 => 333, 74 => 389, 75 => 722, 76 => 611, 77 => 889, 78 => 722, 79 => 722,
        80 => 556, 81 => 722, 82 => 667, 83 => 556, 84 => 611, 85 => 722, 86 => 722, 87 => 944,
        88 => 722, 89 => 722, 90 => 611, 91 => 333, 92 => 278, 93 => 333, 94 => 469, 95 => 500,
        96 => 333, 97 => 444, 98 => 500, 99 => 444, 100 => 500, 101 => 444, 102 => 333, 103 => 500,
        104 => 500, 105 => 278, 106 => 278, 107 => 500, 108 => 278, 109 => 778, 110 => 500, 111 => 500,
        112 => 500, 113 => 500, 114 => 333, 115 => 389, 116 => 278, 117 => 500, 118 => 500, 119 => 722,
        120 => 500, 121 => 500, 122 => 444, 123 => 480, 124 => 200, 125 => 480, 126 => 541,
    ];

    /**
     * Standard Adobe AFM character widths (1/1000 em) for Times-Bold (ASCII 32-126).
     *
     * @var array<int, int>
     */
    private const WIDTHS_TIMES_BOLD = [
        32 => 250, 33 => 333, 34 => 555, 35 => 500, 36 => 500, 37 => 1000, 38 => 833, 39 => 333,
        40 => 333, 41 => 333, 42 => 500, 43 => 570, 44 => 250, 45 => 333, 46 => 250, 47 => 278,
        48 => 500, 49 => 500, 50 => 500, 51 => 500, 52 => 500, 53 => 500, 54 => 500, 55 => 500,
        56 => 500, 57 => 500, 58 => 333, 59 => 333, 60 => 570, 61 => 570, 62 => 570, 63 => 500,
        64 => 930, 65 => 722, 66 => 667, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778,
        72 => 778, 73 => 389, 74 => 500, 75 => 778, 76 => 667, 77 => 944, 78 => 722, 79 => 778,
        80 => 611, 81 => 778, 82 => 722, 83 => 556, 84 => 667, 85 => 722, 86 => 722, 87 => 1000,
        88 => 722, 89 => 722, 90 => 667, 91 => 333, 92 => 278, 93 => 333, 94 => 581, 95 => 500,
        96 => 333, 97 => 500, 98 => 556, 99 => 444, 100 => 556, 101 => 444, 102 => 333, 103 => 500,
        104 => 556, 105 => 278, 106 => 333, 107 => 556, 108 => 278, 109 => 833, 110 => 556, 111 => 500,
        112 => 556, 113 => 556, 114 => 444, 115 => 389, 116 => 333, 117 => 556, 118 => 500, 119 => 722,
        120 => 500, 121 => 500, 122 => 444, 123 => 394, 124 => 220, 125 => 394, 126 => 520,
    ];

    /**
     * UTF-8 math/Greek symbols mapped to Adobe Standard Symbol font byte codes (/F4).
     *
     * @var array<string, int>
     */
    private const SYMBOL_FONT_MAP = [
        "\u{2200}" => 0x22, // ∀
        "\u{2203}" => 0x24, // ∃
        "\u{2245}" => 0x40, // ≅
        "\u{0394}" => 0x44, // Δ
        "\u{25B3}" => 0x44, // △ (render via Delta glyph)
        "\u{03A6}" => 0x46, // Φ
        "\u{0393}" => 0x47, // Γ
        "\u{039B}" => 0x4C, // Λ
        "\u{03A0}" => 0x50, // Π
        "\u{0398}" => 0x51, // Θ
        "\u{03A3}" => 0x53, // Σ
        "\u{03A9}" => 0x57, // Ω
        "\u{039E}" => 0x58, // Ξ
        "\u{03A8}" => 0x59, // Ψ
        "\u{22A5}" => 0x5E, // ⊥
        "\u{03B1}" => 0x61, // α
        "\u{03B2}" => 0x62, // β
        "\u{03C7}" => 0x63, // χ
        "\u{03B4}" => 0x64, // δ
        "\u{03B5}" => 0x65, // ε
        "\u{03C6}" => 0x66, // φ
        "\u{03B3}" => 0x67, // γ
        "\u{03B7}" => 0x68, // η
        "\u{03B9}" => 0x69, // ι
        "\u{03BA}" => 0x6B, // κ
        "\u{03BB}" => 0x6C, // λ
        "\u{03BC}" => 0x6D, // μ
        "\u{03BD}" => 0x6E, // ν
        "\u{03BF}" => 0x6F, // ο
        "\u{03C0}" => 0x70, // π
        "\u{03B8}" => 0x71, // θ
        "\u{03C1}" => 0x72, // ρ
        "\u{03C3}" => 0x73, // σ
        "\u{03C4}" => 0x74, // τ
        "\u{03C5}" => 0x75, // υ
        "\u{03C9}" => 0x77, // ω
        "\u{03BE}" => 0x78, // ξ
        "\u{03C8}" => 0x79, // ψ
        "\u{03B6}" => 0x7A, // ζ
        "\u{2264}" => 0xA3, // ≤
        "\u{221E}" => 0xA5, // ∞
        "\u{2194}" => 0xAB, // ↔
        "\u{2190}" => 0xAC, // ←
        "\u{2192}" => 0xAE, // →
        "\u{2265}" => 0xB3, // ≥
        "\u{221D}" => 0xB5, // ∝
        "\u{2202}" => 0xB6, // ∂
        "\u{2260}" => 0xB9, // ≠
        "\u{2261}" => 0xBA, // ≡
        "\u{2248}" => 0xBB, // ≈
        "\u{2205}" => 0xC6, // ∅
        "\u{2229}" => 0xC7, // ∩
        "\u{222A}" => 0xC8, // ∪
        "\u{2283}" => 0xC9, // ⊃
        "\u{2287}" => 0xCA, // ⊇
        "\u{2284}" => 0xCB, // ⊄
        "\u{2282}" => 0xCC, // ⊂
        "\u{2286}" => 0xCD, // ⊆
        "\u{2208}" => 0xCE, // ∈
        "\u{2209}" => 0xCF, // ∉
        "\u{2220}" => 0xD0, // ∠
        "\u{2207}" => 0xD1, // ∇
        "\u{220F}" => 0xD5, // ∏
        "\u{221A}" => 0xD6, // √
        "\u{22C5}" => 0xD7, // ⋅
        "\u{21D4}" => 0xDB, // ⇔
        "\u{21D0}" => 0xDC, // ⇐
        "\u{21D2}" => 0xDE, // ⇒
        "\u{2211}" => 0xE5, // ∑
        "\u{222B}" => 0xF2, // ∫
    ];

    /**
     * Approximate Adobe AFM widths (1/1000 em) for key Symbol font codes.
     *
     * @var array<int, int>
     */
    private const WIDTHS_SYMBOL = [
        0x22 => 713, 0x24 => 549, 0x40 => 549, 0x44 => 612, 0x46 => 763, 0x47 => 603,
        0x4C => 686, 0x50 => 768, 0x51 => 741, 0x53 => 592, 0x57 => 768, 0x58 => 645,
        0x59 => 795, 0x5E => 658, 0x61 => 631, 0x62 => 549, 0x63 => 549, 0x64 => 494,
        0x65 => 439, 0x66 => 521, 0x67 => 411, 0x68 => 603, 0x69 => 329, 0x6B => 549,
        0x6C => 549, 0x6D => 576, 0x6E => 521, 0x6F => 549, 0x70 => 549, 0x71 => 521,
        0x72 => 549, 0x73 => 603, 0x74 => 439, 0x75 => 576, 0x77 => 686, 0x78 => 493,
        0x79 => 686, 0x7A => 494, 0xA3 => 549, 0xA5 => 713, 0xAB => 1042, 0xAC => 987,
        0xAE => 987, 0xB3 => 549, 0xB5 => 713, 0xB6 => 494, 0xB9 => 549, 0xBA => 549,
        0xBB => 549, 0xC6 => 823, 0xC7 => 768, 0xC8 => 768, 0xC9 => 713, 0xCA => 713,
        0xCB => 713, 0xCC => 713, 0xCD => 713, 0xCE => 713, 0xCF => 713, 0xD0 => 768,
        0xD1 => 713, 0xD5 => 823, 0xD6 => 549, 0xD7 => 250, 0xDB => 1042, 0xDC => 987,
        0xDE => 987, 0xE5 => 713, 0xF2 => 274,
    ];

    /**
     * Unicode superscript/subscript characters converted to true scaled PDF scripts.
     *
     * @var array<string, array{script: string, char: string}>
     */
    private const UNICODE_SCRIPTS = [
        "\u{2070}" => ['script' => 'sup', 'char' => '0'],
        "\u{00B9}" => ['script' => 'sup', 'char' => '1'],
        "\u{00B2}" => ['script' => 'sup', 'char' => '2'],
        "\u{00B3}" => ['script' => 'sup', 'char' => '3'],
        "\u{2074}" => ['script' => 'sup', 'char' => '4'],
        "\u{2075}" => ['script' => 'sup', 'char' => '5'],
        "\u{2076}" => ['script' => 'sup', 'char' => '6'],
        "\u{2077}" => ['script' => 'sup', 'char' => '7'],
        "\u{2078}" => ['script' => 'sup', 'char' => '8'],
        "\u{2079}" => ['script' => 'sup', 'char' => '9'],
        "\u{207A}" => ['script' => 'sup', 'char' => '+'],
        "\u{207B}" => ['script' => 'sup', 'char' => '-'],
        "\u{207F}" => ['script' => 'sup', 'char' => 'n'],
        "\u{2071}" => ['script' => 'sup', 'char' => 'i'],
        "\u{2080}" => ['script' => 'sub', 'char' => '0'],
        "\u{2081}" => ['script' => 'sub', 'char' => '1'],
        "\u{2082}" => ['script' => 'sub', 'char' => '2'],
        "\u{2083}" => ['script' => 'sub', 'char' => '3'],
        "\u{2084}" => ['script' => 'sub', 'char' => '4'],
        "\u{2085}" => ['script' => 'sub', 'char' => '5'],
        "\u{2086}" => ['script' => 'sub', 'char' => '6'],
        "\u{2087}" => ['script' => 'sub', 'char' => '7'],
        "\u{2088}" => ['script' => 'sub', 'char' => '8'],
        "\u{2089}" => ['script' => 'sub', 'char' => '9'],
        "\u{208A}" => ['script' => 'sub', 'char' => '+'],
        "\u{208B}" => ['script' => 'sub', 'char' => '-'],
    ];

    /**
     * Add a new A4 portrait page to the document.
     */
    public function addPage(): void
    {
        $this->pages[] = '';
        $this->currentPage = count($this->pages) - 1;
        $this->appendRaw(sprintf("%.4f w\n%s\n%s\n", $this->lineWidthPt, $this->drawColorCmd, $this->fillColorCmd));
    }

    /**
     * Set text / fill RGB color (0-255).
     */
    public function setTextColor(int $r, int $g, int $b): void
    {
        $this->fillColorCmd = sprintf('%.3f %.3f %.3f rg', $r / 255, $g / 255, $b / 255);
        if ($this->currentPage >= 0) {
            $this->appendRaw($this->fillColorCmd."\n");
        }
    }

    /**
     * Set stroke RGB color (0-255).
     */
    public function setDrawColor(int $r, int $g, int $b): void
    {
        $this->drawColorCmd = sprintf('%.3f %.3f %.3f RG', $r / 255, $g / 255, $b / 255);
        if ($this->currentPage >= 0) {
            $this->appendRaw($this->drawColorCmd."\n");
        }
    }

    /**
     * Set fill RGB color (0-255) for shapes.
     */
    public function setFillColor(int $r, int $g, int $b): void
    {
        $this->setTextColor($r, $g, $b);
    }

    /**
     * Set stroke line width in millimeters.
     */
    public function setLineWidth(float $mm): void
    {
        $this->lineWidthPt = $mm * self::PT_PER_MM;
        if ($this->currentPage >= 0) {
            $this->appendRaw(sprintf("%.4f w\n", $this->lineWidthPt));
        }
    }

    /**
     * Draw a rectangle in millimeters from top-left origin.
     * Style: 'D' (stroke), 'F' (fill), 'B' (fill + stroke).
     */
    public function rect(float $xMm, float $yMm, float $wMm, float $hMm, string $style = 'D'): void
    {
        $op = match ($style) {
            'F' => 'f',
            'B', 'DF', 'FD' => 'B',
            default => 'S',
        };

        $xPt = $this->mmToPt($xMm);
        $yBottomPt = $this->yToPdfPt($yMm + $hMm);
        $wPt = $this->mmToPt($wMm);
        $hPt = $this->mmToPt($hMm);

        $this->appendRaw(sprintf("%.4f %.4f %.4f %.4f re %s\n", $xPt, $yBottomPt, $wPt, $hPt, $op));
    }

    /**
     * Draw a straight line in millimeters from top-left origin.
     */
    public function line(float $x1Mm, float $y1Mm, float $x2Mm, float $y2Mm): void
    {
        $this->appendRaw(sprintf(
            "%.4f %.4f m %.4f %.4f l S\n",
            $this->mmToPt($x1Mm),
            $this->yToPdfPt($y1Mm),
            $this->mmToPt($x2Mm),
            $this->yToPdfPt($y2Mm)
        ));
    }

    /**
     * Calculate exact string width in millimeters.
     */
    public function getStringWidth(string $text, string $fontKey = 'F1', float $sizePt = 10.0): float
    {
        $totalMm = 0.0;
        foreach ($this->parseLineTokens($text, $baseFontKey = $fontKey) as $token) {
            if ($token['kind'] === 'frac') {
                $totalMm += $token['boxWidthMm'] + 0.5;
            } else {
                foreach ($token['segments'] as $seg) {
                    $segSize = $seg['script'] === 'normal' ? $sizePt : ($sizePt * self::SCRIPT_SCALE);
                    $totalMm += $this->getSegmentWidthMm($seg['font'], $seg['bytes'], $segSize);
                }
            }
        }

        return $totalMm;
    }

    /**
     * Draw a single-line text at (xMm, baselineYmm) or aligned inside box width wMm.
     */
    public function textAligned(
        float $xMm,
        float $yMm,
        float $wMm,
        string $text,
        string $fontKey = 'F1',
        float $sizePt = 10.0,
        string $align = 'L',
        bool $underline = false
    ): void {
        $textWidthMm = $this->getStringWidth($text, $fontKey, $sizePt);
        $drawX = $xMm;

        if ($align === 'C') {
            $drawX = $xMm + max(0.0, ($wMm - $textWidthMm) / 2.0);
        } elseif ($align === 'R') {
            $drawX = $xMm + max(0.0, $wMm - $textWidthMm);
        }

        $this->currentFont = $fontKey;
        $this->currentFontSize = $sizePt;

        $tokens = $this->parseLineTokens($text, $fontKey, $sizePt);
        if (empty($tokens)) {
            return;
        }

        $cursorXPt = $this->mmToPt($drawX);
        $baseYPt = $this->yToPdfPt($yMm);
        $fracSize = $sizePt * self::SCRIPT_SCALE;
        $strokeFromFill = str_ends_with($this->fillColorCmd, ' rg')
            ? substr($this->fillColorCmd, 0, -2).'RG'
            : $this->drawColorCmd;

        $emitSegments = function (array $segments, float $startXPt, float $baselinePt, float $baseSize) use (&$cursorXPt): string {
            $out = "BT\n";
            $x = $startXPt;
            foreach ($segments as $seg) {
                $segSize = $seg['script'] === 'normal' ? $baseSize : ($baseSize * self::SCRIPT_SCALE);
                $yShiftPt = match ($seg['script']) {
                    'sup' => $baseSize * 0.36,
                    'sub' => -$baseSize * 0.18,
                    default => 0.0,
                };
                $escaped = $this->escapePdfString($seg['bytes']);
                $out .= sprintf(
                    "1 0 0 1 %.4f %.4f Tm /%s %.2f Tf (%s) Tj\n",
                    $x,
                    $baselinePt + $yShiftPt,
                    $seg['font'],
                    $segSize,
                    $escaped
                );
                $x += $this->mmToPt($this->getSegmentWidthMm($seg['font'], $seg['bytes'], $segSize));
            }
            $out .= "ET\n";
            $cursorXPt = $x;

            return $out;
        };

        $stream = '';
        foreach ($tokens as $token) {
            if ($token['kind'] === 'text') {
                if (! empty($token['segments'])) {
                    $stream .= $emitSegments($token['segments'], $cursorXPt, $baseYPt, $sizePt);
                }
            } else {
                $boxWPt = $this->mmToPt($token['boxWidthMm']);
                $numWPt = $this->mmToPt($token['numWidthMm']);
                $denWPt = $this->mmToPt($token['denWidthMm']);
                $barYPt = $baseYPt + ($sizePt * 0.30);

                // Numerator centered above the bar
                if (! empty($token['numSegments'])) {
                    $savedCursor = $cursorXPt;
                    $numStartXPt = $savedCursor + (($boxWPt - $numWPt) / 2.0);
                    $stream .= $emitSegments($token['numSegments'], $numStartXPt, $barYPt + ($fracSize * 0.34), $fracSize);
                    $cursorXPt = $savedCursor;
                }

                // Denominator centered below the bar
                if (! empty($token['denSegments'])) {
                    $savedCursor = $cursorXPt;
                    $denStartXPt = $savedCursor + (($boxWPt - $denWPt) / 2.0);
                    $stream .= $emitSegments($token['denSegments'], $denStartXPt, $barYPt - ($fracSize * 0.90), $fracSize);
                    $cursorXPt = $savedCursor;
                }

                // Horizontal fraction line drawn outside BT..ET
                $barPadPt = $this->mmToPt(0.4);
                $stream .= sprintf(
                    "q 0.45 w %s %.4f %.4f m %.4f %.4f l S Q\n",
                    $strokeFromFill,
                    $cursorXPt + $barPadPt,
                    $barYPt,
                    $cursorXPt + $boxWPt - $barPadPt,
                    $barYPt
                );

                $cursorXPt += $boxWPt + $this->mmToPt(0.5);
            }
        }

        if ($stream !== '') {
            $this->appendRaw($stream);
        }

        if ($underline && trim($text) !== '') {
            $lineY = $yMm + ($sizePt * 0.14 / self::PT_PER_MM) + 0.4;
            $savedWidth = $this->lineWidthPt;
            $this->setLineWidth(max(0.2, $sizePt * 0.025));
            $this->line($drawX, $lineY, $drawX + $textWidthMm, $lineY);
            $this->lineWidthPt = $savedWidth;
            $this->appendRaw(sprintf("%.4f w\n", $this->lineWidthPt));
        }
    }

    /**
     * Word-wrap text into lines that fit inside maxWidthMm.
     *
     * @return array<int, string>
     */
    public function wrapText(string $text, float $maxWidthMm, string $fontKey = 'F1', float $sizePt = 10.0): array
    {
        $paragraphs = preg_split('/\r\n|\r|\n/', $text) ?: [$text];
        $lines = [];

        foreach ($paragraphs as $para) {
            $para = trim($para);
            if ($para === '') {
                $lines[] = '';

                continue;
            }

            $words = [];
            if (preg_match_all('/(?:\x{E005}[^\x{E007}]*\x{E007}|[^\s\x{E005}])+/u', $para, $wordMatches)) {
                $words = $wordMatches[0];
            }
            if (empty($words)) {
                $words = [$para];
            }
            $current = '';

            foreach ($words as $word) {
                $candidate = $current === '' ? $word : $current.' '.$word;
                if ($this->getStringWidth($candidate, $fontKey, $sizePt) <= $maxWidthMm) {
                    $current = $candidate;
                } else {
                    if ($current !== '') {
                        $lines[] = $current;
                    }
                    // Handle single word wider than maxWidthMm
                    if ($this->getStringWidth($word, $fontKey, $sizePt) > $maxWidthMm) {
                        $chunk = '';
                        $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [$word];
                        foreach ($chars as $ch) {
                            if ($this->getStringWidth($chunk.$ch, $fontKey, $sizePt) <= $maxWidthMm) {
                                $chunk .= $ch;
                            } else {
                                if ($chunk !== '') {
                                    $lines[] = $chunk;
                                }
                                $chunk = $ch;
                            }
                        }
                        $current = $chunk;
                    } else {
                        $current = $word;
                    }
                }
            }

            if ($current !== '') {
                $lines[] = $current;
            }
        }

        if (empty($lines)) {
            return [''];
        }

        // Balance superscript/subscript markers across wrapped lines
        $balanced = [];
        $activeMode = 'normal';
        foreach ($lines as $line) {
            $prefix = match ($activeMode) {
                'sup' => self::SUP_START,
                'sub' => self::SUB_START,
                default => '',
            };
            $chars = preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($chars as $ch) {
                if ($ch === self::SUP_START) {
                    $activeMode = 'sup';
                } elseif ($ch === self::SUB_START) {
                    $activeMode = 'sub';
                } elseif ($ch === self::SUP_END || $ch === self::SUB_END) {
                    $activeMode = 'normal';
                }
            }
            $suffix = match ($activeMode) {
                'sup' => self::SUP_END,
                'sub' => self::SUB_END,
                default => '',
            };
            $balanced[] = $prefix.$line.$suffix;
        }

        return $balanced;
    }

    /**
     * Draw wrapped multi-line text and return total height consumed in mm.
     */
    public function multiLineText(
        float $xMm,
        float $startYmm,
        float $wMm,
        float $lineHeightMm,
        string $text,
        string $fontKey = 'F1',
        float $sizePt = 10.0,
        string $align = 'L'
    ): float {
        $lines = $this->wrapText($text, $wMm, $fontKey, $sizePt);
        $y = $startYmm;

        foreach ($lines as $line) {
            $this->textAligned($xMm, $y, $wMm, $line, $fontKey, $sizePt, $align);
            $y += $lineHeightMm;
        }

        return count($lines) * $lineHeightMm;
    }

    /**
     * Embed an image file (JPEG, PNG, WEBP, GIF) at (xMm, yMm, wMm, hMm).
     * Automatically deduplicates identical rendered images across pages/students.
     */
    public function addImage(
        string $filePath,
        float $xMm,
        float $yMm,
        float $wMm,
        float $hMm,
        bool $cropCover = false,
        bool $keepAspectContain = true
    ): bool {
        if (! extension_loaded('gd') || ! is_file($filePath)) {
            return false;
        }

        $targetRatio = $wMm / max(0.1, $hMm);
        $cacheKey = md5($filePath.'|'.($cropCover ? 'cover:'.round($targetRatio, 3) : 'orig'));

        if (! isset($this->images[$cacheKey])) {
            $raw = @file_get_contents($filePath);
            if ($raw === false) {
                return false;
            }

            $src = @imagecreatefromstring($raw);
            if (! $src) {
                return false;
            }

            $srcW = imagesx($src);
            $srcH = imagesy($src);

            if ($cropCover) {
                // Center-crop to exact target aspect ratio and resize to ~300 DPI for crisp 3x4 printing
                $srcRatio = $srcW / max(1, $srcH);
                if ($srcRatio > $targetRatio) {
                    $cropH = $srcH;
                    $cropW = (int) round($srcH * $targetRatio);
                    $cropX = (int) floor(($srcW - $cropW) / 2);
                    $cropY = 0;
                } else {
                    $cropW = $srcW;
                    $cropH = (int) round($srcW / $targetRatio);
                    $cropX = 0;
                    $cropY = (int) floor(($srcH - $cropH) / 2);
                }

                $destW = min(480, max(300, $cropW));
                $destH = (int) round($destW / $targetRatio);
                $canvas = imagecreatetruecolor($destW, $destH);
                $white = imagecolorallocate($canvas, 255, 255, 255);
                imagefill($canvas, 0, 0, $white);
                imagecopyresampled($canvas, $src, 0, 0, $cropX, $cropY, $destW, $destH, $cropW, $cropH);
                $outW = $destW;
                $outH = $destH;
            } else {
                // Composite onto pure white canvas (handles transparent PNG logos cleanly)
                $maxDim = 800;
                if ($srcW > $maxDim || $srcH > $maxDim) {
                    $scale = min($maxDim / $srcW, $maxDim / $srcH);
                    $outW = max(1, (int) round($srcW * $scale));
                    $outH = max(1, (int) round($srcH * $scale));
                } else {
                    $outW = $srcW;
                    $outH = $srcH;
                }

                $canvas = imagecreatetruecolor($outW, $outH);
                $white = imagecolorallocate($canvas, 255, 255, 255);
                imagefill($canvas, 0, 0, $white);
                imagecopyresampled($canvas, $src, 0, 0, 0, 0, $outW, $outH, $srcW, $srcH);
            }

            ob_start();
            imagejpeg($canvas, null, 92);
            $jpegData = ob_get_clean();

            imagedestroy($src);
            imagedestroy($canvas);

            if (! is_string($jpegData) || $jpegData === '') {
                return false;
            }

            $idx = count($this->images) + 1;
            $this->images[$cacheKey] = [
                'index' => $idx,
                'name' => 'Im'.$idx,
                'w' => $outW,
                'h' => $outH,
                'data' => $jpegData,
            ];
        }

        $img = $this->images[$cacheKey];
        $drawW = $wMm;
        $drawH = $hMm;
        $drawX = $xMm;
        $drawY = $yMm;

        if (! $cropCover && $keepAspectContain) {
            $imgRatio = $img['w'] / max(1, $img['h']);
            if ($wMm / max(0.1, $hMm) > $imgRatio) {
                $drawW = $hMm * $imgRatio;
                $drawX = $xMm + ($wMm - $drawW) / 2.0;
            } else {
                $drawH = $wMm / $imgRatio;
                $drawY = $yMm + ($hMm - $drawH) / 2.0;
            }
        }

        $xPt = $this->mmToPt($drawX);
        $yBottomPt = $this->yToPdfPt($drawY + $drawH);
        $wPt = $this->mmToPt($drawW);
        $hPt = $this->mmToPt($drawH);

        $this->appendRaw(sprintf(
            "q %.4f 0 0 %.4f %.4f %.4f cm /%s Do Q\n",
            $wPt,
            $hPt,
            $xPt,
            $yBottomPt,
            $img['name']
        ));

        return true;
    }

    /**
     * Compile and return the binary PDF 1.4 output string.
     */
    public function output(): string
    {
        if (empty($this->pages)) {
            $this->addPage();
        }

        $objects = [];
        $addObj = function (string $body) use (&$objects): int {
            $objects[] = $body;

            return count($objects); // 1-based PDF object ID
        };

        // 1: Catalog (placeholder updated later), 2: Pages (placeholder updated later)
        $catalogId = $addObj('');
        $pagesId = $addObj('');

        // 3, 4, 5, 6: Built-in Base-14 Times + Symbol fonts
        $f1Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Times-Roman /Encoding /WinAnsiEncoding >>');
        $f2Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Times-Bold /Encoding /WinAnsiEncoding >>');
        $f3Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Times-Italic /Encoding /WinAnsiEncoding >>');
        $f4Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Symbol >>');

        // Image XObjects
        $xObjectEntries = [];
        foreach ($this->images as $img) {
            $imgBody = sprintf(
                "<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream",
                $img['w'],
                $img['h'],
                strlen($img['data']),
                $img['data']
            );
            $imgObjId = $addObj($imgBody);
            $xObjectEntries[] = sprintf('/%s %d 0 R', $img['name'], $imgObjId);
        }

        $xObjectDict = ! empty($xObjectEntries) ? ' /XObject << '.implode(' ', $xObjectEntries).' >>' : '';
        $resourcesDict = sprintf(
            '<< /Font << /F1 %d 0 R /F2 %d 0 R /F3 %d 0 R /F4 %d 0 R >>%s >>',
            $f1Id,
            $f2Id,
            $f3Id,
            $f4Id,
            $xObjectDict
        );

        $pageWidthPt = $this->mmToPt(self::PAGE_WIDTH_MM);
        $pageHeightPt = $this->mmToPt(self::PAGE_HEIGHT_MM);
        $useCompression = function_exists('gzcompress');

        $pageKids = [];
        foreach ($this->pages as $stream) {
            $contentData = $useCompression ? (gzcompress($stream, 6) ?: $stream) : $stream;
            $filter = $useCompression && $contentData !== $stream ? ' /Filter /FlateDecode' : '';

            $contentObjId = $addObj(sprintf(
                "<< /Length %d%s >>\nstream\n%s\nendstream",
                strlen($contentData),
                $filter,
                $contentData
            ));

            $pageObjId = $addObj(sprintf(
                '<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %.4f %.4f] /Resources %s /Contents %d 0 R >>',
                $pagesId,
                $pageWidthPt,
                $pageHeightPt,
                $resourcesDict,
                $contentObjId
            ));

            $pageKids[] = $pageObjId.' 0 R';
        }

        $objects[$catalogId - 1] = sprintf('<< /Type /Catalog /Pages %d 0 R >>', $pagesId);
        $objects[$pagesId - 1] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', implode(' ', $pageKids), count($pageKids));

        // Assemble PDF binary with xref offsets
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];

        foreach ($objects as $index => $body) {
            $objNum = $index + 1;
            $offsets[$objNum] = strlen($pdf);
            $pdf .= $objNum." 0 obj\n".$body."\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $totalObjects = count($objects) + 1;
        $pdf .= "xref\n0 {$totalObjects}\n0000000000 65535 f \n";

        for ($i = 1; $i < $totalObjects; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= sprintf(
            "trailer\n<< /Size %d /Root %d 0 R >>\nstartxref\n%d\n%%%%EOF",
            $totalObjects,
            $catalogId,
            $xrefOffset
        );

        return $pdf;
    }

    private function mmToPt(float $mm): float
    {
        return $mm * self::PT_PER_MM;
    }

    private function yToPdfPt(float $yMm): float
    {
        return (self::PAGE_HEIGHT_MM - $yMm) * self::PT_PER_MM;
    }

    private function appendRaw(string $cmd): void
    {
        if ($this->currentPage < 0) {
            $this->addPage();
        }
        $this->pages[$this->currentPage] .= $cmd;
    }

    /**
     * Parse a line into plain text tokens and inline stacked fraction tokens.
     *
     * @return array<int, array<string, mixed>>
     */
    private function parseLineTokens(string $text, string $baseFontKey, float $sizePt = 10.0): array
    {
        if (! str_contains($text, self::FRAC_START)) {
            return [['kind' => 'text', 'segments' => $this->buildFontSegments($text, $baseFontKey)]];
        }

        $tokens = [];
        $cursor = 0;
        $len = strlen($text);
        $fracSize = $sizePt * self::SCRIPT_SCALE;

        while ($cursor < $len) {
            $startPos = strpos($text, self::FRAC_START, $cursor);
            if ($startPos === false) {
                $tail = substr($text, $cursor);
                if ($tail !== '') {
                    $tokens[] = ['kind' => 'text', 'segments' => $this->buildFontSegments($tail, $baseFontKey)];
                }
                break;
            }

            if ($startPos > $cursor) {
                $head = substr($text, $cursor, $startPos - $cursor);
                $tokens[] = ['kind' => 'text', 'segments' => $this->buildFontSegments($head, $baseFontKey)];
            }

            $midPos = strpos($text, self::FRAC_MID, $startPos + strlen(self::FRAC_START));
            $endPos = $midPos !== false ? strpos($text, self::FRAC_END, $midPos + strlen(self::FRAC_MID)) : false;

            if ($midPos === false || $endPos === false) {
                $rest = substr($text, $startPos + strlen(self::FRAC_START));
                $tokens[] = ['kind' => 'text', 'segments' => $this->buildFontSegments($rest, $baseFontKey)];
                break;
            }

            $num = substr($text, $startPos + strlen(self::FRAC_START), $midPos - ($startPos + strlen(self::FRAC_START)));
            $den = substr($text, $midPos + strlen(self::FRAC_MID), $endPos - ($midPos + strlen(self::FRAC_MID)));

            $numSegs = $this->buildFontSegments($num, $baseFontKey);
            $denSegs = $this->buildFontSegments($den, $baseFontKey);

            $numW = 0.0;
            foreach ($numSegs as $seg) {
                $segSize = $seg['script'] === 'normal' ? $fracSize : ($fracSize * self::SCRIPT_SCALE);
                $numW += $this->getSegmentWidthMm($seg['font'], $seg['bytes'], $segSize);
            }

            $denW = 0.0;
            foreach ($denSegs as $seg) {
                $segSize = $seg['script'] === 'normal' ? $fracSize : ($fracSize * self::SCRIPT_SCALE);
                $denW += $this->getSegmentWidthMm($seg['font'], $seg['bytes'], $segSize);
            }

            $boxW = max($numW, $denW) + 1.4;
            $tokens[] = [
                'kind' => 'frac',
                'numSegments' => $numSegs,
                'denSegments' => $denSegs,
                'numWidthMm' => $numW,
                'denWidthMm' => $denW,
                'boxWidthMm' => $boxW,
            ];

            $cursor = $endPos + strlen(self::FRAC_END);
        }

        return $tokens;
    }

    /**
     * Split UTF-8 text into contiguous font/script segments switching between Times (/F1-/F3), Symbol (/F4),
     * and superscript/subscript states.
     *
     * @return array<int, array{font: string, bytes: string, script: string}>
     */
    private function buildFontSegments(string $text, string $baseFontKey): array
    {
        if ($text === '') {
            return [];
        }

        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($chars)) {
            $encoded = $this->toWinAnsi($text);

            return $encoded !== '' ? [['font' => $baseFontKey, 'bytes' => $encoded, 'script' => 'normal']] : [];
        }

        $segments = [];
        $currentFont = null;
        $currentScript = null;
        $buffer = '';
        $explicitScript = 'normal';

        foreach ($chars as $ch) {
            if ($ch === self::SUP_START) {
                $explicitScript = 'sup';

                continue;
            }
            if ($ch === self::SUB_START) {
                $explicitScript = 'sub';

                continue;
            }
            if ($ch === self::SUP_END || $ch === self::SUB_END) {
                $explicitScript = 'normal';

                continue;
            }

            $charScript = $explicitScript;
            $effectiveCh = $ch;

            if ($explicitScript === 'normal' && isset(self::UNICODE_SCRIPTS[$ch])) {
                $charScript = self::UNICODE_SCRIPTS[$ch]['script'];
                $effectiveCh = self::UNICODE_SCRIPTS[$ch]['char'];
            }

            if (isset(self::SYMBOL_FONT_MAP[$effectiveCh])) {
                $targetFont = 'F4';
                $bytes = chr(self::SYMBOL_FONT_MAP[$effectiveCh]);
            } else {
                $targetFont = $baseFontKey;
                $bytes = $this->toWinAnsi($effectiveCh);
            }

            if ($bytes === '') {
                continue;
            }

            if ($currentFont !== $targetFont || $currentScript !== $charScript) {
                if ($buffer !== '' && $currentFont !== null && $currentScript !== null) {
                    $segments[] = ['font' => $currentFont, 'bytes' => $buffer, 'script' => $currentScript];
                }
                $currentFont = $targetFont;
                $currentScript = $charScript;
                $buffer = $bytes;
            } else {
                $buffer .= $bytes;
            }
        }

        if ($buffer !== '' && $currentFont !== null && $currentScript !== null) {
            $segments[] = ['font' => $currentFont, 'bytes' => $buffer, 'script' => $currentScript];
        }

        return $segments;
    }

    private function getSegmentWidthMm(string $fontKey, string $bytes, float $sizePt): float
    {
        if ($fontKey === 'F4') {
            $widths = self::WIDTHS_SYMBOL;
        } elseif ($fontKey === 'F2') {
            $widths = self::WIDTHS_TIMES_BOLD;
        } else {
            $widths = self::WIDTHS_TIMES;
        }

        $totalThousandths = 0;
        $len = strlen($bytes);
        for ($i = 0; $i < $len; $i++) {
            $ord = ord($bytes[$i]);
            $totalThousandths += $widths[$ord] ?? 500;
        }

        $widthPt = ($totalThousandths / 1000.0) * $sizePt;

        return $widthPt / self::PT_PER_MM;
    }

    private function toWinAnsi(string $text): string
    {
        $normalized = str_replace(
            ["\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}", "\u{2013}", "\u{2014}", "\u{2022}", "\u{00A0}", "\u{2225}"],
            ["'", "'", '"', '"', '-', '-', '-', ' ', '||'],
            $text
        );

        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $normalized);

        return is_string($converted) ? $converted : $normalized;
    }

    private function escapePdfString(string $str): string
    {
        $out = '';
        $len = strlen($str);
        for ($i = 0; $i < $len; $i++) {
            $ch = $str[$i];
            $ord = ord($ch);
            if ($ch === '\\' || $ch === '(' || $ch === ')') {
                $out .= '\\'.$ch;
            } elseif ($ord < 32 || $ord >= 127) {
                $out .= sprintf('\\%03o', $ord);
            } else {
                $out .= $ch;
            }
        }

        return $out;
    }
}

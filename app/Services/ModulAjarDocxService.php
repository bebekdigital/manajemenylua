<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

/**
 * Generates native OOXML (.docx) Modul Ajar documents with styled tables and editable
 * Office Math Markup Language (<m:oMath>) equations using PHP's built-in ZipArchive.
 */
class ModulAjarDocxService
{
    private const W_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const M_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/math';

    private const R_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const WP_NS = 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing';

    private const A_NS = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    private const PIC_NS = 'http://schemas.openxmlformats.org/drawingml/2006/picture';

    /** Total printable width inside A4 margins in twips (11906 - 2*1020). */
    private const CONTENT_TWIPS = 9866;

    /** @var array<int, array{rId: string, filename: string, bytes: string, docPrId: int}> */
    private array $embeddedImages = [];

    /**
     * Generate binary .docx content bytes for the given Modul Ajar payload.
     *
     * @param  array<string, mixed>  $plan
     */
    public function generateDocx(array $plan, ?string $academicYearLabel = null): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia untuk membuat file DOCX.');
        }

        $this->embeddedImages = [];
        $documentXml = $this->buildDocumentXml($plan, $academicYearLabel ?: '-');
        $tmpPath = tempnam(sys_get_temp_dir(), 'modul_docx_');
        if ($tmpPath === false) {
            throw new RuntimeException('Gagal menyiapkan berkas sementara untuk ekspor DOCX.');
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Gagal membuat arsip DOCX.');
            }

            $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
            $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
            $zip->addFromString('word/_rels/document.xml.rels', $this->buildDocumentRelsXml());
            $zip->addFromString('word/styles.xml', $this->buildStylesXml());
            $zip->addFromString('word/document.xml', $documentXml);
            foreach ($this->embeddedImages as $img) {
                $zip->addFromString('word/media/'.$img['filename'], $img['bytes']);
            }
            $zip->close();

            $bytes = file_get_contents($tmpPath);
            if (! is_string($bytes) || $bytes === '') {
                throw new RuntimeException('Gagal membaca hasil ekspor DOCX.');
            }

            return $bytes;
        } finally {
            @unlink($tmpPath);
        }
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function buildDocumentXml(array $plan, string $tahunAjaran): string
    {
        $body = [];

        // Kop Yayasan
        $unit = strtoupper(trim((string) ($plan['unit'] ?? 'SATUAN PENDIDIKAN')));
        $body[] = $this->makeCenteredHeadingParagraph('YAYASAN LI ULIL ALBAB KARANGANYAR', 21, '064E3B', 40);
        $body[] = $this->makeCenteredHeadingParagraph($unit, 26, '0F172A', 40);
        $body[] = $this->makeCenteredHeadingParagraph('MODUL AJAR KURIKULUM MERDEKA', 23, '0F172A', 180, true, true);

        // Metadata table
        $body[] = $this->buildMetadataTableXml($plan, $tahunAjaran);

        // 12 Modul Ajar Sections
        foreach (ModulAjarContentParser::sectionDefinitions() as [$label, $field]) {
            $raw = trim((string) ($plan[$field] ?? ''));
            if ($raw === '') {
                continue;
            }

            $body[] = $this->makeSectionBannerXml($label);

            foreach (ModulAjarContentParser::parseBlocks($raw) as $block) {
                if ($block['type'] === 'table') {
                    $body[] = $this->buildContentTableXml($block['headers'], $block['rows']);
                } elseif ($block['type'] === 'image') {
                    $body[] = $this->buildImageBlockXml((string) ($block['src'] ?? ''), (string) ($block['alt'] ?? ''));
                } else {
                    $body[] = $this->buildTextBlockXml($block['content']);
                }
            }
        }

        // Signature table
        $body[] = $this->buildSignatureTableXml($plan);

        $sectPr = '<w:sectPr>'
            .'<w:pgSz w:w="11906" w:h="16838"/>'
            .'<w:pgMar w:top="907" w:right="1020" w:bottom="907" w:left="1020" w:header="450" w:footer="450"/>'
            .'</w:sectPr>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="'.self::W_NS.'" xmlns:m="'.self::M_NS.'" xmlns:r="'.self::R_NS.'" xmlns:wp="'.self::WP_NS.'" xmlns:a="'.self::A_NS.'" xmlns:pic="'.self::PIC_NS.'">'
            .'<w:body>'.implode('', $body).$sectPr.'</w:body>'
            .'</w:document>';
    }

    private function buildImageBlockXml(string $src, string $alt): string
    {
        $filePath = ModulAjarImageService::resolveLocalPath($src);
        if ($filePath === null) {
            return '';
        }

        $bytes = @file_get_contents($filePath);
        if (! is_string($bytes) || $bytes === '') {
            return '';
        }

        $info = @getimagesize($filePath);
        $srcW = is_array($info) ? max(1, (int) $info[0]) : 900;
        $srcH = is_array($info) ? max(1, (int) $info[1]) : 600;
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) === 'png' ? 'png' : 'jpg';

        $maxW = 4389120; // ~12.2 cm
        $maxH = 2667000; // ~7.4 cm
        $ratio = $srcW / $srcH;
        if (($maxW / $maxH) > $ratio) {
            $cy = $maxH;
            $cx = (int) round($maxH * $ratio);
        } else {
            $cx = $maxW;
            $cy = (int) round($maxW / $ratio);
        }

        $idx = count($this->embeddedImages) + 1;
        $rId = 'rId'.($idx + 1); // rId1 is styles.xml
        $filename = "image{$idx}.{$ext}";

        $this->embeddedImages[] = [
            'rId' => $rId,
            'filename' => $filename,
            'bytes' => $bytes,
            'docPrId' => $idx,
        ];

        $captionText = trim($alt);
        $keepNext = $captionText !== '' ? '<w:keepNext/>' : '';

        $drawingPara = '<w:p><w:pPr><w:jc w:val="center"/>'.$keepNext.'<w:spacing w:before="80" w:after="40"/></w:pPr>'
            .'<w:r><w:drawing>'
            .'<wp:inline distT="0" distB="0" distL="0" distR="0">'
            ."<wp:extent cx=\"{$cx}\" cy=\"{$cy}\"/>"
            .'<wp:effectExtent l="0" t="0" r="0" b="0"/>'
            ."<wp:docPr id=\"{$idx}\" name=\"Ilustrasi {$idx}\"/>"
            .'<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            .'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            .'<pic:pic>'
            .'<pic:nvPicPr>'
            ."<pic:cNvPr id=\"{$idx}\" name=\"{$filename}\"/>"
            .'<pic:cNvPicPr/>'
            .'</pic:nvPicPr>'
            .'<pic:blipFill>'
            ."<a:blip r:embed=\"{$rId}\"/>"
            .'<a:stretch><a:fillRect/></a:stretch>'
            .'</pic:blipFill>'
            .'<pic:spPr>'
            ."<a:xfrm><a:off x=\"0\" y=\"0\"/><a:ext cx=\"{$cx}\" cy=\"{$cy}\"/></a:xfrm>"
            .'<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'
            .'</pic:spPr>'
            .'</pic:pic>'
            .'</a:graphicData></a:graphic>'
            .'</wp:inline>'
            .'</w:drawing></w:r>'
            .'</w:p>';

        if ($captionText === '') {
            return $drawingPara;
        }

        $captionPara = '<w:p><w:pPr><w:jc w:val="center"/><w:spacing w:before="0" w:after="90"/></w:pPr>'
            .'<w:r><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman"/><w:i/><w:color w:val="475569"/><w:sz w:val="18"/></w:rPr>'
            .'<w:t xml:space="preserve">'.$this->xmlEscape($captionText).'</w:t></w:r>'
            .'</w:p>';

        return $drawingPara.$captionPara;
    }

    private function makeCenteredHeadingParagraph(
        string $text,
        int $halfPoints,
        string $colorHex,
        int $spaceAfterTwips,
        bool $underline = false,
        bool $doubleBottomBorder = false
    ): string {
        $pBdr = $doubleBottomBorder
            ? '<w:pBdr><w:bottom w:val="double" w:sz="12" w:space="6" w:color="064E3B"/></w:pBdr>'
            : '';
        $uTag = $underline ? '<w:u w:val="single"/>' : '';

        return '<w:p>'
            ."<w:pPr><w:jc w:val=\"center\"/><w:spacing w:before=\"0\" w:after=\"{$spaceAfterTwips}\"/>{$pBdr}</w:pPr>"
            .'<w:r><w:rPr>'
            .'<w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/>'
            ."<w:b/>{$uTag}<w:color w:val=\"{$colorHex}\"/><w:sz w:val=\"{$halfPoints}\"/><w:szCs w:val=\"{$halfPoints}\"/>"
            .'</w:rPr><w:t xml:space="preserve">'.$this->xmlEscape($text).'</w:t></w:r>'
            .'</w:p>';
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function buildMetadataTableXml(array $plan, string $tahunAjaran): string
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

        $colWidths = [1850, 3083, 1850, 3083];
        $grid = implode('', array_map(static fn (int $w): string => "<w:gridCol w:w=\"{$w}\"/>", $colWidths));

        $trXml = [];
        foreach ($rows as $r) {
            $cells = [
                $this->makeStyledTableCell($r[0], $colWidths[0], true, 'F8FAFC', '334155', 20),
                $this->makeStyledTableCell($r[1], $colWidths[1], false, 'FFFFFF', '0F172A', 20),
                $this->makeStyledTableCell($r[2], $colWidths[2], true, 'F8FAFC', '334155', 20),
                $this->makeStyledTableCell($r[3], $colWidths[3], false, 'FFFFFF', '0F172A', 20),
            ];
            $trXml[] = '<w:tr><w:trPr><w:cantSplit/></w:trPr>'.implode('', $cells).'</w:tr>';
        }

        return '<w:tbl>'
            .'<w:tblPr>'
            .'<w:tblW w:w="'.self::CONTENT_TWIPS.'" w:type="dxa"/>'
            .'<w:tblLayout w:type="fixed"/>'
            .$this->makeBordersXml('CBD5E1', 4)
            .'<w:tblCellMar><w:top w:w="70" w:type="dxa"/><w:bottom w:w="70" w:type="dxa"/><w:left w:w="110" w:type="dxa"/><w:right w:w="110" w:type="dxa"/></w:tblCellMar>'
            .'</w:tblPr>'
            ."<w:tblGrid>{$grid}</w:tblGrid>"
            .implode('', $trXml)
            .'</w:tbl>';
    }

    private function makeSectionBannerXml(string $title): string
    {
        return '<w:p>'
            .'<w:pPr>'
            .'<w:keepNext/>'
            .'<w:spacing w:before="180" w:after="70"/>'
            .'<w:shd w:val="clear" w:color="auto" w:fill="ECFDF5"/>'
            .'<w:pBdr><w:left w:val="single" w:sz="24" w:space="6" w:color="065F46"/></w:pBdr>'
            .'<w:ind w:left="80"/>'
            .'</w:pPr>'
            .'<w:r><w:rPr>'
            .'<w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/>'
            .'<w:b/><w:color w:val="064E3B"/><w:sz w:val="21"/><w:szCs w:val="21"/>'
            .'</w:rPr><w:t xml:space="preserve"> '.$this->xmlEscape(mb_strtoupper($title, 'UTF-8')).'</w:t></w:r>'
            .'</w:p>';
    }

    private function buildTextBlockXml(string $content): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $content));
        $out = [];
        $displayBuffer = null;

        foreach ($lines as $rawLine) {
            $trimmed = trim($rawLine);

            if ($displayBuffer !== null) {
                if (str_ends_with($trimmed, '$$') && strlen($trimmed) >= 2) {
                    $displayBuffer[] = substr($trimmed, 0, -2);
                    $expr = trim(implode("\n", $displayBuffer));
                    $displayBuffer = null;
                    $out[] = $this->makeDisplayMathParagraph($expr);
                } else {
                    $displayBuffer[] = $rawLine;
                }

                continue;
            }

            if (str_starts_with($trimmed, '$$') && ! str_contains(substr($trimmed, 2), '$$')) {
                $displayBuffer = [substr($trimmed, 2)];

                continue;
            }

            if ($trimmed === '') {
                $out[] = '<w:p><w:pPr><w:spacing w:before="0" w:after="60"/></w:pPr></w:p>';

                continue;
            }

            if ((str_starts_with($trimmed, '$$') && str_ends_with($trimmed, '$$') && strlen($trimmed) > 4)
                || (str_starts_with($trimmed, '\\[') && str_ends_with($trimmed, '\\]') && strlen($trimmed) > 4)
            ) {
                $expr = trim(substr($trimmed, 2, -2));
                $out[] = $this->makeDisplayMathParagraph($expr);

                continue;
            }

            if (preg_match('/^(#{1,4})\s+(.+)$/', $trimmed, $hMatch)) {
                $out[] = $this->makeInlineParagraph($hMatch[2], 21, '064E3B', true, 100, 40);

                continue;
            }

            if (preg_match('/^[-*•]\s+(.+)$/u', $trimmed, $bMatch)) {
                $out[] = $this->makeInlineParagraph('• '.$bMatch[1], 21, '0F172A', false, 0, 45, 360);

                continue;
            }

            $out[] = $this->makeInlineParagraph($rawLine, 21, '0F172A', false, 0, 50, 120);
        }

        if ($displayBuffer !== null) {
            $out[] = $this->makeDisplayMathParagraph(trim(implode("\n", $displayBuffer)));
        }

        return implode('', $out);
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string>>  $rows
     */
    private function buildContentTableXml(array $headers, array $rows): string
    {
        $colCount = count($headers);
        if ($colCount === 0) {
            return '';
        }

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
        $allocated = 0;
        foreach ($weights as $idx => $w) {
            if ($idx === $colCount - 1) {
                $colWidths[$idx] = max(600, self::CONTENT_TWIPS - $allocated);
            } else {
                $cw = (int) round(($w / $totalWeight) * self::CONTENT_TWIPS);
                $colWidths[$idx] = max(600, $cw);
                $allocated += $colWidths[$idx];
            }
        }

        $grid = implode('', array_map(static fn (int $w): string => "<w:gridCol w:w=\"{$w}\"/>", $colWidths));

        $headerCells = [];
        foreach ($headers as $idx => $header) {
            $headerCells[] = $this->makeRichTableCell($header, $colWidths[$idx], true, 'ECFDF5', '064E3B');
        }
        $trXml = ['<w:tr><w:trPr><w:tblHeader/><w:cantSplit/></w:trPr>'.implode('', $headerCells).'</w:tr>'];

        foreach ($rows as $rIdx => $row) {
            $bgHex = ($rIdx % 2 === 1) ? 'F8FAFC' : 'FFFFFF';
            $rowCells = [];
            foreach ($colWidths as $cIdx => $colW) {
                $cellText = (string) ($row[$cIdx] ?? '');
                $rowCells[] = $this->makeRichTableCell($cellText, $colW, false, $bgHex, '0F172A');
            }
            $trXml[] = '<w:tr><w:trPr><w:cantSplit/></w:trPr>'.implode('', $rowCells).'</w:tr>';
        }

        return '<w:tbl>'
            .'<w:tblPr>'
            .'<w:tblW w:w="'.self::CONTENT_TWIPS.'" w:type="dxa"/>'
            .'<w:tblLayout w:type="fixed"/>'
            .$this->makeBordersXml('94A3B8', 4)
            .'<w:tblCellMar><w:top w:w="75" w:type="dxa"/><w:bottom w:w="75" w:type="dxa"/><w:left w:w="100" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tblCellMar>'
            .'</w:tblPr>'
            ."<w:tblGrid>{$grid}</w:tblGrid>"
            .implode('', $trXml)
            .'</w:tbl>'
            .'<w:p><w:pPr><w:spacing w:before="0" w:after="70"/></w:pPr></w:p>';
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function buildSignatureTableXml(array $plan): string
    {
        $unit = trim((string) ($plan['unit'] ?? 'Sekolah'));
        $guru = trim((string) ($plan['guru_name'] ?? '')) ?: '(...........................................)';
        $half = (int) floor(self::CONTENT_TWIPS / 2);

        $leftCell = '<w:tc><w:tcPr><w:tcW w:w="'.$half.'" w:type="dxa"/></w:tcPr>'
            .$this->makeSimpleCenteredPara("Mengetahui,\nKepala {$unit}", false, 360)
            .$this->makeSimpleCenteredPara('(...........................................)', true, 0)
            .'</w:tc>';

        $rightCell = '<w:tc><w:tcPr><w:tcW w:w="'.(self::CONTENT_TWIPS - $half).'" w:type="dxa"/></w:tcPr>'
            .$this->makeSimpleCenteredPara("Karanganyar, ..............................\nGuru Mata Pelajaran", false, 360)
            .$this->makeSimpleCenteredPara($guru, true, 0)
            .'</w:tc>';

        return '<w:p><w:pPr><w:spacing w:before="180" w:after="40"/></w:pPr></w:p>'
            .'<w:tbl>'
            .'<w:tblPr>'
            .'<w:tblW w:w="'.self::CONTENT_TWIPS.'" w:type="dxa"/>'
            .'<w:tblLayout w:type="fixed"/>'
            .'<w:tblBorders><w:top w:val="none"/><w:left w:val="none"/><w:bottom w:val="none"/><w:right w:val="none"/><w:insideH w:val="none"/><w:insideV w:val="none"/></w:tblBorders>'
            .'</w:tblPr>'
            ."<w:tblGrid><w:gridCol w:w=\"{$half}\"/><w:gridCol w:w=\"".(self::CONTENT_TWIPS - $half).'"/></w:tblGrid>'
            ."<w:tr><w:trPr><w:cantSplit/></w:trPr>{$leftCell}{$rightCell}</w:tr>"
            .'</w:tbl>';
    }

    private function makeSimpleCenteredPara(string $text, bool $bold, int $afterTwips): string
    {
        $lines = explode("\n", $text);
        $runs = [];
        $bTag = $bold ? '<w:b/>' : '';
        foreach ($lines as $idx => $line) {
            if ($idx > 0) {
                $runs[] = '<w:r><w:br/></w:r>';
            }
            $runs[] = '<w:r><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman"/><w:sz w:val="21"/>'.$bTag.'</w:rPr>'
                .'<w:t xml:space="preserve">'.$this->xmlEscape($line).'</w:t></w:r>';
        }

        return "<w:p><w:pPr><w:jc w:val=\"center\"/><w:spacing w:before=\"0\" w:after=\"{$afterTwips}\"/></w:pPr>".implode('', $runs).'</w:p>';
    }

    private function makeStyledTableCell(
        string $text,
        int $widthTwips,
        bool $bold,
        string $fillHex,
        string $colorHex,
        int $halfPoints
    ): string {
        $bTag = $bold ? '<w:b/>' : '';

        return "<w:tc><w:tcPr><w:tcW w:w=\"{$widthTwips}\" w:type=\"dxa\"/><w:shd w:val=\"clear\" w:color=\"auto\" w:fill=\"{$fillHex}\"/></w:tcPr>"
            .'<w:p><w:pPr><w:spacing w:before="0" w:after="20"/></w:pPr>'
            .'<w:r><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman"/><w:color w:val="'.$colorHex.'"/><w:sz w:val="'.$halfPoints.'"/>'.$bTag.'</w:rPr>'
            .'<w:t xml:space="preserve">'.$this->xmlEscape($text).'</w:t></w:r>'
            .'</w:p></w:tc>';
    }

    private function makeRichTableCell(string $text, int $widthTwips, bool $bold, string $fillHex, string $colorHex): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
        $paras = [];
        foreach ($lines as $line) {
            $paras[] = $this->makeInlineParagraph($line, 19, $colorHex, $bold, 0, 25, 0);
        }

        return "<w:tc><w:tcPr><w:tcW w:w=\"{$widthTwips}\" w:type=\"dxa\"/><w:shd w:val=\"clear\" w:color=\"auto\" w:fill=\"{$fillHex}\"/></w:tcPr>"
            .implode('', $paras)
            .'</w:tc>';
    }

    private function makeDisplayMathParagraph(string $expr): string
    {
        $omml = $this->latexToOmml($expr);

        return '<w:p><w:pPr><w:jc w:val="center"/><w:spacing w:before="60" w:after="80"/></w:pPr>'
            ."<m:oMathPara><m:oMath>{$omml}</m:oMath></m:oMathPara>"
            .'</w:p>';
    }

    private function makeInlineParagraph(
        string $rawLine,
        int $halfPoints,
        string $colorHex,
        bool $forceBold = false,
        int $beforeTwips = 0,
        int $afterTwips = 50,
        int $leftIndentTwips = 0
    ): string {
        $indXml = $leftIndentTwips > 0 ? "<w:ind w:left=\"{$leftIndentTwips}\"/>" : '';
        $contentXml = $this->renderMixedLineToWordXml($rawLine, $halfPoints, $colorHex, $forceBold);

        return "<w:p><w:pPr><w:spacing w:before=\"{$beforeTwips}\" w:after=\"{$afterTwips}\"/>{$indXml}</w:pPr>{$contentXml}</w:p>";
    }

    /**
     * Render mixed text (Markdown **bold**, __underline__, `code`, plus $...$ / bare LaTeX equations)
     * into alternating <w:r> text runs and native <m:oMath> equations.
     */
    private function renderMixedLineToWordXml(string $text, int $halfPoints, string $colorHex, bool $forceBold): string
    {
        if ($text === '') {
            return '';
        }

        $mathTokens = [];
        $storeMath = function (string $expr) use (&$mathTokens): string {
            $idx = count($mathTokens);
            $mathTokens[] = $expr;

            return "\x00OMMLMATH{$idx}\x00";
        };

        $working = str_replace('\$', "\x00ESC_DOLLAR\x00", $text);

        // 1. Explicit math delimiters
        $working = preg_replace_callback('/\$\$([\s\S]+?)\$\$|\\\\\[([\s\S]+?)\\\\\]|\\\\\(([\s\S]+?)\\\\\)|\$(?!\s)([^\n$]+?)(?<!\s)\$/', static function (array $m) use ($storeMath): string {
            foreach ([1, 2, 3, 4] as $g) {
                if (isset($m[$g]) && $m[$g] !== '') {
                    return $storeMath($m[$g]);
                }
            }

            return '';
        }, $working) ?? $working;

        // 2. Fallback: bare LaTeX commands, bare exponents, or parenthesized equation fractions outside $...$
        if (str_contains($working, '\\') || preg_match('/\^(?:\{[^{}]+\}|\([^()]+\)|[A-Za-z0-9])/', $working) || preg_match('/\([^()\n]+\)\/\(|\/(?:\([^()\n]+\))/', $working)) {
            $barePattern = '/\\\\d?frac\s*\{[^{}]+\}\s*\{[^{}]+\}'
                .'|\\\\sqrt(?:\s*\[[^\]]+\])?\s*\{[^{}]+\}'
                .'|\\\\(?:int|sum|prod)(?:\s*_(?:\{[^{}]+\}|[A-Za-z0-9]))?(?:\s*\^(?:\{[^{}]+\}|[A-Za-z0-9]))?'
                .'|\\\\(?:lim|times|div|pm|leq?|geq?|neq?|approx|equiv|propto|infty|partial|nabla|forall|exists|notin|in|subseteq?|supseteq?|cup|cap|emptyset|angle|triangle|perp|parallel|leftrightarrow|rightarrow|to|leftarrow|Leftrightarrow|Rightarrow|Leftarrow|alpha|beta|gamma|delta|varepsilon|epsilon|theta|lambda|mu|pi|rho|sigma|varphi|phi|omega|Delta|Theta|Sigma|Omega|Phi)\b'
                .'|[A-Za-z0-9)\]]+\^(?:\{[^{}]+\}|\([^()]+\)|[A-Za-z0-9])'
                .'|(?<![:\/A-Za-z0-9])\([^()\n]{1,40}\)\/\([^()\n]{1,40}\)'
                .'|(?<![:\/A-Za-z0-9])[A-Za-z0-9²³]+\/\([^()\n]{1,40}\)'
                .'|(?<![:\/A-Za-z0-9])\([^()\n]{1,40}\)\/[A-Za-z0-9²³]+/u';

            $working = preg_replace_callback($barePattern, static fn (array $m): string => $storeMath($m[0]), $working) ?? $working;
        }

        $working = str_replace("\x00ESC_DOLLAR\x00", '$', $working);

        // Split by math placeholders
        $parts = preg_split('/(\x00OMMLMATH\d+\x00)/', $working, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if (! is_array($parts)) {
            return $this->renderFormattedTextRuns($working, $halfPoints, $colorHex, $forceBold);
        }

        $xml = '';
        foreach ($parts as $part) {
            if (preg_match('/^\x00OMMLMATH(\d+)\x00$/', $part, $idxMatch)) {
                $expr = $mathTokens[(int) $idxMatch[1]] ?? '';
                if (trim($expr) !== '') {
                    $xml .= '<m:oMath>'.$this->latexToOmml($expr).'</m:oMath>';
                }
            } else {
                $xml .= $this->renderFormattedTextRuns($part, $halfPoints, $colorHex, $forceBold);
            }
        }

        return $xml;
    }

    private function renderFormattedTextRuns(string $text, int $halfPoints, string $colorHex, bool $forceBold): string
    {
        $tokens = preg_split('/(\*\*[^*\n]+?\*\*|__[^_\n]+?__|`[^`\n]+?`)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if (! is_array($tokens)) {
            return '';
        }

        $xml = '';
        foreach ($tokens as $tok) {
            $bold = $forceBold;
            $underline = false;
            $font = 'Times New Roman';
            $content = $tok;

            if (str_starts_with($tok, '**') && str_ends_with($tok, '**') && strlen($tok) > 4) {
                $bold = true;
                $content = substr($tok, 2, -2);
            } elseif (str_starts_with($tok, '__') && str_ends_with($tok, '__') && strlen($tok) > 4) {
                $underline = true;
                $content = substr($tok, 2, -2);
            } elseif (str_starts_with($tok, '`') && str_ends_with($tok, '`') && strlen($tok) > 2) {
                $font = 'Consolas';
                $content = substr($tok, 1, -1);
            }

            $rPr = "<w:rFonts w:ascii=\"{$font}\" w:hAnsi=\"{$font}\" w:cs=\"{$font}\"/>"
                .($bold ? '<w:b/>' : '')
                .($underline ? '<w:u w:val="single"/>' : '')
                ."<w:color w:val=\"{$colorHex}\"/><w:sz w:val=\"{$halfPoints}\"/><w:szCs w:val=\"{$halfPoints}\"/>";

            $xml .= "<w:r><w:rPr>{$rPr}</w:rPr><w:t xml:space=\"preserve\">".$this->xmlEscape($content).'</w:t></w:r>';
        }

        return $xml;
    }

    /**
     * Convert a LaTeX math expression into valid Word OMML inner elements (<m:f>, <m:sSup>, <m:rad>, <m:r>, etc.).
     */
    public function latexToOmml(string $expr): string
    {
        $normalized = $this->preNormalizeMathForOmml($expr);
        $chars = preg_split('//u', $normalized, -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($chars) || empty($chars)) {
            return $this->makeMathRunXml($expr);
        }

        $pos = 0;

        return $this->parseOmmlSequence($chars, $pos, count($chars), null);
    }

    private function preNormalizeMathForOmml(string $expr): string
    {
        $out = trim($expr);
        $out = str_replace(['\\left', '\\right'], '', $out);

        // Normalize parenthesized fractions like a/(n+1) or (a+b)/(c+d) into \frac{...}{...}
        $out = preg_replace('/(?<![:\/A-Za-z0-9])\(([^()\n]{1,40})\)\/\(([^()\n]{1,40})\)/', '\\frac{$1}{$2}', $out) ?? $out;
        $out = preg_replace('/(?<![:\/A-Za-z0-9])([A-Za-z0-9]+)\/\(([^()\n]{1,40})\)/', '\\frac{$1}{$2}', $out) ?? $out;
        $out = preg_replace('/(?<![:\/A-Za-z0-9])\(([^()\n]{1,40})\)\/([A-Za-z0-9]+)/', '\\frac{$1}{$2}', $out) ?? $out;

        // Normalize Unicode superscripts & parenthesized exponents x^(n+1) into braced LaTeX x^{n+1}
        $out = str_replace(["\u{00B9}", "\u{00B2}", "\u{00B3}"], ['^{1}', '^{2}', '^{3}'], $out);
        $out = preg_replace('/\^\s*\(([^()]+)\)/', '^{$1}', $out) ?? $out;
        $out = preg_replace('/\^\s*([A-Za-z0-9])/', '^{$1}', $out) ?? $out;
        $out = preg_replace('/_\s*([A-Za-z0-9])/', '_{$1}', $out) ?? $out;

        // Convert Greek & operator symbol commands to UTF-8 characters (keeping structural commands)
        return strtr($out, ModulAjarContentParser::latexSymbolMap());
    }

    /**
     * @param  array<int, string>  $chars
     */
    private function parseOmmlSequence(array $chars, int &$pos, int $len, ?string $stopChar): string
    {
        $out = '';
        $plainBuffer = '';

        $flushPlain = function () use (&$plainBuffer, &$out): void {
            if ($plainBuffer !== '') {
                $out .= $this->makeMathRunXml($plainBuffer);
                $plainBuffer = '';
            }
        };

        while ($pos < $len) {
            $ch = $chars[$pos];
            if ($stopChar !== null && $ch === $stopChar) {
                $pos++;
                break;
            }

            if ($ch === '\\' || $ch === '{') {
                $flushPlain();
                $out .= $this->parseOmmlAtomWithScripts($chars, $pos, $len);

                continue;
            }

            // Look ahead: if current single char has ^ or _ attached, parse as scripted atom
            $next = ($pos + 1 < $len) ? $chars[$pos + 1] : null;
            if ($next === '^' || $next === '_') {
                $flushPlain();
                $out .= $this->parseOmmlAtomWithScripts($chars, $pos, $len);

                continue;
            }

            $plainBuffer .= $ch;
            $pos++;
        }

        $flushPlain();

        return $out;
    }

    /**
     * @param  array<int, string>  $chars
     */
    private function parseOmmlAtomWithScripts(array $chars, int &$pos, int $len): string
    {
        $hasNary = false;
        $baseXml = $this->parseSingleOmmlAtom($chars, $pos, $len, $hasNary);

        if ($hasNary) {
            return $baseXml;
        }

        $subXml = null;
        $supXml = null;

        while ($pos < $len && ($chars[$pos] === '^' || $chars[$pos] === '_')) {
            $marker = $chars[$pos];
            $pos++;
            while ($pos < $len && ctype_space($chars[$pos])) {
                $pos++;
            }
            $scriptContent = $this->parseSingleOmmlAtom($chars, $pos, $len);
            if ($marker === '_') {
                $subXml = $scriptContent;
            } else {
                $supXml = $scriptContent;
            }
        }

        if ($subXml !== null && $supXml !== null) {
            return "<m:sSubSup><m:e>{$baseXml}</m:e><m:sub>{$subXml}</m:sub><m:sup>{$supXml}</m:sup></m:sSubSup>";
        }
        if ($supXml !== null) {
            return "<m:sSup><m:e>{$baseXml}</m:e><m:sup>{$supXml}</m:sup></m:sSup>";
        }
        if ($subXml !== null) {
            return "<m:sSub><m:e>{$baseXml}</m:e><m:sub>{$subXml}</m:sub></m:sSub>";
        }

        return $baseXml;
    }

    /**
     * @param  array<int, string>  $chars
     */
    private function parseSingleOmmlAtom(array $chars, int &$pos, int $len, bool &$isNary = false): string
    {
        if ($pos >= $len) {
            return '';
        }

        $ch = $chars[$pos];

        if ($ch === '{') {
            $pos++;

            return $this->parseOmmlSequence($chars, $pos, $len, '}');
        }

        if ($ch === '∫' || $ch === '∑' || $ch === '∏') {
            $sym = $chars[$pos++];
            if ($pos < $len && ($chars[$pos] === '_' || $chars[$pos] === '^')) {
                $isNary = true;
                $subXml = null;
                $supXml = null;
                while ($pos < $len && ($chars[$pos] === '_' || $chars[$pos] === '^')) {
                    $m = $chars[$pos++];
                    while ($pos < $len && ctype_space($chars[$pos])) {
                        $pos++;
                    }
                    $boundXml = $this->parseSingleOmmlAtom($chars, $pos, $len);
                    if ($m === '_') {
                        $subXml = $boundXml;
                    } else {
                        $supXml = $boundXml;
                    }
                }

                $subHide = $subXml === null ? '1' : '0';
                $supHide = $supXml === null ? '1' : '0';

                return '<m:nary><m:naryPr>'
                    ."<m:chr m:val=\"{$sym}\"/><m:limLoc m:val=\"subSup\"/>"
                    ."<m:subHide m:val=\"{$subHide}\"/><m:supHide m:val=\"{$supHide}\"/>"
                    .'</m:naryPr>'
                    .'<m:sub>'.($subXml ?? '').'</m:sub>'
                    .'<m:sup>'.($supXml ?? '').'</m:sup>'
                    .'<m:e>'.$this->makeMathRunXml(' ').'</m:e>'
                    .'</m:nary>';
            }

            return $this->makeMathRunXml($sym);
        }

        if ($ch === '\\') {
            $pos++;
            $cmd = '';
            while ($pos < $len && ctype_alpha($chars[$pos])) {
                $cmd .= $chars[$pos];
                $pos++;
            }

            while ($pos < $len && $chars[$pos] === ' ') {
                $pos++;
            }

            if ($cmd === 'frac' || $cmd === 'dfrac') {
                $numXml = ($pos < $len && $chars[$pos] === '{') ? $this->readBraceOmml($chars, $pos, $len) : $this->makeMathRunXml('1');
                while ($pos < $len && ctype_space($chars[$pos])) {
                    $pos++;
                }
                $denXml = ($pos < $len && $chars[$pos] === '{') ? $this->readBraceOmml($chars, $pos, $len) : $this->makeMathRunXml('1');

                return '<m:f><m:fPr><m:type m:val="bar"/></m:fPr>'
                    ."<m:num>{$numXml}</m:num><m:den>{$denXml}</m:den></m:f>";
            }

            if ($cmd === 'sqrt') {
                $degXml = null;
                if ($pos < $len && $chars[$pos] === '[') {
                    $pos++;
                    $degXml = $this->parseOmmlSequence($chars, $pos, $len, ']');
                    while ($pos < $len && ctype_space($chars[$pos])) {
                        $pos++;
                    }
                }
                $innerXml = ($pos < $len && $chars[$pos] === '{')
                    ? $this->readBraceOmml($chars, $pos, $len)
                    : $this->makeMathRunXml('');

                if ($degXml !== null) {
                    return "<m:rad><m:deg>{$degXml}</m:deg><m:e>{$innerXml}</m:e></m:rad>";
                }

                return '<m:rad><m:radPr><m:degHide m:val="1"/></m:radPr><m:deg/><m:e>'.$innerXml.'</m:e></m:rad>';
            }

            if ($cmd === 'overline') {
                $innerXml = ($pos < $len && $chars[$pos] === '{') ? $this->readBraceOmml($chars, $pos, $len) : $this->makeMathRunXml('');

                return "<m:bar><m:barPr><m:pos m:val=\"top\"/></m:barPr><m:e>{$innerXml}</m:e></m:bar>";
            }

            if (in_array($cmd, ['text', 'mathrm', 'textbf', 'mathbf'], true)) {
                $txt = ($pos < $len && $chars[$pos] === '{') ? $this->readBracePlainText($chars, $pos, $len) : '';

                return $this->makeMathRunXml($txt);
            }

            if (in_array($cmd, ['int', 'sum', 'prod'], true)) {
                $sym = match ($cmd) {
                    'sum' => '∑',
                    'prod' => '∏',
                    default => '∫',
                };

                if ($pos < $len && ($chars[$pos] === '_' || $chars[$pos] === '^')) {
                    $isNary = true;
                    $subXml = null;
                    $supXml = null;
                    while ($pos < $len && ($chars[$pos] === '_' || $chars[$pos] === '^')) {
                        $m = $chars[$pos++];
                        $boundXml = $this->parseSingleOmmlAtom($chars, $pos, $len);
                        if ($m === '_') {
                            $subXml = $boundXml;
                        } else {
                            $supXml = $boundXml;
                        }
                    }

                    $subHide = $subXml === null ? '1' : '0';
                    $supHide = $supXml === null ? '1' : '0';

                    return '<m:nary><m:naryPr>'
                        ."<m:chr m:val=\"{$sym}\"/><m:limLoc m:val=\"subSup\"/>"
                        ."<m:subHide m:val=\"{$subHide}\"/><m:supHide m:val=\"{$supHide}\"/>"
                        .'</m:naryPr>'
                        .'<m:sub>'.($subXml ?? '').'</m:sub>'
                        .'<m:sup>'.($supXml ?? '').'</m:sup>'
                        .'<m:e>'.$this->makeMathRunXml(' ').'</m:e>'
                        .'</m:nary>';
                }

                return $this->makeMathRunXml($sym);
            }

            if ($cmd !== '') {
                return $this->makeMathRunXml($cmd);
            }

            // Escaped symbol such as \%
            if ($pos < $len) {
                return $this->makeMathRunXml($chars[$pos++]);
            }

            return '';
        }

        $pos++;

        return $this->makeMathRunXml($ch);
    }

    /**
     * @param  array<int, string>  $chars
     */
    private function readBraceOmml(array $chars, int &$pos, int $len): string
    {
        if ($pos >= $len || $chars[$pos] !== '{') {
            return '';
        }
        $pos++;

        return $this->parseOmmlSequence($chars, $pos, $len, '}');
    }

    /**
     * @param  array<int, string>  $chars
     */
    private function readBracePlainText(array $chars, int &$pos, int $len): string
    {
        if ($pos >= $len || $chars[$pos] !== '{') {
            return '';
        }
        $pos++;
        $depth = 1;
        $buf = '';
        while ($pos < $len && $depth > 0) {
            $ch = $chars[$pos++];
            if ($ch === '{') {
                $depth++;
            } elseif ($ch === '}') {
                $depth--;
                if ($depth === 0) {
                    break;
                }
            }
            $buf .= $ch;
        }

        return $buf;
    }

    private function makeMathRunXml(string $text): string
    {
        if ($text === '') {
            return '';
        }

        return '<m:r>'
            .'<w:rPr><w:rFonts w:ascii="Cambria Math" w:hAnsi="Cambria Math" w:cs="Cambria Math"/></w:rPr>'
            .'<m:t xml:space="preserve">'.$this->xmlEscape($text).'</m:t>'
            .'</m:r>';
    }

    private function makeBordersXml(string $colorHex, int $sizeEighthsPt): string
    {
        return '<w:tblBorders>'
            ."<w:top w:val=\"single\" w:sz=\"{$sizeEighthsPt}\" w:space=\"0\" w:color=\"{$colorHex}\"/>"
            ."<w:left w:val=\"single\" w:sz=\"{$sizeEighthsPt}\" w:space=\"0\" w:color=\"{$colorHex}\"/>"
            ."<w:bottom w:val=\"single\" w:sz=\"{$sizeEighthsPt}\" w:space=\"0\" w:color=\"{$colorHex}\"/>"
            ."<w:right w:val=\"single\" w:sz=\"{$sizeEighthsPt}\" w:space=\"0\" w:color=\"{$colorHex}\"/>"
            ."<w:insideH w:val=\"single\" w:sz=\"{$sizeEighthsPt}\" w:space=\"0\" w:color=\"{$colorHex}\"/>"
            ."<w:insideV w:val=\"single\" w:sz=\"{$sizeEighthsPt}\" w:space=\"0\" w:color=\"{$colorHex}\"/>"
            .'</w:tblBorders>';
    }

    private function xmlEscape(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function buildContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Default Extension="jpg" ContentType="image/jpeg"/>'
            .'<Default Extension="jpeg" ContentType="image/jpeg"/>'
            .'<Default Extension="png" ContentType="image/png"/>'
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            .'<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            .'</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'</Relationships>';
    }

    private function buildDocumentRelsXml(): string
    {
        $imageRels = '';
        foreach ($this->embeddedImages as $img) {
            $imageRels .= '<Relationship Id="'.$img['rId'].'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/'.$img['filename'].'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .$imageRels
            .'</Relationships>';
    }

    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:styles xmlns:w="'.self::W_NS.'">'
            .'<w:docDefaults><w:rPrDefault><w:rPr>'
            .'<w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/>'
            .'<w:sz w:val="22"/><w:szCs w:val="22"/><w:color w:val="0F172A"/>'
            .'</w:rPr></w:rPrDefault></w:docDefaults>'
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal">'
            .'<w:name w:val="Normal"/><w:qFormat/>'
            .'</w:style>'
            .'</w:styles>';
    }
}

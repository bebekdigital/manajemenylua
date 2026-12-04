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

        $sections = [
            ['Capaian Pembelajaran (CP)', $plan['capaian_pembelajaran'] ?? ''],
            ['Tujuan Pembelajaran (TP)', $plan['tujuan_pembelajaran'] ?? ''],
            ['Profil Pelajar & Nilai Keislaman', $plan['profil_pelajar'] ?? ''],
            ['Pemahaman Bermakna', $plan['pemahaman_bermakna'] ?? ''],
            ['Pertanyaan Pemantik', $plan['pertanyaan_pemantik'] ?? ''],
            ['Sarana & Prasarana', $plan['sarana_prasarana'] ?? ''],
            ['Kegiatan Pendahuluan', $plan['kegiatan_pendahuluan'] ?? ''],
            ['Kegiatan Inti', $plan['kegiatan_inti'] ?? ''],
            ['Kegiatan Penutup', $plan['kegiatan_penutup'] ?? ''],
            ['Asesmen & Penilaian', $plan['asesmen'] ?? ''],
            ['LKPD Ringkas', $plan['lkpd_ringkas'] ?? ''],
            ['Refleksi Guru', $plan['refleksi_guru'] ?? ''],
        ];

        foreach ($sections as [$title, $content]) {
            $body = trim((string) $content);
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
        $lines = $pdf->wrapText($body, self::CONTENT_WIDTH - 6.0, 'F1', 10.0);

        // Start on a new page if the heading + first 2 lines cannot fit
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

        $pdf->setTextColor(15, 23, 42);
        foreach ($lines as $line) {
            if ($y > self::PAGE_BOTTOM_Y) {
                $pdf->addPage();
                $y = 18.0;
                $pdf->setTextColor(15, 23, 42);
            }

            if ($line !== '') {
                $pdf->textAligned(self::MARGIN_X + 3.0, $y, self::CONTENT_WIDTH - 6.0, $line, 'F1', 10.0, 'L');
            }
            $y += self::LINE_HEIGHT;
        }

        return $y + 3.5;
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

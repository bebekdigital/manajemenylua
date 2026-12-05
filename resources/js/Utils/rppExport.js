import { escapeHtml, renderRichSectionHtml } from './modulRichText';

export function buildRppHtmlDocument(plan, activeAcademicYear = null, options = {}) {
    const mathMode = options.mathMode === 'katex' ? 'katex' : 'word';
    const tahunAjaran = activeAcademicYear
        ? `${activeAcademicYear.name} (${activeAcademicYear.semester})`
        : '-';

    const sectionRows = [
        ['Capaian Pembelajaran (CP)', plan.capaian_pembelajaran],
        ['Tujuan Pembelajaran (TP)', plan.tujuan_pembelajaran],
        ['Profil Pelajar & Nilai Keislaman', plan.profil_pelajar],
        ['Pemahaman Bermakna', plan.pemahaman_bermakna],
        ['Pertanyaan Pemantik', plan.pertanyaan_pemantik],
        ['Sarana & Prasarana', plan.sarana_prasarana],
        ['Kegiatan Pendahuluan', plan.kegiatan_pendahuluan],
        ['Kegiatan Inti', plan.kegiatan_inti],
        ['Kegiatan Penutup', plan.kegiatan_penutup],
        ['Asesmen & Penilaian', plan.asesmen],
        ['LKPD Ringkas', plan.lkpd_ringkas],
        ['Refleksi Guru', plan.refleksi_guru],
    ];

    const bodySections = sectionRows
        .filter(([, content]) => String(content ?? '').trim() !== '')
        .map(
            ([label, content]) => `
            <div class="section-block">
                <div class="section-title">${escapeHtml(label)}</div>
                <div class="section-body">${renderRichSectionHtml(content, { mathMode })}</div>
            </div>`
        )
        .join('');

    const headStyles = Array.isArray(options.extraStyles) ? options.extraStyles.join('\n') : '';

    return `<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <title>Modul Ajar - ${escapeHtml(plan.mapel)} (${escapeHtml(plan.kelas)})</title>
    ${headStyles}
    <style>
        @page { size: A4; margin: 16mm 18mm; }
        body {
            font-family: 'Times New Roman', Georgia, serif;
            color: #0f172a;
            font-size: 11.5pt;
            line-height: 1.5;
            margin: 0;
            padding: 20px;
        }
        .kop {
            text-align: center;
            border-bottom: 3px double #064e3b;
            padding-bottom: 10px;
            margin-bottom: 16px;
        }
        .kop-org {
            font-size: 10.5pt;
            font-weight: bold;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            color: #064e3b;
        }
        .kop-unit {
            font-size: 13.5pt;
            font-weight: bold;
            margin-top: 2px;
        }
        .kop-doc {
            font-size: 12pt;
            font-weight: bold;
            margin-top: 6px;
            text-decoration: underline;
        }
        table.meta {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
            font-size: 10.5pt;
        }
        table.meta td {
            border: 1px solid #cbd5e1;
            padding: 6px 9px;
            vertical-align: top;
        }
        table.meta td.lbl {
            width: 22%;
            font-weight: bold;
            background-color: #f8fafc;
        }
        table.meta td.val {
            width: 28%;
        }
        .section-block {
            margin-bottom: 12px;
            page-break-inside: avoid;
        }
        .section-title {
            font-weight: bold;
            background-color: #ecfdf5;
            border-left: 4px solid #065f46;
            padding: 5px 10px;
            margin-bottom: 5px;
            font-size: 11pt;
        }
        .section-body {
            padding: 2px 10px 4px 14px;
        }
        .section-body .modul-line {
            margin: 2px 0;
        }
        .section-body .modul-spacer {
            height: 5px;
        }
        .section-body .modul-subheading {
            font-weight: bold;
            color: #064e3b;
            margin: 7px 0 3px;
        }
        .section-body .modul-list {
            list-style: disc;
            margin: 4px 0 6px;
            padding-left: 20px;
        }
        .section-body .modul-list li {
            margin: 2px 0;
        }
        .section-body .modul-table-wrap {
            margin: 7px 0;
        }
        .section-body table.modul-table {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0;
            font-size: 10pt;
        }
        .section-body table.modul-table th,
        .section-body table.modul-table td {
            border: 1px solid #94a3b8;
            padding: 5px 7px;
            vertical-align: top;
        }
        .section-body table.modul-table thead th {
            background-color: #ecfdf5;
            color: #064e3b;
            font-weight: bold;
        }
        .section-body .katex-display {
            margin: 6px 0;
        }
        .section-body .modul-image-block {
            margin: 10px auto;
            text-align: center;
            page-break-inside: avoid;
        }
        .section-body .modul-image {
            max-width: 120mm;
            max-height: 75mm;
            object-fit: contain;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
        }
        .section-body .modul-image-caption {
            margin-top: 4px;
            font-size: 9.5pt;
            font-style: italic;
            color: #475569;
        }
        table.ttd {
            width: 100%;
            border-collapse: collapse;
            margin-top: 28px;
            page-break-inside: avoid;
        }
        table.ttd td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 8px;
        }
        .ttd-space {
            height: 64px;
        }
        @media print {
            body { padding: 0; }
        }
    </style>
</head>
<body>
    <div class="kop">
        <div class="kop-org">Yayasan Li Ulil Albab Karanganyar</div>
        <div class="kop-unit">${escapeHtml(plan.unit || 'Satuan Pendidikan')}</div>
        <div class="kop-doc">MODUL AJAR KURIKULUM MERDEKA</div>
    </div>

    <table class="meta">
        <tr>
            <td class="lbl">Mata Pelajaran</td>
            <td class="val">${escapeHtml(plan.mapel)}</td>
            <td class="lbl">Tahun Ajaran</td>
            <td class="val">${escapeHtml(tahunAjaran)}</td>
        </tr>
        <tr>
            <td class="lbl">Kelas / Fase</td>
            <td class="val">${escapeHtml(plan.kelas)}${plan.fase ? ` (${escapeHtml(plan.fase)})` : ''}</td>
            <td class="lbl">Alokasi Waktu</td>
            <td class="val">${escapeHtml(plan.alokasi_waktu)}</td>
        </tr>
        <tr>
            <td class="lbl">Topik / Materi</td>
            <td class="val">${escapeHtml(plan.topik_materi)}</td>
            <td class="lbl">Model Pembelajaran</td>
            <td class="val">${escapeHtml(plan.model_pembelajaran || '-')}</td>
        </tr>
        <tr>
            <td class="lbl">Penyusun</td>
            <td class="val" colspan="3">${escapeHtml(plan.guru_name || '-')}</td>
        </tr>
    </table>

    ${bodySections}

    <table class="ttd">
        <tr>
            <td>
                Mengetahui,<br/>Kepala ${escapeHtml(plan.unit || 'Sekolah')}
                <div class="ttd-space"></div>
                <strong>(...........................................)</strong>
            </td>
            <td>
                Karanganyar, ..............................<br/>Guru Mata Pelajaran
                <div class="ttd-space"></div>
                <strong>${escapeHtml(plan.guru_name || '(...........................................)')}</strong>
            </td>
        </tr>
    </table>
</body>
</html>`;
}

function buildSafeFilenameSlug(plan) {
    return `${plan.mapel || 'Modul_Ajar'}_${plan.kelas || ''}_${plan.topik_materi || ''}`
        .replace(/[^a-zA-Z0-9_-]+/g, '_')
        .replace(/^_+|_+$/g, '')
        .slice(0, 80);
}

export function downloadRppAsWord(plan, activeAcademicYear = null) {
    const html = buildRppHtmlDocument(plan, activeAcademicYear, { mathMode: 'word' });
    const wordHtml = `<html xmlns:o='urn:schemas-microsoft-com:office:office' xmlns:w='urn:schemas-microsoft-com:office:word' xmlns='http://www.w3.org/TR/REC-html40'>${html.replace(/^<!DOCTYPE html>\s*<html[^>]*>/i, '')}`;
    const blob = new Blob(['\ufeff', wordHtml], { type: 'application/msword' });
    const url = URL.createObjectURL(blob);
    const safeName = buildSafeFilenameSlug(plan);

    const a = document.createElement('a');
    a.href = url;
    a.download = `Modul_Ajar_${safeName || 'Dokumen'}.doc`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

async function downloadBinaryExport(endpoint, acceptMime, extension, errorMessage, plan, headers = {}) {
    const response = await fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            ...headers,
            Accept: acceptMime,
        },
        body: JSON.stringify({
            unit: plan.unit || '',
            kelas: plan.kelas || '',
            fase: plan.fase || '',
            mapel: plan.mapel || '',
            topik_materi: plan.topik_materi || '',
            alokasi_waktu: plan.alokasi_waktu || '',
            model_pembelajaran: plan.model_pembelajaran || '',
            guru_name: plan.guru_name || '',
            capaian_pembelajaran: plan.capaian_pembelajaran || '',
            tujuan_pembelajaran: plan.tujuan_pembelajaran || '',
            profil_pelajar: plan.profil_pelajar || '',
            sarana_prasarana: plan.sarana_prasarana || '',
            pemahaman_bermakna: plan.pemahaman_bermakna || '',
            pertanyaan_pemantik: plan.pertanyaan_pemantik || '',
            kegiatan_pendahuluan: plan.kegiatan_pendahuluan || '',
            kegiatan_inti: plan.kegiatan_inti || '',
            kegiatan_penutup: plan.kegiatan_penutup || '',
            asesmen: plan.asesmen || '',
            lkpd_ringkas: plan.lkpd_ringkas || '',
            refleksi_guru: plan.refleksi_guru || '',
        }),
    });

    if (!response.ok) {
        throw new Error(errorMessage);
    }

    const blob = await response.blob();
    const url = URL.createObjectURL(blob);
    const safeName = buildSafeFilenameSlug(plan);

    const a = document.createElement('a');
    a.href = url;
    a.download = `Modul_Ajar_${safeName || 'Dokumen'}.${extension}`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export async function downloadModulAjarAsDocx(plan, headers = {}) {
    return downloadBinaryExport(
        '/pembelajaran/perangkat/rpp/docx',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'docx',
        'Gagal membuat file Word (.docx) Modul Ajar.',
        plan,
        headers
    );
}

export async function downloadModulAjarAsPdf(plan, headers = {}) {
    return downloadBinaryExport(
        '/pembelajaran/perangkat/rpp/pdf',
        'application/pdf',
        'pdf',
        'Gagal membuat file PDF Modul Ajar.',
        plan,
        headers
    );
}

function collectKaTeXHeadStyles() {
    const tags = [];
    if (typeof document === 'undefined') {
        return tags;
    }

    document.querySelectorAll('link[rel="stylesheet"]').forEach((el) => {
        if (el.href) {
            tags.push(`<link rel="stylesheet" href="${escapeHtml(el.href)}" />`);
        }
    });

    // Support Vite dev server inline KaTeX stylesheet
    document.querySelectorAll('style').forEach((el) => {
        const devId = el.getAttribute('data-vite-dev-id') || '';
        if (devId.toLowerCase().includes('katex') || el.textContent?.includes('.katex{')) {
            tags.push(`<style>${el.textContent}</style>`);
        }
    });

    return tags;
}

export function openRppPrintWindow(plan, activeAcademicYear = null) {
    const html = buildRppHtmlDocument(plan, activeAcademicYear, {
        mathMode: 'katex',
        extraStyles: collectKaTeXHeadStyles(),
    });
    const win = window.open('', '_blank', 'width=900,height=750');
    if (!win) {
        return false;
    }
    win.document.open();
    win.document.write(html);
    win.document.close();
    win.focus();

    let printed = false;
    const triggerPrint = () => {
        if (printed || win.closed) return;
        printed = true;
        win.print();
    };

    win.addEventListener('load', () => {
        const fontWait = (win.document.fonts && typeof win.document.fonts.ready?.then === 'function')
            ? win.document.fonts.ready.catch(() => {})
            : Promise.resolve();

        const imgs = Array.from(win.document.images || []);
        const imgWait = Promise.all(imgs.map((img) => {
            if (img.complete) return Promise.resolve();
            return new Promise((resolve) => {
                img.addEventListener('load', resolve, { once: true });
                img.addEventListener('error', resolve, { once: true });
            });
        }));

        Promise.all([fontWait, imgWait]).then(() => setTimeout(triggerPrint, 120));
    });

    setTimeout(triggerPrint, 1800);
    return true;
}

/**
 * Helper functions untuk fitur Kepegawaian (Staff Detail & Tabs)
 */

export function formatTanggalIndo(dateStr) {
    if (!dateStr) return '-';
    try {
        const d = new Date(dateStr);
        if (isNaN(d.getTime())) return dateStr;
        return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
    } catch {
        return dateStr;
    }
}

export function formatDateTimeIndo(dateTimeStr) {
    if (!dateTimeStr) return '-';
    try {
        const d = new Date(dateTimeStr);
        if (isNaN(d.getTime())) return dateTimeStr;
        const datePart = d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
        const timePart = d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }).replace('.', ':');
        return `${datePart} ${timePart}`;
    } catch {
        return dateTimeStr;
    }
}

export function hitungUsia(tanggalLahir, ttlString = '') {
    if (tanggalLahir) {
        const birthDate = new Date(tanggalLahir);
        if (!isNaN(birthDate.getTime())) {
            const today = new Date();
            let age = today.getFullYear() - birthDate.getFullYear();
            const m = today.getMonth() - birthDate.getMonth();
            if (m < 0 || (m === 0 && today.getDate() < birthDate.getDate())) {
                age--;
            }
            return age >= 0 ? `${age} Tahun` : '-';
        }
    }

    if (ttlString) {
        const indonesianMonths = {
            januari: 0, februari: 1, maret: 2, april: 3, mei: 4, juni: 5,
            juli: 6, agustus: 7, september: 8, oktober: 9, november: 10, desember: 11
        };
        const match = ttlString.match(/(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})/);
        if (match) {
            const day = parseInt(match[1]);
            const monthName = match[2].toLowerCase();
            const year = parseInt(match[3]);
            if (indonesianMonths[monthName] !== undefined) {
                const birthDate = new Date(year, indonesianMonths[monthName], day);
                const today = new Date();
                let age = today.getFullYear() - birthDate.getFullYear();
                const m = today.getMonth() - birthDate.getMonth();
                if (m < 0 || (m === 0 && today.getDate() < birthDate.getDate())) {
                    age--;
                }
                return age >= 0 ? `${age} Tahun` : '-';
            }
        }

        const numMatch = ttlString.match(/(\d{1,2})[-/](\d{1,2})[-/](\d{4})/);
        if (numMatch) {
            const day = parseInt(numMatch[1]);
            const month = parseInt(numMatch[2]) - 1;
            const year = parseInt(numMatch[3]);
            const birthDate = new Date(year, month, day);
            if (!isNaN(birthDate.getTime())) {
                const today = new Date();
                let age = today.getFullYear() - birthDate.getFullYear();
                const m = today.getMonth() - birthDate.getMonth();
                if (m < 0 || (m === 0 && today.getDate() < birthDate.getDate())) {
                    age--;
                }
                return age >= 0 ? `${age} Tahun` : '-';
            }
        }
    }

    return '-';
}

export function hitungMasaKerja(tmtStr) {
    if (!tmtStr) return '-';
    const start = new Date(tmtStr);
    if (isNaN(start.getTime())) return '-';

    const end = new Date();
    if (start > end) return '0 Tahun';

    let years = end.getFullYear() - start.getFullYear();
    let months = end.getMonth() - start.getMonth();
    let days = end.getDate() - start.getDate();

    if (days < 0) {
        months--;
    }
    if (months < 0) {
        years--;
        months += 12;
    }

    if (years <= 0 && months <= 0) {
        return 'Kurang dari 1 bulan';
    }

    const parts = [];
    if (years > 0) parts.push(`${years} Tahun`);
    if (months > 0) parts.push(`${months} Bulan`);
    return parts.join(' ');
}

function parseLocalDateOnly(dateStr) {
    if (!dateStr) return null;
    const str = String(dateStr).trim();
    const isoMatch = str.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (isoMatch) {
        return new Date(Number(isoMatch[1]), Number(isoMatch[2]) - 1, Number(isoMatch[3]), 0, 0, 0, 0);
    }
    const parsed = new Date(str);
    if (isNaN(parsed.getTime())) return null;
    return new Date(parsed.getFullYear(), parsed.getMonth(), parsed.getDate(), 0, 0, 0, 0);
}

/**
 * Hitung status masa berlaku berdasarkan TMT & TST terhadap hari ini.
 * Jika TST kosong -> aktif.
 * Jika TST diisi dan hari ini masih dalam rentang -> "Berakhir pada X tahun Y bulan Z hari".
 */
export function getTstStatusMeta(tmtStr, tstStr, activeLabel = 'Aktif Berlaku') {
    if (!tstStr) {
        return {
            state: 'active',
            label: activeLabel,
        };
    }

    const tstDate = parseLocalDateOnly(tstStr);
    if (!tstDate) {
        return {
            state: 'active',
            label: activeLabel,
        };
    }

    const now = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate(), 0, 0, 0, 0);
    const tmtDate = parseLocalDateOnly(tmtStr);

    if (tstDate < today) {
        return {
            state: 'ended',
            label: 'Selesai',
        };
    }

    if (tmtDate && today < tmtDate) {
        return {
            state: 'upcoming',
            label: 'Belum Berlaku',
        };
    }

    let years = tstDate.getFullYear() - today.getFullYear();
    let months = tstDate.getMonth() - today.getMonth();
    if (months < 0) {
        years--;
        months += 12;
    }

    const buildTarget = (base, addY, addM) => {
        const totalMonths = base.getMonth() + addM;
        const targetY = base.getFullYear() + addY + Math.floor(totalMonths / 12);
        const targetM = totalMonths % 12;
        const maxD = new Date(targetY, targetM + 1, 0).getDate();
        return new Date(targetY, targetM, Math.min(base.getDate(), maxD), 0, 0, 0, 0);
    };

    let anchor = buildTarget(today, years, months);
    if (anchor > tstDate) {
        months--;
        if (months < 0) {
            years--;
            months += 12;
        }
        anchor = buildTarget(today, years, months);
    }

    const msPerDay = 24 * 60 * 60 * 1000;
    const days = Math.max(0, Math.round((tstDate.getTime() - anchor.getTime()) / msPerDay));

    return {
        state: 'expiring',
        label: `Berakhir pada ${years} tahun ${months} bulan ${days} hari`,
    };
}

export function getJenjangBadgeClass(jenjang) {
    if (!jenjang) return 'bg-slate-100 text-slate-600 border border-slate-200';
    const j = jenjang.toUpperCase();
    if (j.startsWith('GTY')) {
        return 'bg-emerald-50 text-emerald-800 border border-emerald-200 font-semibold';
    }
    if (j.startsWith('GTT')) {
        return 'bg-teal-50 text-teal-800 border border-teal-200 font-semibold';
    }
    if (j.startsWith('PTY')) {
        return 'bg-indigo-50 text-indigo-800 border border-indigo-200 font-semibold';
    }
    if (j.startsWith('PTT')) {
        return 'bg-amber-50 text-amber-800 border border-amber-200 font-semibold';
    }
    return 'bg-slate-100 text-slate-700 border border-slate-200 font-medium';
}

export function getInitials(name) {
    if (!name) return '??';
    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map(w => w[0]?.toUpperCase() || '')
        .join('');
}

export function getAvatarStyle(emp) {
    if (emp?.jk === 'L') {
        return 'bg-blue-50 text-blue-800 border-blue-200/80';
    }
    return 'bg-rose-50 text-rose-800 border-rose-200/80';
}

export function getAlamatDomisili(e) {
    if (!e) return '-';
    return [e.jalan_domisili, e.rt_rw_domisili, e.dusun_domisili, e.desa_domisili, e.kecamatan_domisili, e.kab_domisili, e.provinsi_domisili]
        .filter(Boolean).join(', ') || '-';
}

export function getAlamatTinggal(e) {
    if (!e) return '-';
    return [e.jalan_tinggal, e.rt_rw_tinggal, e.dusun_tinggal, e.desa_tinggal, e.kecamatan_tinggal, e.kabupaten_tinggal, e.provinsi_tinggal]
        .filter(Boolean).join(', ') || '-';
}

export function getStatusStyle(status) {
    const s = (status || 'Aktif').toLowerCase();
    if (s === 'aktif') {
        return {
            wrapper: 'bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold',
            dot: 'bg-emerald-600',
        };
    }
    if (s === 'pensiun') {
        return {
            wrapper: 'bg-amber-50 text-amber-800 border border-amber-200 font-bold',
            dot: 'bg-amber-500',
        };
    }
    return {
        wrapper: 'bg-rose-50 text-rose-700 border border-rose-200 font-bold',
        dot: 'bg-rose-600',
    };
}

export const EMPLOYEE_SKILL_GROUPS = [
    {
        group: 'Digital, AI & Media',
        items: [
            'Pemanfaatan AI & Otomasi Kerja',
            'Digital Marketing',
            'Desain Grafis',
            'Fotografi & Videografi',
            'Editing Video & Medsos',
            'Olah Data / Spreadsheet',
            'Troubleshooting IT & Jaringan',
        ],
    },
    {
        group: 'Acara, Panggung & Hiburan',
        items: [
            'MC / Pembawa Acara',
            'Ice Breaking & Dinamika Kelompok',
            'Musik, Vokal & Hadroh / Nasyid',
            'Operator Sound',
            'Operator Presentasi',
            'Live Streaming',
            'Event Organizer (EO)',
        ],
    },
    {
        group: 'Komunikasi, Humas & Marketing',
        items: [
            'Public Speaking & Presentasi',
            'Marketing Lapangan',
            'Humas & Kemitraan',
            'Customer Service',
            'Mediasi & Pendampingan Komunikasi',
        ],
    },
    {
        group: 'Administrasi & Keuangan',
        items: [
            'Persuratan & Pengarsipan',
            'Pembukuan & Keuangan',
            'Penyusunan Proposal & LPJ',
            'Inventaris & Pengadaan Barang',
        ],
    },
    {
        group: 'Kesehatan & Keselamatan',
        items: [
            'P3K & Tanggap Darurat',
            'Keamanan & Ketertiban',
            'Mitigasi Risiko & Evakuasi',
        ],
    },
    {
        group: 'Sarpras & Operasional',
        items: [
            'Memasak & Pengelolaan Konsumsi',
            'Kelistrikan & Perbaikan Ringan',
            'Pertukangan & Perawatan Gedung',
            'Dekorasi & Tata Ruang',
            'Mengemudi / Driver',
        ],
    },
    {
        group: 'Manajerial & Kepemimpinan',
        items: [
            'Kepemimpinan',
            'Manajemen Tim',
            'Perencanaan & Evaluasi Program',
            'Problem Solving',
            'Coaching & Mentoring',
            'Manajemen Proyek',
            'Manajemen Risiko',
        ],
    },
    {
        group: 'Lainnya',
        items: ['Lainnya'],
    },
];

const SKILL_LOOKUP = (() => {
    const map = new Map();
    for (const grp of EMPLOYEE_SKILL_GROUPS) {
        for (const item of grp.items) {
            map.set(item.toLowerCase(), { name: item, group: grp.group });
        }
    }
    return map;
})();

export function parseEmployeeSkills(rawSkill) {
    const text = String(rawSkill ?? '').trim();
    if (!text) return [];

    let tokens;
    if (text.includes(';') || /\r?\n/.test(text)) {
        tokens = text.split(/[;\r\n]+/).map((s) => s.trim()).filter(Boolean);
    } else {
        const prefixCandidate = text.includes(': ') ? text.slice(0, text.indexOf(': ')).trim() : text;
        if (SKILL_LOOKUP.has(prefixCandidate.toLowerCase())) {
            tokens = [text];
        } else {
            tokens = text.split(',').map((s) => s.trim()).filter(Boolean);
        }
    }

    return tokens.map((token, idx) => {
        let base = token;
        let detail = '';

        const colonIdx = token.indexOf(': ');
        if (colonIdx !== -1) {
            base = token.slice(0, colonIdx).trim();
            detail = token.slice(colonIdx + 2).trim();
        }

        const matched = SKILL_LOOKUP.get(base.toLowerCase());
        if (matched) {
            return {
                uid: `${idx}-${matched.name}`,
                name: matched.name,
                group: matched.group,
                detail,
            };
        }

        return {
            uid: `${idx}-lainnya`,
            name: 'Lainnya',
            group: 'Lainnya',
            detail: detail ? `${base} — ${detail}` : base,
        };
    });
}

export function serializeEmployeeSkills(entries) {
    if (!Array.isArray(entries) || entries.length === 0) return '';

    return entries
        .map((entry) => {
            const name = String(entry?.name ?? '').trim();
            if (!name) return '';
            const cleanDetail = String(entry?.detail ?? '')
                .replace(/[;\r\n]+/g, ', ')
                .replace(/\s+/g, ' ')
                .trim();
            return cleanDetail ? `${name}: ${cleanDetail}` : name;
        })
        .filter(Boolean)
        .join('; ');
}


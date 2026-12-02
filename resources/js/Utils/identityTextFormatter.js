/**
 * Format data teks pada Lembar 3. Identitas Siswa menjadi Kapital di Setiap Kata (Title Case)
 * dengan pengecualian singkatan sekolah dasar/menengah (SDIT, SDN, MI, MIM, MIN, dll.),
 * singkatan resmi alamat/pekerjaan, angka Romawi, serta gelar akademik.
 */

const UPPERCASE_ACRONYMS = new Set([
    // Singkatan SD / Sederajat & Pendidikan
    'SD', 'SDN', 'SDI', 'SDIT', 'SDS', 'SDK', 'SDP', 'SDM', 'SDU', 'SDLB', 'SDTQ', 'SDITQ',
    'MI', 'MIN', 'MIS', 'MIM', 'MIT', 'MIQ', 'MITQ', 'MILB', 'MIMA',
    'TK', 'TKN', 'TKS', 'TKIT', 'RA', 'BA', 'TA', 'KB', 'PAUD', 'PKBM', 'TPA', 'TPQ', 'MDT', 'MDTA', 'DTA',
    'SMP', 'SMPN', 'SMPI', 'SMPIT', 'SMPS', 'SMPK', 'SMPTQ', 'SMPLB',
    'MTS', 'MTSN', 'MTSS', 'MTSM',
    'SMA', 'SMAN', 'SMAI', 'SMAIT', 'SMAS', 'SMAK', 'SMALB',
    'MA', 'MAN', 'MAS', 'MAM', 'MAK',
    'SMK', 'SMKN', 'SMKI', 'SMKIT', 'SMKS',
    'SLB', 'SLBN', 'PPTQ', 'PP', 'PONPES', 'MBS', 'IBS',
    // Singkatan Alamat & Administrasi Umum
    'RT', 'RW', 'KM', 'DKI', 'DIY', 'NTB', 'NTT', 'SUMUT', 'SUMBAR', 'SUMSEL',
    'JABAR', 'JATENG', 'JATIM', 'KALBAR', 'KALTENG', 'KALSEL', 'KALTIM', 'KALTARA',
    'SULUT', 'SULTENG', 'SULSEL', 'SULTRA', 'GORONTALO', 'PAPUA',
    'RI', 'NKRI', 'KTP', 'KK', 'NIK', 'NIS', 'NISN', 'NIPD', 'NIP', 'NUPTK', 'NPSN',
    // Singkatan Pekerjaan / Profesi / Instansi
    'PNS', 'ASN', 'PPPK', 'P3K', 'TNI', 'POLRI', 'BUMN', 'BUMD', 'BUMS', 'KOP',
    'PT', 'CV', 'UD', 'PD', 'TB', 'IRT', 'PHL', 'TKI', 'TKW', 'IT', 'HRD', 'SDM',
    'BRI', 'BCA', 'BNI', 'BTN', 'BSI', 'BPD',
    'KH', 'KHM',
    // Angka Romawi
    'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII',
    'XIII', 'XIV', 'XV',
]);

const SPECIAL_CASE_TOKENS = {
    'mts': 'MTs',
    'mtsn': 'MTsN',
    'mtss': 'MTsS',
    's.pd': 'S.Pd',
    's.pd.': 'S.Pd.',
    's.pd.i': 'S.Pd.I',
    's.pd.i.': 'S.Pd.I.',
    'm.pd': 'M.Pd',
    'm.pd.': 'M.Pd.',
    'm.pd.i': 'M.Pd.I',
    'm.pd.i.': 'M.Pd.I.',
    's.ag': 'S.Ag',
    's.ag.': 'S.Ag.',
    'm.ag': 'M.Ag',
    'm.ag.': 'M.Ag.',
    's.kom': 'S.Kom',
    's.kom.': 'S.Kom.',
    'm.kom': 'M.Kom',
    'm.kom.': 'M.Kom.',
    's.e': 'S.E',
    's.e.': 'S.E.',
    's.h': 'S.H',
    's.h.': 'S.H.',
    'm.h': 'M.H',
    'm.h.': 'M.H.',
    's.t': 'S.T',
    's.t.': 'S.T.',
    'm.t': 'M.T',
    'm.t.': 'M.T.',
    's.si': 'S.Si',
    's.si.': 'S.Si.',
    'm.si': 'M.Si',
    'm.si.': 'M.Si.',
    's.sos': 'S.Sos',
    's.sos.': 'S.Sos.',
    's.psi': 'S.Psi',
    's.psi.': 'S.Psi.',
    's.kep': 'S.Kep',
    's.kep.': 'S.Kep.',
    's.km': 'S.KM',
    's.km.': 'S.KM.',
    's.ip': 'S.IP',
    's.ip.': 'S.IP.',
    's.hum': 'S.Hum',
    's.hum.': 'S.Hum.',
    'm.hum': 'M.Hum',
    'm.hum.': 'M.Hum.',
    'm.m': 'M.M',
    'm.m.': 'M.M.',
    'a.md': 'A.Md',
    'a.md.': 'A.Md.',
    'drs.': 'Drs.',
    'dra.': 'Dra.',
    'prof.': 'Prof.',
    'ir.': 'Ir.',
    'dr.': 'Dr.',
    'drg.': 'Drg.',
    'kh.': 'KH.',
    'hj.': 'Hj.',
    'h.': 'H.',
    'lc.': 'Lc.',
    'm.a.': 'M.A.',
    'm.a': 'M.A',
};

function formatSingleSubWord(rawWord) {
    if (!rawWord) return rawWord;

    // Pisahkan tanda baca pembuka & penutup (contoh: "(tujuh)", "rt:", "sdn,")
    const match = rawWord.match(/^([^A-Za-z0-9]*)(.*?)([^A-Za-z0-9]*)$/);
    if (!match) return rawWord;

    const [, prefix, core, suffix] = match;
    if (!core) return rawWord;

    const fullWithSuffix = (core + suffix).toLowerCase();
    if (SPECIAL_CASE_TOKENS[fullWithSuffix]) {
        return prefix + SPECIAL_CASE_TOKENS[fullWithSuffix];
    }

    const lowerCore = core.toLowerCase();
    if (SPECIAL_CASE_TOKENS[lowerCore]) {
        return prefix + SPECIAL_CASE_TOKENS[lowerCore] + suffix;
    }

    const upperCore = core.toUpperCase();
    if (UPPERCASE_ACRONYMS.has(upperCore)) {
        return prefix + upperCore + suffix;
    }

    // Jika diawali angka + 1-2 huruf kelas (misal "7a" -> "7A", "8b" -> "8B")
    if (/^\d+[a-zA-Z]{1,2}$/.test(core)) {
        return prefix + core.toUpperCase() + suffix;
    }

    // Jika ada titik di dalam token (inisial / singkatan seperti "a.b" atau "s.pd")
    if (core.includes('.')) {
        const dotParts = core.split('.').map((p) => {
            if (!p) return '';
            const up = p.toUpperCase();
            if (UPPERCASE_ACRONYMS.has(up)) return up;
            return p.charAt(0).toUpperCase() + p.slice(1).toLowerCase();
        });
        return prefix + dotParts.join('.') + suffix;
    }

    return prefix + core.charAt(0).toUpperCase() + core.slice(1).toLowerCase() + suffix;
}

function formatSlashAndHyphenToken(token) {
    if (!token) return token;

    // Tangani pemisah "/" (misal "rt/rw", "sd/mi", "02/viii")
    if (token.includes('/')) {
        return token
            .split('/')
            .map((part) => formatSlashAndHyphenToken(part))
            .join('/');
    }

    // Tangani pemisah "-" (misal "laki-laki" -> "Laki-laki", "al-ikhlas" -> "Al-Ikhlas")
    if (token.includes('-')) {
        const parts = token.split('-');
        if (parts.length === 2 && parts[0] && parts[1] && parts[0].toLowerCase() === parts[1].toLowerCase()) {
            return formatSingleSubWord(parts[0]) + '-' + parts[1].toLowerCase();
        }
        return parts.map((part) => formatSingleSubWord(part)).join('-');
    }

    return formatSingleSubWord(token);
}

/**
 * Format string menjadi Kapital di Setiap Kata, kecuali singkatan SD/MI/resmi.
 *
 * @param {string|number|null|undefined} value
 * @returns {string}
 */
export function formatIdentityTitleCase(value) {
    if (value === null || value === undefined) return '-';
    const str = String(value).trim();
    if (!str || str === '-') return str || '-';

    return str
        .split(/(\s+)/)
        .map((segment) => {
            if (/^\s+$/.test(segment)) return segment;
            return formatSlashAndHyphenToken(segment);
        })
        .join('');
}

const PERSON_UPPERCASE_TITLES = new Set([
    // Gelar Depan / Kehormatan / Profesi
    'H', 'HJ', 'KH', 'K.H', 'DR', 'DRS', 'DRA', 'PROF', 'IR', 'DRG', 'APT', 'NS', 'BD',
    'UST', 'TGH', 'LC', 'RM', 'R.M',
    'BRIGJEN', 'MAYJEN', 'LETJEN', 'JEND', 'KOL', 'LETKOL', 'MAYOR', 'KAPTEN',
    'AKBP', 'KOMBES', 'IPTU', 'AKP', 'AIPTU', 'AIPDA', 'BRIPKA', 'BRIGPOL',
    'SERMA', 'SERKA', 'SERTU', 'SERDA', 'PELTU', 'PELDA', 'KOPKA', 'KOPTU', 'KOPDA',
    // Gelar Akademik Belakang (tanpa titik maupun umum)
    'SE', 'SH', 'ST', 'SP', 'MM', 'MT', 'MH', 'ME', 'MP', 'MS',
    'SPD', 'SPDI', 'MPD', 'MPDI', 'SKOM', 'MKOM', 'SSOS', 'MSOS',
    'SAG', 'MAG', 'SSI', 'MSI', 'SPSI', 'MPSI', 'SKEP', 'SKM', 'MKM',
    'SIP', 'SHUM', 'MHUM', 'AMD', 'STP', 'SPT', 'SFARM', 'SKED', 'SSY',
    'AK', 'PHD', 'MSC', 'MBA',
]);

const DOTTED_DEGREE_REGEX = /^(?:[SMA]|PH|DR|A\.MD|D[1-4])\.[A-Z0-9]{1,4}(?:\.[A-Z0-9]{1,4})*\.?$/i;

function isHonorificPosthumous(core) {
    const lower = (core || '').toLowerCase();
    return lower === 'alm' || lower === 'almh';
}

function formatPersonWord(rawWord, forceDegreeUppercase = false) {
    if (!rawWord) return rawWord;

    const match = rawWord.match(/^([^A-Za-z0-9]*)(.*?)([^A-Za-z0-9]*)$/);
    if (!match) return rawWord;

    const [, prefix, core, suffix] = match;
    if (!core) return rawWord;

    if (isHonorificPosthumous(core)) {
        return prefix + core.charAt(0).toUpperCase() + core.slice(1).toLowerCase() + suffix;
    }

    const upperCore = core.toUpperCase();
    const hasTrailingDot = suffix.startsWith('.');

    if (forceDegreeUppercase) {
        return prefix + upperCore + suffix;
    }

    // Gelar depan 1 huruf "H." harus bertitik; gelar lain cocokkan dari tabel atau pola bertitik
    if (upperCore === 'H' && hasTrailingDot) {
        return prefix + upperCore + suffix;
    }

    if (upperCore !== 'H' && PERSON_UPPERCASE_TITLES.has(upperCore)) {
        return prefix + upperCore + suffix;
    }

    if (DOTTED_DEGREE_REGEX.test(core)) {
        return prefix + upperCore + suffix;
    }

    return formatSlashAndHyphenToken(rawWord);
}

/**
 * Format nama orang tua / wali menjadi Title Case untuk nama,
 * sementara seluruh gelar (depan & belakang) tetap dibuat KAPITAL SEMUA.
 *
 * @param {string|number|null|undefined} value
 * @returns {string}
 */
export function formatIdentityPersonName(value) {
    if (value === null || value === undefined) return '-';
    const str = String(value).trim();
    if (!str || str === '-') return str || '-';

    const commaIndex = str.indexOf(',');
    const mainPart = commaIndex >= 0 ? str.slice(0, commaIndex) : str;
    const suffixPart = commaIndex >= 0 ? str.slice(commaIndex) : '';

    const formattedMain = mainPart
        .split(/(\s+)/)
        .map((segment) => {
            if (/^\s+$/.test(segment)) return segment;
            return formatPersonWord(segment, false);
        })
        .join('');

    if (!suffixPart) {
        return formattedMain;
    }

    const formattedSuffix = suffixPart
        .split(/(\s+)/)
        .map((segment) => {
            if (/^\s+$/.test(segment)) return segment;
            return formatPersonWord(segment, true);
        })
        .join('');

    return formattedMain + formattedSuffix;
}

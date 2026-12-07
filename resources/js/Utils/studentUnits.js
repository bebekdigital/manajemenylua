const FALLBACK_EDUCATION_UNITS = [
    'SDIT Ulil Albab',
    'SMP IT TQ Ulil Albab',
    'PPTQ Ulil Albab',
    'SMA IT UAGS',
];

export function resolveUnitIcon(unitName) {
    const upper = String(unitName || '').toUpperCase();
    if (upper.includes('PPTQ') || upper.includes('PESANTREN') || upper.includes('PONDOK')) {
        return 'mosque';
    }
    if (upper.includes('SMP')) {
        return 'domain';
    }
    if (upper.includes('SMA') || upper.includes('SMK')) {
        return 'account_balance';
    }
    return 'school';
}

export function buildEducationUnitTabs(educationUnits = [], allLabel = 'Semua Satuan Pendidikan') {
    const cleanUnits = Array.isArray(educationUnits)
        ? educationUnits.map((u) => String(u || '').trim()).filter(Boolean)
        : [];
    const list = cleanUnits.length > 0 ? Array.from(new Set(cleanUnits)) : FALLBACK_EDUCATION_UNITS;

    return [
        { id: 'all', label: allLabel, icon: 'school' },
        ...list.map((name) => ({
            id: name,
            label: name,
            icon: resolveUnitIcon(name),
        })),
    ];
}

function normalizeUnitString(val) {
    return String(val || '').replace(/\s+/g, ' ').trim().toUpperCase();
}

export function matchesEducationUnit(studentOrUnit, targetUnit) {
    if (!targetUnit || targetUnit === 'all') return true;
    if (!studentOrUnit) return false;

    const target = normalizeUnitString(targetUnit);
    const u = normalizeUnitString(typeof studentOrUnit === 'object' ? studentOrUnit.unit : studentOrUnit);
    const up = normalizeUnitString(typeof studentOrUnit === 'object' ? studentOrUnit.unit_pesantren : '');
    const p = normalizeUnitString(typeof studentOrUnit === 'object' ? studentOrUnit.program : '');

    if (u === target || up === target) {
        return true;
    }

    if (target.includes('PPTQ') || target.includes('PESANTREN') || target.includes('PONDOK')) {
        return (
            u.includes('PPTQ') ||
            up.includes('PPTQ') ||
            u.includes('PESANTREN') ||
            up.includes('PESANTREN') ||
            p.includes('BOARDING')
        );
    }

    if (target === 'SMP IT TQ ULIL ALBAB' || target.includes('TAHFIDZUL QURAN ULIL ALBAB')) {
        return (
            u === 'SMP IT TQ ULIL ALBAB' ||
            u === 'SMP IT TAHFIDZUL QURAN ULIL ALBAB KARANGANYAR' ||
            u === 'SMPIT' ||
            u === 'SMP'
        );
    }

    if (target === 'SMA IT UAGS' || target.includes('ULIL ALBAB GLOBAL SCHOOL')) {
        return (
            u === 'SMA IT UAGS' ||
            u === 'SMA IT ULIL ALBAB GLOBAL SCHOOL' ||
            u === 'SMAIT' ||
            u === 'SMA'
        );
    }

    if (target === 'SDIT ULIL ALBAB') {
        return u === 'SDIT ULIL ALBAB' || u === 'SDIT' || u === 'SD';
    }

    return false;
}

export function resolveStoredUnitTab(storedValue, unitTabs) {
    if (!storedValue || storedValue === 'all') return 'all';
    const validIds = new Set((unitTabs || []).map((t) => t.id));
    return validIds.has(storedValue) ? storedValue : 'all';
}

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppSelect from '@/Components/Shared/AppSelect.vue';
import { getGenderBadgeClass, getGenderLabel } from '@/Utils/studentBadges';

defineOptions({
    layout: AppLayout,
});

const props = defineProps({
    students: {
        type: Array,
        default: () => [],
    },
    vervalFields: {
        type: Array,
        default: () => [],
    },
    templateConfig: {
        type: Object,
        default: () => ({
            identity_visibility: {},
            show_photo_box: true,
        }),
    },
});

// ============================================================
// Unit / Jenjang Pendidikan Filter (selaras dengan Data Siswa)
// ============================================================
const unitTabs = [
    { id: 'all', label: 'Semua Jenjang Pendidikan' },
    { id: 'SDIT', label: 'SDIT' },
    { id: 'SMPIT', label: 'SMPIT' },
    { id: 'SMAIT', label: 'SMAIT' },
    { id: 'PPTQ', label: 'PPTQ' },
];

const activeUnitTab = ref(localStorage.getItem('activeUnitTab') || 'all');

watch(activeUnitTab, (newVal) => {
    localStorage.setItem('activeUnitTab', newVal);
});

function matchesStudentUnit(s, unitId) {
    if (unitId === 'all') return true;
    const u = (s.unit || '').toUpperCase();
    const up = (s.unit_pesantren || '').toUpperCase();
    const p = (s.program || '').toUpperCase();
    if (unitId === 'SDIT') {
        return u.includes('SDIT') || u.includes('SD IT') || u === 'SD';
    }
    if (unitId === 'SMPIT') {
        return u.includes('SMPIT') || u.includes('SMP IT') || u === 'SMP';
    }
    if (unitId === 'SMAIT') {
        return u.includes('SMAIT') || u.includes('SMA IT') || u === 'SMA';
    }
    if (unitId === 'PPTQ') {
        return u.includes('PPTQ') || up.includes('PPTQ') || p.includes('BOARDING');
    }
    return false;
}

function unitStudentCount(unitId) {
    if (unitId === 'all') return props.students.length;
    return props.students.filter(s => matchesStudentUnit(s, unitId)).length;
}

const unitTabStudents = computed(() => {
    if (activeUnitTab.value === 'all') return props.students;
    return props.students.filter(s => matchesStudentUnit(s, activeUnitTab.value));
});

const activeUnitTabLabel = computed(() => {
    if (activeUnitTab.value === 'all') return 'Semua Jenjang Pendidikan';
    return unitTabs.find(t => t.id === activeUnitTab.value)?.label ?? activeUnitTab.value;
});

const unitOptions = computed(() => [
    { value: 'all', label: `Semua Jenjang Pendidikan (${unitStudentCount('all')})` },
    { value: 'SDIT', label: `SDIT (${unitStudentCount('SDIT')})` },
    { value: 'SMPIT', label: `SMPIT (${unitStudentCount('SMPIT')})` },
    { value: 'SMAIT', label: `SMAIT (${unitStudentCount('SMAIT')})` },
    { value: 'PPTQ', label: `PPTQ (${unitStudentCount('PPTQ')})` },
]);

// ============================================================
// Filter, Search, Sort & Pagination State
// ============================================================
const searchQuery = ref('');
const statusFilter = ref('aktif');
const angkatanFilter = ref('');
const jkFilter = ref('');
const activeCategory = ref('all');
const completenessFilter = ref('all');
const sortBy = ref('nama');
const sortDirection = ref('asc');
const currentPage = ref(1);
const perPage = ref(15);

// Mobile Drawer, Print Checklist Handle & Expandable Card State (default hide)
const isMobileFilterDrawerOpen = ref(false);
const showPrintFilterModal = ref(false);
const expandedCards = ref({});
const mobileDetailStatusFilter = ref('all'); // 'all' | 'kosong' | 'isi'

// Checklist item sesuai Cetak Berkas Identitas Siswa (TemplateEditor)
const printIdentityItems = [
    { key: 'pas_foto', label: 'Pas Foto 3 x 4', fields: ['foto'] },
    { key: 'nama_lengkap', label: 'Nama Lengkap', fields: [], alwaysShownInMainColumn: true },
    { key: 'nomor_induk', label: 'Nomor Induk / NISN', fields: ['nipd', 'nisn'] },
    { key: 'tempat_tanggal_lahir', label: 'Tempat, Tanggal Lahir', fields: ['tempat_lahir', 'tanggal_lahir'] },
    { key: 'jenis_kelamin', label: 'Jenis Kelamin', fields: ['jk'] },
    { key: 'agama', label: 'Agama', fields: ['agama'] },
    { key: 'status_keluarga', label: 'Status dalam Keluarga', fields: ['status_keluarga'] },
    { key: 'anak_ke', label: 'Anak ke -', fields: ['anak_ke'] },
    { key: 'alamat_peserta', label: 'Alamat Peserta Didik', fields: ['jalan', 'rt', 'rw', 'dusun', 'desa', 'kecamatan', 'kabupaten', 'provinsi'] },
    { key: 'nomor_telepon', label: 'Nomor Telepon', fields: ['no_wa'] },
    { key: 'sekolah_asal', label: 'Sekolah Asal', fields: ['sekolah_asal'] },
    { key: 'diterima_di_sekolah', label: 'Diterima di sekolah ini (Kelas & Tanggal)', fields: ['diterima_di_jenjang', 'kelas', 'tanggal_diterima'] },
    { key: 'nama_orang_tua', label: 'Nama Orang Tua', fields: ['ayah_nama', 'ibu_nama'] },
    { key: 'alamat_orang_tua', label: 'Alamat Orang Tua', fields: ['jalan', 'rt', 'rw', 'dusun', 'desa', 'kecamatan', 'kabupaten', 'provinsi'] },
    { key: 'telepon_orang_tua', label: 'Telepon Orang Tua', fields: ['no_wa'] },
    { key: 'pekerjaan_orang_tua', label: 'Pekerjaan Orang Tua', fields: ['ayah_pekerjaan', 'ibu_pekerjaan'] },
    { key: 'nama_wali', label: 'Nama Wali', fields: ['wali_nama'] },
    { key: 'alamat_wali', label: 'Alamat Wali', fields: ['jalan', 'rt', 'rw', 'dusun', 'desa', 'kecamatan', 'kabupaten', 'provinsi'] },
    { key: 'telepon_wali', label: 'Telepon Wali', fields: ['no_wa'] },
    { key: 'pekerjaan_wali', label: 'Pekerjaan Wali', fields: ['wali_pekerjaan'] },
];

function buildChecklistFromTemplate() {
    const vis = props.templateConfig?.identity_visibility || {};
    const state = {};
    printIdentityItems.forEach(item => {
        if (item.key === 'pas_foto') {
            state[item.key] = Boolean(props.templateConfig?.show_photo_box ?? true);
        } else {
            state[item.key] = vis[item.key] ?? true;
        }
    });
    return state;
}

const printChecklist = ref(buildChecklistFromTemplate());

const selectedPrintItemCount = computed(() => {
    return printIdentityItems.filter(item => Boolean(printChecklist.value[item.key])).length;
});

const selectedPrintFieldKeys = computed(() => {
    const set = new Set();
    printIdentityItems.forEach(item => {
        if (printChecklist.value[item.key]) {
            item.fields.forEach(fKey => set.add(fKey));
        }
    });
    return set;
});

function checkAllPrintItems() {
    printIdentityItems.forEach(item => {
        printChecklist.value[item.key] = true;
    });
}

function syncPrintItemsWithTemplate() {
    printChecklist.value = buildChecklistFromTemplate();
}

function uncheckWaliPrintItems() {
    ['nama_wali', 'alamat_wali', 'telepon_wali', 'pekerjaan_wali'].forEach(k => {
        printChecklist.value[k] = false;
    });
}

function applyPrintFilter() {
    activeCategory.value = 'cetak_berkas';
    currentPage.value = 1;
    showPrintFilterModal.value = false;
}

function clearPrintFilterToAll() {
    activeCategory.value = 'all';
    currentPage.value = 1;
    showPrintFilterModal.value = false;
}

// Scroll & Sticky Title Observer (Mobile)
const pageContainerRef = ref(null);
const mainTitleRef = ref(null);
const isScrolledPastTitle = ref(false);
let titleObserver = null;

function checkTitleVisibility() {
    if (mainTitleRef.value) {
        const rect = mainTitleRef.value.getBoundingClientRect();
        isScrolledPastTitle.value = rect.bottom < 15;
    }
}

onMounted(() => {
    window.addEventListener('scroll', checkTitleVisibility, { passive: true });
    if (pageContainerRef.value) {
        pageContainerRef.value.addEventListener('scroll', checkTitleVisibility, { passive: true });
    }
    if ('IntersectionObserver' in window && mainTitleRef.value) {
        titleObserver = new IntersectionObserver(
            ([entry]) => {
                if (!entry.isIntersecting && entry.boundingClientRect.top < 50) {
                    isScrolledPastTitle.value = true;
                } else if (entry.isIntersecting) {
                    isScrolledPastTitle.value = false;
                }
            },
            { root: null, threshold: 0 }
        );
        titleObserver.observe(mainTitleRef.value);
    }
});

onUnmounted(() => {
    window.removeEventListener('scroll', checkTitleVisibility);
    if (pageContainerRef.value) {
        pageContainerRef.value.removeEventListener('scroll', checkTitleVisibility);
    }
    if (titleObserver) {
        titleObserver.disconnect();
    }
});

// Status Keaktifan Counts
const statusCounts = computed(() => {
    const list = unitTabStudents.value;
    let aktif = 0;
    let tidakAktif = 0;
    let lulus = 0;

    list.forEach(s => {
        const raw = (s.status_keaktifan || 'Aktif').toLowerCase().trim();
        if (raw === 'lulus') {
            lulus++;
        } else if (raw === 'tidak aktif' || raw === 'tidak_aktif' || raw.includes('tidak')) {
            tidakAktif++;
        } else {
            aktif++;
        }
    });

    return {
        semua: list.length,
        aktif,
        tidak_aktif: tidakAktif,
        lulus,
    };
});

const statusTabs = computed(() => [
    { key: 'semua', label: 'Semua', count: statusCounts.value.semua },
    { key: 'aktif', label: 'Aktif', count: statusCounts.value.aktif },
    { key: 'tidak_aktif', label: 'Tidak Aktif', count: statusCounts.value.tidak_aktif },
    { key: 'lulus', label: 'Lulus', count: statusCounts.value.lulus },
]);

// Category Options derived from vervalFields
const categoryList = computed(() => {
    const seen = new Map();
    props.vervalFields.forEach(f => {
        if (!seen.has(f.category)) {
            seen.set(f.category, {
                key: f.category,
                label: f.category_label,
                fields: [],
            });
        }
        seen.get(f.category).fields.push(f);
    });
    return Array.from(seen.values());
});

const categorySelectOptions = computed(() => [
    { value: 'all', label: `Semua Data Rincian (${props.vervalFields.length})` },
    { value: 'cetak_berkas', label: `Sesuai Cetak Berkas Identitas (${selectedPrintFieldKeys.value.size})` },
    ...categoryList.value.map(c => ({
        value: c.key,
        label: `${c.label} (${c.fields.length})`,
    })),
]);

const completenessSelectOptions = [
    { value: 'all', label: 'Semua Kelengkapan' },
    { value: 'complete', label: 'Sudah Lengkap 100%' },
    { value: 'incomplete', label: 'Belum Lengkap' },
];

const availableAngkatan = computed(() => {
    return [...new Set(props.students.map(s => s.angkatan).filter(Boolean))]
        .sort((a, b) => String(b).localeCompare(String(a), undefined, { numeric: true }));
});

const angkatanSelectOptions = computed(() => [
    { value: '', label: 'Semua Angkatan' },
    ...availableAngkatan.value.map(ang => ({
        value: String(ang),
        label: `Angkatan ${ang}`,
    })),
]);

const jkSelectOptions = [
    { value: '', label: 'Semua JK' },
    { value: 'L', label: 'Laki-laki' },
    { value: 'P', label: 'Perempuan' },
];

const perPageOptions = [
    { value: 10, label: '10 Data' },
    { value: 15, label: '15 Data' },
    { value: 25, label: '25 Data' },
    { value: 50, label: '50 Data' },
    { value: 100, label: '100 Data' },
    { value: 0, label: 'Semua Data' },
];

const visibleFields = computed(() => {
    if (activeCategory.value === 'all') {
        return props.vervalFields;
    }
    if (activeCategory.value === 'cetak_berkas') {
        return props.vervalFields.filter(f => selectedPrintFieldKeys.value.has(f.key));
    }
    return props.vervalFields.filter(f => f.category === activeCategory.value);
});

const visibleCategoryGroups = computed(() => {
    const groups = [];
    visibleFields.value.forEach(f => {
        const last = groups[groups.length - 1];
        if (last && last.key === f.category) {
            last.colspan += 1;
        } else {
            groups.push({
                key: f.category,
                label: f.category_label,
                colspan: 1,
            });
        }
    });
    return groups;
});

function categoryHeaderTint(key) {
    const map = {
        identitas: 'bg-emerald-900 text-yellow-200',
        akademik: 'bg-teal-900 text-teal-100',
        alamat: 'bg-sky-900 text-sky-100',
        keluarga: 'bg-indigo-900 text-indigo-100',
        registrasi: 'bg-amber-900 text-amber-100',
        kesejahteraan: 'bg-rose-900 text-rose-100',
    };
    return map[key] || 'bg-emerald-900 text-white';
}

const studentsWithDynamicCounts = computed(() => {
    const fields = visibleFields.value;
    const total = fields.length;

    return unitTabStudents.value.map(s => {
        if (activeCategory.value === 'all') {
            return s;
        }
        let filled = 0;
        for (let i = 0; i < total; i++) {
            if (s.statuses?.[fields[i].key]) {
                filled++;
            }
        }
        return {
            ...s,
            filled_count: filled,
            total_fields: total,
        };
    });
});

// Filtered & Sorted Students
const filteredStudents = computed(() => {
    let result = studentsWithDynamicCounts.value;

    if (searchQuery.value.trim()) {
        const q = searchQuery.value.toLowerCase().trim();
        result = result.filter(s =>
            (s.nama || '').toLowerCase().includes(q) ||
            (s.nisn || '').toLowerCase().includes(q) ||
            (s.nipd || '').toLowerCase().includes(q) ||
            (s.unit || '').toLowerCase().includes(q) ||
            (s.kelas || '').toLowerCase().includes(q) ||
            (s.angkatan || '').toString().toLowerCase().includes(q)
        );
    }

    if (statusFilter.value && statusFilter.value !== 'semua') {
        const val = statusFilter.value.toLowerCase().trim();
        if (val === 'aktif') {
            result = result.filter(s => {
                const raw = (s.status_keaktifan || 'Aktif').toLowerCase().trim();
                return raw !== 'tidak aktif' && raw !== 'tidak_aktif' && !raw.includes('tidak') && raw !== 'lulus';
            });
        } else if (val === 'tidak_aktif') {
            result = result.filter(s => {
                const raw = (s.status_keaktifan || '').toLowerCase().trim();
                return raw === 'tidak aktif' || raw === 'tidak_aktif' || raw.includes('tidak');
            });
        } else {
            result = result.filter(s => (s.status_keaktifan || '').toLowerCase().trim() === val);
        }
    }

    if (completenessFilter.value === 'complete') {
        result = result.filter(s => s.filled_count >= s.total_fields);
    } else if (completenessFilter.value === 'incomplete') {
        result = result.filter(s => s.filled_count < s.total_fields);
    }

    if (angkatanFilter.value) {
        result = result.filter(s => String(s.angkatan ?? '') === String(angkatanFilter.value));
    }

    if (jkFilter.value) {
        result = result.filter(s => String(s.jk ?? '').toUpperCase().trim() === jkFilter.value);
    }

    result = [...result].sort((a, b) => {
        if (sortBy.value === 'filled_count') {
            const diff = (a.filled_count || 0) - (b.filled_count || 0);
            return sortDirection.value === 'asc' ? diff : -diff;
        }
        const valA = (a[sortBy.value] || '').toString().toLowerCase();
        const valB = (b[sortBy.value] || '').toString().toLowerCase();
        if (valA < valB) return sortDirection.value === 'asc' ? -1 : 1;
        if (valA > valB) return sortDirection.value === 'asc' ? 1 : -1;
        return 0;
    });

    return result;
});

const totalEntries = computed(() => filteredStudents.value.length);

const totalPages = computed(() => {
    if (perPage.value === 0) return 1;
    return Math.max(1, Math.ceil(totalEntries.value / perPage.value));
});

const paginatedStudents = computed(() => {
    if (perPage.value === 0) return filteredStudents.value;
    const start = (currentPage.value - 1) * perPage.value;
    return filteredStudents.value.slice(start, start + perPage.value);
});

const startEntry = computed(() => {
    if (totalEntries.value === 0) return 0;
    if (perPage.value === 0) return 1;
    return (currentPage.value - 1) * perPage.value + 1;
});

const endEntry = computed(() => {
    if (totalEntries.value === 0) return 0;
    if (perPage.value === 0) return totalEntries.value;
    return Math.min(currentPage.value * perPage.value, totalEntries.value);
});

const visiblePages = computed(() => {
    const pages = [];
    const total = totalPages.value;
    const current = currentPage.value;
    if (total <= 5) {
        for (let i = 1; i <= total; i++) pages.push(i);
    } else {
        pages.push(1);
        if (current > 3) pages.push('...');
        for (let i = Math.max(2, current - 1); i <= Math.min(total - 1, current + 1); i++) {
            pages.push(i);
        }
        if (current < total - 2) pages.push('...');
        pages.push(total);
    }
    return pages;
});

const averageCompleteness = computed(() => {
    if (filteredStudents.value.length === 0) return 0;
    const totalPct = filteredStudents.value.reduce((acc, s) => {
        if (!s.total_fields) return acc;
        return acc + (s.filled_count / s.total_fields) * 100;
    }, 0);
    return Math.round(totalPct / filteredStudents.value.length);
});

const activeExtraFiltersCount = computed(() => {
    let count = 0;
    if (activeUnitTab.value !== 'all') count++;
    if (angkatanFilter.value) count++;
    if (jkFilter.value) count++;
    if (activeCategory.value !== 'all') count++;
    if (completenessFilter.value !== 'all') count++;
    return count;
});

const activeFilterChips = computed(() => {
    const chips = [];
    if (activeUnitTab.value !== 'all') {
        chips.push({
            id: 'unit',
            label: `Unit: ${activeUnitTabLabel.value}`,
            onRemove: () => {
                activeUnitTab.value = 'all';
                currentPage.value = 1;
            },
        });
    }
    if (angkatanFilter.value) {
        chips.push({
            id: 'angkatan',
            label: `Angkatan ${angkatanFilter.value}`,
            onRemove: () => {
                angkatanFilter.value = '';
                currentPage.value = 1;
            },
        });
    }
    if (jkFilter.value) {
        chips.push({
            id: 'jk',
            label: `JK: ${jkFilter.value === 'L' ? 'Laki-laki' : 'Perempuan'}`,
            onRemove: () => {
                jkFilter.value = '';
                currentPage.value = 1;
            },
        });
    }
    if (activeCategory.value !== 'all') {
        if (activeCategory.value === 'cetak_berkas') {
            chips.push({
                id: 'category',
                label: `Cetak Berkas Identitas (${visibleFields.value.length} kolom)`,
                onRemove: () => {
                    activeCategory.value = 'all';
                    currentPage.value = 1;
                },
            });
        } else {
            const found = categoryList.value.find(c => c.key === activeCategory.value);
            chips.push({
                id: 'category',
                label: `Kategori: ${found?.label || activeCategory.value}`,
                onRemove: () => {
                    activeCategory.value = 'all';
                    currentPage.value = 1;
                },
            });
        }
    }
    if (completenessFilter.value !== 'all') {
        chips.push({
            id: 'completeness',
            label: completenessFilter.value === 'complete' ? 'Lengkap 100%' : 'Belum Lengkap',
            onRemove: () => {
                completenessFilter.value = 'all';
                currentPage.value = 1;
            },
        });
    }
    if (searchQuery.value.trim()) {
        chips.push({
            id: 'search',
            label: `Cari: "${searchQuery.value.trim()}"`,
            onRemove: () => {
                searchQuery.value = '';
                currentPage.value = 1;
            },
        });
    }
    return chips;
});

function handleSort(field) {
    if (sortBy.value === field) {
        sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc';
    } else {
        sortBy.value = field;
        sortDirection.value = field === 'filled_count' ? 'asc' : 'asc';
    }
    currentPage.value = 1;
}

function onPageChange(p) {
    if (p < 1 || p > totalPages.value) return;
    currentPage.value = p;
    if (window.innerWidth < 768) {
        window.scrollTo({ top: 100, behavior: 'smooth' });
    }
}

function onUnitChange(val) {
    activeUnitTab.value = val;
    currentPage.value = 1;
}

function onPerPageChange(val) {
    perPage.value = Number(val);
    currentPage.value = 1;
}

function resetFilters() {
    searchQuery.value = '';
    statusFilter.value = 'aktif';
    activeUnitTab.value = 'all';
    angkatanFilter.value = '';
    jkFilter.value = '';
    activeCategory.value = 'all';
    printChecklist.value = buildChecklistFromTemplate();
    completenessFilter.value = 'all';
    sortBy.value = 'nama';
    sortDirection.value = 'asc';
    currentPage.value = 1;
}

// ============================================================
// Mobile Card Expand / Collapse (Default: Hide)
// ============================================================
function isCardExpanded(studentId) {
    return Boolean(expandedCards.value[studentId]);
}

function toggleCardExpand(studentId) {
    expandedCards.value[studentId] = !expandedCards.value[studentId];
}

function expandAllOnPage() {
    paginatedStudents.value.forEach(s => {
        expandedCards.value[s.id] = true;
    });
}

function collapseAllOnPage() {
    expandedCards.value = {};
}

function getMobileCategoriesForStudent(student) {
    const visibleKeySet = new Set(visibleFields.value.map(f => f.key));

    return categoryList.value.map(group => {
        const activeGroupFields = group.fields.filter(f => visibleKeySet.has(f.key));
        if (activeGroupFields.length === 0) {
            return null;
        }
        const filledInGroup = activeGroupFields.filter(f => Boolean(student.statuses?.[f.key])).length;
        const fields = activeGroupFields.filter(f => {
            const isFilled = Boolean(student.statuses?.[f.key]);
            if (mobileDetailStatusFilter.value === 'kosong') return !isFilled;
            if (mobileDetailStatusFilter.value === 'isi') return isFilled;
            return true;
        });

        return {
            key: group.key,
            label: group.label,
            filledInGroup,
            totalInGroup: activeGroupFields.length,
            fields,
        };
    }).filter(g => g !== null && g.fields.length > 0);
}

function getCompletenessPercent(student) {
    if (!student.total_fields) return 0;
    return Math.round((student.filled_count / student.total_fields) * 100);
}

function getCompletenessBadgeClass(student) {
    const pct = getCompletenessPercent(student);
    if (pct >= 100) return 'bg-emerald-100 text-emerald-900 border-emerald-300';
    if (pct >= 75) return 'bg-teal-50 text-teal-900 border-teal-300';
    if (pct >= 50) return 'bg-amber-50 text-amber-900 border-amber-300';
    return 'bg-rose-50 text-rose-800 border-rose-300';
}

function getCompletenessBarClass(student) {
    const pct = getCompletenessPercent(student);
    if (pct >= 100) return 'bg-emerald-600';
    if (pct >= 75) return 'bg-teal-500';
    if (pct >= 50) return 'bg-amber-500';
    return 'bg-rose-500';
}

function getInitials(name) {
    if (!name) return 'SW';
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
    return (parts[0][0] + parts[1][0]).toUpperCase();
}
</script>

<template>
    <div ref="pageContainerRef" class="flex-1 overflow-y-auto p-4 md:p-margin-desktop bg-white min-h-screen">
        <Head title="Verval Data Siswa - Database Siswa" />

        <div class="max-w-[1440px] mx-auto">
            <!-- Sticky Mobile Title Header -->
            <Transition
                enter-active-class="transition-all duration-200 ease-out"
                enter-from-class="-translate-y-full opacity-0"
                enter-to-class="translate-y-0 opacity-100"
                leave-active-class="transition-all duration-150 ease-in"
                leave-from-class="translate-y-0 opacity-100"
                leave-to-class="-translate-y-full opacity-0"
            >
                <div
                    v-if="isScrolledPastTitle"
                    class="md:hidden fixed top-0 inset-x-0 z-40 bg-white/95 backdrop-blur-md px-4 py-3 flex items-center justify-center pt-[max(0.85rem,env(safe-area-inset-top))] shadow-2xs border-b border-slate-100"
                >
                    <h2 class="text-base font-bold text-slate-900 tracking-tight text-center truncate">
                        Verval Data Siswa
                    </h2>
                </div>
            </Transition>

            <!-- ============================================================ -->
            <!-- TAMPILAN MOBILE (md:hidden) - CARD DENGAN DETAIL DEFAULT HIDE -->
            <!-- ============================================================ -->
            <div class="md:hidden pb-20">
                <!-- Header Mobile -->
                <div class="flex items-center justify-between gap-3 pt-6 sm:pt-7 mb-5">
                    <div class="min-w-0">
                        <h1 ref="mainTitleRef" class="text-2xl font-extrabold text-slate-900 tracking-tight leading-tight">
                            Verval Data Siswa
                        </h1>
                        <p class="text-xs text-slate-500 mt-1 font-medium truncate">
                            {{ filteredStudents.length }} siswa • Rata-rata {{ averageCompleteness }}% terisi
                        </p>
                    </div>
                    <Link
                        href="/students"
                        class="inline-flex items-center gap-1 px-3 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 text-xs font-bold shadow-2xs active:scale-95 shrink-0"
                    >
                        <span class="material-symbols-outlined text-[16px]">groups</span>
                        <span>Data Siswa</span>
                    </Link>
                </div>

                <!-- Status Tabs (Mobile) -->
                <div class="mb-3">
                    <div class="bg-slate-100 p-1 rounded-full inline-flex items-center gap-0.5 overflow-x-auto no-scrollbar max-w-full border border-slate-200/90">
                        <button
                            v-for="tab in statusTabs"
                            :key="tab.key"
                            type="button"
                            @click="statusFilter = tab.key; currentPage = 1"
                            :class="[
                                'inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs transition-all duration-150 cursor-pointer shrink-0',
                                statusFilter === tab.key
                                    ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300 shadow-2xs'
                                    : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent'
                            ]"
                        >
                            <span>{{ tab.label }}</span>
                            <span
                                :class="[
                                    'px-2 py-0.5 rounded-full text-[10.5px] leading-none font-bold',
                                    statusFilter === tab.key ? 'bg-emerald-900 text-yellow-200' : 'bg-slate-200 text-slate-600'
                                ]"
                            >
                                {{ tab.count }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Search + Filter Drawer Button (Mobile) -->
                <div class="flex items-center gap-2 mb-3">
                    <div class="relative flex-1 min-w-0">
                        <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-[20px] pointer-events-none">
                            search
                        </span>
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari nama, NISN, NIPD, kelas..."
                            class="w-full pl-10 pr-9 py-2.5 rounded-xl border border-slate-300 bg-white text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-700 shadow-2xs"
                            @input="currentPage = 1"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="searchQuery = ''; currentPage = 1"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 text-slate-400 hover:text-slate-600 rounded-full"
                        >
                            <span class="material-symbols-outlined text-[16px] block">close</span>
                        </button>
                    </div>

                    <button
                        type="button"
                        @click="showPrintFilterModal = true"
                        :class="[
                            'h-[42px] px-3 rounded-xl border flex items-center gap-1 transition-all cursor-pointer shrink-0 shadow-2xs',
                            activeCategory === 'cetak_berkas'
                                ? 'bg-emerald-900 border-emerald-900 text-yellow-200 font-bold'
                                : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50'
                        ]"
                        title="Pilih Data Cetak Berkas Identitas"
                    >
                        <span class="material-symbols-outlined text-[18px]">visibility</span>
                        <span
                            v-if="activeCategory === 'cetak_berkas'"
                            class="text-[10.5px] font-bold"
                        >
                            {{ selectedPrintItemCount }}
                        </span>
                    </button>

                    <button
                        type="button"
                        @click="isMobileFilterDrawerOpen = true"
                        :class="[
                            'h-[42px] px-3.5 rounded-xl border flex items-center gap-1.5 transition-all cursor-pointer shrink-0 shadow-2xs',
                            activeExtraFiltersCount > 0
                                ? 'bg-emerald-50 border-emerald-300 text-emerald-950 font-bold'
                                : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50'
                        ]"
                    >
                        <span class="material-symbols-outlined text-[18px]">filter_alt</span>
                        <span
                            v-if="activeExtraFiltersCount > 0"
                            class="w-5 h-5 rounded-full bg-emerald-900 text-yellow-200 text-[10px] font-bold flex items-center justify-center"
                        >
                            {{ activeExtraFiltersCount }}
                        </span>
                    </button>
                </div>

                <!-- Quick Filter Tampilan Detail Card (Semua / Kosong / Isi) + Toggle Semua -->
                <div class="flex items-center justify-between gap-2 mb-3">
                    <div class="inline-flex items-center bg-slate-100 p-0.5 rounded-xl border border-slate-200 text-[11px]">
                        <button
                            type="button"
                            @click="mobileDetailStatusFilter = 'all'"
                            :class="[
                                'px-2.5 py-1 rounded-lg font-semibold transition-all cursor-pointer',
                                mobileDetailStatusFilter === 'all' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500'
                            ]"
                        >
                            Semua
                        </button>
                        <button
                            type="button"
                            @click="mobileDetailStatusFilter = 'kosong'"
                            :class="[
                                'px-2.5 py-1 rounded-lg font-semibold transition-all cursor-pointer',
                                mobileDetailStatusFilter === 'kosong' ? 'bg-rose-100 text-rose-800 shadow-2xs' : 'text-slate-500'
                            ]"
                        >
                            Kosong Saja
                        </button>
                        <button
                            type="button"
                            @click="mobileDetailStatusFilter = 'isi'"
                            :class="[
                                'px-2.5 py-1 rounded-lg font-semibold transition-all cursor-pointer',
                                mobileDetailStatusFilter === 'isi' ? 'bg-emerald-100 text-emerald-800 shadow-2xs' : 'text-slate-500'
                            ]"
                        >
                            Isi Saja
                        </button>
                    </div>

                    <div class="flex items-center gap-1.5">
                        <button
                            type="button"
                            @click="expandAllOnPage"
                            class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-[11px] font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                        >
                            Buka Semua
                        </button>
                        <button
                            type="button"
                            @click="collapseAllOnPage"
                            class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-[11px] font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                        >
                            Tutup
                        </button>
                    </div>
                </div>

                <!-- Active Filter Chips (Mobile) -->
                <div v-if="activeFilterChips.length > 0" class="flex items-center gap-1.5 flex-wrap mb-3">
                    <span
                        v-for="chip in activeFilterChips"
                        :key="chip.id"
                        class="inline-flex items-center gap-1 pl-2.5 pr-1.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-950 border border-emerald-300"
                    >
                        <span>{{ chip.label }}</span>
                        <button type="button" @click="chip.onRemove" class="w-3.5 h-3.5 rounded-full hover:bg-emerald-200 flex items-center justify-center">
                            <span class="material-symbols-outlined text-[12px]">close</span>
                        </button>
                    </span>
                    <button
                        type="button"
                        @click="resetFilters"
                        class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold text-rose-700 bg-rose-50 border border-rose-200"
                    >
                        Reset
                    </button>
                </div>

                <!-- Mobile Card List -->
                <div v-if="paginatedStudents.length > 0" class="space-y-3">
                    <div
                        v-for="student in paginatedStudents"
                        :key="student.id"
                        class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs overflow-hidden transition-all"
                    >
                        <!-- Card Header (Selalu Tampil) -->
                        <div class="p-3.5">
                            <div class="flex items-start gap-3">
                                <!-- Avatar / Foto -->
                                <img
                                    v-if="student.photo_url"
                                    :src="student.photo_url"
                                    :alt="student.nama"
                                    class="w-11 h-11 rounded-xl object-cover border border-slate-200 shrink-0"
                                />
                                <div
                                    v-else
                                    :class="[
                                        'w-11 h-11 rounded-xl flex items-center justify-center font-bold text-sm shrink-0 border',
                                        getGenderBadgeClass(student.jk)
                                    ]"
                                >
                                    {{ getInitials(student.nama) }}
                                </div>

                                <!-- Identitas & Badge Jumlah Isi -->
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-2">
                                        <Link
                                            :href="`/students/${student.nisn || student.id}`"
                                            class="text-[13.5px] font-bold text-slate-900 hover:text-emerald-800 leading-snug break-words"
                                        >
                                            {{ student.nama }}
                                        </Link>
                                        <span
                                            :class="[
                                                'inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border shrink-0 whitespace-nowrap',
                                                getCompletenessBadgeClass(student)
                                            ]"
                                        >
                                            {{ student.filled_count }}/{{ student.total_fields }} Isi
                                        </span>
                                    </div>

                                    <div class="flex items-center gap-1.5 flex-wrap mt-1 text-[11px] text-slate-500">
                                        <span class="font-mono">{{ student.nisn || '-' }}</span>
                                        <span v-if="student.unit">• {{ student.unit }}</span>
                                        <span v-if="student.kelas">• {{ student.kelas }}</span>
                                        <span
                                            v-if="student.jk"
                                            :class="['px-1.5 py-0.2 rounded text-[10px] font-bold border', getGenderBadgeClass(student.jk)]"
                                        >
                                            {{ getGenderLabel(student.jk) }}
                                        </span>
                                    </div>

                                    <!-- Progress Bar + Toggle Detail -->
                                    <div class="mt-2.5 flex items-center gap-2.5">
                                        <div class="flex-1 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                            <div
                                                class="h-full rounded-full transition-all duration-300"
                                                :class="getCompletenessBarClass(student)"
                                                :style="{ width: `${getCompletenessPercent(student)}%` }"
                                            ></div>
                                        </div>
                                        <button
                                            type="button"
                                            @click="toggleCardExpand(student.id)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 hover:bg-emerald-50 hover:border-emerald-300 text-[11px] font-bold text-slate-700 hover:text-emerald-900 transition-colors cursor-pointer shrink-0"
                                        >
                                            <span>{{ isCardExpanded(student.id) ? 'Sembunyikan' : 'Tampilkan Detail' }}</span>
                                            <span
                                                class="material-symbols-outlined text-[15px] transition-transform duration-200"
                                                :class="{ 'rotate-180': isCardExpanded(student.id) }"
                                            >
                                                expand_more
                                            </span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Card Expandable Detail (Default: HIDE) -->
                        <div
                            v-if="isCardExpanded(student.id)"
                            class="border-t border-slate-200 bg-slate-50/70 p-3.5 space-y-3"
                        >
                            <template v-if="getMobileCategoriesForStudent(student).length > 0">
                                <div
                                    v-for="group in getMobileCategoriesForStudent(student)"
                                    :key="group.key"
                                    class="bg-white rounded-xl border border-slate-200/80 overflow-hidden"
                                >
                                    <div class="px-3 py-2 bg-slate-100/80 border-b border-slate-200/70 flex items-center justify-between">
                                        <span class="text-[11px] font-bold text-slate-800 uppercase tracking-wider">{{ group.label }}</span>
                                        <span class="text-[11px] font-bold text-slate-600">{{ group.filledInGroup }}/{{ group.totalInGroup }} Isi</span>
                                    </div>
                                    <div class="divide-y divide-slate-100">
                                        <div
                                            v-for="field in group.fields"
                                            :key="field.key"
                                            class="px-3 py-2 flex items-center justify-between gap-2 text-xs"
                                        >
                                            <span class="text-slate-700 font-medium">{{ field.label }}</span>
                                            <span
                                                v-if="student.statuses?.[field.key]"
                                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[10.5px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300 shrink-0"
                                            >
                                                Isi
                                            </span>
                                            <span
                                                v-else
                                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[10.5px] font-bold bg-rose-100 text-rose-700 border border-rose-300 shrink-0"
                                            >
                                                Kosong
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <div v-else class="text-center py-4 text-xs text-slate-500 bg-white rounded-xl border border-slate-200">
                                Tidak ada data yang cocok dengan filter tampilan ini.
                            </div>

                            <div class="pt-1 flex justify-end">
                                <Link
                                    :href="`/students/${student.nisn || student.id}`"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-900 text-yellow-200 text-xs font-bold shadow-2xs active:scale-95"
                                >
                                    <span>Buka Rincian Siswa</span>
                                    <span class="material-symbols-outlined text-[15px]">arrow_forward</span>
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Empty State (Mobile) -->
                <div v-else class="bg-white rounded-2xl border border-slate-200 p-8 text-center">
                    <span class="material-symbols-outlined text-[36px] text-slate-300">fact_check</span>
                    <p class="text-sm font-bold text-slate-700 mt-2">Data siswa tidak ditemukan</p>
                    <p class="text-xs text-slate-500 mt-1">Coba ubah filter atau kata kunci pencarian Anda.</p>
                </div>

                <!-- Mobile Pagination -->
                <div v-if="totalEntries > 0 && perPage > 0" class="mt-4 space-y-2">
                    <div class="flex items-center justify-center gap-1.5 flex-wrap">
                        <button
                            type="button"
                            :disabled="currentPage <= 1"
                            @click="onPageChange(currentPage - 1)"
                            class="inline-flex items-center gap-1 px-3 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 font-semibold text-xs disabled:opacity-40 cursor-pointer"
                        >
                            <span class="material-symbols-outlined text-[16px]">chevron_left</span>
                        </button>
                        <template v-for="(p, idx) in visiblePages" :key="idx">
                            <span v-if="p === '...'" class="px-1.5 text-xs text-slate-400">...</span>
                            <button
                                v-else
                                type="button"
                                @click="onPageChange(p)"
                                :class="[
                                    'w-8 h-8 rounded-xl text-xs font-bold border transition-all cursor-pointer',
                                    currentPage === p ? 'bg-emerald-900 text-yellow-200 border-emerald-900' : 'bg-white text-slate-700 border-slate-200'
                                ]"
                            >
                                {{ p }}
                            </button>
                        </template>
                        <button
                            type="button"
                            :disabled="currentPage >= totalPages"
                            @click="onPageChange(currentPage + 1)"
                            class="inline-flex items-center gap-1 px-3 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 font-semibold text-xs disabled:opacity-40 cursor-pointer"
                        >
                            <span class="material-symbols-outlined text-[16px]">chevron_right</span>
                        </button>
                    </div>
                    <p class="text-center text-[11px] text-slate-400 font-medium">
                        Menampilkan {{ startEntry }} - {{ endEntry }} dari {{ totalEntries }} siswa
                    </p>
                </div>

                <!-- Mobile Filter Drawer -->
                <Teleport to="body">
                    <div
                        v-if="isMobileFilterDrawerOpen"
                        class="fixed inset-0 z-[70] flex items-end justify-center bg-slate-900/40 backdrop-blur-xs"
                        @click.self="isMobileFilterDrawerOpen = false"
                    >
                        <div class="w-full max-w-md bg-white rounded-t-3xl p-5 pb-[max(2rem,env(safe-area-inset-bottom))] shadow-2xl border border-slate-200 max-h-[85vh] overflow-y-auto">
                            <div class="w-12 h-1.5 bg-slate-200 rounded-full mx-auto mb-3"></div>
                            <div class="flex items-center justify-between mb-4 pb-2 border-b border-slate-100">
                                <div class="flex items-center gap-2">
                                    <span class="material-symbols-outlined text-[20px] text-emerald-800">filter_alt</span>
                                    <h3 class="text-sm font-bold text-slate-900">Filter Verval Data</h3>
                                </div>
                                <button
                                    type="button"
                                    @click="isMobileFilterDrawerOpen = false"
                                    class="w-7 h-7 rounded-full bg-slate-100 text-slate-500 flex items-center justify-center"
                                >
                                    <span class="material-symbols-outlined text-[18px]">close</span>
                                </button>
                            </div>

                            <!-- Unit -->
                            <div class="mb-4">
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Jenjang Pendidikan (Unit)</label>
                                <div class="space-y-1.5">
                                    <label
                                        v-for="u in unitOptions"
                                        :key="u.value"
                                        class="flex items-center justify-between p-2.5 rounded-xl border text-xs cursor-pointer"
                                        :class="activeUnitTab === u.value ? 'border-emerald-500 bg-emerald-50 font-bold text-emerald-950' : 'border-slate-200 text-slate-700'"
                                    >
                                        <span>{{ u.label }}</span>
                                        <input type="radio" name="verval_unit" :value="u.value" v-model="activeUnitTab" @change="currentPage = 1" class="text-emerald-900" />
                                    </label>
                                </div>
                            </div>

                            <!-- Angkatan -->
                            <div v-if="availableAngkatan.length > 0" class="mb-4">
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Angkatan</label>
                                <select
                                    v-model="angkatanFilter"
                                    @change="currentPage = 1"
                                    class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-xs font-medium text-slate-800 bg-white"
                                >
                                    <option v-for="opt in angkatanSelectOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                                </select>
                            </div>

                            <!-- Jenis Kelamin -->
                            <div class="mb-4">
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Jenis Kelamin</label>
                                <div class="grid grid-cols-3 gap-2">
                                    <button
                                        v-for="opt in jkSelectOptions"
                                        :key="`m-jk-${opt.value || 'all'}`"
                                        type="button"
                                        @click="jkFilter = opt.value; currentPage = 1"
                                        :class="[
                                            'py-2 px-3 rounded-xl border text-xs font-semibold cursor-pointer transition-colors text-center',
                                            jkFilter === opt.value
                                                ? opt.value === 'L'
                                                    ? 'border-blue-600 bg-blue-50 text-blue-950 font-bold'
                                                    : opt.value === 'P'
                                                        ? 'border-rose-600 bg-rose-50 text-rose-950 font-bold'
                                                        : 'border-emerald-600 bg-emerald-50 text-emerald-950 font-bold'
                                                : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                                        ]"
                                    >
                                        {{ opt.value === '' ? 'Semua' : opt.label }}
                                    </button>
                                </div>
                            </div>

                            <!-- Kategori Rincian -->
                            <div class="mb-4">
                                <div class="flex items-center justify-between mb-2">
                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Kategori Rincian</label>
                                    <button
                                        type="button"
                                        @click="isMobileFilterDrawerOpen = false; showPrintFilterModal = true"
                                        class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-800 hover:underline cursor-pointer"
                                    >
                                        <span class="material-symbols-outlined text-[14px]">visibility</span>
                                        <span>Atur Item Cetak Berkas</span>
                                    </button>
                                </div>
                                <select
                                    v-model="activeCategory"
                                    @change="currentPage = 1"
                                    class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-xs font-medium text-slate-800 bg-white"
                                >
                                    <option v-for="opt in categorySelectOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                                </select>
                            </div>

                            <!-- Status Kelengkapan -->
                            <div class="mb-4">
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Kelengkapan Data</label>
                                <select
                                    v-model="completenessFilter"
                                    @change="currentPage = 1"
                                    class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-xs font-medium text-slate-800 bg-white"
                                >
                                    <option v-for="opt in completenessSelectOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                                </select>
                            </div>

                            <!-- Urutan -->
                            <div class="mb-5">
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Urutkan Berdasarkan</label>
                                <div class="grid grid-cols-2 gap-2">
                                    <button
                                        type="button"
                                        @click="handleSort('nama')"
                                        :class="['py-2 px-3 rounded-xl border text-xs font-semibold', sortBy === 'nama' ? 'border-emerald-600 bg-emerald-50 text-emerald-950' : 'border-slate-200 text-slate-700']"
                                    >
                                        Nama {{ sortBy === 'nama' ? (sortDirection === 'asc' ? '(A-Z)' : '(Z-A)') : '' }}
                                    </button>
                                    <button
                                        type="button"
                                        @click="handleSort('filled_count')"
                                        :class="['py-2 px-3 rounded-xl border text-xs font-semibold', sortBy === 'filled_count' ? 'border-emerald-600 bg-emerald-50 text-emerald-950' : 'border-slate-200 text-slate-700']"
                                    >
                                        Jumlah Isi {{ sortBy === 'filled_count' ? (sortDirection === 'asc' ? '(Sedikit)' : '(Banyak)') : '' }}
                                    </button>
                                </div>
                            </div>

                            <div class="flex items-center gap-2 pt-2 border-t border-slate-100">
                                <button type="button" @click="resetFilters" class="flex-1 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Reset</button>
                                <button type="button" @click="isMobileFilterDrawerOpen = false" class="flex-1 py-2 rounded-xl bg-emerald-900 text-yellow-200 text-xs font-bold">Terapkan</button>
                            </div>
                        </div>
                    </div>
                </Teleport>
            </div>

            <!-- ============================================================ -->
            <!-- TAMPILAN DESKTOP (hidden md:block) - TABEL LENGKAP VERVAL     -->
            <!-- ============================================================ -->
            <div class="hidden md:block">
                <!-- Header Desktop -->
                <div class="mb-5 flex flex-row items-center justify-between gap-4">
                    <div class="min-w-0">
                        <h1 class="text-xl sm:text-2xl md:text-[26px] font-bold text-slate-900 tracking-tight leading-tight">
                            Verval Data Siswa
                        </h1>
                        <p class="text-[13.5px] text-slate-500 mt-1 font-medium">
                            Verifikasi kelengkapan <strong class="text-slate-700">{{ visibleFields.length }}</strong> kolom
                            <span v-if="activeCategory === 'cetak_berkas'"> cetak berkas identitas</span>
                            <span v-else> rincian data</span> untuk
                            <strong class="text-slate-700">{{ filteredStudents.length }}</strong> siswa
                            <span v-if="activeUnitTab !== 'all'"> di unit <strong class="text-slate-700">{{ activeUnitTabLabel }}</strong></span>
                            • Rata-rata terisi <strong class="text-emerald-800">{{ averageCompleteness }}%</strong>
                        </p>
                    </div>

                    <div class="flex items-center gap-2.5 shrink-0">
                        <button
                            type="button"
                            @click="showPrintFilterModal = true"
                            :class="[
                                'inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border text-[13px] font-bold shadow-2xs transition-all cursor-pointer active:scale-95',
                                activeCategory === 'cetak_berkas'
                                    ? 'bg-emerald-900 border-emerald-900 text-yellow-200 hover:bg-emerald-800'
                                    : 'bg-emerald-50 border-emerald-300 text-emerald-950 hover:bg-emerald-100'
                            ]"
                            title="Pilih item data sesuai Cetak Berkas Identitas Siswa"
                        >
                            <span class="material-symbols-outlined text-[18px]">visibility</span>
                            <span>Filter Cetak Berkas</span>
                            <span
                                :class="[
                                    'px-1.5 py-0.5 rounded-md text-[11px] font-bold leading-none',
                                    activeCategory === 'cetak_berkas' ? 'bg-yellow-200 text-emerald-950' : 'bg-emerald-800 text-white'
                                ]"
                            >
                                {{ selectedPrintItemCount }}/{{ printIdentityItems.length }}
                            </span>
                        </button>
                        <Link
                            href="/students"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-[13px] font-semibold shadow-2xs transition-colors"
                        >
                            <span class="material-symbols-outlined text-[18px] text-emerald-700">groups</span>
                            <span>Data Siswa</span>
                        </Link>
                    </div>
                </div>

                <!-- Toolbar Desktop -->
                <div class="mb-4 space-y-3">
                    <!-- Row 1: Status Tabs + Unit / Category / Per Page -->
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="bg-slate-100 p-1 rounded-full inline-flex items-center gap-0.5 border border-slate-200/90 shrink-0">
                            <button
                                v-for="tab in statusTabs"
                                :key="tab.key"
                                type="button"
                                @click="statusFilter = tab.key; currentPage = 1"
                                :class="[
                                    'inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-[13px] transition-all duration-150 cursor-pointer shrink-0',
                                    statusFilter === tab.key
                                        ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300 shadow-2xs'
                                        : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent'
                                ]"
                            >
                                <span>{{ tab.label }}</span>
                                <span
                                    :class="[
                                        'px-2 py-0.5 rounded-full text-[11px] leading-none',
                                        statusFilter === tab.key ? 'bg-emerald-900 text-yellow-200 font-bold' : 'bg-slate-200/90 text-slate-600 font-semibold'
                                    ]"
                                >
                                    {{ tab.count }}
                                </span>
                            </button>
                        </div>

                        <div class="flex items-center gap-2 flex-wrap">
                            <AppSelect
                                :model-value="activeUnitTab"
                                :options="unitOptions"
                                icon="school"
                                title="Jenjang Pendidikan"
                                placement="right"
                                @update:model-value="onUnitChange"
                            />
                            <AppSelect
                                :model-value="angkatanFilter"
                                :options="angkatanSelectOptions"
                                icon="groups"
                                title="Filter Angkatan"
                                placement="right"
                                @update:model-value="(val) => { angkatanFilter = val; currentPage = 1; }"
                            />
                            <AppSelect
                                :model-value="jkFilter"
                                :options="jkSelectOptions"
                                icon="wc"
                                title="Filter Jenis Kelamin"
                                placement="right"
                                @update:model-value="(val) => { jkFilter = val; currentPage = 1; }"
                            />
                            <AppSelect
                                :model-value="activeCategory"
                                :options="categorySelectOptions"
                                icon="view_column"
                                title="Filter Kategori Rincian"
                                placement="right"
                                @update:model-value="(val) => { activeCategory = val; currentPage = 1; }"
                            />
                            <AppSelect
                                :model-value="completenessFilter"
                                :options="completenessSelectOptions"
                                icon="checklist"
                                title="Filter Kelengkapan"
                                placement="right"
                                @update:model-value="(val) => { completenessFilter = val; currentPage = 1; }"
                            />
                            <AppSelect
                                :model-value="perPage"
                                :options="perPageOptions"
                                title="Jumlah data per halaman"
                                placement="right"
                                @update:model-value="onPerPageChange"
                            />
                        </div>
                    </div>

                    <!-- Row 2: Search Bar + Legend -->
                    <div class="flex items-center justify-between gap-3">
                        <div class="relative flex-1 min-w-0">
                            <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-[19px] pointer-events-none">
                                search
                            </span>
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Cari nama siswa, NISN, NIPD, unit, kelas, atau angkatan..."
                                class="w-full pl-11 pr-10 py-2.5 bg-white border border-slate-300 rounded-xl text-[13.5px] text-slate-700 placeholder:text-slate-400 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 shadow-2xs"
                                @input="currentPage = 1"
                            />
                            <button
                                v-if="searchQuery"
                                type="button"
                                @click="searchQuery = ''; currentPage = 1"
                                class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 p-1 rounded-full cursor-pointer"
                            >
                                <span class="material-symbols-outlined text-[17px]">close</span>
                            </button>
                        </div>

                        <div class="flex items-center gap-2 shrink-0 text-xs text-slate-600 bg-slate-50 border border-slate-200 px-3 py-2 rounded-xl">
                            <span class="font-semibold text-slate-500">Keterangan:</span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">Isi</span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700 border border-rose-300">Kosong</span>
                        </div>
                    </div>

                    <!-- Active Filter Chips Desktop -->
                    <div v-if="activeFilterChips.length > 0" class="flex items-center gap-1.5 flex-wrap">
                        <span class="text-[11px] font-medium text-slate-400">Filter Aktif:</span>
                        <span
                            v-for="chip in activeFilterChips"
                            :key="chip.id"
                            class="inline-flex items-center gap-1 pl-2.5 pr-1.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-950 border border-emerald-300"
                        >
                            <span>{{ chip.label }}</span>
                            <button type="button" @click="chip.onRemove" class="w-3.5 h-3.5 rounded-full hover:bg-emerald-200 flex items-center justify-center cursor-pointer">
                                <span class="material-symbols-outlined text-[12px]">close</span>
                            </button>
                        </span>
                        <button
                            type="button"
                            @click="resetFilters"
                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold text-rose-700 bg-rose-50 border border-rose-200 hover:bg-rose-100 cursor-pointer"
                        >
                            <span class="material-symbols-outlined text-[13px]">restart_alt</span>
                            <span>Reset</span>
                        </button>
                    </div>
                </div>

                <!-- Table Container (Desktop) -->
                <div class="bg-white rounded-xl border border-emerald-800 shadow-[0_4px_25px_rgba(0,40,20,0.08)] overflow-hidden">
                    <div class="overflow-x-auto custom-scrollbar-x">
                        <table class="w-full text-left border-collapse whitespace-nowrap">
                            <thead>
                                <!-- Baris Grup Kategori Rincian -->
                                <tr>
                                    <th
                                        colspan="3"
                                        class="sticky left-0 z-30 bg-emerald-950 text-emerald-100 px-3 py-2 text-[10.5px] font-bold uppercase tracking-wider border-b border-r border-emerald-800 text-center"
                                    >
                                        Identitas &amp; Ringkasan Kelengkapan
                                    </th>
                                    <th
                                        v-for="group in visibleCategoryGroups"
                                        :key="group.key"
                                        :colspan="group.colspan"
                                        :class="[
                                            'px-3 py-2 text-[10.5px] font-bold uppercase tracking-wider border-b border-r border-emerald-800/80 text-center',
                                            categoryHeaderTint(group.key)
                                        ]"
                                    >
                                        {{ group.label }} ({{ group.colspan }})
                                    </th>
                                </tr>

                                <!-- Baris Nama Kolom -->
                                <tr class="bg-emerald-800 text-white border-b border-emerald-900">
                                    <!-- Kolom 1: No -->
                                    <th class="sticky left-0 z-30 bg-emerald-800 py-3 px-2 w-[48px] min-w-[48px] max-w-[48px] text-center text-[11px] font-bold uppercase tracking-wider border-r border-emerald-700/70">
                                        No
                                    </th>

                                    <!-- Kolom 2: Nama Siswa -->
                                    <th
                                        @click="handleSort('nama')"
                                        :class="[
                                            'sticky left-[48px] z-30 bg-emerald-800 py-3 px-3.5 w-[230px] min-w-[230px] max-w-[230px] text-[11px] font-bold uppercase tracking-wider cursor-pointer select-none border-r border-emerald-700/70',
                                            sortBy === 'nama' ? 'text-yellow-200' : 'text-white hover:text-yellow-200'
                                        ]"
                                    >
                                        <div class="inline-flex items-center gap-1">
                                            <span>Nama Siswa</span>
                                            <span class="material-symbols-outlined text-[14px]" :class="sortBy === 'nama' ? 'text-yellow-300' : 'text-emerald-300/60'">
                                                {{ sortBy === 'nama' ? (sortDirection === 'asc' ? 'arrow_upward' : 'arrow_downward') : 'unfold_more' }}
                                            </span>
                                        </div>
                                    </th>

                                    <!-- Kolom 3 (Setelah Nama): Jumlah Data yg Isi (..../,,,, isi) -->
                                    <th
                                        @click="handleSort('filled_count')"
                                        :class="[
                                            'sticky left-[278px] z-30 bg-emerald-800 py-3 px-3 w-[135px] min-w-[135px] max-w-[135px] text-center text-[11px] font-bold uppercase tracking-wider cursor-pointer select-none border-r-2 border-emerald-950 shadow-[4px_0_8px_-2px_rgba(0,0,0,0.18)]',
                                            sortBy === 'filled_count' ? 'text-yellow-200' : 'text-white hover:text-yellow-200'
                                        ]"
                                    >
                                        <div class="inline-flex items-center justify-center gap-1">
                                            <span>Jumlah Isi</span>
                                            <span class="material-symbols-outlined text-[14px]" :class="sortBy === 'filled_count' ? 'text-yellow-300' : 'text-emerald-300/60'">
                                                {{ sortBy === 'filled_count' ? (sortDirection === 'asc' ? 'arrow_upward' : 'arrow_downward') : 'unfold_more' }}
                                            </span>
                                        </div>
                                    </th>

                                    <!-- Kolom 4..N: Semua Data Rincian -->
                                    <th
                                        v-for="field in visibleFields"
                                        :key="field.key"
                                        class="py-3 px-2.5 text-center text-[11px] font-bold uppercase tracking-wider border-r border-emerald-700/50 min-w-[92px]"
                                    >
                                        {{ field.label }}
                                    </th>
                                </tr>
                            </thead>

                            <tbody class="divide-y divide-slate-200 text-xs">
                                <tr
                                    v-for="(student, index) in paginatedStudents"
                                    :key="student.id"
                                    class="group hover:bg-emerald-50/40 transition-colors"
                                >
                                    <!-- No -->
                                    <td class="sticky left-0 z-20 bg-white group-hover:bg-emerald-50 py-2.5 px-2 text-center text-slate-500 font-semibold border-r border-slate-200">
                                        {{ (perPage === 0 ? 0 : (currentPage - 1) * perPage) + index + 1 }}
                                    </td>

                                    <!-- Nama Siswa -->
                                    <td class="sticky left-[48px] z-20 bg-white group-hover:bg-emerald-50 py-2.5 px-3.5 w-[230px] min-w-[230px] max-w-[230px] border-r border-slate-200">
                                        <div class="min-w-0">
                                            <Link
                                                :href="`/students/${student.nisn || student.id}`"
                                                class="font-bold text-slate-900 hover:text-emerald-800 block truncate"
                                                :title="student.nama"
                                            >
                                                {{ student.nama }}
                                            </Link>
                                            <div class="text-[10.5px] text-slate-500 truncate mt-0.5">
                                                <span class="font-mono">{{ student.nisn || '-' }}</span>
                                                <span v-if="student.unit"> • {{ student.unit }}</span>
                                                <span v-if="student.kelas"> • {{ student.kelas }}</span>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Jumlah Data Isi (..../,,,, isi) -->
                                    <td class="sticky left-[278px] z-20 bg-white group-hover:bg-emerald-50 py-2.5 px-3 w-[135px] min-w-[135px] max-w-[135px] text-center border-r-2 border-slate-300 shadow-[4px_0_8px_-4px_rgba(15,23,42,0.12)]">
                                        <div class="flex flex-col items-center gap-1">
                                            <span
                                                :class="[
                                                    'inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border',
                                                    getCompletenessBadgeClass(student)
                                                ]"
                                            >
                                                {{ student.filled_count }}/{{ student.total_fields }} Isi
                                            </span>
                                            <div class="w-full max-w-[92px] h-1 bg-slate-100 rounded-full overflow-hidden">
                                                <div
                                                    class="h-full rounded-full"
                                                    :class="getCompletenessBarClass(student)"
                                                    :style="{ width: `${getCompletenessPercent(student)}%` }"
                                                ></div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Status Isi / Kosong per Kolom Rincian -->
                                    <td
                                        v-for="field in visibleFields"
                                        :key="field.key"
                                        class="py-2.5 px-2 text-center border-r border-slate-100"
                                    >
                                        <span
                                            v-if="student.statuses?.[field.key]"
                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300"
                                        >
                                            Isi
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700 border border-rose-300"
                                        >
                                            Kosong
                                        </span>
                                    </td>
                                </tr>

                                <tr v-if="paginatedStudents.length === 0">
                                    <td :colspan="3 + visibleFields.length" class="py-12 text-center text-slate-500">
                                        <div class="flex flex-col items-center justify-center">
                                            <span class="material-symbols-outlined text-[40px] text-slate-300 mb-2">fact_check</span>
                                            <p class="text-sm font-bold text-slate-700">Tidak ada data siswa yang cocok</p>
                                            <p class="text-xs text-slate-500 mt-0.5">Ubah filter atau kata kunci pencarian untuk melihat data verval.</p>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination Footer Desktop -->
                    <div
                        v-if="totalEntries > 0"
                        class="px-4 py-3 bg-slate-50/90 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-3"
                    >
                        <p class="text-xs text-slate-600 font-medium">
                            Menampilkan <strong class="text-slate-900">{{ startEntry }}</strong> sampai
                            <strong class="text-slate-900">{{ endEntry }}</strong> dari
                            <strong class="text-slate-900">{{ totalEntries }}</strong> siswa
                        </p>

                        <div v-if="perPage > 0 && totalPages > 1" class="flex items-center gap-1.5">
                            <button
                                type="button"
                                :disabled="currentPage <= 1"
                                @click="onPageChange(currentPage - 1)"
                                class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 text-xs font-semibold hover:bg-slate-50 disabled:opacity-40 cursor-pointer"
                            >
                                Sebelumnya
                            </button>
                            <template v-for="(p, idx) in visiblePages" :key="idx">
                                <span v-if="p === '...'" class="px-1.5 text-xs text-slate-400">...</span>
                                <button
                                    v-else
                                    type="button"
                                    @click="onPageChange(p)"
                                    :class="[
                                        'w-8 h-8 rounded-lg text-xs font-bold border transition-all cursor-pointer',
                                        currentPage === p ? 'bg-emerald-800 text-yellow-200 border-emerald-800' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'
                                    ]"
                                >
                                    {{ p }}
                                </button>
                            </template>
                            <button
                                type="button"
                                :disabled="currentPage >= totalPages"
                                @click="onPageChange(currentPage + 1)"
                                class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 text-xs font-semibold hover:bg-slate-50 disabled:opacity-40 cursor-pointer"
                            >
                                Berikutnya
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Handle: Filter Data Sesuai Cetak Berkas Identitas Siswa -->
        <Teleport to="body">
            <div
                v-if="showPrintFilterModal"
                class="fixed inset-0 z-[75] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/50 backdrop-blur-xs"
                @click.self="showPrintFilterModal = false"
            >
                <div class="w-full sm:max-w-3xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200 max-h-[90vh] flex flex-col overflow-hidden">
                    <!-- Modal Header -->
                    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-3 shrink-0">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-900 flex items-center justify-center shrink-0">
                                <span class="material-symbols-outlined text-[20px]">visibility</span>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-sm font-bold text-slate-900 uppercase tracking-wide truncate">
                                    Tampilkan / Sembunyikan List Identitas Siswa
                                </h3>
                                <p class="text-[11.5px] text-slate-500 truncate">
                                    Pilih item sesuai Cetak Berkas Identitas untuk memfilter kolom &amp; hitungan kelengkapan verval
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="showPrintFilterModal = false"
                            class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center cursor-pointer shrink-0"
                        >
                            <span class="material-symbols-outlined text-[18px]">close</span>
                        </button>
                    </div>

                    <!-- Quick Preset Buttons -->
                    <div class="px-5 py-3 bg-slate-50 border-b border-slate-200 flex items-center gap-2 flex-wrap shrink-0">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider mr-1">Aksi Cepat:</span>
                        <button
                            type="button"
                            @click="checkAllPrintItems"
                            class="px-2.5 py-1 rounded-lg bg-white border border-slate-300 hover:bg-emerald-50 hover:border-emerald-300 text-[11px] font-semibold text-slate-700 cursor-pointer"
                        >
                            Centang Semua
                        </button>
                        <button
                            type="button"
                            @click="syncPrintItemsWithTemplate"
                            class="px-2.5 py-1 rounded-lg bg-white border border-slate-300 hover:bg-emerald-50 hover:border-emerald-300 text-[11px] font-semibold text-emerald-800 cursor-pointer"
                        >
                            Ikuti Template Cetak Aktif
                        </button>
                        <button
                            type="button"
                            @click="uncheckWaliPrintItems"
                            class="px-2.5 py-1 rounded-lg bg-white border border-slate-300 hover:bg-rose-50 hover:border-rose-300 text-[11px] font-semibold text-rose-700 cursor-pointer"
                        >
                            Tanpa Data Wali
                        </button>
                    </div>

                    <!-- Checklist Body (2-Column Grid Identical to Template Editor) -->
                    <div class="p-5 overflow-y-auto flex-1">
                        <div class="bg-[#f7f7f2] p-4 rounded-2xl border border-slate-200/90 space-y-3">
                            <div>
                                <h4 class="font-bold text-xs uppercase tracking-wider text-emerald-900 flex items-center gap-1.5">
                                    <span class="material-symbols-outlined text-[17px]">visibility</span>
                                    <span>Tampilkan / Sembunyikan List Identitas Siswa</span>
                                </h4>
                                <p class="text-xs text-slate-600 mt-1">
                                    Centang item yang ingin diverval sesuai lembar cetak identitas siswa. Jumlah data terisi akan dihitung otomatis berdasarkan item terpilih.
                                </p>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                                <label
                                    v-for="item in printIdentityItems"
                                    :key="item.key"
                                    :class="[
                                        'flex items-center justify-between gap-2 p-2.5 bg-white rounded-xl border transition-colors',
                                        item.alwaysShownInMainColumn
                                            ? 'border-emerald-200 bg-emerald-50/40 cursor-default'
                                            : 'border-slate-200/90 hover:bg-emerald-50/40 hover:border-emerald-300 cursor-pointer'
                                    ]"
                                >
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <input
                                            type="checkbox"
                                            v-model="printChecklist[item.key]"
                                            :disabled="Boolean(item.alwaysShownInMainColumn)"
                                            class="w-4 h-4 rounded accent-emerald-900 text-emerald-900 border-slate-300 focus:ring-emerald-700 cursor-pointer shrink-0"
                                        />
                                        <span class="select-none text-xs text-slate-800 font-semibold leading-snug">
                                            {{ item.label }}
                                        </span>
                                    </div>
                                    <span
                                        v-if="item.alwaysShownInMainColumn"
                                        class="text-[10px] font-bold text-emerald-800 bg-emerald-100 px-2 py-0.5 rounded-md shrink-0"
                                    >
                                        Kolom Nama
                                    </span>
                                    <span
                                        v-else
                                        class="text-[10px] font-medium text-slate-400 shrink-0"
                                    >
                                        {{ item.fields.length }} kol
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Modal Footer -->
                    <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shrink-0 pb-[max(1rem,env(safe-area-inset-bottom))] sm:pb-3.5">
                        <div class="text-xs text-slate-600 font-medium">
                            Terpilih <strong class="text-emerald-900">{{ selectedPrintItemCount }}</strong> item
                            (<strong class="text-emerald-900">{{ selectedPrintFieldKeys.size }}</strong> kolom tabel verval)
                        </div>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="clearPrintFilterToAll"
                                class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-xs font-semibold text-slate-700 cursor-pointer"
                            >
                                Tampilkan Semua ({{ vervalFields.length }})
                            </button>
                            <button
                                type="button"
                                @click="applyPrintFilter"
                                :disabled="selectedPrintFieldKeys.size === 0"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-xs font-bold shadow-xs cursor-pointer disabled:opacity-50"
                            >
                                <span class="material-symbols-outlined text-[16px]">check</span>
                                <span>Terapkan Filter</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>

<style scoped>
.custom-scrollbar-x {
    scrollbar-width: thin;
    scrollbar-color: #065f46 #f1f5f9;
}

.custom-scrollbar-x::-webkit-scrollbar {
    height: 8px;
}

.custom-scrollbar-x::-webkit-scrollbar-track {
    background: #f1f5f9;
}

.custom-scrollbar-x::-webkit-scrollbar-thumb {
    background-color: #065f46;
    border-radius: 9999px;
}
</style>

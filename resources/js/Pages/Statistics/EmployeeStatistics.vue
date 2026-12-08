<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import { Head, Link, Deferred } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    BADGE_COLORS,
    getGenderBadgeClass,
    getGenderShortLabel,
    getStatusKeaktifanBadgeClass,
} from '@/Utils/studentBadges';
import { Bar } from 'vue-chartjs';
import {
    Chart as ChartJS,
    CategoryScale,
    LinearScale,
    BarElement,
    Title,
    Tooltip,
    Legend,
} from 'chart.js';
import ChartDataLabels from 'chartjs-plugin-datalabels';

ChartJS.register(
    CategoryScale,
    LinearScale,
    BarElement,
    Title,
    Tooltip,
    Legend,
    ChartDataLabels
);

defineOptions({
    layout: AppLayout,
});

const props = defineProps({
    employees: {
        type: Array,
        default: () => [],
    },
    metrics: {
        type: Object,
        default: () => ({
            total: 0,
            active: 0,
            inactive: 0,
            male: 0,
            female: 0,
        }),
    },
    unitStats: {
        type: Array,
        default: () => [],
    },
    employmentTypeStats: {
        type: Array,
        default: () => [],
    },
});

// ============================================================
// Sticky Mobile Title Observer (Identik dengan StudentStatistics)
// ============================================================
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

// ============================================================
// Filter State (Unit Kerja & Status Keaktifan)
// ============================================================
const activeUnit = ref('all');
const statusFilter = ref('aktif'); // 'aktif' | 'semua' | 'pensiun' | 'non-aktif'
const chartMode = ref('unit'); // 'unit' | 'year'
const showEmployeesTab = ref(false);
const showKependidikanInChart = ref(true);
const selectedChartGroup = ref('');
const employeeGenderTab = ref('all'); // 'all' | 'L' | 'P'
const employeeRoleTab = ref('all'); // 'all' | 'pendidik' | 'kependidikan'
const employeeSearchQuery = ref('');
const chartKey = ref(0);

function getShortUnitLabel(unitName) {
    const raw = String(unitName || '').trim();
    const upper = raw.toUpperCase();
    if (!raw) return 'Belum Ditugaskan';
    if (upper.includes('SDIT') || upper.includes('SD IT') || upper === 'SD') return 'SDIT';
    if (upper.includes('SMPIT') || upper.includes('SMP IT') || upper === 'SMP') return 'SMPIT';
    if (upper.includes('SMAIT') || upper.includes('SMA IT') || upper === 'SMA') return 'SMAIT';
    if (upper.includes('PPTQ') || upper.includes('PESANTREN') || upper.includes('PONDOK')) return 'PPTQ';
    if (upper.includes('YAYASAN')) return 'Yayasan';
    return raw;
}

function getEmployeeUnits(emp) {
    if (Array.isArray(emp?.units) && emp.units.length > 0) {
        return emp.units.map((u) => String(u).trim()).filter(Boolean);
    }
    if (emp?.unit_kerja) {
        return [String(emp.unit_kerja).trim()];
    }
    return [];
}

function matchesUnit(emp, targetUnit) {
    if (targetUnit === 'all') return true;
    const empUnits = getEmployeeUnits(emp);
    if (targetUnit === '__unassigned__') return empUnits.length === 0;
    return empUnits.some((u) => getShortUnitLabel(u).toUpperCase() === targetUnit.toUpperCase() || u.toUpperCase() === targetUnit.toUpperCase());
}

function normalizeStatusCategory(status) {
    const s = String(status || 'aktif').toLowerCase().trim();
    if (s === 'aktif') return 'aktif';
    if (s === 'pensiun') return 'pensiun';
    return 'non-aktif';
}

function matchesStatusFilter(emp, filterVal) {
    if (filterVal === 'semua') return true;
    return normalizeStatusCategory(emp?.status_keaktifan) === filterVal;
}

function isTenagaPendidik(emp) {
    const jenis = String(emp?.jenis_kepegawaian || '').toLowerCase();
    const jabatan = String(emp?.jabatan || '').toLowerCase();
    return jenis.includes('pendidik') && !jenis.includes('kependidikan')
        ? true
        : (jenis.includes('kependidikan')
            ? false
            : (jabatan.includes('guru') || jabatan.includes('ustadz') || jabatan.includes('pembimbing') || jabatan.includes('mudir') || jabatan.includes('kepala')));
}

function isTenagaKependidikan(emp) {
    const jenis = String(emp?.jenis_kepegawaian || '').toLowerCase();
    if (jenis.includes('kependidikan')) return true;
    return !isTenagaPendidik(emp) && Boolean(jenis || emp?.jabatan);
}

const unitTabs = computed(() => {
    const fixedTabs = [
        { id: 'SDIT', label: 'SDIT', icon: 'school' },
        { id: 'SMPIT', label: 'SMPIT', icon: 'domain' },
        { id: 'SMAIT', label: 'SMAIT', icon: 'account_balance' },
        { id: 'PPTQ', label: 'PPTQ', icon: 'mosque' },
        { id: 'Yayasan', label: 'Yayasan', icon: 'corporate_fare' },
    ];

    const availableSet = new Set();
    props.employees.forEach((emp) => {
        getEmployeeUnits(emp).forEach((u) => availableSet.add(getShortUnitLabel(u)));
    });

    const tabs = [{ id: 'all', label: 'Semua', icon: 'groups' }];
    fixedTabs.forEach((t) => {
        if (availableSet.has(t.id) || props.employees.length === 0) {
            tabs.push(t);
            availableSet.delete(t.id);
        }
    });

    Array.from(availableSet).sort().forEach((extra) => {
        tabs.push({ id: extra, label: extra, icon: 'apartment' });
    });

    return tabs;
});

const activeUnitLabel = computed(() => {
    if (activeUnit.value === 'all') return 'Semua Unit';
    return unitTabs.value.find((t) => t.id === activeUnit.value)?.label ?? activeUnit.value;
});

const isDifferentFromDefault = computed(() => activeUnit.value !== 'all' || statusFilter.value !== 'aktif');

function resetFilters() {
    activeUnit.value = 'all';
    statusFilter.value = 'aktif';
    selectedChartGroup.value = '';
    employeeGenderTab.value = 'all';
    employeeRoleTab.value = 'all';
    employeeSearchQuery.value = '';
    showEmployeesTab.value = false;
}

// ============================================================
// Data Pegawai Terfilter
// ============================================================
const unitScopedEmployees = computed(() => {
    return (props.employees || []).filter((e) => matchesUnit(e, activeUnit.value));
});

const filteredEmployees = computed(() => {
    return unitScopedEmployees.value.filter((e) => matchesStatusFilter(e, statusFilter.value));
});

const statusCounts = computed(() => {
    let active = 0;
    let pensiun = 0;
    let nonAktif = 0;

    unitScopedEmployees.value.forEach((e) => {
        const cat = normalizeStatusCategory(e.status_keaktifan);
        if (cat === 'aktif') active++;
        else if (cat === 'pensiun') pensiun++;
        else nonAktif++;
    });

    return {
        total: unitScopedEmployees.value.length,
        active,
        pensiun,
        nonAktif,
    };
});

const displayMetrics = computed(() => {
    const list = filteredEmployees.value;
    if (list.length === 0 && (props.employees || []).length === 0) {
        return {
            total: props.metrics.total || 0,
            active: props.metrics.active || 0,
            inactive: props.metrics.inactive || 0,
            male: props.metrics.male || 0,
            female: props.metrics.female || 0,
            pendidik: 0,
            kependidikan: 0,
            lainnya: 0,
        };
    }

    let male = 0;
    let female = 0;
    let pendidik = 0;
    let kependidikan = 0;
    let lainnya = 0;

    list.forEach((e) => {
        const jk = String(e.jk || '').toUpperCase().trim();
        if (jk === 'L') male++;
        else if (jk === 'P') female++;

        if (isTenagaPendidik(e)) pendidik++;
        else if (isTenagaKependidikan(e)) kependidikan++;
        else lainnya++;
    });

    return {
        total: list.length,
        active: statusCounts.value.active,
        inactive: statusCounts.value.pensiun + statusCounts.value.nonAktif,
        male,
        female,
        pendidik,
        kependidikan,
        lainnya,
    };
});

const genderTotal = computed(() => displayMetrics.value.male + displayMetrics.value.female);
const malePercentage = computed(() => (genderTotal.value > 0 ? Math.round((displayMetrics.value.male / genderTotal.value) * 100) : 0));
const femalePercentage = computed(() => (genderTotal.value > 0 ? 100 - malePercentage.value : 0));

const roleBreakdown = computed(() => {
    const { pendidik, kependidikan, lainnya } = displayMetrics.value;
    const total = pendidik + kependidikan + lainnya;
    let pendidikPct = 0;
    let kependidikanPct = 0;
    let lainnyaPct = 0;

    if (total > 0) {
        pendidikPct = Math.round((pendidik / total) * 100);
        if (lainnya > 0) {
            kependidikanPct = Math.round((kependidikan / total) * 100);
            lainnyaPct = Math.max(0, 100 - pendidikPct - kependidikanPct);
        } else {
            kependidikanPct = Math.max(0, 100 - pendidikPct);
        }
    }

    return {
        total,
        pendidik,
        kependidikan,
        lainnya,
        pendidikPct,
        kependidikanPct,
        lainnyaPct,
    };
});

// ============================================================
// Chart.js Data (Per Unit Kerja atau Per Tahun Masuk TMT)
// ============================================================
watch([activeUnit, statusFilter, chartMode, showKependidikanInChart, selectedChartGroup, () => props.employees], () => {
    chartKey.value++;
});

watch(activeUnit, () => {
    selectedChartGroup.value = '';
});

const chartBuckets = computed(() => {
    if (chartMode.value === 'year') {
        const yearMap = new Map();
        filteredEmployees.value.forEach((emp) => {
            const label = emp.tahun_masuk || 'Tanpa TMT';
            if (!yearMap.has(label)) {
                yearMap.set(label, { label, pendidik: 0, kependidikan: 0, total: 0 });
            }
            const bucket = yearMap.get(label);
            if (isTenagaPendidik(emp)) bucket.pendidik++;
            else bucket.kependidikan++;
            bucket.total++;
        });

        return Array.from(yearMap.values()).sort((a, b) => {
            if (a.label === 'Tanpa TMT') return 1;
            if (b.label === 'Tanpa TMT') return -1;
            return a.label.localeCompare(b.label, 'id', { numeric: true });
        });
    }

    // Mode Per Unit Kerja (menggunakan daftar unit aktif tiap pegawai)
    const unitMap = new Map();
    const seedEmployees = filteredEmployees.value;

    if (seedEmployees.length === 0 && props.unitStats.length > 0 && activeUnit.value === 'all') {
        return props.unitStats.map((u) => ({
            label: getShortUnitLabel(u.unit),
            pendidik: u.total,
            kependidikan: 0,
            total: u.total,
        }));
    }

    seedEmployees.forEach((emp) => {
        const units = getEmployeeUnits(emp);
        const labels = units.length > 0
            ? [...new Set(units.map((u) => getShortUnitLabel(u)))]
            : ['Belum Ditugaskan'];

        labels.forEach((lbl) => {
            if (activeUnit.value !== 'all' && lbl.toUpperCase() !== activeUnitLabel.value.toUpperCase()) {
                return;
            }
            if (!unitMap.has(lbl)) {
                unitMap.set(lbl, { label: lbl, pendidik: 0, kependidikan: 0, total: 0 });
            }
            const bucket = unitMap.get(lbl);
            if (isTenagaPendidik(emp)) bucket.pendidik++;
            else bucket.kependidikan++;
            bucket.total++;
        });
    });

    const preferredOrder = ['Yayasan', 'SDIT', 'SMPIT', 'SMAIT', 'PPTQ', 'Belum Ditugaskan'];
    return Array.from(unitMap.values()).sort((a, b) => {
        const ia = preferredOrder.indexOf(a.label);
        const ib = preferredOrder.indexOf(b.label);
        if (ia !== -1 && ib !== -1) return ia - ib;
        if (ia !== -1) return -1;
        if (ib !== -1) return 1;
        return b.total - a.total || a.label.localeCompare(b.label, 'id');
    });
});

const staffChartData = computed(() => {
    const list = chartBuckets.value;
    const isHighlighted = (lbl) => selectedChartGroup.value && selectedChartGroup.value === lbl;

    const labels = list.map((item) => item.label);
    const pendidikData = list.map((item) => item.pendidik);
    const kependidikanData = list.map((item) => item.kependidikan);

    const datasets = [
        {
            type: 'bar',
            label: 'Tenaga Pendidik',
            data: pendidikData,
            backgroundColor: list.map((item) => (isHighlighted(item.label) ? '#047857' : '#10b981')),
            hoverBackgroundColor: list.map((item) => (isHighlighted(item.label) ? '#065f46' : '#059669')),
            borderWidth: list.map((item) => (isHighlighted(item.label) ? 2 : 0)),
            borderColor: '#064e3b',
            borderRadius: list.map((item) =>
                showKependidikanInChart.value && item.kependidikan > 0
                    ? { topLeft: 0, topRight: 0, bottomLeft: 6, bottomRight: 6 }
                    : { topLeft: 6, topRight: 6, bottomLeft: 6, bottomRight: 6 }
            ),
            borderSkipped: false,
            maxBarThickness: 52,
            stack: 'pegawai',
        },
    ];

    if (showKependidikanInChart.value) {
        datasets.push({
            type: 'bar',
            label: 'Kependidikan / Lainnya',
            data: kependidikanData,
            backgroundColor: list.map((item) => (isHighlighted(item.label) ? '#d97706' : '#f59e0b')),
            hoverBackgroundColor: list.map((item) => (isHighlighted(item.label) ? '#b45309' : '#d97706')),
            borderWidth: list.map((item) => (isHighlighted(item.label) ? 2 : 0)),
            borderColor: '#92400e',
            borderRadius: { topLeft: 6, topRight: 6, bottomLeft: 0, bottomRight: 0 },
            borderSkipped: false,
            maxBarThickness: 52,
            stack: 'pegawai',
        });
    }

    return { labels, datasets };
});

const staffChartOptions = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    layout: {
        padding: { top: 28 },
    },
    onHover: (event, chartElement) => {
        const canvas = event?.native?.target;
        if (canvas) {
            canvas.style.cursor = chartElement && chartElement.length > 0 ? 'pointer' : 'default';
        }
    },
    onClick: (event, elements) => {
        if (elements && elements.length > 0) {
            const idx = elements[0].index;
            const label = chartBuckets.value[idx]?.label;
            if (label) {
                selectedChartGroup.value = selectedChartGroup.value === label ? '' : label;
                showEmployeesTab.value = true;
            }
        } else {
            selectedChartGroup.value = '';
        }
    },
    plugins: {
        legend: { display: false },
        title: { display: false },
        tooltip: {
            backgroundColor: 'rgba(15, 23, 42, 0.94)',
            titleFont: { size: 13, weight: 'bold', family: "'Plus Jakarta Sans', 'Inter', sans-serif" },
            bodyFont: { size: 12, family: "'Plus Jakarta Sans', 'Inter', sans-serif" },
            padding: 12,
            cornerRadius: 12,
            mode: 'index',
            intersect: false,
            callbacks: {
                title: (items) => `${chartMode.value === 'unit' ? 'Unit Kerja' : 'Tahun Masuk'}: ${items[0]?.label || ''}`,
                label: (item) => ` ${item.dataset.label}: ${item.raw} Pegawai`,
                afterBody: (items) => {
                    const total = items.reduce((sum, it) => sum + (Number(it.raw) || 0), 0);
                    return ` Total: ${total} Pegawai`;
                },
            },
        },
        datalabels: {
            display: (ctx) => {
                const targetBarIndex = showKependidikanInChart.value ? 1 : 0;
                return ctx.datasetIndex === targetBarIndex;
            },
            anchor: 'end',
            align: 'top',
            formatter: (value, ctx) => {
                const dataIndex = ctx.dataIndex;
                const datasets = ctx.chart.data.datasets || [];
                const total = datasets.reduce((sum, ds) => sum + (Number(ds.data?.[dataIndex]) || 0), 0);
                return total > 0 ? total : '';
            },
            color: (ctx) => {
                const lbl = chartBuckets.value[ctx.dataIndex]?.label;
                return selectedChartGroup.value === lbl ? '#047857' : '#334155';
            },
            font: { weight: '800', size: 12, family: "'Plus Jakarta Sans', 'Inter', sans-serif" },
            offset: 4,
        },
    },
    scales: {
        x: {
            stacked: true,
            title: {
                display: true,
                text: chartMode.value === 'unit' ? 'Unit Kerja' : 'Tahun Masuk (TMT)',
                color: '#64748b',
                font: { size: 11.5, weight: '600', family: "'Plus Jakarta Sans', 'Inter', sans-serif" },
                padding: { top: 8 },
            },
            grid: { display: false },
            ticks: {
                font: { size: 11.5, weight: '700', family: "'Plus Jakarta Sans', 'Inter', sans-serif" },
                color: '#334155',
            },
            border: { display: false },
        },
        y: {
            stacked: true,
            title: {
                display: true,
                text: 'Jumlah Pegawai',
                color: '#64748b',
                font: { size: 11.5, weight: '600', family: "'Plus Jakarta Sans', 'Inter', sans-serif" },
                padding: { bottom: 8 },
            },
            beginAtZero: true,
            grid: { color: 'rgba(226, 232, 240, 0.85)', drawBorder: false },
            ticks: {
                font: { size: 11, family: "'Plus Jakarta Sans', 'Inter', sans-serif" },
                color: '#94a3b8',
                stepSize: 2,
                precision: 0,
                padding: 8,
            },
            border: { display: false },
        },
    },
    animation: { duration: 600, easing: 'easeOutQuart' },
}));

// ============================================================
// Daftar Nama Pegawai pada Container Chart
// ============================================================
const scopedDrawerEmployees = computed(() => {
    let list = filteredEmployees.value;
    if (selectedChartGroup.value) {
        if (chartMode.value === 'year') {
            list = list.filter((e) => (e.tahun_masuk || 'Tanpa TMT') === selectedChartGroup.value);
        } else if (selectedChartGroup.value === 'Belum Ditugaskan') {
            list = list.filter((e) => getEmployeeUnits(e).length === 0);
        } else {
            list = list.filter((e) =>
                getEmployeeUnits(e).some((u) => getShortUnitLabel(u) === selectedChartGroup.value)
            );
        }
    }
    return list;
});

const drawerCounts = computed(() => {
    const list = scopedDrawerEmployees.value;
    let male = 0;
    let female = 0;
    let pendidik = 0;
    let kependidikan = 0;

    list.forEach((e) => {
        const jk = String(e.jk || '').toUpperCase();
        if (jk === 'L') male++;
        else if (jk === 'P') female++;

        if (isTenagaPendidik(e)) pendidik++;
        else kependidikan++;
    });

    return { total: list.length, male, female, pendidik, kependidikan };
});

const displayedEmployees = computed(() => {
    let list = scopedDrawerEmployees.value;

    if (employeeRoleTab.value === 'pendidik') {
        list = list.filter((e) => isTenagaPendidik(e));
    } else if (employeeRoleTab.value === 'kependidikan') {
        list = list.filter((e) => !isTenagaPendidik(e));
    }

    if (employeeGenderTab.value === 'L') {
        list = list.filter((e) => String(e.jk || '').toUpperCase() === 'L');
    } else if (employeeGenderTab.value === 'P') {
        list = list.filter((e) => String(e.jk || '').toUpperCase() === 'P');
    }

    if (employeeSearchQuery.value.trim()) {
        const q = employeeSearchQuery.value.toLowerCase().trim();
        list = list.filter(
            (e) =>
                (e.nama || '').toLowerCase().includes(q) ||
                (e.nama_lengkap_gelar || '').toLowerCase().includes(q) ||
                (e.nipy || '').toLowerCase().includes(q) ||
                (e.jabatan || '').toLowerCase().includes(q) ||
                (e.unit_kerja || '').toLowerCase().includes(q)
        );
    }

    return list;
});

// ============================================================
// Rincian Bawah: Jenjang Kepegawaian & Pendidikan Terakhir
// ============================================================
const jenjangBreakdown = computed(() => {
    const map = new Map();
    filteredEmployees.value.forEach((e) => {
        const label = e.jenjang_kepegawaian || 'Belum Diisi';
        map.set(label, (map.get(label) || 0) + 1);
    });
    const total = Math.max(filteredEmployees.value.length, 1);
    return Array.from(map.entries())
        .map(([label, count]) => ({
            label,
            count,
            pct: Math.round((count / total) * 100),
        }))
        .sort((a, b) => b.count - a.count || a.label.localeCompare(b.label, 'id'));
});

const maxJenjangCount = computed(() => Math.max(...jenjangBreakdown.value.map((i) => i.count), 1));

const educationBreakdown = computed(() => {
    const map = new Map();
    filteredEmployees.value.forEach((e) => {
        const label = e.pendidikan_terakhir || 'Belum Diisi';
        map.set(label, (map.get(label) || 0) + 1);
    });
    const total = Math.max(filteredEmployees.value.length, 1);
    return Array.from(map.entries())
        .map(([label, count]) => ({
            label,
            count,
            pct: Math.round((count / total) * 100),
        }))
        .sort((a, b) => b.count - a.count || a.label.localeCompare(b.label, 'id'));
});

const maxEducationCount = computed(() => Math.max(...educationBreakdown.value.map((i) => i.count), 1));
</script>

<template>
    <div ref="pageContainerRef" class="flex-1 overflow-y-auto overflow-x-hidden w-full max-w-full p-4 md:p-margin-desktop bg-white min-h-screen">
        <Head title="Statistik Pegawai - Foundation Data Center" />

        <div class="max-w-[1440px] w-full mx-auto pb-16 md:pb-8 min-w-0">
            <!-- Sticky Title Header Mobile (Identik dengan StudentStatistics) -->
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
                    class="md:hidden fixed top-0 inset-x-0 z-40 bg-white/95 backdrop-blur-md px-4 py-3 flex items-center justify-center pt-[max(0.85rem,env(safe-area-inset-top))] transition-all shadow-2xs"
                >
                    <h2 class="text-base font-bold text-slate-900 tracking-tight text-center truncate">
                        Statistik Pegawai
                    </h2>
                </div>
            </Transition>

            <!-- HEADER MOBILE (md:hidden) -->
            <div class="md:hidden flex items-center justify-between gap-3 pt-6 sm:pt-7 mb-5">
                <div class="min-w-0">
                    <h1 ref="mainTitleRef" class="text-2xl font-extrabold text-slate-900 tracking-tight leading-tight">
                        Statistik Pegawai
                    </h1>
                </div>
            </div>

            <!-- HEADER DESKTOP (hidden md:flex) -->
            <div class="hidden md:flex mb-5 sm:mb-6 flex-row items-center justify-between gap-3">
                <div class="min-w-0">
                    <h1 class="text-xl sm:text-2xl md:text-[26px] font-bold text-slate-900 tracking-tight leading-tight">
                        Statistik Pegawai
                    </h1>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- TOOLBAR FILTER                                               -->
            <!-- ============================================================ -->
            <div class="mb-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 max-w-full min-w-0">
                <!-- Segmented Capsule Tabs Unit Kerja -->
                <div class="overflow-x-auto no-scrollbar max-w-full -mx-4 px-4 sm:mx-0 sm:px-0">
                    <div class="bg-slate-100 p-1 rounded-full inline-flex items-center gap-0.5 border border-slate-200/90 shrink-0">
                        <button
                            v-for="tab in unitTabs"
                            :key="tab.id"
                            type="button"
                            @click="activeUnit = tab.id"
                            :class="[
                                'inline-flex items-center gap-1.5 px-3.5 sm:px-4 py-1.5 rounded-full text-xs sm:text-[13px] transition-all duration-150 cursor-pointer shrink-0 whitespace-nowrap',
                                activeUnit === tab.id
                                    ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300 shadow-2xs'
                                    : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent',
                            ]"
                        >
                            <span class="material-symbols-outlined text-[16px]" :class="{ 'filled-icon': activeUnit === tab.id }">{{ tab.icon }}</span>
                            <span>{{ tab.label }}</span>
                        </button>
                    </div>
                </div>

                <!-- Filter Status Keaktifan & Reset -->
                <div class="overflow-x-auto no-scrollbar max-w-full -mx-4 px-4 sm:mx-0 sm:px-0">
                    <div class="flex items-center gap-2 flex-nowrap shrink-0 w-max">
                        <button
                            v-if="isDifferentFromDefault"
                            type="button"
                            @click="resetFilters"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-300 shadow-2xs transition-all cursor-pointer shrink-0 whitespace-nowrap"
                            title="Reset filter ke Pegawai Aktif & Semua Unit"
                        >
                            <span class="material-symbols-outlined text-[15px]">restart_alt</span>
                            <span>Reset Filter</span>
                        </button>

                        <div class="relative inline-flex items-center shrink-0">
                            <span class="absolute left-3 text-slate-400 material-symbols-outlined text-[17px] pointer-events-none">verified_user</span>
                            <select
                                v-model="statusFilter"
                                class="appearance-none bg-white border border-slate-200/90 hover:border-emerald-300 text-slate-800 text-xs font-bold rounded-full pl-8 pr-7 py-1.5 shadow-2xs transition-all focus:outline-none focus:ring-2 focus:ring-emerald-500/20 cursor-pointer whitespace-nowrap"
                                aria-label="Filter status keaktifan pegawai"
                            >
                                <option value="aktif">Pegawai Aktif</option>
                                <option value="semua">Semua Status</option>
                                <option value="pensiun">Pensiun</option>
                                <option value="non-aktif">Non-Aktif</option>
                            </select>
                            <span class="absolute right-2 text-slate-400 material-symbols-outlined text-[16px] pointer-events-none">expand_more</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- KONTEN STATISTIK PEGAWAI (DEFERRED + SKELETON)               -->
            <!-- ============================================================ -->
            <Deferred :data="['employees', 'metrics', 'unitStats', 'employmentTypeStats']">
                <template #fallback>
                    <div class="space-y-5 animate-pulse">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                            <div class="h-24 rounded-2xl bg-slate-100 border border-slate-200"></div>
                            <div class="h-24 rounded-2xl bg-slate-100 border border-slate-200"></div>
                        </div>
                        <div class="h-72 rounded-3xl bg-slate-100 border border-slate-200"></div>
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                            <div class="h-56 rounded-3xl bg-slate-100 border border-slate-200"></div>
                            <div class="h-56 rounded-3xl bg-slate-100 border border-slate-200"></div>
                        </div>
                    </div>
                </template>

            <div>
            <!-- ============================================================ -->
            <!-- 2 CARD STATISTIK UTAMA (IDENTIK DENGAN STUDENT STATISTICS)   -->
            <!-- ============================================================ -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4 mb-5">
                <!-- Card 1: Pegawai Aktif / Total -->
                <div class="p-4 sm:p-5 rounded-2xl bg-white border-[1.5px] border-slate-300/85 shadow-xs flex items-center gap-4">
                    <div class="w-12 h-12 rounded-2xl bg-yellow-200 border border-yellow-300/80 flex items-center justify-center text-emerald-950 shadow-2xs shrink-0">
                        <span class="material-symbols-outlined text-[24px] filled-icon">groups</span>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wider">
                            {{ statusFilter === 'semua' ? 'Total Pegawai (Semua Status)' : (statusFilter === 'aktif' ? 'Pegawai Aktif' : `Pegawai (${statusFilter === 'pensiun' ? 'Pensiun' : 'Non-Aktif'})`) }}
                        </p>
                        <div class="flex items-baseline gap-2 mt-0.5 flex-wrap">
                            <p class="text-2xl sm:text-3xl font-extrabold text-slate-900 leading-tight">
                                {{ displayMetrics.total }}
                            </p>
                            <span v-if="statusFilter === 'semua' || statusCounts.inactive > 0 || statusCounts.pensiun > 0 || statusCounts.nonAktif > 0" class="text-xs text-slate-500 font-medium">
                                ({{ statusCounts.active }} Aktif • {{ statusCounts.pensiun }} Pensiun • {{ statusCounts.nonAktif }} Non-Aktif)
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Card 2: Komposisi Tugas (Pendidik & Kependidikan) -->
                <div class="p-4 sm:p-5 rounded-2xl bg-white border-[1.5px] border-slate-300/85 shadow-xs flex items-center gap-4">
                    <div class="w-12 h-12 rounded-2xl bg-yellow-200 border border-yellow-300/80 flex items-center justify-center text-emerald-950 shadow-2xs shrink-0">
                        <span class="material-symbols-outlined text-[24px]">work</span>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wider">
                            Pendidik &amp; Kependidikan
                        </p>
                        <div class="flex items-baseline gap-2 mt-0.5 flex-wrap">
                            <p class="text-2xl sm:text-3xl font-extrabold text-slate-900 leading-tight">{{ displayMetrics.pendidik }}</p>
                            <span class="text-xs text-slate-500 font-medium">
                                Pendidik ({{ displayMetrics.kependidikan + displayMetrics.lainnya }} Kependidikan &amp; Lainnya)
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- GRAFIK BATANG SEBARAN PEGAWAI & LIST INTERAKTIF              -->
            <!-- ============================================================ -->
            <div class="bg-white rounded-3xl border-[1.5px] border-slate-300/85 p-4 sm:p-6 shadow-xs mb-5">
                <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100 flex-wrap gap-2">
                    <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-600 inline-block"></span>
                        <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider">
                            {{ chartMode === 'unit' ? `Sebaran Pegawai per Unit Kerja (${activeUnitLabel})` : `Pegawai Masuk per Tahun Pengangkatan (${activeUnitLabel})` }}
                        </h3>
                    </div>

                    <div class="flex items-center gap-2 text-xs font-semibold text-slate-500 flex-wrap">
                        <!-- Mode Switch: Per Unit Kerja / Per Tahun -->
                        <div class="bg-slate-100 p-0.5 rounded-full inline-flex items-center gap-0.5 border border-slate-200/90">
                            <button
                                type="button"
                                @click="chartMode = 'unit'"
                                :class="[
                                    'px-2.5 py-1 rounded-full text-[11px] font-bold transition-all cursor-pointer',
                                    chartMode === 'unit' ? 'bg-emerald-100 text-emerald-950 border border-emerald-300 shadow-2xs' : 'text-slate-600 hover:text-slate-900 border border-transparent',
                                ]"
                            >
                                Unit Kerja
                            </button>
                            <button
                                type="button"
                                @click="chartMode = 'year'"
                                :class="[
                                    'px-2.5 py-1 rounded-full text-[11px] font-bold transition-all cursor-pointer',
                                    chartMode === 'year' ? 'bg-emerald-100 text-emerald-950 border border-emerald-300 shadow-2xs' : 'text-slate-600 hover:text-slate-900 border border-transparent',
                                ]"
                            >
                                Tahun TMT
                            </button>
                        </div>

                        <!-- Legend Pill -->
                        <div class="inline-flex items-center gap-1.5 flex-wrap">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-900 text-[11px] font-bold">
                                <span class="w-2.5 h-2.5 rounded-xs bg-emerald-600 inline-block"></span>
                                <span>Pendidik</span>
                            </span>
                            <button
                                type="button"
                                @click="showKependidikanInChart = !showKependidikanInChart"
                                :class="[
                                    'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold border transition-all cursor-pointer select-none',
                                    showKependidikanInChart
                                        ? 'bg-amber-50 text-amber-900 border-amber-200 hover:bg-amber-100/70'
                                        : 'bg-slate-100 text-slate-400 border-slate-200 line-through opacity-75',
                                ]"
                            >
                                <span class="w-2.5 h-2.5 rounded-xs inline-block" :class="showKependidikanInChart ? 'bg-amber-500' : 'bg-slate-300'"></span>
                                <span>Kependidikan</span>
                            </button>
                        </div>

                        <button
                            v-if="selectedChartGroup"
                            type="button"
                            @click="selectedChartGroup = ''"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-900 border border-emerald-200 text-[11px] font-bold cursor-pointer"
                            title="Klik untuk hapus filter batang terpilih"
                        >
                            <span class="w-2 h-2 rounded-full bg-yellow-400 inline-block"></span>
                            <span>{{ selectedChartGroup }}</span>
                            <span class="material-symbols-outlined text-[13px]">close</span>
                        </button>

                        <button
                            v-if="chartBuckets.length > 0"
                            type="button"
                            @click="showEmployeesTab = !showEmployeesTab"
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold transition-all cursor-pointer border"
                            :class="showEmployeesTab ? 'bg-emerald-900 text-yellow-200 border-emerald-950 shadow-2xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-200'"
                        >
                            <span class="material-symbols-outlined text-[15px]">{{ showEmployeesTab ? 'expand_less' : 'group' }}</span>
                            <span>{{ showEmployeesTab ? 'Tutup Daftar' : `Nama Pegawai (${drawerCounts.total})` }}</span>
                        </button>
                    </div>
                </div>

                <div v-if="chartBuckets.length > 0" class="relative h-[240px] sm:h-[280px]">
                    <Bar :key="chartKey" :data="staffChartData" :options="staffChartOptions" />
                </div>
                <div v-else class="py-10 text-center text-slate-400 text-xs">
                    Belum ada data pegawai yang cocok dengan filter ini.
                </div>

                <div v-if="chartBuckets.length > 0 && !showEmployeesTab" class="mt-3 text-center">
                    <span class="text-[11.5px] text-slate-500 font-medium inline-flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-[15px] text-emerald-700">touch_app</span>
                        <span>Klik salah satu batang grafik untuk melihat daftar nama pegawai</span>
                    </span>
                </div>

                <!-- ============================================================ -->
                <!-- TAB RINCIAN NAMA PEGAWAI (IDENTIK DENGAN STUDENT STATISTICS) -->
                <!-- ============================================================ -->
                <div v-if="showEmployeesTab" class="mt-6 pt-5 border-t border-slate-100">
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 mb-4">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="w-2 h-2 rounded-full bg-yellow-400 inline-block"></span>
                                <h4 class="text-xs sm:text-sm font-bold text-slate-900">
                                    Daftar Nama Pegawai{{ selectedChartGroup ? ` — ${selectedChartGroup}` : '' }}
                                </h4>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-950 border border-emerald-300">
                                    {{ drawerCounts.total }} Pegawai
                                </span>
                            </div>
                            <p class="text-[11.5px] text-slate-500 mt-0.5">
                                Unit: {{ activeUnitLabel }} • Status: {{ statusFilter === 'semua' ? 'Semua Status' : statusFilter.toUpperCase() }}
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 max-w-full">
                            <!-- Filter Tugas: Semua / Pendidik / Kependidikan -->
                            <div class="bg-slate-100 p-1 rounded-full inline-flex items-center gap-0.5 border border-slate-200/90 overflow-x-auto no-scrollbar max-w-full">
                                <button
                                    type="button"
                                    @click="employeeRoleTab = 'all'"
                                    :class="[
                                        'px-2.5 py-1 rounded-full text-xs font-bold transition-all cursor-pointer shrink-0 whitespace-nowrap',
                                        employeeRoleTab === 'all' ? 'bg-emerald-900 text-yellow-200 shadow-2xs' : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    Semua ({{ drawerCounts.total }})
                                </button>
                                <button
                                    type="button"
                                    @click="employeeRoleTab = 'pendidik'"
                                    :class="[
                                        'px-2.5 py-1 rounded-full text-xs font-bold transition-all cursor-pointer shrink-0 whitespace-nowrap',
                                        employeeRoleTab === 'pendidik' ? 'bg-emerald-700 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    Pendidik ({{ drawerCounts.pendidik }})
                                </button>
                                <button
                                    type="button"
                                    @click="employeeRoleTab = 'kependidikan'"
                                    :class="[
                                        'px-2.5 py-1 rounded-full text-xs font-bold transition-all cursor-pointer shrink-0 whitespace-nowrap',
                                        employeeRoleTab === 'kependidikan' ? 'bg-amber-600 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    Kependidikan ({{ drawerCounts.kependidikan }})
                                </button>
                            </div>

                            <!-- Sub-tabs Gender -->
                            <div class="bg-slate-100 p-1 rounded-full inline-flex items-center gap-0.5 border border-slate-200/90 overflow-x-auto no-scrollbar max-w-full">
                                <button
                                    type="button"
                                    @click="employeeGenderTab = 'all'"
                                    :class="[
                                        'px-2.5 py-1 rounded-full text-xs font-bold transition-all cursor-pointer shrink-0 whitespace-nowrap',
                                        employeeGenderTab === 'all' ? 'bg-emerald-900 text-yellow-200 shadow-2xs' : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    Semua Gender
                                </button>
                                <button
                                    type="button"
                                    @click="employeeGenderTab = 'L'"
                                    :class="[
                                        'inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold transition-all cursor-pointer shrink-0 whitespace-nowrap',
                                        employeeGenderTab === 'L' ? BADGE_COLORS.gender.L.pillActiveClass : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    <span :class="['px-1 py-0.2 rounded text-[9px] font-extrabold', BADGE_COLORS.gender.L.pillBadgeClass]">L</span>
                                    <span>Putra ({{ drawerCounts.male }})</span>
                                </button>
                                <button
                                    type="button"
                                    @click="employeeGenderTab = 'P'"
                                    :class="[
                                        'inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold transition-all cursor-pointer shrink-0 whitespace-nowrap',
                                        employeeGenderTab === 'P' ? BADGE_COLORS.gender.P.pillActiveClass : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    <span :class="['px-1 py-0.2 rounded text-[9px] font-extrabold', BADGE_COLORS.gender.P.pillBadgeClass]">P</span>
                                    <span>Putri ({{ drawerCounts.female }})</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div v-if="drawerCounts.total > 5" class="mb-3 max-w-sm">
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 material-symbols-outlined text-[17px]">search</span>
                            <input
                                v-model="employeeSearchQuery"
                                type="text"
                                placeholder="Cari nama, NIPY, jabatan, atau unit..."
                                class="w-full bg-slate-50 border border-slate-200/90 rounded-xl pl-9 pr-3 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 transition-all"
                            />
                        </div>
                    </div>

                    <div v-if="displayedEmployees.length > 0">
                        <!-- Mobile Cards -->
                        <div class="md:hidden space-y-2 max-h-[340px] overflow-y-auto pr-0.5">
                            <Link
                                v-for="(emp, idx) in displayedEmployees"
                                :key="emp.id || idx"
                                :href="`/staff/${emp.id}`"
                                class="p-3 rounded-xl bg-white border-[1.5px] border-slate-300/85 shadow-2xs flex items-center justify-between gap-3 hover:border-emerald-400 transition-colors"
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span
                                        class="w-7 h-7 rounded-lg border flex items-center justify-center font-bold text-xs shrink-0"
                                        :class="getGenderBadgeClass(emp.jk)"
                                    >
                                        {{ emp.jk || '-' }}
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-xs font-bold text-slate-900 truncate">{{ emp.nama_lengkap_gelar || emp.nama }}</p>
                                        <p class="text-[11px] text-slate-500 truncate">
                                            {{ emp.unit_kerja || 'Belum ditugaskan' }} • {{ emp.jabatan || '-' }}
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="px-2 py-0.5 rounded border text-[10px] font-bold shrink-0"
                                    :class="getStatusKeaktifanBadgeClass(emp.status_keaktifan)"
                                >
                                    {{ emp.status_keaktifan || 'Aktif' }}
                                </span>
                            </Link>
                        </div>

                        <!-- Desktop Table -->
                        <div class="hidden md:block overflow-hidden rounded-xl border-[1.5px] border-slate-300/85 shadow-2xs max-h-[380px] overflow-y-auto">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead class="sticky top-0 bg-slate-100 text-slate-700 border-b border-slate-200 uppercase text-[10.5px] font-bold tracking-wider">
                                    <tr>
                                        <th class="py-2.5 px-3.5 w-12 text-center">No</th>
                                        <th class="py-2.5 px-3.5">Nama Pegawai</th>
                                        <th class="py-2.5 px-3.5 text-center w-24">Gender</th>
                                        <th class="py-2.5 px-3.5">Unit Kerja</th>
                                        <th class="py-2.5 px-3.5">Jabatan</th>
                                        <th class="py-2.5 px-3.5 text-center">Jenjang</th>
                                        <th class="py-2.5 px-3.5 text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    <tr v-for="(emp, idx) in displayedEmployees" :key="emp.id || idx" class="hover:bg-slate-50/80 transition-colors">
                                        <td class="py-2.5 px-3.5 text-center text-slate-400 font-medium">{{ idx + 1 }}</td>
                                        <td class="py-2.5 px-3.5 font-bold text-slate-900">
                                            <Link :href="`/staff/${emp.id}`" class="hover:text-emerald-800 hover:underline">
                                                {{ emp.nama_lengkap_gelar || emp.nama }}
                                            </Link>
                                        </td>
                                        <td class="py-2.5 px-3.5 text-center">
                                            <span
                                                class="inline-flex items-center justify-center px-2 py-0.5 rounded border text-[10.5px] font-bold"
                                                :class="getGenderBadgeClass(emp.jk)"
                                            >
                                                {{ getGenderShortLabel(emp.jk) }}
                                            </span>
                                        </td>
                                        <td class="py-2.5 px-3.5 text-slate-600 font-medium">{{ emp.unit_kerja || '-' }}</td>
                                        <td class="py-2.5 px-3.5 text-slate-600 font-medium">{{ emp.jabatan || '-' }}</td>
                                        <td class="py-2.5 px-3.5 text-center font-semibold text-slate-700">{{ emp.jenjang_kepegawaian || '-' }}</td>
                                        <td class="py-2.5 px-3.5 text-center">
                                            <span
                                                class="inline-flex items-center justify-center px-2 py-0.5 rounded border text-[10.5px] font-bold"
                                                :class="getStatusKeaktifanBadgeClass(emp.status_keaktifan)"
                                            >
                                                {{ emp.status_keaktifan || 'Aktif' }}
                                            </span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div v-else class="py-8 text-center text-slate-400 text-xs">
                        <span class="material-symbols-outlined text-2xl mb-1 text-slate-300 block">person_off</span>
                        <span>Tidak ada pegawai yang sesuai kriteria filter saat ini.</span>
                    </div>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- GENDER PEGAWAI & JENIS KEPEGAWAIAN (IDENTIK STUDENT STATS)   -->
            <!-- ============================================================ -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-5 mb-5">
                <!-- Gender Pegawai -->
                <div class="bg-white rounded-3xl border-[1.5px] border-slate-300/85 p-4 sm:p-6 shadow-xs flex flex-col justify-between">
                    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-600 inline-block"></span>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider">
                                Gender Pegawai
                            </h3>
                        </div>
                        <span class="text-xs text-slate-500 font-semibold">
                            {{ genderTotal }} Pegawai
                        </span>
                    </div>

                    <div class="p-4 sm:p-5 rounded-2xl bg-white border-[1.5px] border-slate-300/85 shadow-xs">
                        <div class="flex items-center justify-between text-xs sm:text-[13.5px] font-bold mb-2.5 sm:mb-3">
                            <div class="flex items-center gap-2 text-cyan-950">
                                <span :class="['inline-flex items-center justify-center w-6 h-6 rounded-lg text-[11px] font-bold border shadow-2xs', getGenderBadgeClass('L')]">L</span>
                                <span>Laki-laki</span>
                            </div>
                            <div class="flex items-center gap-2 text-fuchsia-950">
                                <span>Perempuan</span>
                                <span :class="['inline-flex items-center justify-center w-6 h-6 rounded-lg text-[11px] font-bold border shadow-2xs', getGenderBadgeClass('P')]">P</span>
                            </div>
                        </div>

                        <div class="w-full h-3.5 sm:h-4 rounded-full bg-slate-100 overflow-hidden flex">
                            <div
                                v-if="genderTotal > 0"
                                :class="[BADGE_COLORS.gender.L.barClass, 'h-full transition-all duration-500']"
                                :style="{ width: `${malePercentage}%` }"
                                :title="`Laki-laki: ${displayMetrics.male} pegawai (${malePercentage}%)`"
                            ></div>
                            <div
                                v-if="genderTotal > 0"
                                :class="[BADGE_COLORS.gender.P.barClass, 'h-full transition-all duration-500']"
                                :style="{ width: `${femalePercentage}%` }"
                                :title="`Perempuan: ${displayMetrics.female} pegawai (${femalePercentage}%)`"
                            ></div>
                        </div>

                        <div class="flex items-center justify-between text-xs sm:text-[12.5px] text-slate-500 font-medium mt-2.5 sm:mt-3">
                            <span>{{ displayMetrics.male }} pegawai putra <span class="font-bold text-slate-700">({{ malePercentage }}%)</span></span>
                            <span>{{ displayMetrics.female }} pegawai putri <span class="font-bold text-slate-700">({{ femalePercentage }}%)</span></span>
                        </div>
                    </div>
                </div>

                <!-- Jenis Kepegawaian (Pendidik / Kependidikan / Lainnya) -->
                <div class="bg-white rounded-3xl border-[1.5px] border-slate-300/85 p-4 sm:p-6 shadow-xs flex flex-col justify-between">
                    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-600 inline-block"></span>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider">
                                Jenis Penugasan Pegawai
                            </h3>
                        </div>
                        <span class="text-xs text-slate-500 font-semibold">
                            {{ roleBreakdown.total }} Pegawai
                        </span>
                    </div>

                    <div class="p-4 sm:p-5 rounded-2xl bg-white border-[1.5px] border-slate-300/85 shadow-xs">
                        <div class="flex items-center justify-between text-xs sm:text-[13.5px] font-bold mb-2.5 sm:mb-3 gap-2 flex-wrap">
                            <div class="flex items-center gap-2 text-emerald-950">
                                <span class="inline-flex items-center justify-center w-6 h-6 rounded-lg text-[11px] font-bold border shadow-2xs bg-emerald-50 text-emerald-800 border-emerald-200">P</span>
                                <span>Pendidik</span>
                            </div>
                            <div v-if="roleBreakdown.lainnya > 0" class="flex items-center gap-2 text-slate-700">
                                <span class="inline-flex items-center justify-center w-6 h-6 rounded-lg text-[11px] font-bold border shadow-2xs bg-slate-100 text-slate-700 border-slate-200">U</span>
                                <span>Belum Diisi</span>
                            </div>
                            <div class="flex items-center gap-2 text-amber-950">
                                <span>Kependidikan</span>
                                <span class="inline-flex items-center justify-center w-6 h-6 rounded-lg text-[11px] font-bold border shadow-2xs bg-amber-50 text-amber-900 border-amber-200">K</span>
                            </div>
                        </div>

                        <div class="w-full h-3.5 sm:h-4 rounded-full bg-slate-100 overflow-hidden flex">
                            <div
                                v-if="roleBreakdown.total > 0 && roleBreakdown.pendidik > 0"
                                class="bg-emerald-600 h-full transition-all duration-500"
                                :style="{ width: `${roleBreakdown.pendidikPct}%` }"
                            ></div>
                            <div
                                v-if="roleBreakdown.total > 0 && roleBreakdown.lainnya > 0"
                                class="bg-slate-400 h-full transition-all duration-500"
                                :style="{ width: `${roleBreakdown.lainnyaPct}%` }"
                            ></div>
                            <div
                                v-if="roleBreakdown.total > 0 && roleBreakdown.kependidikan > 0"
                                class="bg-amber-500 h-full transition-all duration-500"
                                :style="{ width: `${roleBreakdown.kependidikanPct}%` }"
                            ></div>
                        </div>

                        <div class="flex items-center justify-between text-xs sm:text-[12.5px] text-slate-500 font-medium mt-2.5 sm:mt-3 gap-2 flex-wrap">
                            <span>{{ roleBreakdown.pendidik }} pendidik <span class="font-bold text-slate-700">({{ roleBreakdown.pendidikPct }}%)</span></span>
                            <span v-if="roleBreakdown.lainnya > 0">{{ roleBreakdown.lainnya }} belum diisi <span class="font-bold text-slate-700">({{ roleBreakdown.lainnyaPct }}%)</span></span>
                            <span>{{ roleBreakdown.kependidikan }} kependidikan <span class="font-bold text-slate-700">({{ roleBreakdown.kependidikanPct }}%)</span></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- RINCIAN JENJANG KEPEGAWAIAN & PENDIDIKAN TERAKHIR            -->
            <!-- ============================================================ -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-5">
                <!-- Jenjang Kepegawaian -->
                <div class="bg-white rounded-3xl border-[1.5px] border-slate-300/85 p-4 sm:p-6 shadow-xs">
                    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-600 inline-block"></span>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider">
                                Jenjang Kepegawaian
                            </h3>
                        </div>
                        <span class="text-xs text-slate-500 font-semibold">
                            {{ jenjangBreakdown.length }} Kategori
                        </span>
                    </div>

                    <div v-if="jenjangBreakdown.length === 0" class="py-8 text-center text-xs text-slate-400">
                        Belum ada data jenjang kepegawaian.
                    </div>

                    <div v-else class="space-y-3">
                        <div v-for="item in jenjangBreakdown" :key="item.label" class="space-y-1.5">
                            <div class="flex items-center justify-between text-xs font-semibold">
                                <span class="text-slate-800 truncate">{{ item.label }}</span>
                                <span class="text-emerald-900 font-bold shrink-0 ml-2">
                                    {{ item.count }} orang
                                    <span class="text-slate-400 font-medium">({{ item.pct }}%)</span>
                                </span>
                            </div>
                            <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
                                <div
                                    class="bg-emerald-600 h-2.5 rounded-full transition-all duration-500"
                                    :style="{ width: `${Math.max(5, Math.round((item.count / maxJenjangCount) * 100))}%` }"
                                ></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pendidikan Terakhir -->
                <div class="bg-white rounded-3xl border-[1.5px] border-slate-300/85 p-4 sm:p-6 shadow-xs">
                    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-600 inline-block"></span>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider">
                                Pendidikan Terakhir
                            </h3>
                        </div>
                        <span class="text-xs text-slate-500 font-semibold">
                            {{ educationBreakdown.length }} Jenjang
                        </span>
                    </div>

                    <div v-if="educationBreakdown.length === 0" class="py-8 text-center text-xs text-slate-400">
                        Belum ada data pendidikan terakhir.
                    </div>

                    <div v-else class="space-y-3">
                        <div v-for="item in educationBreakdown" :key="item.label" class="space-y-1.5">
                            <div class="flex items-center justify-between text-xs font-semibold">
                                <span class="text-slate-800 truncate">{{ item.label }}</span>
                                <span class="text-teal-900 font-bold shrink-0 ml-2">
                                    {{ item.count }} orang
                                    <span class="text-slate-400 font-medium">({{ item.pct }}%)</span>
                                </span>
                            </div>
                            <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
                                <div
                                    class="bg-teal-600 h-2.5 rounded-full transition-all duration-500"
                                    :style="{ width: `${Math.max(5, Math.round((item.count / maxEducationCount) * 100))}%` }"
                                ></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            </div>
            </Deferred>
        </div>
    </div>
</template>

<style scoped>
.filled-icon {
    font-variation-settings: 'FILL' 1;
}
</style>

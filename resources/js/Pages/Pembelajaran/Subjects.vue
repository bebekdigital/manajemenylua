<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import SubjectMaterialModal from '@/Pages/Pembelajaran/Partials/SubjectMaterialModal.vue';

defineOptions({
    layout: AppLayout,
});

const props = defineProps({
    tableReady: {
        type: Boolean,
        default: true,
    },
    materialsTableReady: {
        type: Boolean,
        default: true,
    },
    aiReady: {
        type: Boolean,
        default: false,
    },
    activeAcademicYear: {
        type: Object,
        default: null,
    },
    unitTabs: {
        type: Array,
        default: () => [],
    },
    gradeOptionsByUnit: {
        type: Object,
        default: () => ({}),
    },
    initialUnit: {
        type: String,
        default: '',
    },
    subjects: {
        type: Array,
        default: () => [],
    },
    materialsBySubject: {
        type: Object,
        default: () => ({}),
    },
    smpReferenceMeta: {
        type: Object,
        default: () => ({}),
    },
});

const page = usePage();

// ============================================================
// Floating Toast Notification
// ============================================================
const toast = reactive({
    show: false,
    type: 'success',
    title: '',
    message: '',
    progress: 100,
});
let toastTimer = null;
let toastInterval = null;

function showToast(type, message, title = null) {
    if (!message) return;
    if (toastTimer) clearTimeout(toastTimer);
    if (toastInterval) clearInterval(toastInterval);

    toast.type = type;
    toast.title = title || (type === 'success' ? 'Operasi Berhasil' : 'Terjadi Kesalahan');
    toast.message = message;
    toast.progress = 100;
    toast.show = true;

    const duration = 3800;
    const startTime = Date.now();
    toastInterval = setInterval(() => {
        const remaining = Math.max(0, 100 - ((Date.now() - startTime) / duration) * 100);
        toast.progress = remaining;
        if (remaining <= 0) {
            clearInterval(toastInterval);
            toastInterval = null;
        }
    }, 25);

    toastTimer = setTimeout(() => {
        toast.show = false;
    }, duration);
}

function closeToast() {
    toast.show = false;
    if (toastTimer) clearTimeout(toastTimer);
    if (toastInterval) clearInterval(toastInterval);
    toastTimer = null;
    toastInterval = null;
}

watch(
    () => [page.props.flash?.success, page.props.flash?.error],
    ([newSuccess, newError]) => {
        if (newSuccess) {
            showToast('success', newSuccess);
        } else if (newError) {
            showToast('error', newError);
        }
    },
    { immediate: true }
);

// ============================================================
// Sticky Mobile Header Observer
// ============================================================
const mainTitleRef = ref(null);
const isScrolledPastTitle = ref(false);
let scrollCheckRaf = null;

function updateStickyTitleState() {
    if (!mainTitleRef.value) {
        isScrolledPastTitle.value = false;
        return;
    }
    const rect = mainTitleRef.value.getBoundingClientRect();
    isScrolledPastTitle.value = rect.bottom < 12;
}

function handleScroll() {
    if (scrollCheckRaf) return;
    scrollCheckRaf = requestAnimationFrame(() => {
        updateStickyTitleState();
        scrollCheckRaf = null;
    });
}

onMounted(() => {
    window.addEventListener('scroll', handleScroll, { passive: true });
    updateStickyTitleState();
});

onUnmounted(() => {
    window.removeEventListener('scroll', handleScroll);
    if (scrollCheckRaf) cancelAnimationFrame(scrollCheckRaf);
    closeToast();
});

// ============================================================
// Unit & Subject State
// ============================================================
const selectedUnit = ref(props.initialUnit || props.unitTabs?.[0]?.name || '');
const searchQuery = ref('');
const showReferencePanel = ref(false);
const confirmDeleteId = ref(null);
const isBulkSaving = ref(false);
const isSeedingSmp = ref(false);
const isSavingMinutes = ref(false);
const savingRowId = ref(null);
const deletingRowId = ref(null);

const activeUnitConfig = computed(() => {
    return props.unitTabs.find((u) => u.name === selectedUnit.value) || props.unitTabs[0] || {
        name: selectedUnit.value,
        levels: [],
        is_smp: false,
        default_minutes: 40,
        count: 0,
    };
});

const savedUnitMinutes = computed(() => {
    const unitRows = (props.subjects || []).filter((s) => s.unit === selectedUnit.value);
    if (unitRows.length > 0) {
        return Number(unitRows[0].minutes_per_jp ?? activeUnitConfig.value?.default_minutes ?? 40);
    }
    return Number(activeUnitConfig.value?.default_minutes ?? 40);
});

const uniformMinutesPerJp = ref(savedUnitMinutes.value);

const isUniformMinutesDirty = computed(() => {
    const val = Number(uniformMinutesPerJp.value);
    if (!Number.isFinite(val) || val < 15 || val > 120) return false;
    const unitRows = (props.subjects || []).filter((s) => s.unit === selectedUnit.value);
    if (unitRows.length === 0) return false;
    return unitRows.some((s) => Number(s.minutes_per_jp) !== val);
});

// Editable copy synced from props.subjects
const editableRows = ref([]);

function buildEditableRows(list) {
    return (list || []).map((s) => ({
        id: s.id,
        unit: s.unit,
        name: s.name,
        category: s.category || 'Wajib',
        jp_per_week: Number(s.jp_per_week ?? 2),
        minutes_per_jp: Number(s.minutes_per_jp ?? 40),
        order: Number(s.order ?? 0),
        is_active: Boolean(s.is_active),
        _orig: {
            name: s.name,
            category: s.category || 'Wajib',
            jp_per_week: Number(s.jp_per_week ?? 2),
            minutes_per_jp: Number(s.minutes_per_jp ?? 40),
            order: Number(s.order ?? 0),
            is_active: Boolean(s.is_active),
        },
    }));
}

watch(
    () => props.subjects,
    (list) => {
        editableRows.value = buildEditableRows(list);
    },
    { immediate: true, deep: true }
);

function isRowDirty(row) {
    const orig = row._orig;
    if (!orig) return false;
    return (
        String(row.name).trim() !== String(orig.name).trim() ||
        row.category !== orig.category ||
        Number(row.jp_per_week) !== Number(orig.jp_per_week) ||
        Number(row.minutes_per_jp) !== Number(orig.minutes_per_jp) ||
        Number(row.order) !== Number(orig.order) ||
        Boolean(row.is_active) !== Boolean(orig.is_active)
    );
}

const rowsInSelectedUnit = computed(() => {
    return editableRows.value
        .filter((r) => r.unit === selectedUnit.value)
        .sort((a, b) => Number(a.order) - Number(b.order) || Number(a.id) - Number(b.id));
});

const filteredRows = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return rowsInSelectedUnit.value;
    return rowsInSelectedUnit.value.filter(
        (r) =>
            String(r.name).toLowerCase().includes(q) ||
            String(r.category).toLowerCase().includes(q)
    );
});

const dirtyRowsInUnit = computed(() => {
    return rowsInSelectedUnit.value.filter(isRowDirty);
});

const unitStats = computed(() => {
    const all = rowsInSelectedUnit.value;
    const active = all.filter((r) => r.is_active);
    const totalJp = active.reduce((acc, r) => acc + Math.max(0, Number(r.jp_per_week) || 0), 0);
    const wajibJp = active
        .filter((r) => r.category === 'Wajib')
        .reduce((acc, r) => acc + Math.max(0, Number(r.jp_per_week) || 0), 0);
    const mulokKhasJp = totalJp - wajibJp;

    return {
        totalCount: all.length,
        activeCount: active.length,
        totalJp,
        wajibJp,
        mulokKhasJp,
    };
});

function selectUnitTab(unitName) {
    selectedUnit.value = unitName;
    confirmDeleteId.value = null;
}

// ============================================================
// Add Subject Form (Inline Card - Not Modal)
// ============================================================
const addForm = useForm({
    unit: selectedUnit.value,
    name: '',
    category: 'Wajib',
    jp_per_week: 2,
    minutes_per_jp: savedUnitMinutes.value || 40,
    is_active: true,
});

watch(
    [selectedUnit, () => props.subjects],
    ([unitName]) => {
        addForm.unit = unitName;
        uniformMinutesPerJp.value = savedUnitMinutes.value;
        addForm.minutes_per_jp = savedUnitMinutes.value;
        addForm.clearErrors();
    },
    { immediate: true, deep: true }
);

watch(uniformMinutesPerJp, (val) => {
    const parsed = Number(val);
    if (Number.isFinite(parsed) && parsed >= 15 && parsed <= 120) {
        addForm.minutes_per_jp = parsed;
    }
});

function submitAddSubject() {
    addForm.unit = selectedUnit.value;
    addForm.minutes_per_jp = Number(uniformMinutesPerJp.value) || savedUnitMinutes.value || 40;
    addForm.post('/pembelajaran/mapel', {
        preserveScroll: true,
        onSuccess: () => {
            addForm.reset('name');
            addForm.category = 'Wajib';
            addForm.jp_per_week = 2;
            addForm.minutes_per_jp = Number(uniformMinutesPerJp.value) || savedUnitMinutes.value || 40;
            addForm.is_active = true;
        },
    });
}

function saveUniformMinutesForUnit() {
    const minutes = Math.max(15, Math.min(120, Number(uniformMinutesPerJp.value) || 40));
    uniformMinutesPerJp.value = minutes;

    if (rowsInSelectedUnit.value.length === 0 || isSavingMinutes.value) return;
    isSavingMinutes.value = true;

    router.put(
        '/pembelajaran/mapel/bulk',
        {
            unit: selectedUnit.value,
            items: rowsInSelectedUnit.value.map((r) => ({
                id: r.id,
                name: String(r.name || '').trim(),
                category: r.category,
                jp_per_week: Number(r.jp_per_week) || 1,
                minutes_per_jp: minutes,
                order: Number(r.order) || 0,
                is_active: Boolean(r.is_active),
            })),
        },
        {
            preserveScroll: true,
            onFinish: () => {
                isSavingMinutes.value = false;
            },
        }
    );
}

// ============================================================
// Row & Bulk Actions
// ============================================================
function saveSingleRow(row) {
    savingRowId.value = row.id;
    router.put(
        `/pembelajaran/mapel/${row.id}`,
        {
            name: String(row.name || '').trim(),
            category: row.category,
            jp_per_week: Number(row.jp_per_week) || 1,
            minutes_per_jp: Number(uniformMinutesPerJp.value) || Number(row.minutes_per_jp) || 40,
            order: Number(row.order) || 0,
            is_active: Boolean(row.is_active),
        },
        {
            preserveScroll: true,
            onFinish: () => {
                savingRowId.value = null;
            },
        }
    );
}

function saveAllModifiedRows() {
    if (dirtyRowsInUnit.value.length === 0 || isBulkSaving.value) return;
    isBulkSaving.value = true;

    router.put(
        '/pembelajaran/mapel/bulk',
        {
            unit: selectedUnit.value,
            items: dirtyRowsInUnit.value.map((r) => ({
                id: r.id,
                name: String(r.name || '').trim(),
                category: r.category,
                jp_per_week: Number(r.jp_per_week) || 1,
                minutes_per_jp: Number(uniformMinutesPerJp.value) || Number(r.minutes_per_jp) || 40,
                order: Number(r.order) || 0,
                is_active: Boolean(r.is_active),
            })),
        },
        {
            preserveScroll: true,
            onFinish: () => {
                isBulkSaving.value = false;
            },
            onError: (errors) => {
                const firstKey = Object.keys(errors || {})[0];
                if (firstKey) {
                    showToast('error', errors[firstKey]);
                }
            },
        }
    );
}

function resetDirtyChanges() {
    editableRows.value = buildEditableRows(props.subjects);
}

function loadSmpReferenceTemplate() {
    if (isSeedingSmp.value) return;
    isSeedingSmp.value = true;
    router.post(
        '/pembelajaran/mapel/seed-smp',
        { unit: selectedUnit.value },
        {
            preserveScroll: true,
            onFinish: () => {
                isSeedingSmp.value = false;
            },
        }
    );
}

function executeDeleteRow(row) {
    deletingRowId.value = row.id;
    router.delete(`/pembelajaran/mapel/${row.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deletingRowId.value = null;
            confirmDeleteId.value = null;
        },
    });
}

function stepJp(row, delta) {
    const next = Math.max(1, Math.min(40, (Number(row.jp_per_week) || 1) + delta));
    row.jp_per_week = next;
}

function getCategoryBadgeClass(cat) {
    if (cat === 'Muatan Lokal') return 'bg-sky-50 text-sky-900 border-sky-200';
    if (cat === 'Khas Unit') return 'bg-amber-50 text-amber-900 border-amber-200';
    return 'bg-emerald-50 text-emerald-900 border-emerald-200';
}

const categoryOptions = ['Wajib', 'Muatan Lokal', 'Khas Unit'];

const vAutoResize = {
    mounted(el) {
        el.style.height = 'auto';
        el.style.height = `${el.scrollHeight}px`;
    },
    updated(el) {
        el.style.height = 'auto';
        el.style.height = `${el.scrollHeight}px`;
    },
};

function handleTextareaResize(event) {
    const el = event?.target;
    if (!el) return;
    el.style.height = 'auto';
    el.style.height = `${el.scrollHeight}px`;
}

// ============================================================
// Modal Materi Mapel per Tingkat
// ============================================================
const isMaterialModalOpen = ref(false);
const activeMaterialSubject = ref(null);
const localMaterialsMap = ref({ ...(props.materialsBySubject || {}) });

watch(
    () => props.materialsBySubject,
    (val) => {
        localMaterialsMap.value = { ...(val || {}) };
    },
    { deep: true }
);

function getSubjectMaterialCount(subjectId) {
    const list = localMaterialsMap.value?.[subjectId];
    if (Array.isArray(list)) return list.length;
    const found = props.subjects.find((s) => Number(s.id) === Number(subjectId));
    return Number(found?.materials_count || 0);
}

function openMaterialModal(row) {
    activeMaterialSubject.value = {
        id: row.id,
        unit: row.unit,
        name: row.name,
        category: row.category,
        jp_per_week: row.jp_per_week,
    };
    isMaterialModalOpen.value = true;
}

function handleMaterialsUpdated({ subjectId, materials }) {
    localMaterialsMap.value = {
        ...localMaterialsMap.value,
        [subjectId]: materials,
    };
}

const activeMaterialGradeOptions = computed(() => {
    const unitName = activeMaterialSubject.value?.unit || selectedUnit.value;
    const opts = props.gradeOptionsByUnit?.[unitName];
    return Array.isArray(opts) && opts.length > 0 ? opts : ['7', '8', '9'];
});
</script>

<template>
    <div class="font-display">
        <Head title="Atur Mata Pelajaran & JP" />

        <div class="w-full max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8 pt-4 sm:pt-5 md:pt-6 pb-10 space-y-5">
            <!-- Floating Toast -->
            <Teleport to="body">
                <Transition
                    enter-active-class="transition duration-300 ease-out"
                    enter-from-class="translate-y-4 opacity-0 sm:translate-y-0 sm:translate-x-4"
                    enter-to-class="translate-y-0 opacity-100 sm:translate-x-0"
                    leave-active-class="transition duration-200 ease-in"
                    leave-from-class="opacity-100"
                    leave-to-class="opacity-0"
                >
                    <div
                        v-if="toast.show"
                        class="fixed top-4 right-4 sm:top-6 sm:right-6 z-[9999] w-[calc(100%-2rem)] sm:w-96 rounded-2xl shadow-2xl border overflow-hidden backdrop-blur-md"
                        :class="[
                            toast.type === 'success'
                                ? 'bg-emerald-950/95 border-emerald-700/80 text-white'
                                : 'bg-rose-950/95 border-rose-700/80 text-white',
                        ]"
                    >
                        <div class="px-4 py-3.5 flex items-start gap-3">
                            <span
                                class="material-symbols-outlined text-[22px] shrink-0 mt-0.5"
                                :class="toast.type === 'success' ? 'text-yellow-300' : 'text-rose-300'"
                            >
                                {{ toast.type === 'success' ? 'check_circle' : 'error' }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-extrabold tracking-wide uppercase">{{ toast.title }}</p>
                                <p class="text-xs text-slate-200 mt-0.5 leading-relaxed">{{ toast.message }}</p>
                            </div>
                            <button
                                type="button"
                                @click="closeToast"
                                class="text-slate-300 hover:text-white cursor-pointer"
                                aria-label="Tutup notifikasi"
                            >
                                <span class="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>
                        <div class="h-1 bg-black/20">
                            <div
                                class="h-full transition-all duration-75"
                                :class="toast.type === 'success' ? 'bg-yellow-300' : 'bg-rose-400'"
                                :style="{ width: `${toast.progress}%` }"
                            ></div>
                        </div>
                    </div>
                </Transition>
            </Teleport>

            <!-- Sticky Mobile Header -->
            <div
                v-if="isScrolledPastTitle"
                class="md:hidden fixed top-0 inset-x-0 z-40 bg-white/95 backdrop-blur-md px-4 py-3 flex items-center justify-between pt-[max(0.85rem,env(safe-area-inset-top))] shadow-2xs border-b border-slate-100"
            >
                <Link
                    href="/pembelajaran/perangkat"
                    class="inline-flex items-center gap-1 text-xs font-bold text-emerald-900"
                >
                    <span class="material-symbols-outlined text-[18px]">arrow_back</span>
                    <span>Kembali</span>
                </Link>
                <h2 class="text-sm font-bold text-slate-900 tracking-tight truncate">Atur Mapel &amp; JP</h2>
                <span class="w-14"></span>
            </div>

            <!-- Page Header -->
            <div class="pt-4 sm:pt-5 md:pt-0 flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 mb-3.5">
                        <Link
                            href="/pembelajaran/perangkat"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-colors"
                        >
                            <span class="material-symbols-outlined text-[15px]">arrow_back</span>
                            <span>Pembelajaran</span>
                        </Link>
                    </div>
                    <h1 ref="mainTitleRef" class="text-2xl md:text-[26px] font-extrabold md:font-bold text-slate-900 tracking-tight leading-tight">
                        Atur Mata Pelajaran &amp; Jumlah JP
                    </h1>
                    <p class="text-xs sm:text-[13.5px] text-slate-500 mt-1 font-medium">
                        Kelola daftar mata pelajaran serta beban Jam Pelajaran (JP) per minggu per unit pendidikan
                        <template v-if="activeAcademicYear">
                            • <strong class="text-slate-700">{{ activeAcademicYear.name }} ({{ activeAcademicYear.semester }})</strong>
                        </template>
                    </p>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button
                        v-if="dirtyRowsInUnit.length > 0"
                        type="button"
                        @click="resetDirtyChanges"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-xs font-bold text-slate-700 cursor-pointer"
                    >
                        <span class="material-symbols-outlined text-[16px]">undo</span>
                        <span>Batal Ubah</span>
                    </button>

                    <button
                        v-if="dirtyRowsInUnit.length > 0"
                        type="button"
                        :disabled="isBulkSaving"
                        @click="saveAllModifiedRows"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs sm:text-[13px] shadow-xs border border-emerald-950/30 transition-all cursor-pointer disabled:opacity-60"
                    >
                        <span class="material-symbols-outlined text-[18px]">{{ isBulkSaving ? 'progress_activity' : 'save' }}</span>
                        <span>{{ isBulkSaving ? 'Menyimpan...' : `Simpan ${dirtyRowsInUnit.length} Perubahan` }}</span>
                    </button>
                </div>
            </div>

            <!-- Warning jika tabel belum dimigrasi -->
            <div v-if="!tableReady" class="p-5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-950 text-sm">
                <p class="font-bold">Tabel `subjects` belum tersedia di database.</p>
                <p class="text-xs mt-1 text-amber-800">Jalankan migrasi terlebih dahulu untuk mengaktifkan pengaturan Mata Pelajaran.</p>
            </div>

            <template v-else>
                <!-- Segmented Unit Tabs -->
                <div class="overflow-x-auto no-scrollbar max-w-full -mx-4 px-4 sm:mx-0 sm:px-0">
                    <div class="bg-slate-100 p-1 rounded-full inline-flex items-center gap-0.5 border border-slate-200/90 shrink-0">
                        <button
                            v-for="tab in unitTabs"
                            :key="tab.name"
                            type="button"
                            @click="selectUnitTab(tab.name)"
                            :class="[
                                'inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full text-xs sm:text-[13px] transition-all cursor-pointer shrink-0 whitespace-nowrap',
                                selectedUnit === tab.name
                                    ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300 shadow-2xs'
                                    : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent',
                            ]"
                        >
                            <span>{{ tab.name }}</span>
                            <span
                                :class="[
                                    'px-2 py-0.5 rounded-full text-[10.5px] leading-none font-bold',
                                    selectedUnit === tab.name ? 'bg-emerald-900 text-yellow-200' : 'bg-slate-200 text-slate-600',
                                ]"
                            >
                                {{ tab.count }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Ringkasan Beban Belajar Unit -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Mapel Aktif</p>
                        <div class="mt-1 flex items-baseline gap-1.5">
                            <span class="text-2xl font-extrabold text-slate-900">{{ unitStats.activeCount }}</span>
                            <span class="text-xs font-medium text-slate-500">dari {{ unitStats.totalCount }} mapel</span>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 shadow-2xs">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-800">Total Beban JP</p>
                        <div class="mt-1 flex items-baseline gap-1.5">
                            <span class="text-2xl font-extrabold text-emerald-950">{{ unitStats.totalJp }}</span>
                            <span class="text-xs font-semibold text-emerald-800">JP / minggu</span>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Wajib vs Mulok/Khas</p>
                        <div class="mt-1 flex items-baseline gap-1.5">
                            <span class="text-xl font-extrabold text-slate-900">{{ unitStats.wajibJp }}</span>
                            <span class="text-xs font-medium text-slate-500">Wajib</span>
                            <span class="text-slate-300">•</span>
                            <span class="text-xl font-extrabold text-amber-800">{{ unitStats.mulokKhasJp }}</span>
                            <span class="text-xs font-medium text-slate-500">Mulok/Khas</span>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Durasi Standar Unit</p>
                        <div class="mt-1 flex items-baseline gap-1.5">
                            <span class="text-2xl font-extrabold text-slate-900">{{ uniformMinutesPerJp }}</span>
                            <span class="text-xs font-medium text-slate-500">menit / JP</span>
                        </div>
                    </div>
                </div>

                <!-- Inline Card: Tambah Mata Pelajaran Baru (Bukan Pop-Up) -->
                <form
                    @submit.prevent="submitAddSubject"
                    class="rounded-2xl border border-emerald-800/30 bg-white shadow-[0_4px_20px_rgba(0,40,20,0.05)] overflow-hidden"
                >
                    <div class="bg-emerald-900 text-white px-4 sm:px-5 py-3 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="material-symbols-outlined text-[19px] text-yellow-200">add_circle</span>
                            <h2 class="text-xs sm:text-[13px] font-bold uppercase tracking-wider">Tambah Mata Pelajaran Baru • {{ selectedUnit }}</h2>
                        </div>
                    </div>

                    <div class="p-4 sm:p-5 grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                        <div class="sm:col-span-5">
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                Nama Mata Pelajaran <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="addForm.name"
                                type="text"
                                placeholder="Contoh: Fiqih / Bahasa Inggris / Matematika"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                            />
                            <p v-if="addForm.errors.name" class="text-[11px] text-rose-600 font-semibold mt-1">{{ addForm.errors.name }}</p>
                        </div>

                        <div class="sm:col-span-3">
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                Kategori
                            </label>
                            <select
                                v-model="addForm.category"
                                class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                            >
                                <option v-for="cat in categoryOptions" :key="cat" :value="cat">{{ cat }}</option>
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                Jumlah JP / Mg <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model.number="addForm.jp_per_week"
                                type="number"
                                min="1"
                                max="40"
                                class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600"
                            />
                            <p v-if="addForm.errors.jp_per_week" class="text-[11px] text-rose-600 font-semibold mt-1">{{ addForm.errors.jp_per_week }}</p>
                        </div>

                        <div class="sm:col-span-2 flex items-end">
                            <button
                                type="submit"
                                :disabled="addForm.processing"
                                class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs sm:text-[13px] shadow-xs transition-all cursor-pointer active:scale-95 disabled:opacity-60"
                            >
                                <span class="material-symbols-outlined text-[18px]">add</span>
                                <span>Tambah</span>
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Toolbar Search, Referensi Durasi/JP & Info Referensi -->
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2.5">
                    <div class="relative flex-1 max-w-md">
                        <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-[19px] pointer-events-none">search</span>
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari nama mata pelajaran atau kategori..."
                            class="w-full pl-10 pr-4 py-2.5 rounded-full border border-slate-300 bg-white text-xs sm:text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600"
                        />
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <!-- Referensi Durasi / JP Seragam per Unit -->
                        <div class="inline-flex flex-wrap items-center justify-between sm:justify-start gap-2 w-full sm:w-auto px-3.5 py-1.5 rounded-2xl sm:rounded-full border border-slate-300 bg-white text-xs shadow-2xs">
                            <div class="inline-flex items-center gap-1.5 shrink-0">
                                <span class="material-symbols-outlined text-[16px] text-emerald-700">schedule</span>
                                <span class="font-bold text-slate-600">Durasi/JP:</span>
                            </div>
                            <div class="inline-flex items-center gap-1.5 shrink-0">
                                <input
                                    v-model.number="uniformMinutesPerJp"
                                    type="number"
                                    min="15"
                                    max="120"
                                    class="no-spinner w-16 min-w-[4rem] text-center px-2 py-1 rounded-lg border border-slate-200 bg-slate-50 text-xs font-extrabold text-emerald-950 focus:outline-none focus:border-emerald-600 focus:bg-white"
                                    aria-label="Durasi menit per JP"
                                />
                                <span class="text-slate-500 font-semibold">mnt</span>
                                <button
                                    v-if="isUniformMinutesDirty"
                                    type="button"
                                    :disabled="isSavingMinutes"
                                    @click="saveUniformMinutesForUnit"
                                    class="ml-0.5 px-2.5 py-1 rounded-full bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-[11px] font-bold cursor-pointer disabled:opacity-60"
                                >
                                    {{ isSavingMinutes ? '...' : 'Terapkan' }}
                                </button>
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="showReferencePanel = !showReferencePanel"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full border text-xs font-bold transition-colors cursor-pointer"
                            :class="showReferencePanel ? 'bg-amber-100 border-amber-300 text-amber-950' : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50'"
                        >
                            <span class="material-symbols-outlined text-[16px]">menu_book</span>
                            <span>{{ showReferencePanel ? 'Tutup Referensi JP SMP' : 'Lihat Referensi JP SMP (Kemendikbud)' }}</span>
                        </button>
                    </div>
                </div>

                <!-- Referensi Permendikbudristek 12/2024 Panel (Inline Toggle) -->
                <div
                    v-if="showReferencePanel"
                    class="rounded-2xl border border-amber-200 bg-amber-50/70 p-4 sm:p-5 space-y-3"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-extrabold text-amber-950">
                                Referensi Struktur Kurikulum SMP ({{ smpReferenceMeta.regulation }})
                            </h3>
                            <p class="text-xs text-amber-900/80 mt-0.5">
                                Asumsi 1 JP = <strong>{{ smpReferenceMeta.jp_minutes }} menit</strong>. Total Mapel Wajib:
                                <strong>{{ smpReferenceMeta.mandatory_total_jp }} JP/minggu</strong>
                                ({{ smpReferenceMeta.mandatory_intra_jp }} JP Intrakurikuler + {{ smpReferenceMeta.mandatory_p5_jp }} JP P5),
                                ditambah Muatan Lokal maksimal <strong>{{ smpReferenceMeta.mulok_max_jp }} JP</strong> dan Mapel Khas Sekolah/SIT.
                            </p>
                        </div>
                        <button
                            type="button"
                            :disabled="isSeedingSmp"
                            @click="loadSmpReferenceTemplate"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-amber-900 hover:bg-amber-800 text-yellow-100 font-bold text-xs cursor-pointer disabled:opacity-60"
                        >
                            <span class="material-symbols-outlined text-[16px]">playlist_add</span>
                            <span>Salin yang Belum Ada ke {{ selectedUnit }}</span>
                        </button>
                    </div>
                </div>

                <!-- Empty State per Unit -->
                <div
                    v-if="rowsInSelectedUnit.length === 0"
                    class="rounded-3xl border border-dashed border-slate-300 bg-slate-50/60 p-10 text-center space-y-3"
                >
                    <span class="material-symbols-outlined text-[42px] text-slate-300">library_books</span>
                    <div>
                        <p class="text-sm font-extrabold text-slate-800">Belum ada mata pelajaran untuk unit {{ selectedUnit }}</p>
                        <p class="text-xs text-slate-500 mt-1">
                            Tambahkan mata pelajaran secara manual melalui form di atas
                            <template v-if="activeUnitConfig.is_smp">
                                atau muat langsung daftar mapel &amp; JP referensi SMP (Kurikulum Merdeka).
                            </template>
                        </p>
                    </div>
                    <button
                        v-if="activeUnitConfig.is_smp"
                        type="button"
                        :disabled="isSeedingSmp"
                        @click="loadSmpReferenceTemplate"
                        class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs cursor-pointer"
                    >
                        <span class="material-symbols-outlined text-[18px]">playlist_add</span>
                        <span>Muat Template Mapel SMP (Permendikbudristek 12/2024)</span>
                    </button>
                </div>

                <!-- Daftar Mapel (Desktop Table + Mobile Cards) -->
                <template v-else>
                    <!-- Desktop Editable Table -->
                    <div class="hidden md:block bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                        <th class="py-3 pl-4 pr-2 w-12 text-center">No</th>
                                        <th class="py-3 px-3 min-w-[280px]">Nama Mata Pelajaran</th>
                                        <th class="py-3 px-2.5 w-36">Kategori</th>
                                        <th class="py-3 px-2.5 w-36 text-center">Jumlah JP / Mg</th>
                                        <th class="py-3 px-2.5 w-24 text-center">Status</th>
                                        <th class="py-3 pl-2.5 pr-4 w-52 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-xs">
                                    <tr
                                        v-for="(row, idx) in filteredRows"
                                        :key="row.id"
                                        :class="[
                                            'transition-colors',
                                            isRowDirty(row) ? 'bg-amber-50/50' : 'hover:bg-slate-50/70',
                                            !row.is_active ? 'opacity-65' : '',
                                        ]"
                                    >
                                        <td class="py-2.5 pl-4 pr-2 text-center font-bold text-slate-400">
                                            {{ idx + 1 }}
                                        </td>
                                        <td class="py-2.5 px-3 align-middle">
                                            <textarea
                                                v-model="row.name"
                                                v-auto-resize
                                                rows="1"
                                                @input="handleTextareaResize"
                                                @keydown.enter.prevent
                                                class="auto-wrap-input block w-full px-3 py-1.5 rounded-lg border bg-white text-[13px] leading-snug font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 resize-none overflow-hidden"
                                                :class="isRowDirty(row) ? 'border-amber-400' : 'border-slate-200'"
                                            ></textarea>
                                        </td>
                                        <td class="py-2.5 px-3">
                                            <select
                                                v-model="row.category"
                                                class="w-full px-2.5 py-1.5 rounded-lg border text-xs font-bold focus:outline-none focus:border-emerald-600"
                                                :class="getCategoryBadgeClass(row.category)"
                                            >
                                                <option v-for="cat in categoryOptions" :key="cat" :value="cat">{{ cat }}</option>
                                            </select>
                                        </td>
                                        <td class="py-2.5 px-3">
                                            <div class="inline-flex items-center justify-center gap-1 w-full">
                                                <button
                                                    type="button"
                                                    @click="stepJp(row, -1)"
                                                    class="w-7 h-7 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold flex items-center justify-center cursor-pointer"
                                                    title="Kurangi 1 JP"
                                                >
                                                    -
                                                </button>
                                                <input
                                                    v-model.number="row.jp_per_week"
                                                    type="number"
                                                    min="1"
                                                    max="40"
                                                    class="no-spinner w-14 text-center px-2 py-1 rounded-lg border border-slate-200 bg-white text-[13px] font-extrabold text-emerald-950 focus:outline-none focus:border-emerald-600"
                                                />
                                                <button
                                                    type="button"
                                                    @click="stepJp(row, 1)"
                                                    class="w-7 h-7 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold flex items-center justify-center cursor-pointer"
                                                    title="Tambah 1 JP"
                                                >
                                                    +
                                                </button>
                                            </div>
                                            <p class="text-[10px] text-center text-slate-400 mt-0.5">
                                                {{ (Number(row.jp_per_week) || 0) * (Number(uniformMinutesPerJp) || Number(row.minutes_per_jp) || 0) }} menit/mg
                                            </p>
                                        </td>
                                        <td class="py-2.5 px-3 text-center">
                                            <button
                                                type="button"
                                                @click="row.is_active = !row.is_active"
                                                :class="[
                                                    'px-2.5 py-1 rounded-full text-[11px] font-bold border cursor-pointer transition-colors',
                                                    row.is_active
                                                        ? 'bg-emerald-100 border-emerald-300 text-emerald-900'
                                                        : 'bg-slate-100 border-slate-300 text-slate-600',
                                                ]"
                                            >
                                                {{ row.is_active ? 'Aktif' : 'Nonaktif' }}
                                            </button>
                                        </td>
                                        <td class="py-2.5 pl-3 pr-4 text-right">
                                            <div v-if="confirmDeleteId === row.id" class="inline-flex items-center gap-1">
                                                <button
                                                    type="button"
                                                    :disabled="deletingRowId === row.id"
                                                    @click="executeDeleteRow(row)"
                                                    class="px-2.5 py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-[11px] font-bold cursor-pointer"
                                                >
                                                    {{ deletingRowId === row.id ? '...' : 'Hapus' }}
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="confirmDeleteId = null"
                                                    class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold cursor-pointer"
                                                >
                                                    Batal
                                                </button>
                                            </div>
                                            <div v-else class="inline-flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    @click="openMaterialModal(row)"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-900 text-[11px] font-bold cursor-pointer transition-colors"
                                                    title="Kelola Bab, Topik, dan Sub-topik Materi per Tingkat"
                                                >
                                                    <span class="material-symbols-outlined text-[15px]">menu_book</span>
                                                    <span>Materi</span>
                                                    <span
                                                        v-if="getSubjectMaterialCount(row.id) > 0"
                                                        class="px-1.5 py-0.5 rounded-full bg-emerald-900 text-yellow-200 text-[9.5px] leading-none font-extrabold"
                                                    >
                                                        {{ getSubjectMaterialCount(row.id) }}
                                                    </span>
                                                </button>
                                                <button
                                                    v-if="isRowDirty(row)"
                                                    type="button"
                                                    :disabled="savingRowId === row.id"
                                                    @click="saveSingleRow(row)"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-[11px] font-bold cursor-pointer"
                                                    title="Simpan baris ini"
                                                >
                                                    <span class="material-symbols-outlined text-[14px]">save</span>
                                                    <span>{{ savingRowId === row.id ? '...' : 'Simpan' }}</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="confirmDeleteId = row.id"
                                                    class="w-8 h-8 rounded-lg border border-slate-200 hover:border-rose-300 hover:bg-rose-50 text-slate-500 hover:text-rose-700 inline-flex items-center justify-center cursor-pointer transition-colors"
                                                    title="Hapus mapel"
                                                >
                                                    <span class="material-symbols-outlined text-[17px]">delete</span>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Mobile Card List -->
                    <div class="md:hidden space-y-3">
                        <div
                            v-for="(row, idx) in filteredRows"
                            :key="`mobile-${row.id}`"
                            class="rounded-2xl border-[1.5px] p-4 space-y-3 bg-white shadow-xs"
                            :class="[
                                isRowDirty(row) ? 'border-amber-300 bg-amber-50/30' : 'border-slate-300/85',
                                !row.is_active ? 'opacity-70' : '',
                            ]"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <span class="px-2 py-0.5 rounded-md bg-slate-100 text-[10.5px] font-extrabold text-slate-500">
                                    #{{ idx + 1 }}
                                </span>
                                <div class="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="row.is_active = !row.is_active"
                                        :class="[
                                            'px-2.5 py-1 rounded-full text-[11px] font-bold border cursor-pointer',
                                            row.is_active
                                                ? 'bg-emerald-100 border-emerald-300 text-emerald-900'
                                                : 'bg-slate-100 border-slate-300 text-slate-600',
                                        ]"
                                    >
                                        {{ row.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </button>
                                    <button
                                        type="button"
                                        @click="openMaterialModal(row)"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-900 text-[11px] font-bold cursor-pointer"
                                    >
                                        <span class="material-symbols-outlined text-[14px]">menu_book</span>
                                        <span>Materi</span>
                                        <span
                                            v-if="getSubjectMaterialCount(row.id) > 0"
                                            class="px-1.5 py-0.5 rounded-full bg-emerald-900 text-yellow-200 text-[9.5px] leading-none font-extrabold"
                                        >
                                            {{ getSubjectMaterialCount(row.id) }}
                                        </span>
                                    </button>
                                    <button
                                        v-if="confirmDeleteId !== row.id"
                                        type="button"
                                        @click="confirmDeleteId = row.id"
                                        class="w-8 h-8 rounded-lg border border-slate-200 text-slate-500 hover:text-rose-700 flex items-center justify-center cursor-pointer"
                                    >
                                        <span class="material-symbols-outlined text-[17px]">delete</span>
                                    </button>
                                </div>
                            </div>

                            <div>
                                <label class="block text-[10.5px] font-bold uppercase tracking-wider text-slate-500 mb-1">Nama Mapel</label>
                                <textarea
                                    v-model="row.name"
                                    v-auto-resize
                                    rows="1"
                                    @input="handleTextareaResize"
                                    @keydown.enter.prevent
                                    class="auto-wrap-input block w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs leading-snug font-bold text-slate-800 focus:outline-none focus:border-emerald-600 resize-none overflow-hidden"
                                ></textarea>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-[10.5px] font-bold uppercase tracking-wider text-slate-500 mb-1">Kategori</label>
                                    <select
                                        v-model="row.category"
                                        class="w-full px-2.5 py-2 rounded-xl border text-xs font-bold"
                                        :class="getCategoryBadgeClass(row.category)"
                                    >
                                        <option v-for="cat in categoryOptions" :key="cat" :value="cat">{{ cat }}</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-[10.5px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                                        JP / Minggu ({{ (Number(row.jp_per_week) || 0) * (Number(uniformMinutesPerJp) || Number(row.minutes_per_jp) || 0) }} mnt)
                                    </label>
                                    <div class="flex items-center gap-1">
                                        <button
                                            type="button"
                                            @click="stepJp(row, -1)"
                                            class="w-9 h-9 rounded-xl bg-slate-100 text-slate-700 font-bold cursor-pointer"
                                        >
                                            -
                                        </button>
                                        <input
                                            v-model.number="row.jp_per_week"
                                            type="number"
                                            min="1"
                                            max="40"
                                            class="no-spinner flex-1 min-w-[3.25rem] text-center px-2 py-2 rounded-xl border border-slate-300 text-xs font-extrabold text-emerald-950"
                                        />
                                        <button
                                            type="button"
                                            @click="stepJp(row, 1)"
                                            class="w-9 h-9 rounded-xl bg-slate-100 text-slate-700 font-bold cursor-pointer"
                                        >
                                            +
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div v-if="confirmDeleteId === row.id" class="flex items-center justify-between gap-2 pt-1 border-t border-rose-100">
                                <span class="text-[11px] font-bold text-rose-700">Hapus mapel ini?</span>
                                <div class="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="confirmDeleteId = null"
                                        class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold cursor-pointer"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="button"
                                        :disabled="deletingRowId === row.id"
                                        @click="executeDeleteRow(row)"
                                        class="px-3 py-1.5 rounded-lg bg-rose-600 text-white text-xs font-bold cursor-pointer"
                                    >
                                        Ya, Hapus
                                    </button>
                                </div>
                            </div>

                            <button
                                v-else-if="isRowDirty(row)"
                                type="button"
                                :disabled="savingRowId === row.id"
                                @click="saveSingleRow(row)"
                                class="w-full py-2 rounded-xl bg-emerald-900 text-yellow-200 text-xs font-bold cursor-pointer"
                            >
                                {{ savingRowId === row.id ? 'Menyimpan...' : 'Simpan Perubahan Mapel Ini' }}
                            </button>
                        </div>
                    </div>
                </template>
            </template>

            <!-- Pop-up Modal Materi (Tingkat + Bab ke- + Topik + Sub-topik + Generate Pemerintah) -->
            <SubjectMaterialModal
                :open="isMaterialModalOpen"
                :subject="activeMaterialSubject"
                :grade-options="activeMaterialGradeOptions"
                :initial-materials="activeMaterialSubject ? (localMaterialsMap[activeMaterialSubject.id] || []) : []"
                :ai-ready="aiReady"
                @close="isMaterialModalOpen = false"
                @updated="handleMaterialsUpdated"
                @notify="showToast"
            />
        </div>
    </div>
</template>

<style scoped>
.no-spinner::-webkit-outer-spin-button,
.no-spinner::-webkit-inner-spin-button {
    -webkit-appearance: none;
    margin: 0;
}

.no-spinner {
    -moz-appearance: textfield;
    appearance: textfield;
}

.auto-wrap-input {
    field-sizing: content;
}
</style>

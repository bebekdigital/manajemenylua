<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import KbmJournalModal from './KbmJournalModal.vue';
import { getUnitBadgeClass } from '@/Utils/studentBadges';

defineOptions({
    layout: AppLayout,
});

const props = defineProps({
    tableReady: {
        type: Boolean,
        default: true,
    },
    selectedDate: {
        type: String,
        required: true,
    },
    todayDate: {
        type: String,
        required: true,
    },
    activeAcademicYear: {
        type: Object,
        default: null,
    },
    classrooms: {
        type: Array,
        default: () => [],
    },
    dailyJournals: {
        type: Array,
        default: () => [],
    },
    employees: {
        type: Array,
        default: () => [],
    },
    mapelSuggestions: {
        type: Array,
        default: () => [],
    },
    csrfToken: {
        type: String,
        default: '',
    },
});

const page = usePage();
const jamOptions = Array.from({ length: 12 }, (_, idx) => idx + 1);

// Toast notification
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
    toast.title = title || (type === 'success' ? 'Berhasil' : 'Terjadi Kesalahan');
    toast.message = message;
    toast.progress = 100;
    toast.show = true;

    const duration = 3500;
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

watch(
    () => page.props.flash?.success,
    (msg) => {
        if (msg) showToast('success', msg);
    },
    { immediate: true }
);

// Date navigation
const currentDate = ref(props.selectedDate);
const dateInputRef = ref(null);
watch(
    () => props.selectedDate,
    (v) => {
        currentDate.value = v;
    }
);

const formattedSelectedDate = computed(() => {
    if (!currentDate.value) return '';
    try {
        const [y, m, d] = currentDate.value.split('-').map(Number);
        const dt = new Date(y, m - 1, d);
        return dt.toLocaleDateString('id-ID', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        });
    } catch {
        return currentDate.value;
    }
});

function navigateDate(nextDate) {
    if (!nextDate) return;
    router.get('/pembelajaran/jurnal-kbm', { tanggal: nextDate }, { preserveState: true, preserveScroll: true });
}

function shiftDate(deltaDays) {
    const [y, m, d] = (currentDate.value || props.todayDate).split('-').map(Number);
    const dt = new Date(y, m - 1, d);
    dt.setDate(dt.getDate() + deltaDays);
    const iso = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}-${String(dt.getDate()).padStart(2, '0')}`;
    navigateDate(iso);
}

function openDatePicker() {
    if (dateInputRef.value?.showPicker) {
        dateInputRef.value.showPicker();
    } else {
        dateInputRef.value?.click();
    }
}

// Helpers for jam & durasi
function computeDurasiJp(jamMulai, jamSelesai) {
    const hasStart = jamMulai !== '' && jamMulai !== null && jamMulai !== undefined;
    const hasEnd = jamSelesai !== '' && jamSelesai !== null && jamSelesai !== undefined;
    if (!hasStart && !hasEnd) return null;

    const start = Number(hasStart ? jamMulai : jamSelesai);
    const end = Number(hasEnd ? jamSelesai : jamMulai);
    if (Number.isNaN(start) || Number.isNaN(end) || start < 1) return null;
    if (end < start) return 1;
    return end - start + 1;
}

function normalizeRow(entry) {
    const hasEmp = Boolean(entry.employee_id);
    const jamMulai = entry.jam_mulai ?? '';
    const jamSelesai = entry.jam_selesai ?? (jamMulai !== '' ? jamMulai : '');
    return {
        ...entry,
        jam_mulai: jamMulai,
        jam_selesai: jamSelesai,
        employee_id: entry.employee_id || '',
        guru_name: hasEmp ? '' : (entry.guru_name || ''),
        display_guru_name: entry.guru_name || '',
        useManualGuru: !hasEmp && Boolean(entry.guru_name),
        mapel: entry.mapel || '',
        materi: entry.materi || '',
        jumlah_hadir: entry.jumlah_hadir ?? '',
        jumlah_total: entry.jumlah_total ?? '',
        catatan: entry.catatan || '',
        _dirty: false,
        _saving: false,
        _savedNotice: false,
        _error: '',
    };
}

// Local reactive journals & per-classroom drafts
const localJournals = ref([]);
const drafts = reactive({});

function buildDraftForClass(cls, existingEntries = []) {
    let nextJam = 1;
    for (const r of existingEntries) {
        const end = Number(r.jam_selesai || r.jam_mulai || 0);
        if (end >= nextJam) {
            nextJam = Math.min(12, end + 1);
        }
    }

    return {
        classroom_id: cls.id,
        jam_mulai: existingEntries.length > 0 && nextJam <= 12 ? nextJam : (existingEntries.length === 0 ? 1 : ''),
        jam_selesai: existingEntries.length > 0 && nextJam <= 12 ? nextJam : (existingEntries.length === 0 ? 1 : ''),
        employee_id: '',
        guru_name: '',
        useManualGuru: false,
        mapel: '',
        materi: '',
        jumlah_hadir: cls.total_siswa > 0 ? cls.total_siswa : '',
        jumlah_total: cls.total_siswa ?? '',
        catatan: '',
        _saving: false,
        _error: '',
    };
}

function syncFromProps() {
    localJournals.value = (props.dailyJournals || []).map(normalizeRow);
    const grouped = {};
    for (const r of localJournals.value) {
        if (!grouped[r.classroom_id]) grouped[r.classroom_id] = [];
        grouped[r.classroom_id].push(r);
    }
    for (const cls of props.classrooms) {
        drafts[cls.id] = buildDraftForClass(cls, grouped[cls.id] || []);
    }
}

watch(
    () => [props.dailyJournals, props.classrooms, props.selectedDate],
    () => {
        syncFromProps();
    },
    { immediate: true, deep: true }
);

function getDraft(cls) {
    if (!drafts[cls.id]) {
        const existing = journalsByClassroom.value[cls.id] || [];
        drafts[cls.id] = buildDraftForClass(cls, existing);
    }
    return drafts[cls.id];
}

// Dynamic mapel datalist merged with unsaved/saved local rows
const allMapelSuggestions = computed(() => {
    const set = new Set(props.mapelSuggestions || []);
    for (const r of localJournals.value) {
        if (r.mapel) set.add(r.mapel);
    }
    return Array.from(set).sort((a, b) => a.localeCompare(b));
});

// Unit & filter state
const UNIT_ORDER = ['KBIT', 'TKIT', 'SDIT', 'SMPIT', 'SMAIT'];
const selectedUnit = ref('ALL');
const searchQuery = ref('');
const selectedClassroomId = ref('');
const selectedStatus = ref(''); // '' | 'filled' | 'empty'
const showMobileFilterModal = ref(false);

const unitTabs = computed(() => {
    const counts = new Map();
    for (const c of props.classrooms) {
        const unit = c.unit || 'Lainnya';
        counts.set(unit, (counts.get(unit) || 0) + 1);
    }

    const sortedUnits = Array.from(counts.keys()).sort((a, b) => {
        const ia = UNIT_ORDER.indexOf(a);
        const ib = UNIT_ORDER.indexOf(b);
        if (ia !== -1 && ib !== -1) return ia - ib;
        if (ia !== -1) return -1;
        if (ib !== -1) return 1;
        return a.localeCompare(b);
    });

    return [
        { key: 'ALL', label: 'Semua Unit', count: props.classrooms.length },
        ...sortedUnits.map((unit) => ({ key: unit, label: unit, count: counts.get(unit) || 0 })),
    ];
});

watch(selectedUnit, () => {
    selectedClassroomId.value = '';
});

// Group local journals by classroom_id sorted by jam_mulai
const journalsByClassroom = computed(() => {
    const map = {};
    for (const row of localJournals.value) {
        if (!row.classroom_id) continue;
        if (!map[row.classroom_id]) map[row.classroom_id] = [];
        map[row.classroom_id].push(row);
    }
    for (const cid of Object.keys(map)) {
        map[cid].sort((a, b) => {
            const ja = a.jam_mulai !== '' ? Number(a.jam_mulai) : 99;
            const jb = b.jam_mulai !== '' ? Number(b.jam_mulai) : 99;
            if (ja !== jb) return ja - jb;
            return Number(a.id) - Number(b.id);
        });
    }
    return map;
});

const classroomsInUnit = computed(() => {
    if (selectedUnit.value === 'ALL') return props.classrooms;
    return props.classrooms.filter((c) => (c.unit || 'Lainnya') === selectedUnit.value);
});

const unitSummary = computed(() => {
    const totalClassrooms = classroomsInUnit.value.length;
    let filledClassrooms = 0;
    let totalSessions = 0;
    let totalJp = 0;

    for (const cls of classroomsInUnit.value) {
        const rows = journalsByClassroom.value[cls.id] || [];
        if (rows.length > 0) filledClassrooms++;
        totalSessions += rows.length;
        for (const r of rows) {
            totalJp += computeDurasiJp(r.jam_mulai, r.jam_selesai) || 0;
        }
    }

    return {
        totalClassrooms,
        filledClassrooms,
        totalSessions,
        totalJp,
    };
});

const filteredClassrooms = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    return classroomsInUnit.value
        .filter((cls) => {
            if (selectedClassroomId.value && Number(cls.id) !== Number(selectedClassroomId.value)) {
                return false;
            }

            const entries = journalsByClassroom.value[cls.id] || [];
            if (selectedStatus.value === 'filled' && entries.length === 0) return false;
            if (selectedStatus.value === 'empty' && entries.length > 0) return false;

            if (!q) return true;

            const classMatches =
                (cls.name || '').toLowerCase().includes(q) ||
                (cls.unit || '').toLowerCase().includes(q) ||
                (cls.homeroom_teacher_name || '').toLowerCase().includes(q);
            if (classMatches) return true;

            return entries.some((entry) => {
                const guruText = entry.employee_id
                    ? props.employees.find((e) => Number(e.id) === Number(entry.employee_id))?.name || ''
                    : entry.guru_name || entry.display_guru_name || '';
                return (
                    guruText.toLowerCase().includes(q) ||
                    (entry.mapel || '').toLowerCase().includes(q) ||
                    (entry.materi || '').toLowerCase().includes(q) ||
                    (entry.catatan || '').toLowerCase().includes(q)
                );
            });
        })
        .map((cls) => {
            const entries = journalsByClassroom.value[cls.id] || [];
            const classJp = entries.reduce((sum, r) => sum + (computeDurasiJp(r.jam_mulai, r.jam_selesai) || 0), 0);
            return {
                ...cls,
                entries,
                total_jp: classJp,
            };
        });
});

const hasActiveFilter = computed(
    () => Boolean(searchQuery.value.trim() || selectedClassroomId.value || selectedStatus.value)
);

function resetFilters() {
    searchQuery.value = '';
    selectedClassroomId.value = '';
    selectedStatus.value = '';
}

// Inline jam sync & guru select handlers
function onJamMulaiChange(row) {
    const start = Number(row.jam_mulai);
    const end = Number(row.jam_selesai);
    if (start && (!end || end < start)) {
        row.jam_selesai = start;
    }
    if ('_dirty' in row) {
        row._dirty = true;
    }
}

function onJamSelesaiChange(row) {
    const start = Number(row.jam_mulai);
    const end = Number(row.jam_selesai);
    if (end && (!start || end < start)) {
        row.jam_mulai = end;
    }
    if ('_dirty' in row) {
        row._dirty = true;
    }
}

function onGuruSelectChange(row, value, autoSave = false) {
    if (value === '__manual__') {
        row.useManualGuru = true;
        row.employee_id = '';
        if ('_dirty' in row) row._dirty = true;
        return;
    }
    row.useManualGuru = false;
    row.employee_id = value ? Number(value) : '';
    row.guru_name = '';
    if ('_dirty' in row) row._dirty = true;
    if (autoSave && row.employee_id) {
        saveExistingRow(row);
    }
}

function switchBackToEmployeeSelect(row) {
    row.useManualGuru = false;
    row.guru_name = '';
    if ('_dirty' in row) row._dirty = true;
}

// CSRF token helper for inline JSON fetch
function getRequestHeaders() {
    const headers = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    if (match?.[1]) {
        headers['X-XSRF-TOKEN'] = decodeURIComponent(match[1]);
    } else if (props.csrfToken) {
        headers['X-CSRF-TOKEN'] = props.csrfToken;
    }

    return headers;
}

function buildPayload(row, cls) {
    return {
        classroom_id: Number(row.classroom_id || cls.id),
        tanggal: currentDate.value,
        jam_mulai: row.jam_mulai !== '' && row.jam_mulai !== null ? Number(row.jam_mulai) : null,
        jam_selesai: row.jam_selesai !== '' && row.jam_selesai !== null ? Number(row.jam_selesai) : null,
        employee_id: !row.useManualGuru && row.employee_id ? Number(row.employee_id) : null,
        guru_name: row.useManualGuru ? (row.guru_name || '').trim() : null,
        mapel: (row.mapel || '').trim(),
        materi: (row.materi || '').trim(),
        jumlah_hadir: row.jumlah_hadir !== '' && row.jumlah_hadir !== null ? Number(row.jumlah_hadir) : null,
        jumlah_total:
            row.jumlah_total !== '' && row.jumlah_total !== null
                ? Number(row.jumlah_total)
                : (cls?.total_siswa ?? null),
        catatan: (row.catatan || '').trim() || null,
    };
}

function extractValidationError(data, fallbackMsg) {
    if (data?.errors) {
        const firstKey = Object.keys(data.errors)[0];
        if (firstKey && Array.isArray(data.errors[firstKey]) && data.errors[firstKey][0]) {
            return data.errors[firstKey][0];
        }
    }
    return data?.message || fallbackMsg;
}

async function saveDraftRow(cls) {
    const draft = getDraft(cls);
    if (draft._saving) return;

    draft._error = '';
    const hasGuru = draft.useManualGuru ? Boolean((draft.guru_name || '').trim()) : Boolean(draft.employee_id);
    if (!hasGuru) {
        draft._error = 'Pilih atau isi nama guru terlebih dahulu.';
        return;
    }
    if (!(draft.mapel || '').trim()) {
        draft._error = 'Mata pelajaran wajib diisi.';
        return;
    }
    if (!(draft.materi || '').trim()) {
        draft._error = 'Materi pembelajaran wajib diisi.';
        return;
    }
    if (draft.jumlah_hadir === '' || draft.jumlah_hadir === null) {
        draft._error = 'Jumlah hadir wajib diisi.';
        return;
    }

    draft._saving = true;
    try {
        const response = await fetch('/pembelajaran/jurnal-kbm', {
            method: 'POST',
            credentials: 'same-origin',
            headers: getRequestHeaders(),
            body: JSON.stringify(buildPayload(draft, cls)),
        });
        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            draft._error = extractValidationError(data, 'Gagal menyimpan catatan KBM.');
            return;
        }

        if (data?.journal) {
            localJournals.value.push(normalizeRow(data.journal));
        }

        const updatedEntries = journalsByClassroom.value[cls.id] || [];
        drafts[cls.id] = buildDraftForClass(cls, updatedEntries);
        showToast('success', data?.message || `Jurnal KBM ${cls.name} berhasil dicatat.`);
    } catch {
        draft._error = 'Koneksi terputus saat menyimpan.';
    } finally {
        draft._saving = false;
    }
}

async function saveExistingRow(row, force = false) {
    if (row._saving) return;
    if (!force && !row._dirty) return;

    const hasGuru = row.useManualGuru ? Boolean((row.guru_name || '').trim()) : Boolean(row.employee_id);
    if (!hasGuru || !(row.mapel || '').trim() || !(row.materi || '').trim() || row.jumlah_hadir === '' || row.jumlah_hadir === null) {
        if (force) {
            row._error = 'Lengkapi Guru, Mapel, Materi, dan Jumlah Hadir.';
        }
        return;
    }

    row._saving = true;
    row._error = '';
    try {
        const cls = props.classrooms.find((c) => Number(c.id) === Number(row.classroom_id));
        const response = await fetch(`/pembelajaran/jurnal-kbm/${row.id}`, {
            method: 'PUT',
            credentials: 'same-origin',
            headers: getRequestHeaders(),
            body: JSON.stringify(buildPayload(row, cls)),
        });
        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            row._error = extractValidationError(data, 'Gagal memperbarui catatan.');
            return;
        }

        if (data?.journal) {
            const idx = localJournals.value.findIndex((item) => Number(item.id) === Number(row.id));
            if (idx !== -1) {
                const updated = normalizeRow(data.journal);
                updated._savedNotice = true;
                localJournals.value[idx] = updated;
                setTimeout(() => {
                    const currentIdx = localJournals.value.findIndex((item) => Number(item.id) === Number(row.id));
                    if (currentIdx !== -1) {
                        localJournals.value[currentIdx]._savedNotice = false;
                    }
                }, 1800);
            }
        } else {
            row._dirty = false;
        }
    } catch {
        row._error = 'Koneksi terputus saat menyimpan.';
    } finally {
        row._saving = false;
    }
}

function markDirtyAndAutoSave(row) {
    row._dirty = true;
    row._error = '';
    saveExistingRow(row, false);
}

// Modal fallback (optional "+ Catat KBM")
const modalOpen = ref(false);
const editingEntry = ref(null);
const presetClassroom = ref(null);

function openCreateModal(classroom = null) {
    editingEntry.value = null;
    presetClassroom.value = classroom;
    modalOpen.value = true;
}

function handleModalSuccess(msg) {
    showToast('success', msg);
}

// Confirm delete modal
const deleteTarget = ref(null);
const isDeleting = ref(false);

function confirmDeleteJournal(entry) {
    deleteTarget.value = entry;
}

async function executeDeleteJournal() {
    if (!deleteTarget.value || isDeleting.value) return;
    isDeleting.value = true;
    const targetId = deleteTarget.value.id;

    try {
        const response = await fetch(`/pembelajaran/jurnal-kbm/${targetId}`, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: getRequestHeaders(),
        });
        const data = await response.json().catch(() => ({}));
        if (response.ok) {
            localJournals.value = localJournals.value.filter((item) => Number(item.id) !== Number(targetId));
            showToast('success', data?.message || 'Catatan Jurnal KBM berhasil dihapus.');
        } else {
            showToast('error', extractValidationError(data, 'Gagal menghapus catatan.'));
        }
    } catch {
        showToast('error', 'Koneksi terputus saat menghapus catatan.');
    } finally {
        isDeleting.value = false;
        deleteTarget.value = null;
    }
}

// Sticky mobile header check
const mainTitleRef = ref(null);
const isScrolledPastTitle = ref(false);
function checkScroll() {
    if (mainTitleRef.value) {
        isScrolledPastTitle.value = mainTitleRef.value.getBoundingClientRect().bottom < 15;
    }
}
onMounted(() => {
    window.addEventListener('scroll', checkScroll, { passive: true });
});
onUnmounted(() => {
    window.removeEventListener('scroll', checkScroll);
});
</script>

<template>
    <div class="flex-1 overflow-y-auto p-4 md:p-margin-desktop bg-white min-h-screen">
        <Head title="Jurnal KBM - Catatan Harian Mengajar" />

        <datalist id="kbm-mapel-suggestions">
            <option v-for="m in allMapelSuggestions" :key="m" :value="m" />
        </datalist>

        <div class="max-w-[1440px] mx-auto space-y-5">
            <!-- Toast -->
            <Teleport to="body">
                <Transition
                    enter-active-class="transition duration-200 ease-out"
                    enter-from-class="translate-y-4 opacity-0"
                    enter-to-class="translate-y-0 opacity-100"
                    leave-active-class="transition duration-150 ease-in"
                    leave-from-class="translate-y-0 opacity-100"
                    leave-to-class="translate-y-4 opacity-0"
                >
                    <div
                        v-if="toast.show"
                        :class="[
                            'fixed bottom-24 md:bottom-6 right-4 md:right-6 z-[110] w-[calc(100%-2rem)] sm:w-96 rounded-2xl border shadow-xl overflow-hidden backdrop-blur-md',
                            toast.type === 'success'
                                ? 'bg-emerald-950/95 border-emerald-700 text-white'
                                : 'bg-rose-950/95 border-rose-700 text-white',
                        ]"
                    >
                        <div class="p-3.5 flex items-start gap-3">
                            <span
                                class="material-symbols-outlined text-[20px] shrink-0 mt-0.5"
                                :class="toast.type === 'success' ? 'text-emerald-300' : 'text-rose-300'"
                            >
                                {{ toast.type === 'success' ? 'check_circle' : 'error' }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-bold">{{ toast.title }}</p>
                                <p class="text-[11.5px] text-white/85 mt-0.5 leading-snug">{{ toast.message }}</p>
                            </div>
                        </div>
                        <div class="h-1 bg-white/10">
                            <div
                                class="h-full transition-all duration-75"
                                :class="toast.type === 'success' ? 'bg-emerald-400' : 'bg-rose-400'"
                                :style="{ width: `${toast.progress}%` }"
                            ></div>
                        </div>
                    </div>
                </Transition>
            </Teleport>

            <!-- Sticky Mobile Header -->
            <div
                v-if="isScrolledPastTitle"
                class="md:hidden fixed top-0 inset-x-0 z-40 bg-white/95 backdrop-blur-md px-4 py-3 flex items-center justify-center pt-[max(0.85rem,env(safe-area-inset-top))] shadow-2xs border-b border-slate-100"
            >
                <h2 class="text-base font-bold text-slate-900 tracking-tight truncate">Jurnal KBM</h2>
            </div>

            <!-- Page Header -->
            <div class="pt-6 sm:pt-7 md:pt-0 flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                <div>
                    <h1 ref="mainTitleRef" class="text-2xl md:text-[26px] font-extrabold md:font-bold text-slate-900 tracking-tight leading-tight">
                        Jurnal KBM
                    </h1>
                    <p class="text-xs sm:text-[13.5px] text-slate-500 mt-1 font-medium">
                        Catat kegiatan belajar mengajar harian langsung per kelas
                        <template v-if="activeAcademicYear">
                            • <strong class="text-slate-700">{{ activeAcademicYear.name }} ({{ activeAcademicYear.semester }})</strong>
                        </template>
                    </p>
                </div>

                <button
                    v-if="tableReady && classrooms.length > 0"
                    type="button"
                    @click="openCreateModal(null)"
                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-full bg-emerald-900 hover:bg-emerald-800 text-xs sm:text-[13px] font-bold text-yellow-200 cursor-pointer transition-colors shadow-xs shrink-0 self-start sm:self-auto"
                >
                    <span class="material-symbols-outlined text-[18px]">add_circle</span>
                    <span>Catat via Modal</span>
                </button>
            </div>

            <!-- Warning jika migrasi belum dijalankan -->
            <div v-if="!tableReady" class="p-5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-950 text-sm">
                <p class="font-bold">Tabel `kbm_journals` belum tersedia di database.</p>
                <p class="text-xs mt-1 text-amber-800">Jalankan migrasi terlebih dahulu agar pencatatan Jurnal KBM aktif.</p>
            </div>

            <template v-else>
                <!-- Toggle Tanggal -->
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex items-center gap-1.5">
                        <button
                            type="button"
                            @click="shiftDate(-1)"
                            class="w-9 h-9 rounded-full bg-yellow-100 hover:bg-yellow-200 border border-yellow-300 text-amber-950 flex items-center justify-center transition-colors cursor-pointer"
                            title="Hari sebelumnya"
                        >
                            <span class="material-symbols-outlined text-[20px] block">chevron_left</span>
                        </button>

                        <div
                            @click="openDatePicker"
                            class="relative px-4 py-2 rounded-full bg-yellow-100 hover:bg-yellow-200/80 border border-yellow-300 text-amber-950 flex items-center gap-2 cursor-pointer transition-colors"
                            title="Klik untuk memilih tanggal lain"
                        >
                            <span class="material-symbols-outlined text-[18px] text-amber-800 block">calendar_month</span>
                            <span class="text-xs sm:text-[13px] font-bold whitespace-nowrap">
                                {{ formattedSelectedDate }}
                            </span>
                            <input
                                ref="dateInputRef"
                                v-model="currentDate"
                                type="date"
                                @change="navigateDate(currentDate)"
                                class="absolute inset-0 opacity-0 w-full h-full cursor-pointer"
                                aria-label="Pilih tanggal jurnal KBM"
                            />
                        </div>

                        <button
                            type="button"
                            @click="shiftDate(1)"
                            class="w-9 h-9 rounded-full bg-yellow-100 hover:bg-yellow-200 border border-yellow-300 text-amber-950 flex items-center justify-center transition-colors cursor-pointer"
                            title="Hari berikutnya"
                        >
                            <span class="material-symbols-outlined text-[20px] block">chevron_right</span>
                        </button>
                    </div>

                    <button
                        v-if="currentDate !== todayDate"
                        type="button"
                        @click="navigateDate(todayDate)"
                        class="px-3.5 py-2 rounded-full bg-yellow-50 hover:bg-yellow-100 border border-yellow-300 text-xs font-bold text-amber-950 cursor-pointer transition-colors"
                    >
                        Hari Ini
                    </button>
                </div>

                <!-- Unit Tabs -->
                <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar pb-1">
                    <button
                        v-for="tab in unitTabs"
                        :key="tab.key"
                        type="button"
                        @click="selectedUnit = tab.key"
                        :class="[
                            'inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs sm:text-[13px] transition-all cursor-pointer shrink-0 border',
                            selectedUnit === tab.key
                                ? 'bg-emerald-900 text-yellow-200 border-emerald-950 font-bold shadow-2xs'
                                : 'bg-slate-50 hover:bg-slate-100 text-slate-600 border-slate-200 font-semibold',
                        ]"
                    >
                        <span>{{ tab.label }}</span>
                        <span
                            :class="[
                                'px-1.5 py-0.5 rounded-full text-[10px] leading-none font-bold',
                                selectedUnit === tab.key ? 'bg-emerald-800 text-yellow-100' : 'bg-slate-200/80 text-slate-600',
                            ]"
                        >
                            {{ tab.count }}
                        </span>
                    </button>
                </div>

                <!-- Toolbar Filter -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                    <div class="flex items-center gap-2 flex-1">
                        <div class="relative flex-1 sm:max-w-xs">
                            <span class="material-symbols-outlined text-[18px] text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none">search</span>
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Cari kelas, guru, mapel, materi..."
                                class="w-full pl-9 pr-3 py-2 rounded-full border border-slate-200 bg-slate-50/70 focus:bg-white text-xs sm:text-[13px] text-slate-800 font-medium focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15"
                            />
                        </div>

                        <button
                            type="button"
                            @click="showMobileFilterModal = true"
                            class="sm:hidden inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full border border-slate-200 bg-white text-xs font-bold text-slate-700 cursor-pointer shrink-0"
                        >
                            <span class="material-symbols-outlined text-[17px]">tune</span>
                            <span>Filter</span>
                            <span v-if="selectedClassroomId || selectedStatus" class="w-2 h-2 rounded-full bg-emerald-600"></span>
                        </button>

                        <div class="hidden sm:flex items-center gap-2">
                            <select
                                v-model="selectedClassroomId"
                                class="px-3.5 py-2 rounded-full border border-slate-200 bg-white text-xs sm:text-[13px] font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 cursor-pointer"
                            >
                                <option value="">Semua Kelas</option>
                                <option v-for="c in classroomsInUnit" :key="c.id" :value="c.id">
                                    {{ c.name }} ({{ c.unit }})
                                </option>
                            </select>

                            <select
                                v-model="selectedStatus"
                                class="px-3.5 py-2 rounded-full border border-slate-200 bg-white text-xs sm:text-[13px] font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 cursor-pointer"
                            >
                                <option value="">Semua Status</option>
                                <option value="filled">Sudah Terisi</option>
                                <option value="empty">Belum Terisi</option>
                            </select>

                            <button
                                v-if="hasActiveFilter"
                                type="button"
                                @click="resetFilters"
                                class="px-3 py-2 rounded-full text-xs font-bold text-rose-600 hover:bg-rose-50 cursor-pointer transition-colors"
                            >
                                Reset
                            </button>
                        </div>
                    </div>

                    <div class="w-full sm:w-auto rounded-2xl bg-emerald-50/80 border border-emerald-200 px-4 py-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs sm:text-[13px]">
                        <span class="inline-flex items-center gap-1.5 font-extrabold text-emerald-950">
                            <span class="material-symbols-outlined text-[16px] text-emerald-700">task_alt</span>
                            <span>{{ unitSummary.filledClassrooms }}/{{ unitSummary.totalClassrooms }} kelas terisi</span>
                        </span>
                        <span class="text-emerald-300 font-bold">•</span>
                        <span class="font-bold text-slate-700">{{ unitSummary.totalSessions }} sesi</span>
                        <span class="text-emerald-300 font-bold">•</span>
                        <span class="font-bold text-emerald-900">{{ unitSummary.totalJp }} JP tercatat</span>
                    </div>
                </div>

                <!-- Empty State jika belum ada kelas -->
                <div
                    v-if="filteredClassrooms.length === 0"
                    class="p-10 rounded-3xl border border-dashed border-slate-300 bg-slate-50/50 text-center"
                >
                    <span class="material-symbols-outlined text-[40px] text-slate-300">school</span>
                    <p class="text-sm font-bold text-slate-700 mt-2">
                        {{ classrooms.length === 0 ? 'Belum ada kelas formal terdaftar pada tahun ajaran aktif.' : 'Tidak ada kelas yang sesuai dengan filter.' }}
                    </p>
                    <p class="text-xs text-slate-500 mt-1">
                        {{ classrooms.length === 0 ? 'Tambahkan kelas terlebih dahulu melalui menu Daftar Kelas.' : 'Coba ubah unit, kata kunci pencarian, atau reset filter.' }}
                    </p>
                </div>

                <!-- PER-KELAS SECTIONS (1 TABEL / CARD INLINE PER KELAS) -->
                <div v-else class="space-y-5">
                    <section
                        v-for="cls in filteredClassrooms"
                        :key="cls.id"
                        class="space-y-2"
                    >
                        <!-- Header Kelas -->
                        <div class="flex flex-wrap items-center justify-between gap-2 px-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-base sm:text-[17px] font-extrabold text-slate-900 tracking-tight">
                                    {{ cls.name }}
                                </h2>
                                <span :class="['px-2.5 py-0.5 rounded-full text-[10.5px] font-bold border', getUnitBadgeClass(cls.unit)]">
                                    {{ cls.unit }}
                                </span>
                                <span class="text-xs font-semibold text-slate-500">
                                    {{ cls.total_siswa }} siswa
                                    <template v-if="cls.homeroom_teacher_name">
                                        • Wali: <span class="text-slate-700">{{ cls.homeroom_teacher_name }}</span>
                                    </template>
                                </span>
                            </div>

                            <div class="flex items-center gap-2">
                                <span class="px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-[11.5px] font-bold text-emerald-950">
                                    {{ cls.entries.length }} sesi • {{ cls.total_jp }} JP
                                </span>
                            </div>
                        </div>

                        <!-- DESKTOP VIEW: Tabel Per Kelas (Style Identik Submenu Lainnya) -->
                        <div class="hidden md:block bg-white rounded-xl border border-emerald-800 shadow-[0_4px_25px_rgba(0,40,20,0.08)] overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse">
                                    <thead>
                                        <tr class="bg-emerald-800 text-white border-b border-emerald-900 text-[11px] font-bold uppercase tracking-wider">
                                            <th class="py-3 px-2.5 w-10 text-center">No</th>
                                            <th class="py-3 px-3 w-44 whitespace-nowrap">Jam Ke ... s.d. ...</th>
                                            <th class="py-3 px-2.5 w-20 text-center whitespace-nowrap">Durasi</th>
                                            <th class="py-3 px-3 w-48">Guru</th>
                                            <th class="py-3 px-3 w-40">Mapel</th>
                                            <th class="py-3 px-3 min-w-[210px]">Materi</th>
                                            <th class="py-3 px-2.5 w-28 text-center whitespace-nowrap">Jml Hadir</th>
                                            <th class="py-3 px-3 w-44">Catatan</th>
                                            <th class="py-3 px-3 w-24 text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200 text-xs">
                                        <!-- Saved Entries Rows (Inline Editable) -->
                                        <tr
                                            v-for="(entry, idx) in cls.entries"
                                            :key="entry.id"
                                            :class="[
                                                'transition-colors align-top',
                                                entry._dirty ? 'bg-amber-50/40' : 'hover:bg-slate-50/90',
                                            ]"
                                        >
                                            <td class="py-2.5 px-2.5 text-center font-bold text-slate-500 pt-3.5">
                                                {{ idx + 1 }}
                                            </td>

                                            <!-- Jam Ke ... s.d. ... -->
                                            <td class="py-2 px-3">
                                                <div class="flex items-center gap-1">
                                                    <select
                                                        v-model="entry.jam_mulai"
                                                        @change="onJamMulaiChange(entry); saveExistingRow(entry, false);"
                                                        class="w-16 px-1.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                        aria-label="Jam mulai"
                                                    >
                                                        <option value="">-</option>
                                                        <option v-for="j in jamOptions" :key="`em-${j}`" :value="j">{{ j }}</option>
                                                    </select>
                                                    <span class="text-[11px] font-bold text-slate-500">s.d.</span>
                                                    <select
                                                        v-model="entry.jam_selesai"
                                                        @change="onJamSelesaiChange(entry); saveExistingRow(entry, false);"
                                                        class="w-16 px-1.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                        aria-label="Jam selesai"
                                                    >
                                                        <option value="">-</option>
                                                        <option
                                                            v-for="j in jamOptions"
                                                            :key="`es-${j}`"
                                                            :value="j"
                                                            :disabled="entry.jam_mulai && j < Number(entry.jam_mulai)"
                                                        >
                                                            {{ j }}
                                                        </option>
                                                    </select>
                                                </div>
                                            </td>

                                            <!-- Durasi (Auto JP) -->
                                            <td class="py-2.5 px-2.5 text-center pt-3">
                                                <span
                                                    v-if="computeDurasiJp(entry.jam_mulai, entry.jam_selesai)"
                                                    class="inline-flex items-center px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-900 border border-emerald-300 text-[11px] font-extrabold whitespace-nowrap"
                                                >
                                                    {{ computeDurasiJp(entry.jam_mulai, entry.jam_selesai) }} JP
                                                </span>
                                                <span v-else class="text-slate-400 font-medium">-</span>
                                            </td>

                                            <!-- Guru (Inline Dropdown / Manual) -->
                                            <td class="py-2 px-3">
                                                <select
                                                    v-if="!entry.useManualGuru"
                                                    :value="entry.employee_id"
                                                    @change="onGuruSelectChange(entry, $event.target.value, true)"
                                                    class="w-full px-2 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                >
                                                    <option value="">-- Pilih Guru --</option>
                                                    <option v-for="emp in employees" :key="emp.id" :value="emp.id">
                                                        {{ emp.name }}
                                                    </option>
                                                    <option value="__manual__">+ Ketik Manual...</option>
                                                </select>
                                                <div v-else class="flex items-center gap-1">
                                                    <input
                                                        v-model="entry.guru_name"
                                                        type="text"
                                                        placeholder="Nama guru..."
                                                        @input="entry._dirty = true"
                                                        @blur="saveExistingRow(entry, false)"
                                                        @keydown.enter.prevent="saveExistingRow(entry, true)"
                                                        class="w-full px-2 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                    />
                                                    <button
                                                        type="button"
                                                        @click="switchBackToEmployeeSelect(entry)"
                                                        class="p-1 rounded-md text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer shrink-0"
                                                        title="Pilih dari daftar pegawai"
                                                    >
                                                        <span class="material-symbols-outlined text-[15px]">list</span>
                                                    </button>
                                                </div>
                                            </td>

                                            <!-- Mapel -->
                                            <td class="py-2 px-3">
                                                <input
                                                    v-model="entry.mapel"
                                                    type="text"
                                                    list="kbm-mapel-suggestions"
                                                    placeholder="Mata pelajaran..."
                                                    @input="entry._dirty = true"
                                                    @blur="saveExistingRow(entry, false)"
                                                    @keydown.enter.prevent="saveExistingRow(entry, true)"
                                                    class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                />
                                            </td>

                                            <!-- Materi -->
                                            <td class="py-2 px-3">
                                                <textarea
                                                    v-model="entry.materi"
                                                    rows="1"
                                                    placeholder="Materi pembelajaran..."
                                                    @input="entry._dirty = true"
                                                    @blur="saveExistingRow(entry, false)"
                                                    class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-medium text-slate-800 focus:outline-none focus:border-emerald-600 resize-y min-h-[32px]"
                                                ></textarea>
                                                <p v-if="entry._error" class="text-[10.5px] text-rose-600 font-semibold mt-1">
                                                    {{ entry._error }}
                                                </p>
                                            </td>

                                            <!-- Jumlah Hadir -->
                                            <td class="py-2 px-2.5">
                                                <div class="flex items-center justify-center gap-1">
                                                    <input
                                                        v-model="entry.jumlah_hadir"
                                                        type="number"
                                                        min="0"
                                                        max="1000"
                                                        placeholder="0"
                                                        @input="entry._dirty = true"
                                                        @blur="saveExistingRow(entry, false)"
                                                        @keydown.enter.prevent="saveExistingRow(entry, true)"
                                                        class="w-14 px-1.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-bold text-center text-slate-900 focus:outline-none focus:border-emerald-600"
                                                    />
                                                    <span v-if="cls.total_siswa > 0" class="text-[11px] font-semibold text-slate-500 whitespace-nowrap">
                                                        /{{ cls.total_siswa }}
                                                    </span>
                                                </div>
                                            </td>

                                            <!-- Catatan -->
                                            <td class="py-2 px-3">
                                                <input
                                                    v-model="entry.catatan"
                                                    type="text"
                                                    placeholder="Catatan opsional..."
                                                    @input="entry._dirty = true"
                                                    @blur="saveExistingRow(entry, false)"
                                                    @keydown.enter.prevent="saveExistingRow(entry, true)"
                                                    class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-medium text-slate-700 focus:outline-none focus:border-emerald-600"
                                                />
                                            </td>

                                            <!-- Aksi -->
                                            <td class="py-2 px-3 text-center">
                                                <div class="inline-flex items-center justify-center gap-1">
                                                    <button
                                                        type="button"
                                                        :disabled="entry._saving"
                                                        @click="saveExistingRow(entry, true)"
                                                        :class="[
                                                            'w-7 h-7 rounded-lg border flex items-center justify-center transition-colors cursor-pointer',
                                                            entry._dirty
                                                                ? 'bg-emerald-900 border-emerald-950 text-yellow-200 hover:bg-emerald-800'
                                                                : entry._savedNotice
                                                                    ? 'bg-emerald-100 border-emerald-300 text-emerald-800'
                                                                    : 'bg-white border-slate-200 text-slate-500 hover:text-emerald-800 hover:bg-emerald-50',
                                                        ]"
                                                        :title="entry._saving ? 'Menyimpan...' : entry._dirty ? 'Simpan perubahan' : 'Simpan'"
                                                    >
                                                        <span class="material-symbols-outlined text-[16px]">
                                                            {{ entry._saving ? 'sync' : entry._savedNotice ? 'check_circle' : 'save' }}
                                                        </span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click="confirmDeleteJournal(entry)"
                                                        class="w-7 h-7 rounded-lg bg-white hover:bg-rose-50 border border-slate-200 hover:border-rose-200 text-rose-500 hover:text-rose-700 flex items-center justify-center transition-colors cursor-pointer"
                                                        title="Hapus baris"
                                                    >
                                                        <span class="material-symbols-outlined text-[16px]">delete</span>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>

                                        <!-- Inline New Row (Langsung Bisa Diisi per Kelas) -->
                                        <tr class="bg-emerald-50/35 align-top">
                                            <td class="py-2.5 px-2.5 text-center pt-3">
                                                <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-emerald-900 text-yellow-200 text-[11px] font-bold">
                                                    +
                                                </span>
                                            </td>

                                            <!-- Jam Ke ... s.d. ... -->
                                            <td class="py-2 px-3">
                                                <div class="flex items-center gap-1">
                                                    <select
                                                        v-model="getDraft(cls).jam_mulai"
                                                        @change="onJamMulaiChange(getDraft(cls))"
                                                        class="w-16 px-1.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                        aria-label="Jam mulai baru"
                                                    >
                                                        <option value="">-</option>
                                                        <option v-for="j in jamOptions" :key="`dm-${j}`" :value="j">{{ j }}</option>
                                                    </select>
                                                    <span class="text-[11px] font-bold text-slate-500">s.d.</span>
                                                    <select
                                                        v-model="getDraft(cls).jam_selesai"
                                                        @change="onJamSelesaiChange(getDraft(cls))"
                                                        class="w-16 px-1.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                        aria-label="Jam selesai baru"
                                                    >
                                                        <option value="">-</option>
                                                        <option
                                                            v-for="j in jamOptions"
                                                            :key="`ds-${j}`"
                                                            :value="j"
                                                            :disabled="getDraft(cls).jam_mulai && j < Number(getDraft(cls).jam_mulai)"
                                                        >
                                                            {{ j }}
                                                        </option>
                                                    </select>
                                                </div>
                                            </td>

                                            <!-- Durasi (Auto JP) -->
                                            <td class="py-2.5 px-2.5 text-center pt-3">
                                                <span
                                                    v-if="computeDurasiJp(getDraft(cls).jam_mulai, getDraft(cls).jam_selesai)"
                                                    class="inline-flex items-center px-2 py-0.5 rounded-md bg-emerald-900 text-yellow-200 text-[11px] font-extrabold whitespace-nowrap"
                                                >
                                                    {{ computeDurasiJp(getDraft(cls).jam_mulai, getDraft(cls).jam_selesai) }} JP
                                                </span>
                                                <span v-else class="text-slate-400 font-medium">-</span>
                                            </td>

                                            <!-- Guru -->
                                            <td class="py-2 px-3">
                                                <select
                                                    v-if="!getDraft(cls).useManualGuru"
                                                    :value="getDraft(cls).employee_id"
                                                    @change="onGuruSelectChange(getDraft(cls), $event.target.value, false)"
                                                    class="w-full px-2 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                >
                                                    <option value="">-- Pilih Guru --</option>
                                                    <option v-for="emp in employees" :key="emp.id" :value="emp.id">
                                                        {{ emp.name }}
                                                    </option>
                                                    <option value="__manual__">+ Ketik Manual...</option>
                                                </select>
                                                <div v-else class="flex items-center gap-1">
                                                    <input
                                                        v-model="getDraft(cls).guru_name"
                                                        type="text"
                                                        placeholder="Ketik nama guru..."
                                                        @keydown.enter.prevent="saveDraftRow(cls)"
                                                        class="w-full px-2 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                    />
                                                    <button
                                                        type="button"
                                                        @click="switchBackToEmployeeSelect(getDraft(cls))"
                                                        class="p-1 rounded-md text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer shrink-0"
                                                        title="Pilih dari daftar pegawai"
                                                    >
                                                        <span class="material-symbols-outlined text-[15px]">list</span>
                                                    </button>
                                                </div>
                                            </td>

                                            <!-- Mapel -->
                                            <td class="py-2 px-3">
                                                <input
                                                    v-model="getDraft(cls).mapel"
                                                    type="text"
                                                    list="kbm-mapel-suggestions"
                                                    placeholder="Isi mapel..."
                                                    @keydown.enter.prevent="saveDraftRow(cls)"
                                                    class="w-full px-2.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                />
                                            </td>

                                            <!-- Materi -->
                                            <td class="py-2 px-3">
                                                <textarea
                                                    v-model="getDraft(cls).materi"
                                                    rows="1"
                                                    placeholder="Isi materi hari ini..."
                                                    class="w-full px-2.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-medium text-slate-800 focus:outline-none focus:border-emerald-600 resize-y min-h-[32px]"
                                                ></textarea>
                                                <p v-if="getDraft(cls)._error" class="text-[10.5px] text-rose-600 font-semibold mt-1">
                                                    {{ getDraft(cls)._error }}
                                                </p>
                                            </td>

                                            <!-- Jumlah Hadir -->
                                            <td class="py-2 px-2.5">
                                                <div class="flex items-center justify-center gap-1">
                                                    <input
                                                        v-model="getDraft(cls).jumlah_hadir"
                                                        type="number"
                                                        min="0"
                                                        max="1000"
                                                        placeholder="0"
                                                        @keydown.enter.prevent="saveDraftRow(cls)"
                                                        class="w-14 px-1.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-bold text-center text-slate-900 focus:outline-none focus:border-emerald-600"
                                                    />
                                                    <span v-if="cls.total_siswa > 0" class="text-[11px] font-semibold text-slate-500 whitespace-nowrap">
                                                        /{{ cls.total_siswa }}
                                                    </span>
                                                </div>
                                            </td>

                                            <!-- Catatan -->
                                            <td class="py-2 px-3">
                                                <input
                                                    v-model="getDraft(cls).catatan"
                                                    type="text"
                                                    placeholder="Catatan opsional..."
                                                    @keydown.enter.prevent="saveDraftRow(cls)"
                                                    class="w-full px-2.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-medium text-slate-700 focus:outline-none focus:border-emerald-600"
                                                />
                                            </td>

                                            <!-- Aksi Tambah -->
                                            <td class="py-2 px-3 text-center">
                                                <button
                                                    type="button"
                                                    :disabled="getDraft(cls)._saving"
                                                    @click="saveDraftRow(cls)"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-900 hover:bg-emerald-800 disabled:opacity-60 text-yellow-200 text-[11px] font-bold cursor-pointer transition-colors whitespace-nowrap"
                                                >
                                                    <span class="material-symbols-outlined text-[14px]">
                                                        {{ getDraft(cls)._saving ? 'sync' : 'add_task' }}
                                                    </span>
                                                    <span>Simpan</span>
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- MOBILE VIEW: Inline Cards Per Kelas -->
                        <div class="md:hidden space-y-2.5">
                            <!-- Saved Cards -->
                            <div
                                v-for="(entry, idx) in cls.entries"
                                :key="`m-entry-${entry.id}`"
                                class="rounded-2xl border border-emerald-800/30 bg-white p-3.5 shadow-2xs space-y-2.5"
                            >
                                <div class="flex items-center justify-between gap-2 pb-2 border-b border-slate-100">
                                    <div class="flex items-center gap-2">
                                        <span class="px-2 py-0.5 rounded-md bg-emerald-800 text-white text-[10.5px] font-bold">
                                            #{{ idx + 1 }}
                                        </span>
                                        <span
                                            v-if="computeDurasiJp(entry.jam_mulai, entry.jam_selesai)"
                                            class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-900 border border-emerald-300 text-[11px] font-extrabold"
                                        >
                                            {{ computeDurasiJp(entry.jam_mulai, entry.jam_selesai) }} JP
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-1">
                                        <button
                                            type="button"
                                            :disabled="entry._saving"
                                            @click="saveExistingRow(entry, true)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-900 text-yellow-200 text-[11px] font-bold cursor-pointer"
                                        >
                                            <span class="material-symbols-outlined text-[14px]">save</span>
                                            <span>Simpan</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="confirmDeleteJournal(entry)"
                                            class="w-7 h-7 rounded-lg bg-rose-50 border border-rose-200 text-rose-600 flex items-center justify-center cursor-pointer"
                                        >
                                            <span class="material-symbols-outlined text-[15px]">delete</span>
                                        </button>
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 gap-2">
                                    <div class="col-span-2">
                                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Jam Ke s.d. Jam Ke</label>
                                        <div class="flex items-center gap-1.5">
                                            <select
                                                v-model="entry.jam_mulai"
                                                @change="onJamMulaiChange(entry); saveExistingRow(entry, false);"
                                                class="flex-1 px-2 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-bold text-slate-900"
                                            >
                                                <option value="">-</option>
                                                <option v-for="j in jamOptions" :key="`mem-${j}`" :value="j">Jam {{ j }}</option>
                                            </select>
                                            <span class="text-xs font-bold text-slate-600">s.d.</span>
                                            <select
                                                v-model="entry.jam_selesai"
                                                @change="onJamSelesaiChange(entry); saveExistingRow(entry, false);"
                                                class="flex-1 px-2 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-bold text-slate-900"
                                            >
                                                <option value="">-</option>
                                                <option
                                                    v-for="j in jamOptions"
                                                    :key="`mes-${j}`"
                                                    :value="j"
                                                    :disabled="entry.jam_mulai && j < Number(entry.jam_mulai)"
                                                >
                                                    Jam {{ j }}
                                                </option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="col-span-2">
                                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Guru</label>
                                        <select
                                            v-if="!entry.useManualGuru"
                                            :value="entry.employee_id"
                                            @change="onGuruSelectChange(entry, $event.target.value, true)"
                                            class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-900"
                                        >
                                            <option value="">-- Pilih Guru --</option>
                                            <option v-for="emp in employees" :key="emp.id" :value="emp.id">{{ emp.name }}</option>
                                            <option value="__manual__">+ Ketik Manual...</option>
                                        </select>
                                        <div v-else class="flex items-center gap-1">
                                            <input
                                                v-model="entry.guru_name"
                                                type="text"
                                                @input="entry._dirty = true"
                                                @blur="saveExistingRow(entry, false)"
                                                class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-900"
                                            />
                                            <button type="button" @click="switchBackToEmployeeSelect(entry)" class="p-1.5 rounded-lg bg-slate-100 text-slate-600">
                                                <span class="material-symbols-outlined text-[15px]">list</span>
                                            </button>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Mapel</label>
                                        <input
                                            v-model="entry.mapel"
                                            type="text"
                                            list="kbm-mapel-suggestions"
                                            @input="entry._dirty = true"
                                            @blur="saveExistingRow(entry, false)"
                                            class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-900"
                                        />
                                    </div>

                                    <div>
                                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">
                                            Hadir <span v-if="cls.total_siswa > 0">/ {{ cls.total_siswa }}</span>
                                        </label>
                                        <input
                                            v-model="entry.jumlah_hadir"
                                            type="number"
                                            min="0"
                                            @input="entry._dirty = true"
                                            @blur="saveExistingRow(entry, false)"
                                            class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-bold text-slate-900"
                                        />
                                    </div>

                                    <div class="col-span-2">
                                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Materi</label>
                                        <textarea
                                            v-model="entry.materi"
                                            rows="2"
                                            @input="entry._dirty = true"
                                            @blur="saveExistingRow(entry, false)"
                                            class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-medium text-slate-900"
                                        ></textarea>
                                    </div>

                                    <div class="col-span-2">
                                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Catatan</label>
                                        <input
                                            v-model="entry.catatan"
                                            type="text"
                                            placeholder="Opsional..."
                                            @input="entry._dirty = true"
                                            @blur="saveExistingRow(entry, false)"
                                            class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-medium text-slate-900"
                                        />
                                    </div>
                                </div>

                                <p v-if="entry._error" class="text-[11px] font-semibold text-rose-600">{{ entry._error }}</p>
                            </div>

                            <!-- Mobile Inline Draft Card -->
                            <div class="rounded-2xl border border-emerald-800/50 bg-emerald-50/45 p-3.5 space-y-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-extrabold text-emerald-950">+ Tambah Catatan {{ cls.name }}</span>
                                    <span
                                        v-if="computeDurasiJp(getDraft(cls).jam_mulai, getDraft(cls).jam_selesai)"
                                        class="px-2 py-0.5 rounded-md bg-emerald-900 text-yellow-200 text-[10.5px] font-extrabold"
                                    >
                                        {{ computeDurasiJp(getDraft(cls).jam_mulai, getDraft(cls).jam_selesai) }} JP
                                    </span>
                                </div>

                                <div class="grid grid-cols-2 gap-2">
                                    <div class="col-span-2 flex items-center gap-1.5">
                                        <select
                                            v-model="getDraft(cls).jam_mulai"
                                            @change="onJamMulaiChange(getDraft(cls))"
                                            class="flex-1 px-2 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-bold text-slate-900"
                                        >
                                            <option value="">-</option>
                                            <option v-for="j in jamOptions" :key="`mdm-${j}`" :value="j">Jam {{ j }}</option>
                                        </select>
                                        <span class="text-xs font-bold text-slate-600">s.d.</span>
                                        <select
                                            v-model="getDraft(cls).jam_selesai"
                                            @change="onJamSelesaiChange(getDraft(cls))"
                                            class="flex-1 px-2 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-bold text-slate-900"
                                        >
                                            <option value="">-</option>
                                            <option
                                                v-for="j in jamOptions"
                                                :key="`mds-${j}`"
                                                :value="j"
                                                :disabled="getDraft(cls).jam_mulai && j < Number(getDraft(cls).jam_mulai)"
                                            >
                                                Jam {{ j }}
                                            </option>
                                        </select>
                                    </div>

                                    <div class="col-span-2">
                                        <select
                                            v-if="!getDraft(cls).useManualGuru"
                                            :value="getDraft(cls).employee_id"
                                            @change="onGuruSelectChange(getDraft(cls), $event.target.value, false)"
                                            class="w-full px-2.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-semibold text-slate-900"
                                        >
                                            <option value="">-- Pilih Guru --</option>
                                            <option v-for="emp in employees" :key="emp.id" :value="emp.id">{{ emp.name }}</option>
                                            <option value="__manual__">+ Ketik Manual...</option>
                                        </select>
                                        <div v-else class="flex items-center gap-1">
                                            <input
                                                v-model="getDraft(cls).guru_name"
                                                type="text"
                                                placeholder="Ketik nama guru..."
                                                class="w-full px-2.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-semibold text-slate-900"
                                            />
                                            <button type="button" @click="switchBackToEmployeeSelect(getDraft(cls))" class="p-1.5 rounded-lg bg-white border border-slate-200 text-slate-600">
                                                <span class="material-symbols-outlined text-[15px]">list</span>
                                            </button>
                                        </div>
                                    </div>

                                    <input
                                        v-model="getDraft(cls).mapel"
                                        type="text"
                                        list="kbm-mapel-suggestions"
                                        placeholder="Mapel..."
                                        class="w-full px-2.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-semibold text-slate-900"
                                    />

                                    <input
                                        v-model="getDraft(cls).jumlah_hadir"
                                        type="number"
                                        min="0"
                                        :placeholder="cls.total_siswa ? `Hadir (/${cls.total_siswa})` : 'Jml hadir'"
                                        class="w-full px-2.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-bold text-slate-900"
                                    />

                                    <textarea
                                        v-model="getDraft(cls).materi"
                                        rows="2"
                                        placeholder="Materi pembelajaran..."
                                        class="col-span-2 w-full px-2.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-medium text-slate-900"
                                    ></textarea>

                                    <input
                                        v-model="getDraft(cls).catatan"
                                        type="text"
                                        placeholder="Catatan (opsional)..."
                                        class="col-span-2 w-full px-2.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-medium text-slate-900"
                                    />
                                </div>

                                <p v-if="getDraft(cls)._error" class="text-[11px] font-semibold text-rose-600">{{ getDraft(cls)._error }}</p>

                                <button
                                    type="button"
                                    :disabled="getDraft(cls)._saving"
                                    @click="saveDraftRow(cls)"
                                    class="w-full py-2 rounded-xl bg-emerald-900 text-yellow-200 text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[16px]">
                                        {{ getDraft(cls)._saving ? 'sync' : 'add_task' }}
                                    </span>
                                    <span>{{ getDraft(cls)._saving ? 'Menyimpan...' : 'Simpan Jurnal Kelas' }}</span>
                                </button>
                            </div>
                        </div>
                    </section>
                </div>
            </template>
        </div>

        <!-- Modal Filter Mobile -->
        <Teleport to="body">
            <div
                v-if="showMobileFilterModal"
                class="fixed inset-0 z-[100] flex items-end justify-center bg-slate-900/50 backdrop-blur-xs md:hidden"
                @click.self="showMobileFilterModal = false"
            >
                <div class="w-full bg-white rounded-t-3xl p-5 space-y-4 shadow-2xl border-t border-slate-200">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-extrabold text-slate-900">Filter Jurnal KBM</h3>
                        <button
                            type="button"
                            @click="showMobileFilterModal = false"
                            class="w-8 h-8 rounded-full bg-slate-100 text-slate-500 flex items-center justify-center"
                        >
                            <span class="material-symbols-outlined text-[18px]">close</span>
                        </button>
                    </div>

                    <div class="space-y-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Kelas</label>
                            <select
                                v-model="selectedClassroomId"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                            >
                                <option value="">Semua Kelas</option>
                                <option v-for="c in classroomsInUnit" :key="c.id" :value="c.id">
                                    {{ c.name }} ({{ c.unit }})
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Status Pengisian</label>
                            <select
                                v-model="selectedStatus"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                            >
                                <option value="">Semua Status</option>
                                <option value="filled">Sudah Terisi</option>
                                <option value="empty">Belum Terisi</option>
                            </select>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 pt-2">
                        <button
                            type="button"
                            @click="resetFilters(); showMobileFilterModal = false;"
                            class="flex-1 py-2.5 rounded-full border border-slate-300 text-xs font-bold text-slate-700"
                        >
                            Reset
                        </button>
                        <button
                            type="button"
                            @click="showMobileFilterModal = false"
                            class="flex-1 py-2.5 rounded-full bg-emerald-900 text-xs font-bold text-yellow-200"
                        >
                            Terapkan
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Form KBM (Opsional) -->
        <Teleport to="body">
            <KbmJournalModal
                :show="modalOpen"
                :editing="editingEntry"
                :preset-classroom="presetClassroom"
                :selected-date="currentDate"
                :classrooms="classrooms"
                :employees="employees"
                :mapel-suggestions="allMapelSuggestions"
                @close="modalOpen = false"
                @success="handleModalSuccess"
            />
        </Teleport>

        <!-- Confirm Delete Modal -->
        <Teleport to="body">
            <div
                v-if="deleteTarget"
                class="fixed inset-0 z-[105] flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
                @click.self="deleteTarget = null"
            >
                <div class="w-full max-w-sm bg-white rounded-3xl p-5 shadow-2xl border border-slate-200 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[22px]">delete_forever</span>
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900">Hapus Catatan KBM?</h3>
                            <p class="text-xs text-slate-600 mt-1">
                                Catatan mapel <strong>{{ deleteTarget.mapel }}</strong> ({{ deleteTarget.classroom_name }}) akan dihapus permanen.
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="deleteTarget = null"
                            class="px-4 py-2 rounded-full border border-slate-300 text-xs font-bold text-slate-700 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            :disabled="isDeleting"
                            @click="executeDeleteJournal"
                            class="px-4 py-2 rounded-full bg-rose-600 hover:bg-rose-700 disabled:opacity-60 text-xs font-bold text-white cursor-pointer"
                        >
                            {{ isDeleting ? 'Menghapus...' : 'Hapus' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>

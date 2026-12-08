<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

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
const DEFAULT_ROW_COUNT = 6;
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
        _isNew: false,
        jam_mulai: jamMulai,
        jam_selesai: jamSelesai,
        employee_id: entry.employee_id || '',
        guru_name: hasEmp ? '' : (entry.guru_name || ''),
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

// Local reactive journals & per-classroom draft rows (array per class)
const localJournals = ref([]);
const draftRowsByClass = reactive({});
let draftUidCounter = 1;

function buildEmptyDraft(cls) {
    return {
        _isNew: true,
        _slotKey: `draft-${cls.id}-${draftUidCounter++}`,
        classroom_id: cls.id,
        jam_mulai: '',
        jam_selesai: '',
        employee_id: '',
        guru_name: '',
        useManualGuru: false,
        mapel: '',
        materi: '',
        jumlah_hadir: cls.total_siswa > 0 ? cls.total_siswa : '',
        jumlah_total: cls.total_siswa ?? '',
        catatan: '',
        _hadirModified: false,
        _saving: false,
        _error: '',
    };
}

function getDraftRowsForClass(cls) {
    if (!draftRowsByClass[cls.id]) {
        const savedCount = (journalsByClassroom.value[cls.id] || []).length;
        const needed = Math.max(0, DEFAULT_ROW_COUNT - savedCount);
        draftRowsByClass[cls.id] = Array.from({ length: needed }, () => buildEmptyDraft(cls));
    }
    return draftRowsByClass[cls.id];
}

const editingRowKey = ref(null);
const confirmDeleteRowKey = ref(null);

function getRowGuruLabel(row) {
    if (row.useManualGuru) {
        return row.guru_name || '-';
    }
    const found = (props.employees || []).find((e) => Number(e.id) === Number(row.employee_id));
    return found?.name || row.guru_name || '-';
}

function startEditRow(item) {
    const r = item.row;
    r._backup = {
        jam_mulai: r.jam_mulai,
        jam_selesai: r.jam_selesai,
        employee_id: r.employee_id,
        guru_name: r.guru_name,
        useManualGuru: r.useManualGuru,
        mapel: r.mapel,
        materi: r.materi,
        jumlah_hadir: r.jumlah_hadir,
        catatan: r.catatan,
    };
    confirmDeleteRowKey.value = null;
    editingRowKey.value = item.key;
}

function cancelEditRow(item) {
    const r = item.row;
    if (r._backup) {
        r.jam_mulai = r._backup.jam_mulai;
        r.jam_selesai = r._backup.jam_selesai;
        r.employee_id = r._backup.employee_id;
        r.guru_name = r._backup.guru_name;
        r.useManualGuru = r._backup.useManualGuru;
        r.mapel = r._backup.mapel;
        r.materi = r._backup.materi;
        r.jumlah_hadir = r._backup.jumlah_hadir;
        r.catatan = r._backup.catatan;
        delete r._backup;
    }
    r._dirty = false;
    r._error = '';
    editingRowKey.value = null;
}

function syncFromProps() {
    localJournals.value = (props.dailyJournals || []).map(normalizeRow);
    for (const key of Object.keys(draftRowsByClass)) {
        delete draftRowsByClass[key];
    }
    editingRowKey.value = null;
    confirmDeleteRowKey.value = null;
}

watch(
    () => [props.dailyJournals, props.classrooms, props.selectedDate],
    () => {
        syncFromProps();
    },
    { immediate: true, deep: true }
);

const allMapelSuggestions = computed(() => {
    const set = new Set(props.mapelSuggestions || []);
    for (const r of localJournals.value) {
        if (r.mapel) set.add(r.mapel);
    }
    return Array.from(set).sort((a, b) => a.localeCompare(b));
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

// Unit & Class Tab State (tanpa "Semua Unit" & tanpa "Semua Kelas")
const UNIT_ORDER = ['KBIT', 'TKIT', 'SDIT', 'SMPIT', 'SMAIT'];
const selectedUnit = ref('');
const selectedClassroomId = ref(null);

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

    return sortedUnits.map((unit) => ({
        key: unit,
        label: unit,
        count: counts.get(unit) || 0,
    }));
});

watch(
    unitTabs,
    (tabs) => {
        if (tabs.length === 0) {
            selectedUnit.value = '';
            return;
        }
        if (!tabs.some((t) => t.key === selectedUnit.value)) {
            selectedUnit.value = tabs[0].key;
        }
    },
    { immediate: true }
);

const classroomsInUnit = computed(() => {
    if (!selectedUnit.value) return props.classrooms;
    return props.classrooms.filter((c) => (c.unit || 'Lainnya') === selectedUnit.value);
});

watch(
    classroomsInUnit,
    (list) => {
        if (list.length === 0) {
            selectedClassroomId.value = null;
            return;
        }
        if (!list.some((c) => Number(c.id) === Number(selectedClassroomId.value))) {
            selectedClassroomId.value = list[0].id;
        }
    },
    { immediate: true }
);

const activeClassroom = computed(() => {
    if (classroomsInUnit.value.length === 0) return null;
    return (
        classroomsInUnit.value.find((c) => Number(c.id) === Number(selectedClassroomId.value)) ||
        classroomsInUnit.value[0]
    );
});

const activeClassroomHeading = computed(() => {
    if (!activeClassroom.value) return '';
    const name = String(activeClassroom.value.name || '').trim();
    if (/^kelas\s+/i.test(name)) return name;
    return `Kelas ${name}`;
});

// Unified Table Rows: saved entries + draft rows (6 default, + Sesi appends, Hapus removes empty row or clears filled data)
const activeTableRows = computed(() => {
    const cls = activeClassroom.value;
    if (!cls) return [];

    const saved = journalsByClassroom.value[cls.id] || [];
    const drafts = getDraftRowsForClass(cls);

    const rows = [];
    saved.forEach((entry, idx) => {
        rows.push({
            key: `saved-${entry.id}`,
            rowNumber: idx + 1,
            draftIndex: -1,
            row: entry,
        });
    });

    drafts.forEach((draft, dIdx) => {
        rows.push({
            key: draft._slotKey,
            rowNumber: saved.length + dIdx + 1,
            draftIndex: dIdx,
            row: draft,
        });
    });

    return rows;
});

function addExtraSessionSlot() {
    if (!activeClassroom.value) return;
    const cls = activeClassroom.value;
    const drafts = getDraftRowsForClass(cls);
    drafts.push(buildEmptyDraft(cls));
}

const activeClassTotalJp = computed(() => {
    if (!activeClassroom.value) return 0;
    const entries = journalsByClassroom.value[activeClassroom.value.id] || [];
    return entries.reduce((sum, r) => sum + (computeDurasiJp(r.jam_mulai, r.jam_selesai) || 0), 0);
});

function classroomEntryCount(classroomId) {
    return (journalsByClassroom.value[classroomId] || []).length;
}

function hasDraftInput(row) {
    return Boolean(
        row.jam_mulai ||
        row.jam_selesai ||
        row.employee_id ||
        (row.guru_name || '').trim() ||
        (row.mapel || '').trim() ||
        (row.materi || '').trim() ||
        (row.catatan || '').trim() ||
        (row._hadirModified && row.jumlah_hadir !== '' && row.jumlah_hadir !== null)
    );
}

// Inline jam sync & guru select handlers
function onJamMulaiChange(row) {
    const start = Number(row.jam_mulai);
    const end = Number(row.jam_selesai);
    if (start && (!end || end < start)) {
        row.jam_selesai = start;
    }
    if (!row._isNew) {
        row._dirty = true;
    }
}

function onJamSelesaiChange(row) {
    const start = Number(row.jam_mulai);
    const end = Number(row.jam_selesai);
    if (end && (!start || end < start)) {
        row.jam_mulai = end;
    }
    if (!row._isNew) {
        row._dirty = true;
    }
}

function onGuruSelectChange(row, value) {
    if (value === '__manual__') {
        row.useManualGuru = true;
        row.employee_id = '';
        if (!row._isNew) row._dirty = true;
        return;
    }
    row.useManualGuru = false;
    row.employee_id = value ? Number(value) : '';
    row.guru_name = '';
    if (!row._isNew) {
        row._dirty = true;
        if (row.employee_id) {
            saveExistingRow(row, false);
        }
    }
}

function switchBackToEmployeeSelect(row) {
    row.useManualGuru = false;
    row.guru_name = '';
    if (!row._isNew) row._dirty = true;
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

async function saveDraftRow(cls, draft, draftIndex) {
    if (!draft || draft._saving) return;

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

        const drafts = draftRowsByClass[cls.id];
        if (Array.isArray(drafts) && draftIndex >= 0 && draftIndex < drafts.length) {
            drafts.splice(draftIndex, 1);
        }

        if (data?.journal) {
            const created = normalizeRow(data.journal);
            created._savedNotice = true;
            localJournals.value.push(created);
            setTimeout(() => {
                const found = localJournals.value.find((item) => Number(item.id) === Number(created.id));
                if (found) found._savedNotice = false;
            }, 1800);
        }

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
                if (editingRowKey.value === `saved-${row.id}`) {
                    editingRowKey.value = null;
                }
                setTimeout(() => {
                    const currentIdx = localJournals.value.findIndex((item) => Number(item.id) === Number(row.id));
                    if (currentIdx !== -1) {
                        localJournals.value[currentIdx]._savedNotice = false;
                    }
                }, 1800);
            }
        } else {
            row._dirty = false;
            if (editingRowKey.value === `saved-${row.id}`) {
                editingRowKey.value = null;
            }
        }
    } catch {
        row._error = 'Koneksi terputus saat menyimpan.';
    } finally {
        row._saving = false;
    }
}

function handleSaveClick(item) {
    if (item.row._isNew) {
        saveDraftRow(activeClassroom.value, item.row, item.draftIndex);
    } else {
        saveExistingRow(item.row, true);
    }
}

function handleDeleteRowClick(item) {
    if (!item.row._isNew) {
        confirmDeleteJournal(item.row);
        return;
    }

    if (hasDraftInput(item.row)) {
        item.row.jam_mulai = '';
        item.row.jam_selesai = '';
        item.row.employee_id = '';
        item.row.guru_name = '';
        item.row.useManualGuru = false;
        item.row.mapel = '';
        item.row.materi = '';
        item.row.jumlah_hadir = '';
        item.row.catatan = '';
        item.row._hadirModified = false;
        item.row._error = '';
        return;
    }

    const cls = activeClassroom.value;
    if (!cls) return;
    const drafts = draftRowsByClass[cls.id];
    if (Array.isArray(drafts) && item.draftIndex >= 0 && item.draftIndex < drafts.length) {
        drafts.splice(item.draftIndex, 1);
    }
}

// Confirm delete modal
const deleteTarget = ref(null);
const isDeleting = ref(false);

async function executeInlineDeleteRow(item) {
    if (item.row._isNew) {
        handleDeleteRowClick(item);
        confirmDeleteRowKey.value = null;
        return;
    }
    if (isDeleting.value) return;
    isDeleting.value = true;
    const targetId = item.row.id;

    try {
        const response = await fetch(`/pembelajaran/jurnal-kbm/${targetId}`, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: getRequestHeaders(),
        });
        const data = await response.json().catch(() => ({}));
        if (response.ok) {
            localJournals.value = localJournals.value.filter((entry) => Number(entry.id) !== Number(targetId));
            showToast('success', data?.message || 'Catatan Jurnal KBM berhasil dihapus.');
        } else {
            showToast('error', extractValidationError(data, 'Gagal menghapus catatan.'));
        }
    } catch {
        showToast('error', 'Koneksi terputus saat menghapus catatan.');
    } finally {
        isDeleting.value = false;
        confirmDeleteRowKey.value = null;
        if (editingRowKey.value === item.key) {
            editingRowKey.value = null;
        }
    }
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

        <div class="max-w-[1440px] mx-auto space-y-4 sm:space-y-5">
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
                <h2 class="text-base font-bold text-slate-900 tracking-tight truncate">
                    Jurnal KBM{{ activeClassroom ? ` • ${activeClassroom.name}` : '' }}
                </h2>
            </div>

            <!-- Page Header -->
            <div class="pt-6 sm:pt-7 md:pt-0">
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

            <!-- Warning jika migrasi belum dijalankan -->
            <div v-if="!tableReady" class="p-5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-950 text-sm">
                <p class="font-bold">Tabel `kbm_journals` belum tersedia di database.</p>
                <p class="text-xs mt-1 text-amber-800">Jalankan migrasi terlebih dahulu agar pencatatan Jurnal KBM aktif.</p>
            </div>

            <template v-else>
                <!-- Empty State jika belum ada kelas formal -->
                <div
                    v-if="classrooms.length === 0"
                    class="p-10 rounded-3xl border border-dashed border-slate-300 bg-slate-50/50 text-center"
                >
                    <span class="material-symbols-outlined text-[40px] text-slate-300">school</span>
                    <p class="text-sm font-bold text-slate-700 mt-2">Belum ada kelas formal terdaftar pada tahun ajaran aktif.</p>
                    <p class="text-xs text-slate-500 mt-1">Tambahkan kelas terlebih dahulu melalui menu Daftar Kelas.</p>
                </div>

                <template v-else>
                    <!-- Tab Unit di Atas (Segmented Tabs, sama seperti Prestasi Siswa) -->
                    <div class="overflow-x-auto no-scrollbar max-w-full -mx-4 px-4 sm:mx-0 sm:px-0">
                        <div class="bg-slate-100 p-1 rounded-full inline-flex items-center gap-0.5 border border-slate-200/90 shrink-0">
                            <button
                                v-for="tab in unitTabs"
                                :key="tab.key"
                                type="button"
                                @click="selectedUnit = tab.key"
                                :class="[
                                    'inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs sm:text-[13px] transition-all duration-150 cursor-pointer shrink-0 whitespace-nowrap',
                                    selectedUnit === tab.key
                                        ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300 shadow-2xs'
                                        : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent',
                                ]"
                            >
                                <span>{{ tab.label }}</span>
                                <span
                                    :class="[
                                        'px-2 py-0.5 rounded-full text-[10.5px] leading-none font-bold',
                                        selectedUnit === tab.key ? 'bg-emerald-900 text-yellow-200' : 'bg-slate-200/90 text-slate-600',
                                    ]"
                                >
                                    {{ tab.count }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- Toggle Tanggal (Style Agenda) -->
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="inline-flex items-center rounded-xl border border-slate-200 bg-slate-50 p-1 gap-1">
                            <button
                                type="button"
                                @click="shiftDate(-1)"
                                class="w-8 h-8 rounded-lg bg-white hover:bg-emerald-50 border border-slate-200 text-slate-700 hover:text-emerald-900 flex items-center justify-center cursor-pointer transition-colors"
                                title="Hari sebelumnya"
                                aria-label="Hari sebelumnya"
                            >
                                <span class="material-symbols-outlined text-[18px]">chevron_left</span>
                            </button>

                            <div
                                @click="openDatePicker"
                                class="relative px-3 h-8 rounded-lg text-xs font-extrabold text-slate-800 hover:bg-white transition-colors cursor-pointer whitespace-nowrap inline-flex items-center justify-center gap-1.5"
                                title="Klik untuk memilih tanggal lain"
                            >
                                <span class="material-symbols-outlined text-[16px] text-emerald-700">calendar_month</span>
                                <span>{{ formattedSelectedDate }}</span>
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
                                class="w-8 h-8 rounded-lg bg-white hover:bg-emerald-50 border border-slate-200 text-slate-700 hover:text-emerald-900 flex items-center justify-center cursor-pointer transition-colors"
                                title="Hari berikutnya"
                                aria-label="Hari berikutnya"
                            >
                                <span class="material-symbols-outlined text-[18px]">chevron_right</span>
                            </button>
                        </div>

                        <button
                            v-if="currentDate !== todayDate"
                            type="button"
                            @click="navigateDate(todayDate)"
                            class="px-3 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-xs font-bold text-emerald-900 cursor-pointer transition-colors"
                        >
                            Hari Ini
                        </button>
                    </div>

                    <!-- Filter Kelas Chip / Tab Kecil (Di Atas Toolbar Tabel) -->
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mr-1">Kelas:</span>
                        <button
                            v-for="cls in classroomsInUnit"
                            :key="cls.id"
                            type="button"
                            @click="selectedClassroomId = cls.id"
                            :class="[
                                'inline-flex items-center px-3.5 py-1.5 rounded-full text-xs transition-all cursor-pointer border',
                                Number(activeClassroom?.id) === Number(cls.id)
                                    ? 'bg-emerald-900 text-yellow-200 border-emerald-950 font-bold shadow-2xs'
                                    : 'bg-white hover:bg-slate-50 text-slate-700 border-slate-300 font-semibold',
                            ]"
                        >
                            <span>{{ cls.name }}</span>
                        </button>
                    </div>

                    <!-- Toolbar Kelas Aktif (Sederhana & Menekankan Nama Kelas) -->
                    <div
                        v-if="activeClassroom"
                        class="w-full rounded-2xl bg-emerald-50/80 border border-emerald-200 px-4 py-3 flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span class="text-base sm:text-lg font-extrabold text-emerald-950 tracking-tight">
                                {{ activeClassroomHeading }}
                            </span>
                            <span class="text-xs sm:text-[13px] font-semibold text-slate-600">
                                • {{ activeClassroom.total_siswa }} siswa
                                <template v-if="activeClassroom.homeroom_teacher_name">
                                    • Wali: <span class="text-slate-800">{{ activeClassroom.homeroom_teacher_name }}</span>
                                </template>
                            </span>
                        </div>

                        <span class="px-3 py-1 rounded-full bg-white border border-emerald-200 text-xs font-extrabold text-emerald-900 shrink-0">
                            {{ classroomEntryCount(activeClassroom.id) }} sesi • {{ activeClassTotalJp }} JP
                        </span>
                    </div>

                    <!-- SUBPAGE KELAS AKTIF -->
                    <template v-if="activeClassroom">
                        <!-- DESKTOP VIEW: Style Tabel Atur Mapel & Pas 1 Layar -->
                        <div class="hidden md:block bg-white rounded-2xl border-[1.5px] border-slate-300/85 shadow-2xs overflow-hidden">
                            <table class="w-full text-left border-collapse table-fixed">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                        <th class="py-3 pl-3 pr-1.5 w-10 text-center">No</th>
                                        <th class="py-3 px-2 w-28">Jam Ke</th>
                                        <th class="py-3 px-1.5 w-16 text-center">Durasi</th>
                                        <th class="py-3 px-2 w-[17%]">Guru</th>
                                        <th class="py-3 px-2 w-[14%]">Mapel</th>
                                        <th class="py-3 px-2 w-[22%]">Materi</th>
                                        <th class="py-3 px-1.5 w-20 text-center">Hadir</th>
                                        <th class="py-3 px-2 w-[13%]">Catatan</th>
                                        <th class="py-3 pl-2 pr-3 w-36 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-xs">
                                    <tr
                                        v-for="item in activeTableRows"
                                        :key="item.key"
                                        :class="[
                                            'transition-colors align-top',
                                            editingRowKey === item.key
                                                ? 'bg-emerald-50/30'
                                                : item.row._isNew
                                                    ? 'bg-slate-50/40 hover:bg-slate-50/80'
                                                    : 'hover:bg-slate-50/70',
                                        ]"
                                    >
                                        <td class="py-3 pl-3 pr-1.5 text-center font-bold text-slate-400">
                                            {{ item.rowNumber }}
                                        </td>

                                        <!-- Jam Ke ... s.d. ... -->
                                        <td class="py-2.5 px-2">
                                            <div v-if="item.row._isNew || editingRowKey === item.key" class="flex items-center gap-1">
                                                <select
                                                    v-model="item.row.jam_mulai"
                                                    @change="onJamMulaiChange(item.row)"
                                                    class="w-11 px-1 py-1.5 rounded-lg border border-slate-300 bg-white text-[11px] font-bold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                    aria-label="Jam mulai"
                                                >
                                                    <option value="">-</option>
                                                    <option v-for="j in jamOptions" :key="`jm-${item.key}-${j}`" :value="j">{{ j }}</option>
                                                </select>
                                                <span class="text-[10px] font-bold text-slate-400">-</span>
                                                <select
                                                    v-model="item.row.jam_selesai"
                                                    @change="onJamSelesaiChange(item.row)"
                                                    class="w-11 px-1 py-1.5 rounded-lg border border-slate-300 bg-white text-[11px] font-bold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                    aria-label="Jam selesai"
                                                >
                                                    <option value="">-</option>
                                                    <option
                                                        v-for="j in jamOptions"
                                                        :key="`js-${item.key}-${j}`"
                                                        :value="j"
                                                        :disabled="item.row.jam_mulai && j < Number(item.row.jam_mulai)"
                                                    >
                                                        {{ j }}
                                                    </option>
                                                </select>
                                            </div>
                                            <span v-else class="text-xs font-bold text-slate-800 whitespace-nowrap">
                                                {{ item.row.jam_mulai ? `Jam ${item.row.jam_mulai}${item.row.jam_selesai && item.row.jam_selesai !== item.row.jam_mulai ? ` - ${item.row.jam_selesai}` : ''}` : '-' }}
                                            </span>
                                        </td>

                                        <!-- Durasi (Auto JP) -->
                                        <td class="py-2.5 px-1.5 text-center">
                                            <span
                                                v-if="computeDurasiJp(item.row.jam_mulai, item.row.jam_selesai)"
                                                class="inline-flex items-center px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-900 border border-emerald-200 text-[10.5px] font-extrabold whitespace-nowrap"
                                            >
                                                {{ computeDurasiJp(item.row.jam_mulai, item.row.jam_selesai) }} JP
                                            </span>
                                            <span v-else class="text-slate-400 font-medium">-</span>
                                        </td>

                                        <!-- Guru -->
                                        <td class="py-2.5 px-2">
                                            <template v-if="item.row._isNew || editingRowKey === item.key">
                                                <select
                                                    v-if="!item.row.useManualGuru"
                                                    :value="item.row.employee_id"
                                                    @change="onGuruSelectChange(item.row, $event.target.value)"
                                                    class="w-full px-2 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                >
                                                    <option value="">-- Pilih --</option>
                                                    <option v-for="emp in employees" :key="emp.id" :value="emp.id">
                                                        {{ emp.name }}
                                                    </option>
                                                    <option value="__manual__">+ Ketik Manual...</option>
                                                </select>
                                                <div v-else class="flex items-center gap-1">
                                                    <input
                                                        v-model="item.row.guru_name"
                                                        type="text"
                                                        placeholder="Nama guru..."
                                                        @input="!item.row._isNew && (item.row._dirty = true)"
                                                        @keydown.enter.prevent="handleSaveClick(item)"
                                                        class="w-full min-w-0 px-2 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                    />
                                                    <button
                                                        type="button"
                                                        @click="switchBackToEmployeeSelect(item.row)"
                                                        class="p-1 rounded-md text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer shrink-0"
                                                        title="Pilih dari daftar pegawai"
                                                    >
                                                        <span class="material-symbols-outlined text-[15px]">list</span>
                                                    </button>
                                                </div>
                                            </template>
                                            <span v-else class="block text-xs font-semibold text-slate-800 break-words leading-snug">
                                                {{ getRowGuruLabel(item.row) }}
                                            </span>
                                        </td>

                                        <!-- Mapel -->
                                        <td class="py-2.5 px-2">
                                            <input
                                                v-if="item.row._isNew || editingRowKey === item.key"
                                                v-model="item.row.mapel"
                                                type="text"
                                                list="kbm-mapel-suggestions"
                                                placeholder="Pilih / isi mapel..."
                                                @input="!item.row._isNew && (item.row._dirty = true)"
                                                @keydown.enter.prevent="handleSaveClick(item)"
                                                class="w-full px-2 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                            />
                                            <span v-else class="block text-xs font-bold text-slate-900 break-words leading-snug">
                                                {{ item.row.mapel || '-' }}
                                            </span>
                                        </td>

                                        <!-- Materi -->
                                        <td class="py-2.5 px-2">
                                            <template v-if="item.row._isNew || editingRowKey === item.key">
                                                <textarea
                                                    v-model="item.row.materi"
                                                    rows="2"
                                                    placeholder="Isi materi pembelajaran..."
                                                    @input="!item.row._isNew && (item.row._dirty = true)"
                                                    class="w-full px-2 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-medium text-slate-800 leading-snug focus:outline-none focus:border-emerald-600 resize-y min-h-[44px]"
                                                ></textarea>
                                            </template>
                                            <p v-else class="text-xs font-medium text-slate-700 break-words leading-snug whitespace-pre-line">
                                                {{ item.row.materi || '-' }}
                                            </p>
                                            <p v-if="item.row._error" class="text-[10.5px] text-rose-600 font-semibold mt-1">
                                                {{ item.row._error }}
                                            </p>
                                        </td>

                                        <!-- Jumlah Hadir -->
                                        <td class="py-2.5 px-1.5 text-center">
                                            <div v-if="item.row._isNew || editingRowKey === item.key" class="flex items-center justify-center gap-0.5">
                                                <input
                                                    v-model="item.row.jumlah_hadir"
                                                    type="number"
                                                    min="0"
                                                    max="1000"
                                                    placeholder="0"
                                                    @input="item.row._isNew ? (item.row._hadirModified = true) : (item.row._dirty = true)"
                                                    @keydown.enter.prevent="handleSaveClick(item)"
                                                    class="w-12 px-1 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-bold text-center text-slate-900 focus:outline-none focus:border-emerald-600"
                                                />
                                                <span v-if="activeClassroom.total_siswa > 0" class="text-[10.5px] font-semibold text-slate-400">
                                                    /{{ activeClassroom.total_siswa }}
                                                </span>
                                            </div>
                                            <span v-else class="text-xs font-bold text-slate-900 whitespace-nowrap">
                                                {{ item.row.jumlah_hadir ?? '-' }}<span v-if="activeClassroom.total_siswa > 0" class="text-[10.5px] font-medium text-slate-400">/{{ activeClassroom.total_siswa }}</span>
                                            </span>
                                        </td>

                                        <!-- Catatan -->
                                        <td class="py-2.5 px-2">
                                            <textarea
                                                v-if="item.row._isNew || editingRowKey === item.key"
                                                v-model="item.row.catatan"
                                                rows="2"
                                                placeholder="Catatan..."
                                                @input="!item.row._isNew && (item.row._dirty = true)"
                                                class="w-full px-2 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-medium text-slate-700 leading-snug focus:outline-none focus:border-emerald-600 resize-y min-h-[44px]"
                                            ></textarea>
                                            <p v-else class="text-xs font-medium text-slate-500 break-words leading-snug">
                                                {{ item.row.catatan || '-' }}
                                            </p>
                                        </td>

                                        <!-- Aksi (Style Atur Mapel: Edit/Hapus -> Batal/Simpan) -->
                                        <td class="py-2.5 pl-2 pr-3 text-right">
                                            <div v-if="confirmDeleteRowKey === item.key" class="inline-flex items-center gap-1">
                                                <button
                                                    type="button"
                                                    :disabled="isDeleting"
                                                    @click="executeInlineDeleteRow(item)"
                                                    class="px-2.5 py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-[11px] font-bold cursor-pointer"
                                                >
                                                    {{ isDeleting ? '...' : 'Hapus' }}
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="confirmDeleteRowKey = null"
                                                    class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold cursor-pointer"
                                                >
                                                    Batal
                                                </button>
                                            </div>
                                            <div v-else-if="item.row._isNew" class="inline-flex items-center justify-end gap-1">
                                                <button
                                                    type="button"
                                                    :disabled="item.row._saving"
                                                    @click="handleSaveClick(item)"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-[11px] font-bold cursor-pointer disabled:opacity-60"
                                                    title="Simpan sesi baru"
                                                >
                                                    <span class="material-symbols-outlined text-[14px]">{{ item.row._saving ? 'progress_activity' : 'save' }}</span>
                                                    <span>{{ item.row._saving ? '...' : 'Simpan' }}</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="handleDeleteRowClick(item)"
                                                    class="w-8 h-8 rounded-lg border border-slate-200 hover:border-rose-300 hover:bg-rose-50 text-slate-500 hover:text-rose-700 inline-flex items-center justify-center cursor-pointer transition-colors"
                                                    title="Kosongkan / hapus slot"
                                                >
                                                    <span class="material-symbols-outlined text-[16px]">delete</span>
                                                </button>
                                            </div>
                                            <div v-else-if="editingRowKey === item.key" class="inline-flex items-center justify-end gap-1">
                                                <button
                                                    type="button"
                                                    :disabled="item.row._saving"
                                                    @click="cancelEditRow(item)"
                                                    class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-[11px] font-bold cursor-pointer"
                                                    title="Batalkan edit"
                                                >
                                                    Batal
                                                </button>
                                                <button
                                                    type="button"
                                                    :disabled="item.row._saving"
                                                    @click="handleSaveClick(item)"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-[11px] font-bold cursor-pointer disabled:opacity-60"
                                                    title="Simpan perubahan"
                                                >
                                                    <span class="material-symbols-outlined text-[14px]">{{ item.row._saving ? 'progress_activity' : 'save' }}</span>
                                                    <span>{{ item.row._saving ? '...' : 'Simpan' }}</span>
                                                </button>
                                            </div>
                                            <div v-else class="inline-flex items-center justify-end gap-1.5">
                                                <button
                                                    type="button"
                                                    @click="startEditRow(item)"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:border-emerald-300 hover:bg-emerald-50 text-slate-700 hover:text-emerald-900 text-[11px] font-bold cursor-pointer transition-colors"
                                                    title="Edit catatan"
                                                >
                                                    <span class="material-symbols-outlined text-[15px]">edit</span>
                                                    <span>Edit</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="confirmDeleteRowKey = item.key"
                                                    class="w-8 h-8 rounded-lg border border-slate-200 hover:border-rose-300 hover:bg-rose-50 text-slate-500 hover:text-rose-700 inline-flex items-center justify-center cursor-pointer transition-colors"
                                                    title="Hapus catatan"
                                                >
                                                    <span class="material-symbols-outlined text-[17px]">delete</span>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- MOBILE VIEW: Cards Inline Kelas Aktif (Style Atur Mapel) -->
                        <div class="md:hidden space-y-3">
                            <div
                                v-for="item in activeTableRows"
                                :key="`m-${item.key}`"
                                :class="[
                                    'rounded-2xl border-[1.5px] p-3.5 shadow-xs space-y-2.5 bg-white transition-colors',
                                    editingRowKey === item.key
                                        ? 'border-emerald-500 ring-2 ring-emerald-500/15 bg-emerald-50/15'
                                        : 'border-slate-300/85',
                                ]"
                            >
                                <!-- Header Card: Nomor + JP (kiri), Aksi Edit/Hapus atau Batal/Simpan (pojok kanan atas) -->
                                <div class="flex items-center justify-between gap-2 pb-2 border-b border-slate-100">
                                    <div class="flex items-center gap-1.5">
                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 text-[10.5px] font-extrabold text-slate-600">
                                            #{{ item.rowNumber }}
                                        </span>
                                        <span
                                            v-if="computeDurasiJp(item.row.jam_mulai, item.row.jam_selesai)"
                                            class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-900 border border-emerald-200 text-[10.5px] font-extrabold"
                                        >
                                            {{ computeDurasiJp(item.row.jam_mulai, item.row.jam_selesai) }} JP
                                        </span>
                                    </div>

                                    <!-- Aksi Pojok Kanan Atas -->
                                    <div v-if="item.row._isNew" class="flex items-center gap-1.5 shrink-0">
                                        <button
                                            type="button"
                                            :disabled="item.row._saving"
                                            @click="handleSaveClick(item)"
                                            class="inline-flex items-center gap-1 px-2.5 h-8 rounded-lg bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-[11px] font-bold cursor-pointer disabled:opacity-60"
                                        >
                                            <span class="material-symbols-outlined text-[15px]">{{ item.row._saving ? 'progress_activity' : 'save' }}</span>
                                            <span>{{ item.row._saving ? '...' : 'Simpan' }}</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="handleDeleteRowClick(item)"
                                            class="w-8 h-8 rounded-lg border border-rose-200 bg-rose-50/70 text-rose-600 flex items-center justify-center cursor-pointer"
                                            title="Kosongkan / hapus slot"
                                        >
                                            <span class="material-symbols-outlined text-[16px]">delete</span>
                                        </button>
                                    </div>
                                    <div v-else-if="editingRowKey === item.key" class="flex items-center gap-1.5 shrink-0">
                                        <button
                                            type="button"
                                            :disabled="item.row._saving"
                                            @click="cancelEditRow(item)"
                                            class="px-2.5 h-8 rounded-lg border border-slate-300 bg-white text-slate-700 text-[11px] font-bold cursor-pointer"
                                        >
                                            Batal
                                        </button>
                                        <button
                                            type="button"
                                            :disabled="item.row._saving"
                                            @click="handleSaveClick(item)"
                                            class="inline-flex items-center gap-1 px-2.5 h-8 rounded-lg bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-[11px] font-bold cursor-pointer disabled:opacity-60"
                                        >
                                            <span class="material-symbols-outlined text-[15px]">{{ item.row._saving ? 'progress_activity' : 'save' }}</span>
                                            <span>{{ item.row._saving ? '...' : 'Simpan' }}</span>
                                        </button>
                                    </div>
                                    <div v-else class="flex items-center gap-1.5 shrink-0">
                                        <button
                                            type="button"
                                            @click="startEditRow(item)"
                                            class="w-8 h-8 rounded-lg border border-slate-200 bg-slate-50 text-slate-600 hover:text-emerald-800 flex items-center justify-center cursor-pointer"
                                            title="Edit catatan"
                                        >
                                            <span class="material-symbols-outlined text-[16px]">edit</span>
                                        </button>
                                        <button
                                            v-if="confirmDeleteRowKey !== item.key"
                                            type="button"
                                            @click="confirmDeleteRowKey = item.key"
                                            class="w-8 h-8 rounded-lg border border-rose-200 bg-rose-50/70 text-rose-600 flex items-center justify-center cursor-pointer"
                                            title="Hapus catatan"
                                        >
                                            <span class="material-symbols-outlined text-[16px]">delete</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Body Mobile: View Mode vs Edit/New Mode -->
                                <div v-if="!item.row._isNew && editingRowKey !== item.key" class="space-y-2 text-xs">
                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <span class="block text-[10px] font-bold uppercase text-slate-400">Jam Ke</span>
                                            <p class="font-bold text-slate-900 mt-0.5">
                                                {{ item.row.jam_mulai ? `Jam ${item.row.jam_mulai}${item.row.jam_selesai && item.row.jam_selesai !== item.row.jam_mulai ? ` - ${item.row.jam_selesai}` : ''}` : '-' }}
                                            </p>
                                        </div>
                                        <div>
                                            <span class="block text-[10px] font-bold uppercase text-slate-400">Jml Hadir</span>
                                            <p class="font-bold text-slate-900 mt-0.5">
                                                {{ item.row.jumlah_hadir ?? '-' }}<span v-if="activeClassroom.total_siswa > 0" class="text-slate-400 font-medium"> / {{ activeClassroom.total_siswa }}</span>
                                            </p>
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <span class="block text-[10px] font-bold uppercase text-slate-400">Mapel</span>
                                            <p class="font-extrabold text-slate-900 mt-0.5 break-words">{{ item.row.mapel || '-' }}</p>
                                        </div>
                                        <div>
                                            <span class="block text-[10px] font-bold uppercase text-slate-400">Guru</span>
                                            <p class="font-semibold text-slate-800 mt-0.5 break-words">{{ getRowGuruLabel(item.row) }}</p>
                                        </div>
                                    </div>
                                    <div>
                                        <span class="block text-[10px] font-bold uppercase text-slate-400">Materi</span>
                                        <p class="font-medium text-slate-700 mt-0.5 break-words whitespace-pre-line">{{ item.row.materi || '-' }}</p>
                                    </div>
                                    <div v-if="item.row.catatan">
                                        <span class="block text-[10px] font-bold uppercase text-slate-400">Catatan</span>
                                        <p class="font-medium text-slate-500 mt-0.5 break-words">{{ item.row.catatan }}</p>
                                    </div>
                                </div>

                                <div v-else class="grid grid-cols-2 gap-2.5">
                                    <div class="col-span-2">
                                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Jam Ke s.d. Jam Ke</label>
                                        <div class="flex items-center gap-1.5">
                                            <select
                                                v-model="item.row.jam_mulai"
                                                @change="onJamMulaiChange(item.row)"
                                                class="flex-1 px-2.5 py-2 rounded-lg border border-slate-300 bg-white text-xs font-bold text-slate-900"
                                            >
                                                <option value="">-</option>
                                                <option v-for="j in jamOptions" :key="`mjm-${item.key}-${j}`" :value="j">Jam {{ j }}</option>
                                            </select>
                                            <span class="text-xs font-bold text-slate-600">s.d.</span>
                                            <select
                                                v-model="item.row.jam_selesai"
                                                @change="onJamSelesaiChange(item.row)"
                                                class="flex-1 px-2.5 py-2 rounded-lg border border-slate-300 bg-white text-xs font-bold text-slate-900"
                                            >
                                                <option value="">-</option>
                                                <option
                                                    v-for="j in jamOptions"
                                                    :key="`mjs-${item.key}-${j}`"
                                                    :value="j"
                                                    :disabled="item.row.jam_mulai && j < Number(item.row.jam_mulai)"
                                                >
                                                    Jam {{ j }}
                                                </option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="col-span-2">
                                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Guru</label>
                                        <select
                                            v-if="!item.row.useManualGuru"
                                            :value="item.row.employee_id"
                                            @change="onGuruSelectChange(item.row, $event.target.value)"
                                            class="w-full px-2.5 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-900"
                                        >
                                            <option value="">-- Pilih Guru --</option>
                                            <option v-for="emp in employees" :key="emp.id" :value="emp.id">{{ emp.name }}</option>
                                            <option value="__manual__">+ Ketik Manual...</option>
                                        </select>
                                        <div v-else class="flex items-center gap-1">
                                            <input
                                                v-model="item.row.guru_name"
                                                type="text"
                                                placeholder="Ketik nama guru..."
                                                @input="!item.row._isNew && (item.row._dirty = true)"
                                                class="w-full px-2.5 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-900"
                                            />
                                            <button type="button" @click="switchBackToEmployeeSelect(item.row)" class="p-2 rounded-lg bg-slate-100 text-slate-600">
                                                <span class="material-symbols-outlined text-[15px]">list</span>
                                            </button>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Mapel</label>
                                        <input
                                            v-model="item.row.mapel"
                                            type="text"
                                            list="kbm-mapel-suggestions"
                                            placeholder="Mapel..."
                                            @input="!item.row._isNew && (item.row._dirty = true)"
                                            class="w-full px-2.5 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-900"
                                        />
                                    </div>

                                    <div>
                                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">
                                            Jml Hadir <span v-if="activeClassroom.total_siswa > 0">/ {{ activeClassroom.total_siswa }}</span>
                                        </label>
                                        <input
                                            v-model="item.row.jumlah_hadir"
                                            type="number"
                                            min="0"
                                            @input="item.row._isNew ? (item.row._hadirModified = true) : (item.row._dirty = true)"
                                            class="w-full px-2.5 py-2 rounded-lg border border-slate-300 bg-white text-xs font-bold text-slate-900"
                                        />
                                    </div>

                                    <div class="col-span-2">
                                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Materi</label>
                                        <textarea
                                            v-model="item.row.materi"
                                            rows="2"
                                            placeholder="Materi pembelajaran..."
                                            @input="!item.row._isNew && (item.row._dirty = true)"
                                            class="w-full px-2.5 py-2 rounded-lg border border-slate-300 bg-white text-xs font-medium text-slate-900 leading-relaxed"
                                        ></textarea>
                                    </div>

                                    <div class="col-span-2">
                                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Catatan</label>
                                        <input
                                            v-model="item.row.catatan"
                                            type="text"
                                            placeholder="Catatan opsional..."
                                            @input="!item.row._isNew && (item.row._dirty = true)"
                                            class="w-full px-2.5 py-2 rounded-lg border border-slate-300 bg-white text-xs font-medium text-slate-900"
                                        />
                                    </div>
                                </div>

                                <div v-if="confirmDeleteRowKey === item.key" class="flex items-center justify-between gap-2 pt-2 border-t border-rose-100">
                                    <span class="text-[11px] font-bold text-rose-700">Hapus catatan ini?</span>
                                    <div class="flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="confirmDeleteRowKey = null"
                                            class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold cursor-pointer"
                                        >
                                            Batal
                                        </button>
                                        <button
                                            type="button"
                                            :disabled="isDeleting"
                                            @click="executeInlineDeleteRow(item)"
                                            class="px-3 py-1.5 rounded-lg bg-rose-600 text-white text-xs font-bold cursor-pointer"
                                        >
                                            {{ isDeleting ? '...' : 'Ya, Hapus' }}
                                        </button>
                                    </div>
                                </div>

                                <p v-if="item.row._error" class="text-[11px] font-semibold text-rose-600">{{ item.row._error }}</p>
                            </div>
                        </div>

                        <!-- Tab / Tombol + Sesi di Bawah Tabel -->
                        <div class="flex items-center justify-start pt-1">
                            <button
                                type="button"
                                @click="addExtraSessionSlot"
                                class="inline-flex items-center gap-1 px-4 py-2 rounded-full bg-emerald-900 hover:bg-emerald-800 border border-emerald-950 text-xs font-bold text-yellow-200 shadow-xs cursor-pointer transition-colors"
                            >
                                <span>+ Sesi</span>
                            </button>
                        </div>
                    </template>
                </template>
            </template>
        </div>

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

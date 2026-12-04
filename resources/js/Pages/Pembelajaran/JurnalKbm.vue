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
});

const page = usePage();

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

// Group daily journals by classroom_id
const journalsByClassroom = computed(() => {
    const map = {};
    for (const row of props.dailyJournals) {
        if (!row.classroom_id) continue;
        if (!map[row.classroom_id]) map[row.classroom_id] = [];
        map[row.classroom_id].push(row);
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

    for (const cls of classroomsInUnit.value) {
        const rows = journalsByClassroom.value[cls.id] || [];
        if (rows.length > 0) filledClassrooms++;
        totalSessions += rows.length;
    }

    return {
        totalClassrooms,
        filledClassrooms,
        totalSessions,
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

            return entries.some(
                (entry) =>
                    (entry.guru_name || '').toLowerCase().includes(q) ||
                    (entry.mapel || '').toLowerCase().includes(q) ||
                    (entry.materi || '').toLowerCase().includes(q) ||
                    (entry.catatan || '').toLowerCase().includes(q)
            );
        })
        .map((cls) => ({
            ...cls,
            entries: journalsByClassroom.value[cls.id] || [],
        }));
});

const hasActiveFilter = computed(
    () => Boolean(searchQuery.value.trim() || selectedClassroomId.value || selectedStatus.value)
);

function resetFilters() {
    searchQuery.value = '';
    selectedClassroomId.value = '';
    selectedStatus.value = '';
}

// Modal Catat / Edit
const modalOpen = ref(false);
const editingEntry = ref(null);
const presetClassroom = ref(null);

function openCreateModal(classroom = null) {
    editingEntry.value = null;
    presetClassroom.value = classroom;
    modalOpen.value = true;
}

function openEditModal(entry, classroom = null) {
    editingEntry.value = entry;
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

function executeDeleteJournal() {
    if (!deleteTarget.value) return;
    isDeleting.value = true;
    router.delete(`/pembelajaran/jurnal-kbm/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            isDeleting.value = false;
            deleteTarget.value = null;
        },
        onSuccess: () => {
            showToast('success', 'Catatan Jurnal KBM berhasil dihapus.');
        },
    });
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
                        Catat dan pantau kegiatan belajar mengajar harian per unit dan kelas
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
                    <span>Catat KBM</span>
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

                    <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-emerald-50 border border-emerald-200 text-xs font-semibold text-emerald-950 self-start sm:self-auto">
                        <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                        <span>
                            <strong>{{ unitSummary.filledClassrooms }}/{{ unitSummary.totalClassrooms }}</strong> kelas terisi
                            • <strong>{{ unitSummary.totalSessions }}</strong> catatan KBM
                        </span>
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

                <template v-else>
                    <!-- DESKTOP VIEW: Tabel Kelas & Jurnal Harian -->
                    <div class="hidden md:block rounded-2xl border border-slate-200 overflow-hidden bg-white shadow-2xs">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                                    <th class="py-3 px-3.5 w-12 text-center">No</th>
                                    <th class="py-3 px-4 w-56">Kelas</th>
                                    <th class="py-3 px-4">Catatan KBM Hari Ini</th>
                                    <th class="py-3 px-4 w-32 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr
                                    v-for="(cls, idx) in filteredClassrooms"
                                    :key="cls.id"
                                    class="hover:bg-slate-50/60 transition-colors align-top"
                                >
                                    <td class="py-3.5 px-3.5 text-center text-xs font-bold text-slate-400">
                                        {{ idx + 1 }}
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="text-sm font-extrabold text-slate-900">{{ cls.name }}</span>
                                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-bold border', getUnitBadgeClass(cls.unit)]">
                                                {{ cls.unit }}
                                            </span>
                                        </div>
                                        <p class="text-[11.5px] text-slate-500 mt-1 font-medium">
                                            {{ cls.total_siswa }} siswa aktif
                                        </p>
                                        <p v-if="cls.homeroom_teacher_name" class="text-[11px] text-slate-400 truncate max-w-[200px]" :title="cls.homeroom_teacher_name">
                                            Wali: {{ cls.homeroom_teacher_name }}
                                        </p>
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <div v-if="cls.entries.length === 0" class="text-xs text-slate-400 italic py-1">
                                            Belum ada catatan KBM pada tanggal ini.
                                        </div>
                                        <div v-else class="space-y-2.5">
                                            <div
                                                v-for="entry in cls.entries"
                                                :key="entry.id"
                                                class="p-3 rounded-xl border border-emerald-200/80 bg-emerald-50/35 flex items-start justify-between gap-3"
                                            >
                                                <div class="min-w-0 flex-1 space-y-1.5">
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        <span
                                                            v-if="entry.jam_ke"
                                                            class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[11px] font-bold text-slate-700"
                                                        >
                                                            Jam {{ entry.jam_ke }}
                                                        </span>
                                                        <span class="px-2.5 py-0.5 rounded-md bg-emerald-900 text-yellow-200 text-[11.5px] font-bold">
                                                            {{ entry.mapel }}
                                                        </span>
                                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-teal-50 border border-teal-200 text-[11px] font-bold text-teal-800">
                                                            <span class="material-symbols-outlined text-[13px]">groups</span>
                                                            <template v-if="entry.jumlah_total">
                                                                {{ entry.jumlah_hadir }}/{{ entry.jumlah_total }} hadir
                                                            </template>
                                                            <template v-else>
                                                                {{ entry.jumlah_hadir }} hadir
                                                            </template>
                                                        </span>
                                                        <span class="text-xs font-semibold text-slate-600">
                                                            • {{ entry.guru_name || '-' }}
                                                        </span>
                                                    </div>

                                                    <p class="text-[13px] font-semibold text-slate-900 leading-snug whitespace-pre-line">
                                                        {{ entry.materi }}
                                                    </p>

                                                    <p
                                                        v-if="entry.catatan"
                                                        class="text-xs text-slate-600 bg-white/80 px-2.5 py-1.5 rounded-lg border border-slate-200/80 whitespace-pre-line"
                                                    >
                                                        <span class="font-bold text-slate-700">Catatan:</span> {{ entry.catatan }}
                                                    </p>
                                                </div>

                                                <div class="flex items-center gap-1 shrink-0">
                                                    <button
                                                        type="button"
                                                        @click="openEditModal(entry, cls)"
                                                        class="w-8 h-8 rounded-lg bg-white hover:bg-slate-100 border border-slate-200 text-slate-600 hover:text-emerald-800 flex items-center justify-center transition-colors cursor-pointer"
                                                        title="Edit Jurnal KBM"
                                                    >
                                                        <span class="material-symbols-outlined text-[17px]">edit</span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click="confirmDeleteJournal(entry)"
                                                        class="w-8 h-8 rounded-lg bg-white hover:bg-rose-50 border border-slate-200 text-rose-500 hover:text-rose-700 flex items-center justify-center transition-colors cursor-pointer"
                                                        title="Hapus Jurnal KBM"
                                                    >
                                                        <span class="material-symbols-outlined text-[17px]">delete</span>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-3.5 px-4 text-right">
                                        <button
                                            type="button"
                                            @click="openCreateModal(cls)"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full bg-emerald-100 hover:bg-emerald-200 text-emerald-950 border border-emerald-300 text-xs font-bold cursor-pointer transition-colors"
                                        >
                                            <span class="material-symbols-outlined text-[16px]">add</span>
                                            <span>Catat</span>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- MOBILE VIEW: Cards Per Kelas -->
                    <div class="md:hidden space-y-3">
                        <div
                            v-for="cls in filteredClassrooms"
                            :key="`m-${cls.id}`"
                            class="rounded-2xl border border-slate-200 bg-white p-3.5 shadow-2xs space-y-3"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <h3 class="text-sm font-extrabold text-slate-900">{{ cls.name }}</h3>
                                        <span :class="['px-2 py-0.5 rounded-full text-[10px] font-bold border', getUnitBadgeClass(cls.unit)]">
                                            {{ cls.unit }}
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 mt-0.5 font-medium">
                                        {{ cls.total_siswa }} siswa
                                        <template v-if="cls.homeroom_teacher_name">
                                            • Wali: {{ cls.homeroom_teacher_name }}
                                        </template>
                                    </p>
                                </div>

                                <button
                                    type="button"
                                    @click="openCreateModal(cls)"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full bg-emerald-900 text-yellow-200 text-[11.5px] font-bold shrink-0 cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[15px]">add</span>
                                    <span>Catat</span>
                                </button>
                            </div>

                            <div v-if="cls.entries.length === 0" class="px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200/70 text-xs text-slate-500 italic">
                                Belum ada catatan KBM hari ini.
                            </div>

                            <div v-else class="space-y-2">
                                <div
                                    v-for="entry in cls.entries"
                                    :key="`m-entry-${entry.id}`"
                                    class="p-3 rounded-xl border border-emerald-200/80 bg-emerald-50/40 space-y-1.5"
                                >
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span
                                                v-if="entry.jam_ke"
                                                class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[10.5px] font-bold text-slate-700"
                                            >
                                                Jam {{ entry.jam_ke }}
                                            </span>
                                            <span class="px-2 py-0.5 rounded-md bg-emerald-900 text-yellow-200 text-[11px] font-bold">
                                                {{ entry.mapel }}
                                            </span>
                                            <span class="px-2 py-0.5 rounded-md bg-teal-50 border border-teal-200 text-[10.5px] font-bold text-teal-800">
                                                {{ entry.jumlah_total ? `${entry.jumlah_hadir}/${entry.jumlah_total} hadir` : `${entry.jumlah_hadir} hadir` }}
                                            </span>
                                        </div>

                                        <div class="flex items-center gap-1 shrink-0">
                                            <button
                                                type="button"
                                                @click="openEditModal(entry, cls)"
                                                class="w-7 h-7 rounded-lg bg-white border border-slate-200 text-slate-600 flex items-center justify-center cursor-pointer"
                                            >
                                                <span class="material-symbols-outlined text-[15px]">edit</span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="confirmDeleteJournal(entry)"
                                                class="w-7 h-7 rounded-lg bg-white border border-slate-200 text-rose-500 flex items-center justify-center cursor-pointer"
                                            >
                                                <span class="material-symbols-outlined text-[15px]">delete</span>
                                            </button>
                                        </div>
                                    </div>

                                    <p class="text-[11.5px] font-bold text-slate-700">{{ entry.guru_name || '-' }}</p>
                                    <p class="text-xs font-medium text-slate-900 leading-snug whitespace-pre-line">{{ entry.materi }}</p>
                                    <p v-if="entry.catatan" class="text-[11px] text-slate-600 bg-white/80 px-2.5 py-1.5 rounded-lg border border-slate-200/80 whitespace-pre-line">
                                        <span class="font-bold text-slate-700">Catatan:</span> {{ entry.catatan }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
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

        <!-- Modal Form KBM -->
        <Teleport to="body">
            <KbmJournalModal
                :show="modalOpen"
                :editing="editingEntry"
                :preset-classroom="presetClassroom"
                :selected-date="currentDate"
                :classrooms="classrooms"
                :employees="employees"
                :mapel-suggestions="mapelSuggestions"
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

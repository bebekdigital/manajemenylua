<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ClassroomFormModal from './ClassroomFormModal.vue';
import ClassroomAddStudentModal from './ClassroomAddStudentModal.vue';
import {
    getClassroomStatusBadgeClass,
    getGenderBadgeClass,
    getGenderLabel,
    getProgramBadgeClass,
    getUnitBadgeClass,
} from '@/Utils/studentBadges';

defineOptions({
    layout: AppLayout,
});

const props = defineProps({
    scope: {
        type: String,
        default: 'formal', // 'formal' | 'halaqah'
    },
    classrooms: {
        type: Array,
        default: () => [],
    },
    academicYears: {
        type: Array,
        default: () => [],
    },
    initialAcademicYearId: {
        type: Number,
        default: null,
    },
    students: {
        type: Array,
        default: () => [],
    },
    programs: {
        type: Array,
        default: () => [],
    },
    unitConfigs: {
        type: Array,
        default: () => [],
    },
    mentorCandidates: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();

// ============================================================
// Floating Toast Notification (identik dengan Data Siswa / Data Pegawai)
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

    const duration = 4000;
    const startTime = Date.now();
    toastInterval = setInterval(() => {
        const elapsed = Date.now() - startTime;
        const remaining = Math.max(0, 100 - (elapsed / duration) * 100);
        toast.progress = remaining;
        if (remaining <= 0) {
            clearInterval(toastInterval);
            toastInterval = null;
        }
    }, 25);

    toastTimer = setTimeout(() => {
        closeToast();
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
    { deep: true, immediate: true }
);

// ============================================================
// Scroll & Sticky Mobile Title Observer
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
    if (titleObserver) titleObserver.disconnect();
    if (toastTimer) clearTimeout(toastTimer);
    if (toastInterval) clearInterval(toastInterval);
});

// ============================================================
// State Filter, Sort & View Mode
// ============================================================
const selectedAcademicYearId = ref(props.initialAcademicYearId);
watch(
    () => props.initialAcademicYearId,
    (val) => {
        if (val) selectedAcademicYearId.value = val;
    }
);

const activeUnitTab = ref('all');
const classSearchQuery = ref('');
const classSortBy = ref('grade');
const classSortDirection = ref('asc');

const viewMode = ref('classes'); // 'classes' | 'students'
const selectedClassId = ref(null);
const memberSearchQuery = ref('');
const selectedIds = ref([]);
const isDeletingMembers = ref(false);

// Modals state
const showClassFormModal = ref(false);
const editingClassroom = ref(null);
const showAddStudentModal = ref(false);
const addTargetClassroom = ref(null);
const deleteConfirmClassroom = ref(null);
const isDeletingClassroom = ref(false);

// ============================================================
// Computed Data Kelas & Anggota
// ============================================================
const isHalaqah = computed(() => props.scope === 'halaqah');
const entityLabel = computed(() => (isHalaqah.value ? 'Halaqah' : 'Kelas'));
const pageHeading = computed(() => (isHalaqah.value ? 'Daftar Halaqah' : 'Daftar Kelas'));

function getStudentClassroomIds(student) {
    if (Array.isArray(student?.classroom_ids) && student.classroom_ids.length > 0) {
        return student.classroom_ids.map(Number);
    }
    return student?.classroom_id ? [Number(student.classroom_id)] : [];
}

function getOtherClassrooms(student, excludeClassId) {
    if (!Array.isArray(student?.classrooms)) return [];
    return student.classrooms.filter((c) => Number(c.id) !== Number(excludeClassId));
}

const selectedTaName = computed(() => {
    const ta = props.academicYears.find((t) => t.id === selectedAcademicYearId.value);
    return ta ? `${ta.name} (${ta.semester})` : 'Tahun Ajaran Aktif';
});

const classesInSelectedTa = computed(() => {
    return props.classrooms.filter((c) => Number(c.academic_year_id) === Number(selectedAcademicYearId.value));
});

const studentStatsByClassId = computed(() => {
    const map = new Map();
    props.students.forEach((s) => {
        getStudentClassroomIds(s).forEach((cid) => {
            if (!cid) return;
            if (!map.has(cid)) {
                map.set(cid, { total: 0, male: 0, female: 0 });
            }
            const entry = map.get(cid);
            entry.total++;
            if ((s.jk || '').toUpperCase() === 'L') entry.male++;
            else if ((s.jk || '').toUpperCase() === 'P') entry.female++;
        });
    });
    return map;
});

function getClassStats(classId) {
    return studentStatsByClassId.value.get(Number(classId)) || { total: 0, male: 0, female: 0 };
}

function matchesClassUnit(c, unitId) {
    if (unitId === 'all') return true;
    const cu = (c.unit || '').toUpperCase().trim();
    const cj = (c.jenjang || '').toUpperCase().trim();
    const target = unitId.toUpperCase().trim();
    if (cu === target) return true;
    if (target === 'SDIT') return cu.includes('SDIT') || cu.includes('SD IT') || cj === 'SD';
    if (target === 'SMPIT') return cu.includes('SMPIT') || cu.includes('SMP IT') || cj === 'SMP';
    if (target === 'SMAIT') return cu.includes('SMAIT') || cu.includes('SMA IT') || cj === 'SMA';
    return cu.includes(target);
}

const unitTabs = computed(() => {
    const unitNames = [];
    const seen = new Set();

    (props.unitConfigs || []).forEach((u) => {
        if (u.name && !seen.has(u.name.toUpperCase())) {
            seen.add(u.name.toUpperCase());
            unitNames.push(u.name);
        }
    });
    classesInSelectedTa.value.forEach((c) => {
        if (c.unit && !seen.has(c.unit.toUpperCase())) {
            seen.add(c.unit.toUpperCase());
            unitNames.push(c.unit);
        }
    });
    if (unitNames.length === 0) {
        unitNames.push('SDIT', 'SMPIT', 'SMAIT', 'PPTQ');
    }

    const getUnitOrder = (name) => {
        const upper = String(name || '').toUpperCase();
        if (upper.includes('SDIT') || upper.includes('SD IT') || upper === 'SD') return 1;
        if (upper.includes('SMPIT') || upper.includes('SMP IT') || upper === 'SMP') return 2;
        if (upper.includes('SMAIT') || upper.includes('SMA IT') || upper === 'SMA') return 3;
        if (upper.includes('PPTQ') || upper.includes('PESANTREN')) return 4;
        return 99;
    };

    unitNames.sort((a, b) => {
        const diff = getUnitOrder(a) - getUnitOrder(b);
        return diff !== 0 ? diff : a.localeCompare(b, 'id');
    });

    return [
        {
            id: 'all',
            label: 'Semua Unit',
            count: classesInSelectedTa.value.length,
        },
        ...unitNames.map((name) => ({
            id: name,
            label: name,
            count: classesInSelectedTa.value.filter((c) => matchesClassUnit(c, name)).length,
        })),
    ];
});

const filteredClasses = computed(() => {
    let list = classesInSelectedTa.value.filter((c) => matchesClassUnit(c, activeUnitTab.value));

    if (classSearchQuery.value.trim()) {
        const q = classSearchQuery.value.toLowerCase().trim();
        list = list.filter(
            (c) =>
                (c.name || '').toLowerCase().includes(q) ||
                (c.unit || '').toLowerCase().includes(q) ||
                (c.homeroom_teacher_name || '').toLowerCase().includes(q) ||
                (c.jenjang || '').toLowerCase().includes(q) ||
                String(c.grade || '').includes(q)
        );
    }

    return [...list].sort((a, b) => {
        const dir = classSortDirection.value === 'asc' ? 1 : -1;
        if (classSortBy.value === 'students') {
            const diff = getClassStats(a.id).total - getClassStats(b.id).total;
            if (diff !== 0) return diff * dir;
        } else if (classSortBy.value === 'homeroom') {
            const an = a.homeroom_teacher_name || 'zzz';
            const bn = b.homeroom_teacher_name || 'zzz';
            const cmp = an.localeCompare(bn, 'id');
            if (cmp !== 0) return cmp * dir;
        } else if (classSortBy.value === 'grade') {
            const diff = Number(a.grade || 0) - Number(b.grade || 0);
            if (diff !== 0) return diff * dir;
        } else if (classSortBy.value === 'unit') {
            const cmp = (a.unit || '').localeCompare(b.unit || '', 'id');
            if (cmp !== 0) return cmp * dir;
        }
        return (a.name || '').localeCompare(b.name || '', 'id', { numeric: true }) * (classSortBy.value === 'name' ? dir : 1);
    });
});

const hasClassFilters = computed(() => {
    return Boolean(activeUnitTab.value !== 'all' || classSearchQuery.value.trim());
});

function handleClassSort(field) {
    if (classSortBy.value === field) {
        classSortDirection.value = classSortDirection.value === 'asc' ? 'desc' : 'asc';
    } else {
        classSortBy.value = field;
        classSortDirection.value = 'asc';
    }
}

function resetClassFilters() {
    activeUnitTab.value = 'all';
    classSearchQuery.value = '';
}

// ============================================================
// CRUD Kelas & Manajemen Anggota
// ============================================================
const selectedClassroom = computed(() => {
    return props.classrooms.find((c) => Number(c.id) === Number(selectedClassId.value)) || null;
});

const classStudents = computed(() => {
    if (!selectedClassId.value) return [];
    const targetId = Number(selectedClassId.value);
    let list = props.students.filter((s) => getStudentClassroomIds(s).includes(targetId));
    if (memberSearchQuery.value.trim()) {
        const q = memberSearchQuery.value.toLowerCase().trim();
        list = list.filter(
            (s) =>
                (s.nama || '').toLowerCase().includes(q) ||
                (s.nisn || '').toLowerCase().includes(q) ||
                (s.nipd || '').toLowerCase().includes(q) ||
                (s.program || '').toLowerCase().includes(q)
        );
    }
    return list;
});

const selectedClassTotalCount = computed(() => {
    if (!selectedClassId.value) return 0;
    const targetId = Number(selectedClassId.value);
    return props.students.filter((s) => getStudentClassroomIds(s).includes(targetId)).length;
});

const isAllClassSelected = computed(() => {
    return classStudents.value.length > 0 && classStudents.value.every((s) => selectedIds.value.includes(s.id));
});

function toggleSelectAll() {
    if (isAllClassSelected.value) {
        selectedIds.value = [];
    } else {
        selectedIds.value = classStudents.value.map((s) => s.id);
    }
}

function toggleSelectStudent(id) {
    const idx = selectedIds.value.indexOf(id);
    if (idx === -1) selectedIds.value.push(id);
    else selectedIds.value.splice(idx, 1);
}

watch(selectedClassId, () => {
    selectedIds.value = [];
    memberSearchQuery.value = '';
});

function openCreateClassroom() {
    editingClassroom.value = null;
    showClassFormModal.value = true;
}

function openEditClassroom(kelas) {
    editingClassroom.value = kelas;
    showClassFormModal.value = true;
}

function openAddStudent(kelas) {
    addTargetClassroom.value = kelas;
    selectedClassId.value = kelas.id;
    showAddStudentModal.value = true;
}

function viewStudents(kelas) {
    selectedClassId.value = kelas.id;
    viewMode.value = 'students';
    if (typeof window !== 'undefined') {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
}

function confirmDeleteClassroom(kelas) {
    const stats = getClassStats(kelas.id);
    if (stats.total > 0) {
        showToast('error', `Kelas ${kelas.name} masih memiliki ${stats.total} siswa. Keluarkan seluruh anggota kelas terlebih dahulu.`, 'Tidak Dapat Menghapus');
        return;
    }
    deleteConfirmClassroom.value = kelas;
}

function executeDeleteClassroom() {
    if (!deleteConfirmClassroom.value || isDeletingClassroom.value) return;
    isDeletingClassroom.value = true;
    router.delete(`/pembelajaran/kelas/${deleteConfirmClassroom.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            deleteConfirmClassroom.value = null;
            isDeletingClassroom.value = false;
        },
        onFinish: () => {
            isDeletingClassroom.value = false;
        },
    });
}

const confirmRemoveMembersModal = ref(false);

function removeSelected() {
    if (selectedIds.value.length === 0) return;
    confirmRemoveMembersModal.value = true;
}

function executeRemoveSelected() {
    if (selectedIds.value.length === 0 || isDeletingMembers.value) return;
    isDeletingMembers.value = true;
    router.post(
        '/pembelajaran/kelas/remove-students',
        {
            student_ids: selectedIds.value,
            academic_year_id: selectedAcademicYearId.value,
            classroom_id: selectedClassId.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedIds.value = [];
                confirmRemoveMembersModal.value = false;
                isDeletingMembers.value = false;
            },
            onFinish: () => {
                isDeletingMembers.value = false;
            },
        }
    );
}

// Pastel avatar styling konsisten dengan Data Siswa / Data Pegawai
const pastelPalette = [
    'bg-[#d1fae5] text-[#065f46] border-[#a7f3d0]',
    'bg-[#cfe4fc] text-[#1e40af] border-[#bfdbfe]',
    'bg-[#fef3c7] text-[#92400e] border-[#fde68a]',
    'bg-[#e0e7ff] text-[#3730a3] border-[#c7d2fe]',
    'bg-[#ccfbf1] text-[#115e59] border-[#99f6e4]',
    'bg-[#edd8f8] text-[#6b21a8] border-[#e9d5ff]',
];

function getClassAvatarStyle(kelas) {
    const idx = Math.abs(Number(kelas.grade || 0) + (kelas.id || 0)) % pastelPalette.length;
    return pastelPalette[idx];
}

function statusLabel(status) {
    const map = {
        aktif: 'Aktif',
        mutasi_masuk: 'Mutasi Masuk',
        mutasi_keluar: 'Mutasi Keluar',
        lulus: 'Lulus',
        mengulang: 'Mengulang',
        dropout: 'Dropout',
    };
    return map[status] || status || '-';
}
</script>

<template>
    <div ref="pageContainerRef" class="flex-1 overflow-y-auto p-4 md:p-margin-desktop bg-white min-h-screen">
        <Head :title="`${pageHeading} - Pembelajaran`" />

        <div class="max-w-[1440px] mx-auto">
            <!-- Floating Toast Notification -->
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
                            <button type="button" @click="closeToast" class="text-white/60 hover:text-white cursor-pointer">
                                <span class="material-symbols-outlined text-[16px]">close</span>
                            </button>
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

            <!-- Sticky Title Header Mobile -->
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
                    class="md:hidden fixed top-0 inset-x-0 z-40 bg-white/95 backdrop-blur-md px-4 py-3 flex items-center justify-center pt-[max(0.85rem,env(safe-area-inset-top))] transition-all shadow-2xs border-b border-slate-100"
                >
                    <h2 class="text-base font-bold text-slate-900 tracking-tight text-center truncate">
                        {{ viewMode === 'students' && selectedClassroom ? `${entityLabel} ${selectedClassroom.name}` : pageHeading }}
                    </h2>
                </div>
            </Transition>

            <!-- ============================================================ -->
            <!-- VIEW 1: DAFTAR KELAS / HALAQAH                               -->
            <!-- ============================================================ -->
            <template v-if="viewMode === 'classes'">
                <!-- Page Header (Responsive Mobile + Desktop) -->
                <div class="mb-5 sm:mb-6 flex items-center justify-between gap-3 pt-6 sm:pt-7 md:pt-0">
                    <div class="min-w-0">
                        <h1 ref="mainTitleRef" class="text-2xl md:text-[26px] font-extrabold md:font-bold text-slate-900 tracking-tight leading-tight">
                            {{ pageHeading }}
                        </h1>
                        <p class="text-xs sm:text-[13.5px] text-slate-500 mt-1 font-medium truncate">
                            <strong class="text-slate-700 font-semibold">{{ filteredClasses.length }}</strong> {{ entityLabel.toLowerCase() }}
                            • <strong class="text-slate-700 font-semibold">{{ selectedTaName }}</strong>
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="openCreateClassroom"
                        class="inline-flex items-center justify-center gap-1.5 px-3.5 sm:px-4 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs sm:text-[13px] shadow-xs border border-emerald-950/30 transition-all cursor-pointer active:scale-95 shrink-0"
                    >
                        <span class="material-symbols-outlined text-[18px]">add</span>
                        <span>Tambah {{ entityLabel }}</span>
                    </button>
                </div>

                <!-- Toolbar: Row 1 Unit Tabs -->
                <div class="mb-4 space-y-3">
                    <div>
                        <!-- Segmented Unit Tabs -->
                        <div class="bg-slate-100 p-1 rounded-full inline-flex items-center gap-0.5 overflow-x-auto no-scrollbar max-w-full border-[1.5px] border-slate-300/85">
                            <button
                                v-for="tab in unitTabs"
                                :key="tab.id"
                                type="button"
                                @click="activeUnitTab = tab.id"
                                :class="[
                                    'inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs sm:text-[13px] transition-all duration-150 cursor-pointer shrink-0',
                                    activeUnitTab === tab.id
                                        ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300 shadow-2xs'
                                        : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent',
                                ]"
                            >
                                <span>{{ tab.label }}</span>
                                <span
                                    :class="[
                                        'px-2 py-0.5 rounded-full text-[10.5px] leading-none transition-colors',
                                        activeUnitTab === tab.id
                                            ? 'bg-emerald-900 text-yellow-200 font-bold'
                                            : 'bg-slate-200/90 text-slate-600 font-semibold',
                                    ]"
                                >
                                    {{ tab.count }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- Row 2: Search Bar + Counter -->
                    <div class="flex flex-col sm:flex-row sm:items-center gap-2.5">
                        <div class="relative flex-1 min-w-0">
                            <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-[19px] pointer-events-none">
                                search
                            </span>
                            <input
                                v-model="classSearchQuery"
                                type="text"
                                :placeholder="`Cari nama ${entityLabel.toLowerCase()}, unit, atau ${isHalaqah ? 'pembimbing halaqah' : 'wali kelas'}...`"
                                class="w-full pl-11 pr-10 py-2.5 bg-white hover:bg-slate-50 focus:bg-white border border-slate-300 rounded-xl text-[13px] sm:text-[13.5px] text-slate-700 placeholder:text-slate-400 focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition-all shadow-2xs"
                            />
                            <button
                                v-if="classSearchQuery"
                                type="button"
                                @click="classSearchQuery = ''"
                                class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 p-1 rounded-full hover:bg-slate-100 transition-colors cursor-pointer"
                                title="Hapus pencarian"
                            >
                                <span class="material-symbols-outlined text-[17px]">close</span>
                            </button>
                        </div>

                        <div class="flex items-center justify-between sm:justify-end gap-3 text-[12.5px] text-slate-500 shrink-0">
                            <button
                                v-if="hasClassFilters"
                                type="button"
                                @click="resetClassFilters"
                                class="font-semibold text-emerald-800 hover:text-emerald-950 underline underline-offset-2 cursor-pointer"
                            >
                                Reset filter
                            </button>
                            <span>
                                <strong class="text-slate-900 font-bold">{{ filteredClasses.length }}</strong> dari {{ classesInSelectedTa.length }} kelas
                            </span>
                        </div>
                    </div>
                </div>

                <!-- DESKTOP TABLE VIEW (hidden md:block) — IDENTIK DENGAN STUDENTTABLE.VUE -->
                <div class="hidden md:block bg-white rounded-xl border border-emerald-800 shadow-[0_4px_25px_rgba(0,40,20,0.08)] overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-emerald-800 text-white border-b border-emerald-900">
                                    <th class="py-3.5 px-3 w-12 text-center text-[11.5px] font-bold uppercase tracking-wider select-none">
                                        No
                                    </th>
                                    <th
                                        @click="handleClassSort('name')"
                                        :class="[
                                            'py-3.5 px-4 min-w-[220px] text-[11.5px] font-bold uppercase tracking-wider cursor-pointer transition-colors select-none',
                                            classSortBy === 'name' ? 'text-yellow-200' : 'text-white hover:text-yellow-200',
                                        ]"
                                    >
                                        <div class="flex items-center gap-1">
                                            <span>Nama {{ entityLabel }}</span>
                                            <span v-if="classSortBy === 'name'" class="material-symbols-outlined text-[15px]">
                                                {{ classSortDirection === 'asc' ? 'arrow_upward' : 'arrow_downward' }}
                                            </span>
                                        </div>
                                    </th>
                                    <th
                                        @click="handleClassSort('unit')"
                                        :class="[
                                            'py-3.5 px-3 text-[11.5px] font-bold uppercase tracking-wider cursor-pointer transition-colors select-none',
                                            classSortBy === 'unit' ? 'text-yellow-200' : 'text-white hover:text-yellow-200',
                                        ]"
                                    >
                                        <div class="flex items-center gap-1">
                                            <span>Unit</span>
                                            <span v-if="classSortBy === 'unit'" class="material-symbols-outlined text-[15px]">
                                                {{ classSortDirection === 'asc' ? 'arrow_upward' : 'arrow_downward' }}
                                            </span>
                                        </div>
                                    </th>
                                    <th
                                        @click="handleClassSort('homeroom')"
                                        :class="[
                                            'py-3.5 px-3 text-[11.5px] font-bold uppercase tracking-wider cursor-pointer transition-colors select-none',
                                            classSortBy === 'homeroom' ? 'text-yellow-200' : 'text-white hover:text-yellow-200',
                                        ]"
                                    >
                                        <div class="flex items-center gap-1">
                                            <span>{{ isHalaqah ? 'Pembimbing Halaqah' : 'Wali Kelas' }}</span>
                                            <span v-if="classSortBy === 'homeroom'" class="material-symbols-outlined text-[15px]">
                                                {{ classSortDirection === 'asc' ? 'arrow_upward' : 'arrow_downward' }}
                                            </span>
                                        </div>
                                    </th>
                                    <th
                                        @click="handleClassSort('students')"
                                        :class="[
                                            'py-3.5 px-3 text-center text-[11.5px] font-bold uppercase tracking-wider cursor-pointer transition-colors select-none',
                                            classSortBy === 'students' ? 'text-yellow-200' : 'text-white hover:text-yellow-200',
                                        ]"
                                    >
                                        <div class="flex items-center justify-center gap-1">
                                            <span>Anggota Siswa</span>
                                            <span v-if="classSortBy === 'students'" class="material-symbols-outlined text-[15px]">
                                                {{ classSortDirection === 'asc' ? 'arrow_upward' : 'arrow_downward' }}
                                            </span>
                                        </div>
                                    </th>
                                    <th class="py-3.5 px-4 text-center text-[11.5px] font-bold uppercase tracking-wider w-64 select-none">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                <tr
                                    v-for="(kelas, index) in filteredClasses"
                                    :key="kelas.id"
                                    class="hover:bg-slate-50/90 transition-colors group"
                                >
                                    <td class="py-3.5 px-3 text-center text-xs font-medium text-slate-500">
                                        {{ index + 1 }}
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <button
                                            type="button"
                                            @click="viewStudents(kelas)"
                                            class="flex items-center gap-3 text-left cursor-pointer group/link"
                                        >
                                            <div
                                                :class="[
                                                    'w-9 h-9 rounded-xl flex items-center justify-center font-extrabold text-xs border shrink-0 shadow-2xs',
                                                    getClassAvatarStyle(kelas),
                                                ]"
                                            >
                                                <span v-if="isHalaqah" class="material-symbols-outlined text-[18px]">mosque</span>
                                                <template v-else>{{ kelas.grade || '-' }}</template>
                                            </div>
                                            <div>
                                                <div class="text-[13.5px] font-bold text-slate-900 group-hover/link:text-emerald-800 transition-colors">
                                                    {{ isHalaqah ? kelas.name : `Kelas ${kelas.name}` }}
                                                </div>
                                                <div class="text-[11.5px] text-slate-400 font-medium">
                                                    Klik untuk kelola anggota {{ entityLabel.toLowerCase() }}
                                                </div>
                                            </div>
                                        </button>
                                    </td>
                                    <td class="py-3.5 px-3">
                                        <span :class="['inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border', getUnitBadgeClass('formal')]">
                                            {{ kelas.unit }}
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-3">
                                        <span
                                            v-if="kelas.homeroom_teacher_name"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-900 border border-emerald-200 text-xs font-semibold"
                                        >
                                            <span class="material-symbols-outlined text-[14px] text-emerald-700">person</span>
                                            <span>{{ kelas.homeroom_teacher_name }}</span>
                                        </span>
                                        <span v-else class="text-xs text-slate-400 italic">
                                            Belum ditentukan
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-3 text-center">
                                        <button
                                            type="button"
                                            @click="viewStudents(kelas)"
                                            class="inline-flex flex-col items-center gap-1 cursor-pointer group/cnt"
                                            title="Lihat daftar anggota siswa"
                                        >
                                            <span class="text-xs font-extrabold text-slate-900 group-hover/cnt:text-emerald-800">
                                                {{ getClassStats(kelas.id).total }}
                                                <span v-if="kelas.capacity" class="text-slate-400 font-semibold">/ {{ kelas.capacity }}</span>
                                                Siswa
                                            </span>
                                            <div v-if="getClassStats(kelas.id).total > 0" class="flex items-center gap-1">
                                                <span class="px-1.5 py-0.2 rounded bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-bold">
                                                    L: {{ getClassStats(kelas.id).male }}
                                                </span>
                                                <span class="px-1.5 py-0.2 rounded bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold">
                                                    P: {{ getClassStats(kelas.id).female }}
                                                </span>
                                            </div>
                                        </button>
                                    </td>
                                    <td class="py-3.5 px-4 text-center">
                                        <div class="inline-flex items-center justify-center gap-1.5">
                                            <button
                                                type="button"
                                                @click="viewStudents(kelas)"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-[11.5px] font-bold transition-colors cursor-pointer"
                                                title="Lihat & kelola anggota kelas"
                                            >
                                                <span class="material-symbols-outlined text-[15px]">group</span>
                                                <span>Anggota</span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="openAddStudent(kelas)"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-[11.5px] font-bold transition-colors cursor-pointer"
                                                title="Tambah siswa ke kelas ini"
                                            >
                                                <span class="material-symbols-outlined text-[15px]">person_add</span>
                                                <span>+ Anggota</span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="openEditClassroom(kelas)"
                                                class="p-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-600 hover:text-slate-900 border border-slate-200 transition-colors cursor-pointer"
                                                title="Edit kelas"
                                            >
                                                <span class="material-symbols-outlined text-[16px]">edit</span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="confirmDeleteClassroom(kelas)"
                                                class="p-1.5 rounded-lg bg-white hover:bg-rose-50 text-rose-600 border border-slate-200 hover:border-rose-200 transition-colors cursor-pointer"
                                                title="Hapus kelas"
                                            >
                                                <span class="material-symbols-outlined text-[16px]">delete</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="filteredClasses.length === 0">
                                    <td colspan="6" class="py-14 text-center">
                                        <div class="w-12 h-12 rounded-2xl bg-slate-100 flex items-center justify-center mx-auto mb-3 text-slate-400">
                                            <span class="material-symbols-outlined text-2xl">meeting_room</span>
                                        </div>
                                        <p class="text-sm font-bold text-slate-700">Belum ada data kelas</p>
                                        <p class="text-xs text-slate-400 mt-1">
                                            Tambahkan kelas baru untuk Tahun Ajaran {{ selectedTaName }} atau sesuaikan filter Anda.
                                        </p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- MOBILE CARD VIEW (md:hidden) — IDENTIK DENGAN DATA SISWA / PEGAWAI -->
                <div class="md:hidden pb-16 space-y-3">
                    <template v-if="filteredClasses.length > 0">
                        <div
                            v-for="kelas in filteredClasses"
                            :key="kelas.id"
                            class="bg-white rounded-2xl border-[1.5px] border-slate-300/85 p-3.5 shadow-xs space-y-3"
                        >
                            <div class="flex items-start justify-between gap-2.5">
                                <button
                                    type="button"
                                    @click="viewStudents(kelas)"
                                    class="flex items-start gap-3 min-w-0 flex-1 text-left cursor-pointer"
                                >
                                    <div
                                        :class="[
                                            'w-11 h-11 rounded-2xl flex items-center justify-center font-extrabold text-sm shrink-0 border shadow-2xs mt-0.5',
                                            getClassAvatarStyle(kelas),
                                        ]"
                                    >
                                        <span v-if="isHalaqah" class="material-symbols-outlined text-[20px]">mosque</span>
                                        <template v-else>{{ kelas.grade || '-' }}</template>
                                    </div>
                                    <div class="min-w-0 flex-1 space-y-1">
                                        <!-- Baris 1: Kelas -->
                                        <div class="text-sm font-extrabold text-slate-900 truncate leading-snug">
                                            {{ isHalaqah ? kelas.name : `Kelas ${kelas.name}` }}
                                        </div>
                                        <!-- Baris 2: Unit -->
                                        <div>
                                            <span :class="['inline-flex items-center px-2 py-0.5 rounded-md text-[10.5px] font-bold border', getUnitBadgeClass('formal')]">
                                                {{ kelas.unit }}
                                            </span>
                                        </div>
                                        <!-- Baris 3: Wali Kelas -->
                                        <div class="text-xs text-slate-500 font-medium truncate">
                                            {{ isHalaqah ? 'Pembimbing' : 'Wali Kelas' }}:
                                            <strong :class="kelas.homeroom_teacher_name ? 'text-slate-700 font-semibold' : 'text-slate-400 font-normal italic'">
                                                {{ kelas.homeroom_teacher_name || 'Belum ditentukan' }}
                                            </strong>
                                        </div>
                                    </div>
                                </button>

                                <!-- Pojok Kanan Atas: Edit & Hapus -->
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button
                                        type="button"
                                        @click="openEditClassroom(kelas)"
                                        class="p-1.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-600 cursor-pointer"
                                        title="Edit kelas"
                                    >
                                        <span class="material-symbols-outlined text-[16px]">edit</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="confirmDeleteClassroom(kelas)"
                                        class="p-1.5 rounded-xl border border-rose-200 bg-rose-50/70 text-rose-600 cursor-pointer"
                                        title="Hapus kelas"
                                    >
                                        <span class="material-symbols-outlined text-[16px]">delete</span>
                                    </button>
                                </div>
                            </div>

                            <div class="pt-2.5 border-t border-slate-100 flex items-center justify-between gap-2">
                                <button
                                    type="button"
                                    @click="viewStudents(kelas)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-emerald-50 text-emerald-800 border border-emerald-200 text-xs font-bold cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[15px]">group</span>
                                    <span>Anggota</span>
                                </button>

                                <div class="flex items-center gap-1.5 shrink-0">
                                    <span class="text-xs font-bold text-emerald-800">
                                        {{ getClassStats(kelas.id).total }}{{ kelas.capacity ? `/${kelas.capacity}` : '' }} Siswa
                                    </span>
                                    <template v-if="getClassStats(kelas.id).total > 0">
                                        <span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-bold">
                                            L: {{ getClassStats(kelas.id).male }}
                                        </span>
                                        <span class="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold">
                                            P: {{ getClassStats(kelas.id).female }}
                                        </span>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>

                    <div v-else class="py-12 text-center bg-slate-50/60 rounded-2xl border border-dashed border-slate-200">
                        <span class="material-symbols-outlined text-4xl text-slate-300 mb-2 block">meeting_room</span>
                        <p class="text-sm font-bold text-slate-700">Belum ada kelas ditemukan</p>
                        <p class="text-xs text-slate-400 mt-1">Klik "+ Tambah Kelas" untuk membuat rombel baru.</p>
                    </div>
                </div>
            </template>

            <!-- ============================================================ -->
            <!-- VIEW 2: DETAIL ANGGOTA KELAS (STYLE DATA SISWA)              -->
            <!-- ============================================================ -->
            <template v-else-if="viewMode === 'students' && selectedClassroom">
                <div class="mb-5 sm:mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-6 sm:pt-7 md:pt-0">
                    <div class="flex items-start gap-3 min-w-0">
                        <button
                            type="button"
                            @click="viewMode = 'classes'"
                            class="mt-0.5 inline-flex items-center justify-center w-9 h-9 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 shadow-2xs transition-colors cursor-pointer shrink-0"
                            title="Kembali ke Daftar Kelas"
                        >
                            <span class="material-symbols-outlined text-[19px]">arrow_back</span>
                        </button>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h1 ref="mainTitleRef" class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight truncate">
                                    Anggota {{ isHalaqah ? selectedClassroom.name : `Kelas ${selectedClassroom.name}` }}
                                </h1>
                                <span :class="['px-2 py-0.5 rounded-md text-[11px] font-bold border', getUnitBadgeClass('formal')]">
                                    {{ selectedClassroom.unit }}
                                </span>
                                <span
                                    v-if="selectedClassroom.homeroom_teacher_name"
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200"
                                >
                                    <span class="material-symbols-outlined text-[13px]">person</span>
                                    <span>{{ isHalaqah ? 'Pembimbing' : 'Wali Kelas' }}: {{ selectedClassroom.homeroom_teacher_name }}</span>
                                </span>
                            </div>
                            <p class="text-xs sm:text-[13px] text-slate-500 mt-1 font-medium">
                                <strong class="text-slate-800">{{ selectedClassTotalCount }}</strong> siswa
                                <span v-if="selectedClassroom.capacity"> dari kapasitas {{ selectedClassroom.capacity }}</span>
                                • Tahun Ajaran {{ selectedTaName }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0 flex-wrap">
                        <button
                            v-if="selectedIds.length > 0"
                            type="button"
                            @click="removeSelected"
                            :disabled="isDeletingMembers"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs sm:text-[13px] font-bold shadow-xs transition-all cursor-pointer disabled:opacity-50"
                        >
                            <span class="material-symbols-outlined text-[17px]">person_remove</span>
                            <span>Keluarkan ({{ selectedIds.length }})</span>
                        </button>
                        <button
                            type="button"
                            @click="openAddStudent(selectedClassroom)"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-xs sm:text-[13px] font-bold shadow-xs border border-emerald-950/30 transition-all cursor-pointer active:scale-95"
                        >
                            <span class="material-symbols-outlined text-[18px]">person_add</span>
                            <span>Tambah Anggota</span>
                        </button>
                    </div>
                </div>

                <!-- Search Toolbar Anggota -->
                <div class="mb-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                    <div class="relative flex-1 max-w-md">
                        <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-[19px] pointer-events-none">
                            search
                        </span>
                        <input
                            v-model="memberSearchQuery"
                            type="text"
                            placeholder="Cari nama siswa, NISN, NIPD, atau program..."
                            class="w-full pl-11 pr-9 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-[13.5px] text-slate-700 placeholder:text-slate-400 focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 shadow-2xs"
                        />
                        <button
                            v-if="memberSearchQuery"
                            type="button"
                            @click="memberSearchQuery = ''"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 p-1 cursor-pointer"
                        >
                            <span class="material-symbols-outlined text-[16px]">close</span>
                        </button>
                    </div>
                    <div class="text-xs text-slate-500 font-medium">
                        Menampilkan <strong class="text-slate-900">{{ classStudents.length }}</strong> dari {{ selectedClassTotalCount }} anggota
                    </div>
                </div>

                <!-- Desktop Members Table -->
                <div class="hidden md:block bg-white rounded-xl border border-emerald-800 shadow-[0_4px_25px_rgba(0,40,20,0.08)] overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-emerald-800 text-white border-b border-emerald-900">
                                    <th class="py-3.5 px-3 w-12 text-center">
                                        <input
                                            type="checkbox"
                                            class="rounded border-white/60 text-emerald-600 focus:ring-emerald-400 w-4 h-4 cursor-pointer"
                                            :checked="isAllClassSelected"
                                            @change="toggleSelectAll"
                                            :disabled="classStudents.length === 0"
                                        />
                                    </th>
                                    <th class="py-3.5 px-3 w-12 text-center text-[11.5px] font-bold uppercase tracking-wider">No</th>
                                    <th class="py-3.5 px-4 text-[11.5px] font-bold uppercase tracking-wider">Siswa</th>
                                    <th class="py-3.5 px-3 text-center text-[11.5px] font-bold uppercase tracking-wider">NIPD</th>
                                    <th class="py-3.5 px-3 text-center text-[11.5px] font-bold uppercase tracking-wider">Angkatan</th>
                                    <th class="py-3.5 px-3 text-[11.5px] font-bold uppercase tracking-wider">Program</th>
                                    <th class="py-3.5 px-3 text-[11.5px] font-bold uppercase tracking-wider">Status di Kelas</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                <tr
                                    v-for="(student, index) in classStudents"
                                    :key="student.id"
                                    :class="[
                                        'hover:bg-slate-50/90 transition-colors cursor-pointer',
                                        selectedIds.includes(student.id) ? 'bg-emerald-50/60' : '',
                                    ]"
                                    @click="toggleSelectStudent(student.id)"
                                >
                                    <td class="py-3.5 px-3 text-center" @click.stop>
                                        <input
                                            type="checkbox"
                                            class="rounded border-slate-300 text-emerald-800 focus:ring-emerald-600 w-4 h-4 cursor-pointer"
                                            :checked="selectedIds.includes(student.id)"
                                            @change="toggleSelectStudent(student.id)"
                                        />
                                    </td>
                                    <td class="py-3.5 px-3 text-center text-xs font-medium text-slate-500">{{ index + 1 }}</td>
                                    <td class="py-3.5 px-4">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <Link
                                                v-if="student.nisn"
                                                :href="`/students/${student.nisn}`"
                                                @click.stop
                                                class="text-[13.5px] font-bold text-slate-900 hover:text-emerald-800 hover:underline"
                                            >
                                                {{ student.nama }}
                                            </Link>
                                            <span v-else class="text-[13.5px] font-bold text-slate-900">{{ student.nama }}</span>
                                            <span
                                                v-if="student.jk"
                                                :class="['px-1.5 py-0.2 rounded text-[10px] font-bold border', getGenderBadgeClass(student.jk)]"
                                                :title="getGenderLabel(student.jk)"
                                            >
                                                {{ student.jk }}
                                            </span>
                                            <span
                                                v-for="other in getOtherClassrooms(student, selectedClassroom.id)"
                                                :key="`other-${other.id}`"
                                                :class="[
                                                    'px-2 py-0.2 rounded-md text-[10px] font-bold border',
                                                    other.is_pesantren
                                                        ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                                        : 'bg-sky-50 text-sky-800 border-sky-200',
                                                ]"
                                                :title="`Juga terdaftar di ${other.unit}`"
                                            >
                                                {{ other.is_pesantren ? `PPTQ: ${other.name}` : `Kelas: ${other.name}` }}
                                            </span>
                                        </div>
                                        <div class="text-[11.5px] text-slate-500 font-mono mt-0.5">{{ student.nisn || 'NISN -' }}</div>
                                    </td>
                                    <td class="py-3.5 px-3 text-center font-mono text-xs text-slate-600">{{ student.nipd || '-' }}</td>
                                    <td class="py-3.5 px-3 text-center">
                                        <span
                                            v-if="student.angkatan"
                                            class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-slate-700 text-[11px] font-semibold"
                                        >
                                            {{ student.angkatan }}
                                        </span>
                                        <span v-else class="text-slate-400 text-xs">-</span>
                                    </td>
                                    <td class="py-3.5 px-3">
                                        <span
                                            v-if="student.program"
                                            :class="['inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border', getProgramBadgeClass(student.program)]"
                                        >
                                            {{ student.program }}
                                        </span>
                                        <span v-else class="text-slate-400 text-xs">-</span>
                                    </td>
                                    <td class="py-3.5 px-3">
                                        <span :class="['inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border', getClassroomStatusBadgeClass(student.student_status)]">
                                            {{ statusLabel(student.student_status) }}
                                        </span>
                                    </td>
                                </tr>
                                <tr v-if="classStudents.length === 0">
                                    <td colspan="7" class="py-12 text-center">
                                        <span class="material-symbols-outlined text-4xl text-slate-300 mb-2 block">group_off</span>
                                        <p class="text-sm font-bold text-slate-700">Belum ada anggota di kelas ini</p>
                                        <p class="text-xs text-slate-400 mt-1">Klik "Tambah Anggota" untuk memasukkan siswa.</p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Mobile Members List -->
                <div class="md:hidden pb-16 space-y-2.5">
                    <template v-if="classStudents.length > 0">
                        <div
                            v-for="student in classStudents"
                            :key="student.id"
                            @click="toggleSelectStudent(student.id)"
                            :class="[
                                'rounded-2xl border-[1.5px] p-3.5 shadow-xs flex items-center gap-3 transition-colors cursor-pointer',
                                selectedIds.includes(student.id)
                                    ? 'bg-emerald-50/70 border-emerald-400'
                                    : 'bg-white border-slate-300/85',
                            ]"
                        >
                            <input
                                type="checkbox"
                                :checked="selectedIds.includes(student.id)"
                                @click.stop
                                @change="toggleSelectStudent(student.id)"
                                class="w-4 h-4 rounded border-slate-300 text-emerald-800 focus:ring-emerald-600 shrink-0"
                            />
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="text-[13.5px] font-bold text-slate-900 truncate">{{ student.nama }}</span>
                                    <span
                                        v-if="student.jk"
                                        :class="['px-1.5 py-0.2 rounded text-[9.5px] font-bold border', getGenderBadgeClass(student.jk)]"
                                    >
                                        {{ student.jk }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-500 mt-0.5 flex items-center gap-2 flex-wrap">
                                    <span class="font-mono">{{ student.nisn || '-' }}</span>
                                    <span v-if="student.angkatan">• Angk. {{ student.angkatan }}</span>
                                    <span v-if="student.program">• {{ student.program }}</span>
                                </div>
                            </div>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-bold border shrink-0', getClassroomStatusBadgeClass(student.student_status)]">
                                {{ statusLabel(student.student_status) }}
                            </span>
                        </div>
                    </template>
                    <div v-else class="py-12 text-center bg-slate-50/60 rounded-2xl border border-dashed border-slate-200">
                        <span class="material-symbols-outlined text-4xl text-slate-300 mb-2 block">group_off</span>
                        <p class="text-sm font-bold text-slate-700">Belum ada anggota di kelas ini</p>
                    </div>
                </div>
            </template>
        </div>

        <!-- Modal Form Tambah / Edit Kelas / Halaqah -->
        <ClassroomFormModal
            :show="showClassFormModal"
            :editing="editingClassroom"
            :academic-year-id="selectedAcademicYearId"
            :academic-year-label="selectedTaName"
            :unit-configs="unitConfigs"
            :default-unit="activeUnitTab"
            :entity-label="entityLabel"
            :mentor-candidates="mentorCandidates"
            @close="showClassFormModal = false"
        />

        <!-- Modal Tambah Anggota Kelas / Halaqah -->
        <ClassroomAddStudentModal
            v-if="showAddStudentModal"
            :show="showAddStudentModal"
            :class-id="addTargetClassroom?.id || selectedClassId"
            :classroom-name="addTargetClassroom?.name || selectedClassroom?.name || ''"
            :classroom-unit="addTargetClassroom?.unit || selectedClassroom?.unit || ''"
            :entity-label="entityLabel"
            :academic-year-id="selectedAcademicYearId"
            :students="students"
            :programs="programs"
            @close="showAddStudentModal = false"
        />

        <!-- Modal Konfirmasi Hapus Kelas -->
        <Teleport to="body">
            <div
                v-if="deleteConfirmClassroom"
                class="fixed inset-0 z-[105] flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
                @click.self="deleteConfirmClassroom = null"
            >
                <div class="bg-white rounded-3xl max-w-sm w-full p-5 shadow-2xl border border-slate-200 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-rose-100 text-rose-700 flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[22px]">delete_forever</span>
                        </div>
                        <div>
                            <h3 class="text-base font-extrabold text-slate-900">Hapus Kelas {{ deleteConfirmClassroom.name }}?</h3>
                            <p class="text-xs text-slate-500 mt-1">
                                Kelas pada unit <strong>{{ deleteConfirmClassroom.unit }}</strong> akan dihapus permanen.
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            @click="deleteConfirmClassroom = null"
                            :disabled="isDeletingClassroom"
                            class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="executeDeleteClassroom"
                            :disabled="isDeletingClassroom"
                            class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs cursor-pointer disabled:opacity-50"
                        >
                            {{ isDeletingClassroom ? 'Menghapus...' : 'Ya, Hapus Kelas' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Konfirmasi Keluarkan Anggota -->
        <Teleport to="body">
            <div
                v-if="confirmRemoveMembersModal"
                class="fixed inset-0 z-[105] flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
                @click.self="confirmRemoveMembersModal = false"
            >
                <div class="bg-white rounded-3xl max-w-sm w-full p-5 shadow-2xl border border-slate-200 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-rose-100 text-rose-700 flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[22px]">person_remove</span>
                        </div>
                        <div>
                            <h3 class="text-base font-extrabold text-slate-900">Keluarkan {{ selectedIds.length }} Siswa?</h3>
                            <p class="text-xs text-slate-500 mt-1">
                                Siswa terpilih akan dikeluarkan dari kelas <strong>{{ selectedClassroom?.name }}</strong> pada Tahun Ajaran ini. Data induk siswa tidak ikut terhapus.
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            @click="confirmRemoveMembersModal = false"
                            :disabled="isDeletingMembers"
                            class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="executeRemoveSelected"
                            :disabled="isDeletingMembers"
                            class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs cursor-pointer disabled:opacity-50"
                        >
                            {{ isDeletingMembers ? 'Memproses...' : 'Ya, Keluarkan' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>

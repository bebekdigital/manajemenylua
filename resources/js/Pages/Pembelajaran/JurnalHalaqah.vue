<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PptqJournalModal from './PptqJournalModal.vue';
import { getGenderBadgeClass } from '@/Utils/studentBadges';
import { buildJuzChecklist, getEntrySurahSpans } from '@/Utils/quranSurahs';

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
    selectedMonth: {
        type: String,
        default: '',
    },
    todayMonth: {
        type: String,
        default: '',
    },
    activeAcademicYear: {
        type: Object,
        default: null,
    },
    students: {
        type: Array,
        default: () => [],
    },
    classrooms: {
        type: Array,
        default: () => [],
    },
    dailyJournals: {
        type: Array,
        default: () => [],
    },
    latestByStudent: {
        type: Object,
        default: () => ({}),
    },
    setoranByStudent: {
        type: Object,
        default: () => ({}),
    },
    stats30dByStudent: {
        type: Object,
        default: () => ({}),
    },
    monthlyRekapByStudent: {
        type: Object,
        default: () => ({}),
    },
    musyrifSuggestions: {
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
    () => [page.props.flash?.success, page.props.flash?.error],
    ([s, e]) => {
        if (s) showToast('success', s);
        else if (e) showToast('error', e);
    },
    { deep: true, immediate: true }
);

onUnmounted(() => {
    if (toastTimer) clearTimeout(toastTimer);
    if (toastInterval) clearInterval(toastInterval);
});

// UI State
const currentDate = ref(props.selectedDate);
const dateInputRef = ref(null);
const currentMonth = ref(props.selectedMonth || props.selectedDate.slice(0, 7));
const monthInputRef = ref(null);

function openDatePicker() {
    try {
        dateInputRef.value?.showPicker?.();
    } catch {
        dateInputRef.value?.focus?.();
    }
}

function openMonthPicker() {
    try {
        monthInputRef.value?.showPicker?.();
    } catch {
        monthInputRef.value?.focus?.();
    }
}

watch(
    () => props.selectedDate,
    (val) => {
        currentDate.value = val;
    }
);

watch(
    () => props.selectedMonth,
    (val) => {
        if (val) currentMonth.value = val;
    }
);

const activeUnitTab = ref('PPTQ');
const activeTab = ref('harian'); // 'harian' | 'rekap'
const searchQuery = ref('');
const classFilter = ref('');
const jenisFilter = ref('');
const statusSetorFilter = ref(''); // '' | 'sudah' | 'belum'
const showMobileFilters = ref(false);

const activeExtraFilterCount = computed(() => {
    let cnt = 0;
    if (statusSetorFilter.value) cnt++;
    if (jenisFilter.value) cnt++;
    return cnt;
});

watch(activeUnitTab, () => {
    classFilter.value = '';
});

// Modals
const showJournalModal = ref(false);
const editingJournal = ref(null);
const presetStudent = ref(null);
const deleteConfirmJournal = ref(null);
const isDeleting = ref(false);

// History modal per santri
const historyModalStudent = ref(null);
const historyEntries = ref([]);
const historyProgressEntries = ref([]);
const historyTab = ref('checklist'); // 'checklist' | 'log'
const historyJenisScope = ref('all'); // 'all' | 'Ziyadah'
const showEmptyJuz = ref(false);
const expandedJuzSet = ref(new Set([30]));
const isLoadingHistory = ref(false);

const scopedProgressEntries = computed(() => {
    if (historyJenisScope.value === 'Ziyadah') {
        return historyProgressEntries.value.filter((e) => e.jenis === 'Ziyadah');
    }
    return historyProgressEntries.value;
});

const historyChecklist = computed(() => buildJuzChecklist(scopedProgressEntries.value));

const visibleJuzList = computed(() => {
    const list = historyChecklist.value.juzList;
    if (showEmptyJuz.value) {
        return [...list].sort((a, b) => Number(b.hasProgress) - Number(a.hasProgress) || b.juz - a.juz);
    }
    const withProgress = list.filter((j) => j.hasProgress).sort((a, b) => b.juz - a.juz);
    return withProgress;
});

function toggleJuzExpand(juzNo) {
    const next = new Set(expandedJuzSet.value);
    if (next.has(juzNo)) next.delete(juzNo);
    else next.add(juzNo);
    expandedJuzSet.value = next;
}

function navigateDate(dateStr) {
    if (!dateStr) return;
    currentDate.value = dateStr;
    router.get(
        '/pembelajaran/jurnal-halaqah',
        { tanggal: dateStr, bulan: currentMonth.value },
        { preserveState: true, preserveScroll: true }
    );
}

function shiftDate(days) {
    const base = new Date(`${currentDate.value}T00:00:00`);
    base.setDate(base.getDate() + days);
    const yyyy = base.getFullYear();
    const mm = String(base.getMonth() + 1).padStart(2, '0');
    const dd = String(base.getDate()).padStart(2, '0');
    navigateDate(`${yyyy}-${mm}-${dd}`);
}

function navigateMonth(monthStr) {
    if (!monthStr) return;
    currentMonth.value = monthStr;
    router.get(
        '/pembelajaran/jurnal-halaqah',
        { tanggal: currentDate.value, bulan: monthStr },
        { preserveState: true, preserveScroll: true }
    );
}

function shiftMonth(months) {
    const [y, m] = (currentMonth.value || props.selectedDate.slice(0, 7)).split('-').map(Number);
    const base = new Date(y, (m || 1) - 1 + months, 1);
    const yyyy = base.getFullYear();
    const mm = String(base.getMonth() + 1).padStart(2, '0');
    navigateMonth(`${yyyy}-${mm}`);
}

const formattedSelectedDate = computed(() => {
    try {
        return new Date(`${currentDate.value}T00:00:00`).toLocaleDateString('id-ID', {
            weekday: 'long',
            day: '2-digit',
            month: 'long',
            year: 'numeric',
        });
    } catch {
        return currentDate.value;
    }
});

const formattedSelectedMonth = computed(() => {
    try {
        return new Date(`${currentMonth.value}-01T00:00:00`).toLocaleDateString('id-ID', {
            month: 'long',
            year: 'numeric',
        });
    } catch {
        return currentMonth.value;
    }
});

const selectedMonthEndDate = computed(() => {
    const parts = (currentMonth.value || '').split('-').map(Number);
    if (parts.length !== 2 || !parts[0] || !parts[1]) return '';
    const lastDay = new Date(parts[0], parts[1], 0).getDate();
    return `${parts[0]}-${String(parts[1]).padStart(2, '0')}-${String(lastDay).padStart(2, '0')}`;
});

const rekapTotalJuzByStudent = computed(() => {
    const endDate = selectedMonthEndDate.value;
    const result = {};

    Object.entries(props.setoranByStudent || {}).forEach(([sid, entries]) => {
        const scoped = (Array.isArray(entries) ? entries : []).filter(
            (e) => !endDate || !e.tanggal || e.tanggal <= endDate
        );
        if (scoped.length === 0) return;

        const checklist = buildJuzChecklist(scoped);
        const totalJuz = checklist.juzList.reduce((sum, juzItem) => {
            if (!juzItem.totalItems) return sum;
            if (juzItem.isJuzCompleted) return sum + 1;
            return sum + juzItem.completedCount / juzItem.totalItems;
        }, 0);

        const partialSurahs = checklist.juzList.reduce((sum, j) => sum + j.partialCount, 0);

        result[sid] = {
            totalJuz,
            completedSurahs: checklist.totalCompletedSurahs,
            completedJuzCount: checklist.completedJuzCount,
            partialSurahs,
        };
    });

    return result;
});

function formatTotalJuzLabel(stat) {
    if (!stat || (stat.totalJuz <= 0 && stat.partialSurahs <= 0)) return '-';
    if (stat.totalJuz <= 0) return '0 Juz';
    const rounded = Number(stat.totalJuz.toFixed(2));
    return `${rounded.toLocaleString('id-ID', { maximumFractionDigits: 2 })} Juz`;
}

// Map daily journals per student
const journalsByStudentId = computed(() => {
    const map = new Map();
    props.dailyJournals.forEach((j) => {
        const sid = Number(j.student_id);
        if (!map.has(sid)) map.set(sid, []);
        map.get(sid).push(j);
    });
    return map;
});

function getStudentDailyEntries(studentId) {
    return journalsByStudentId.value.get(Number(studentId)) || [];
}

function matchesUnitName(unitValue, tabId) {
    const u = (unitValue || '').toUpperCase();
    const target = (tabId || '').toUpperCase();
    if (!u || !target) return false;
    if (target === 'PPTQ') return u.includes('PPTQ');
    if (target === 'SDIT') return u.includes('SDIT') || u.includes('SD IT') || u === 'SD';
    if (target === 'SMPIT') return u.includes('SMPIT') || u.includes('SMP IT') || u === 'SMP';
    if (target === 'SMAIT') return u.includes('SMAIT') || u.includes('SMA IT') || u === 'SMA';
    return u.includes(target);
}

function matchesStudentUnit(s, tabId) {
    if (tabId === 'PPTQ') {
        const u = (s.unit || '').toUpperCase();
        const up = (s.unit_pesantren || '').toUpperCase();
        const cu = (s.classroom_unit || '').toUpperCase();
        const p = (s.program || '').toUpperCase();
        return (
            u.includes('PPTQ') ||
            up.includes('PPTQ') ||
            cu.includes('PPTQ') ||
            p.includes('BOARDING') ||
            p.includes('TAHFIDZ')
        );
    }
    return matchesUnitName(s.classroom_unit || s.unit, tabId);
}

const unitTabs = computed(() => [
    {
        id: 'PPTQ',
        label: 'PPTQ',
        icon: 'mosque',
        count: props.students.filter((s) => matchesStudentUnit(s, 'PPTQ')).length,
    },
]);

const unitStudents = computed(() => {
    return props.students.filter((s) => matchesStudentUnit(s, activeUnitTab.value));
});

const availableClassrooms = computed(() => {
    return [...props.classrooms]
        .filter((c) => activeUnitTab.value === 'PPTQ' || matchesUnitName(c.unit, activeUnitTab.value))
        .sort((a, b) => (a.grade - b.grade) || a.name.localeCompare(b.name, 'id', { numeric: true }));
});

function getStudentClassroomIds(student) {
    if (Array.isArray(student?.classroom_ids) && student.classroom_ids.length > 0) {
        return student.classroom_ids.map(Number);
    }
    return student?.classroom_id ? [Number(student.classroom_id)] : [];
}

function isStudentUnmapped(student) {
    return !student?.kelas && getStudentClassroomIds(student).length === 0;
}

function classroomStudentCount(classroomId) {
    const cid = Number(classroomId);
    return unitStudents.value.filter((s) => getStudentClassroomIds(s).includes(cid)).length;
}

const unmappedStudentCount = computed(() => {
    return unitStudents.value.filter((s) => isStudentUnmapped(s)).length;
});

const classFilteredStudents = computed(() => {
    if (!classFilter.value) return unitStudents.value;
    if (classFilter.value === 'unmapped') {
        return unitStudents.value.filter((s) => isStudentUnmapped(s));
    }
    const selectedClassroomId = Number(classFilter.value);
    return unitStudents.value.filter((s) => getStudentClassroomIds(s).includes(selectedClassroomId));
});

// KPI metrics for selectedDate (sesuai Kelas terpilih)
const dailyKpi = computed(() => {
    const scopeStudents = classFilteredStudents.value;
    const scopeIds = new Set(scopeStudents.map((s) => Number(s.id)));
    const totalStudents = scopeStudents.length;
    const submittedIds = new Set();
    const ziyadahIds = new Set();
    const tahsinIds = new Set();
    const murojaahIds = new Set();
    const tasmiIds = new Set();
    let tidakSetorCount = 0;

    props.dailyJournals.forEach((j) => {
        const sid = Number(j.student_id);
        if (!scopeIds.has(sid)) return;
        if (j.hadir) {
            submittedIds.add(sid);
            if (j.jenis === 'Tahsin') tahsinIds.add(sid);
            else if (j.jenis === 'Ziyadah') ziyadahIds.add(sid);
            else if (j.jenis === 'Murojaah') murojaahIds.add(sid);
            else if (j.jenis === "Tasmi'") tasmiIds.add(sid);
        } else {
            tidakSetorCount++;
        }
    });

    const submittedStudents = submittedIds.size;
    const pendingStudents = Math.max(0, totalStudents - submittedStudents);

    return {
        totalStudents,
        submittedStudents,
        pendingStudents,
        tahsinStudents: tahsinIds.size,
        ziyadahStudents: ziyadahIds.size,
        murojaahStudents: murojaahIds.size,
        tasmiStudents: tasmiIds.size,
        tidakSetorCount,
    };
});

// Filtered rows for Tab 1 (Capaian Harian per Santri)
const filteredDailyRoster = computed(() => {
    const q = searchQuery.value.toLowerCase().trim();

    return classFilteredStudents.value.filter((s) => {
        const entries = getStudentDailyEntries(s.id);
        const hasSetor = entries.some((e) => e.hadir);

        if (statusSetorFilter.value === 'sudah' && !hasSetor) return false;
        if (statusSetorFilter.value === 'belum' && hasSetor) return false;
        if (jenisFilter.value) {
            if (!entries.some((e) => e.hadir && e.jenis === jenisFilter.value)) return false;
        }

        if (q) {
            const matchStudent =
                (s.nama || '').toLowerCase().includes(q) ||
                (s.nisn || '').toLowerCase().includes(q) ||
                (s.kelas || '').toLowerCase().includes(q);
            const matchSurah = entries.some(
                (e) =>
                    (e.surah_mulai || '').toLowerCase().includes(q) ||
                    (e.surah_selesai || '').toLowerCase().includes(q)
            );
            if (!matchStudent && !matchSurah) return false;
        }

        return true;
    });
});

// Filtered rows for Tab 2 (Rekap & Riwayat Santri)
const filteredRekapRoster = computed(() => {
    const q = searchQuery.value.toLowerCase().trim();
    return classFilteredStudents.value.filter((s) => {
        if (q) {
            const latest = props.latestByStudent?.[s.id];
            const matchStudent =
                (s.nama || '').toLowerCase().includes(q) ||
                (s.nisn || '').toLowerCase().includes(q) ||
                (s.kelas || '').toLowerCase().includes(q);
            const matchLatest =
                (latest?.surah_mulai || '').toLowerCase().includes(q) ||
                (latest?.surah_selesai || '').toLowerCase().includes(q);
            if (!matchStudent && !matchLatest) return false;
        }
        return true;
    });
});

function openCreateForStudent(student = null) {
    editingJournal.value = null;
    presetStudent.value = student;
    showJournalModal.value = true;
}

function openEditJournal(entry) {
    editingJournal.value = entry;
    presetStudent.value = null;
    showJournalModal.value = true;
}

function executeDeleteJournal() {
    if (!deleteConfirmJournal.value || isDeleting.value) return;
    isDeleting.value = true;
    router.delete(`/pembelajaran/jurnal-halaqah/${deleteConfirmJournal.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            deleteConfirmJournal.value = null;
            isDeleting.value = false;
        },
        onFinish: () => {
            isDeleting.value = false;
        },
    });
}

async function openStudentHistory(student) {
    historyModalStudent.value = student;
    historyEntries.value = [];
    historyProgressEntries.value = [];
    historyTab.value = 'checklist';
    historyJenisScope.value = 'all';
    showEmptyJuz.value = false;
    isLoadingHistory.value = true;
    try {
        const res = await fetch(`/pembelajaran/jurnal-halaqah/student/${student.id}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (res.ok) {
            const data = await res.json();
            historyEntries.value = Array.isArray(data.entries) ? data.entries : [];
            historyProgressEntries.value = Array.isArray(data.progress_entries)
                ? data.progress_entries
                : historyEntries.value;

            const withProgress = buildJuzChecklist(historyProgressEntries.value)
                .juzList.filter((j) => j.hasProgress)
                .map((j) => j.juz);
            expandedJuzSet.value = new Set(withProgress.length > 0 ? withProgress : [30]);
        }
    } catch {
        historyEntries.value = [];
        historyProgressEntries.value = [];
    } finally {
        isLoadingHistory.value = false;
    }
}

function formatSurahRange(entry) {
    if (!entry?.hadir) return 'Tidak Setor';
    if (entry.jenis === 'Tahsin' && !entry.surah_mulai) return '';
    const s1 = entry.surah_mulai || '-';
    const s2 = entry.surah_selesai && entry.surah_selesai !== s1 ? entry.surah_selesai : '';
    const a1 = entry.ayat_mulai;
    const a2 = entry.ayat_selesai;

    if (s2) {
        const left = a1 ? `${s1} : ${a1}` : s1;
        const right = a2 ? `${s2} : ${a2}` : s2;
        return `${left} s.d. ${right}`;
    }

    if (a1 && a2) {
        return a1 === a2 ? `${s1} : ${a1}` : `${s1} : ${a1}–${a2}`;
    }
    if (a1) {
        return `${s1} (mulai ayat ${a1})`;
    }
    if (a2) {
        return `${s1} (s.d. ayat ${a2})`;
    }
    return s1;
}

function formatLatestText(latest) {
    if (!latest) return '';
    if (latest.jenis === 'Tahsin' && !latest.surah_mulai) return 'Tahsin';
    return formatSurahRange({ ...latest, hadir: true });
}

function getPredikatBadgeClass(predikat) {
    if (predikat === 'Mumtaz') return 'bg-emerald-100 text-emerald-900 border-emerald-300';
    if (predikat === 'Lancar') return 'bg-teal-50 text-teal-800 border-teal-200';
    if (predikat === 'Kurang Lancar') return 'bg-amber-50 text-amber-800 border-amber-200';
    if (predikat === 'Mengulang') return 'bg-orange-50 text-orange-800 border-orange-200';
    return 'bg-rose-50 text-rose-700 border-rose-200';
}

function getJenisBadgeClass(jenis) {
    if (jenis === 'Tahsin') return 'bg-indigo-50 text-indigo-800 border-indigo-200';
    if (jenis === 'Ziyadah') return 'bg-emerald-900 text-yellow-200 border-emerald-950';
    if (jenis === 'Murojaah') return 'bg-sky-50 text-sky-800 border-sky-200';
    return 'bg-purple-50 text-purple-800 border-purple-200';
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
        <Head title="Jurnal Halaqah - Capaian Hafalan Al-Qur'an" />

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
                <h2 class="text-base font-bold text-slate-900 tracking-tight truncate">Jurnal Halaqah</h2>
            </div>

            <!-- Page Header -->
            <div class="pt-6 sm:pt-7 md:pt-0">
                <h1 ref="mainTitleRef" class="text-2xl md:text-[26px] font-extrabold md:font-bold text-slate-900 tracking-tight leading-tight">
                    Jurnal Halaqah
                </h1>
                <p class="text-xs sm:text-[13.5px] text-slate-500 mt-1 font-medium">
                    Catat dan pantau capaian hafalan Al-Qur'an harian santri
                    <template v-if="activeAcademicYear">
                        • <strong class="text-slate-700">{{ activeAcademicYear.name }} ({{ activeAcademicYear.semester }})</strong>
                    </template>
                </p>
            </div>

            <!-- View Mode Tabs (Capaian Harian / Rekap & Riwayat) -->
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="bg-slate-100 p-1 rounded-full inline-flex items-center gap-0.5 overflow-x-auto no-scrollbar max-w-full border border-slate-200/90">
                    <button
                        type="button"
                        @click="activeTab = 'harian'"
                        :class="[
                            'inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full text-xs sm:text-[13px] transition-all cursor-pointer shrink-0',
                            activeTab === 'harian'
                                ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300'
                                : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent',
                        ]"
                    >
                        <span class="material-symbols-outlined text-[16px]">today</span>
                        <span>Capaian Harian</span>
                        <span
                            :class="[
                                'px-2 py-0.5 rounded-full text-[10.5px] leading-none font-bold',
                                activeTab === 'harian' ? 'bg-emerald-900 text-yellow-200' : 'bg-slate-200 text-slate-600',
                            ]"
                        >
                            {{ dailyKpi.submittedStudents }}/{{ dailyKpi.totalStudents }}
                        </span>
                    </button>

                    <button
                        type="button"
                        @click="activeTab = 'rekap'"
                        :class="[
                            'inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full text-xs sm:text-[13px] transition-all cursor-pointer shrink-0',
                            activeTab === 'rekap'
                                ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300'
                                : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent',
                        ]"
                    >
                        <span class="material-symbols-outlined text-[16px]">leaderboard</span>
                        <span>Rekap</span>
                    </button>
                </div>
            </div>

            <!-- Warning jika migrasi belum dijalankan -->
            <div v-if="!tableReady" class="p-5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-950 text-sm">
                <p class="font-bold">Tabel `pptq_hafalan_journals` belum tersedia di database.</p>
                <p class="text-xs mt-1 text-amber-800">Jalankan migrasi terlebih dahulu agar pencatatan hafalan aktif.</p>
            </div>

            <template v-else>
                <!-- Tanggal/Bulan (kiri di desktop, tengah di mobile) + Filter Kelas (samping kanan di desktop) -->
                <div class="flex flex-col md:flex-row md:items-center gap-3">
                    <!-- Toggle Tanggal (Capaian Harian) atau Nama Bulan (Rekap) -->
                    <div v-if="activeTab === 'harian'" class="flex flex-wrap items-center justify-center md:justify-start gap-2 shrink-0">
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
                                    aria-label="Pilih tanggal jurnal"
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

                    <div v-else class="flex flex-wrap items-center justify-center md:justify-start gap-2 shrink-0">
                        <div class="inline-flex items-center rounded-xl border border-slate-200 bg-slate-50 p-1 gap-1">
                            <button
                                type="button"
                                @click="shiftMonth(-1)"
                                class="w-8 h-8 rounded-lg bg-white hover:bg-emerald-50 border border-slate-200 text-slate-700 hover:text-emerald-900 flex items-center justify-center cursor-pointer transition-colors"
                                title="Bulan sebelumnya"
                                aria-label="Bulan sebelumnya"
                            >
                                <span class="material-symbols-outlined text-[18px]">chevron_left</span>
                            </button>

                            <div
                                @click="openMonthPicker"
                                class="relative px-3 h-8 rounded-lg text-xs font-extrabold text-slate-800 hover:bg-white transition-colors cursor-pointer whitespace-nowrap inline-flex items-center justify-center gap-1.5 capitalize"
                                title="Klik untuk memilih bulan lain"
                            >
                                <span class="material-symbols-outlined text-[16px] text-emerald-700">calendar_month</span>
                                <span>{{ formattedSelectedMonth }}</span>
                                <input
                                    ref="monthInputRef"
                                    v-model="currentMonth"
                                    type="month"
                                    @change="navigateMonth(currentMonth)"
                                    class="absolute inset-0 opacity-0 w-full h-full cursor-pointer"
                                    aria-label="Pilih bulan rekap"
                                />
                            </div>

                            <button
                                type="button"
                                @click="shiftMonth(1)"
                                class="w-8 h-8 rounded-lg bg-white hover:bg-emerald-50 border border-slate-200 text-slate-700 hover:text-emerald-900 flex items-center justify-center cursor-pointer transition-colors"
                                title="Bulan berikutnya"
                                aria-label="Bulan berikutnya"
                            >
                                <span class="material-symbols-outlined text-[18px]">chevron_right</span>
                            </button>
                        </div>

                        <button
                            v-if="todayMonth && currentMonth !== todayMonth"
                            type="button"
                            @click="navigateMonth(todayMonth)"
                            class="px-3 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-xs font-bold text-emerald-900 cursor-pointer transition-colors"
                        >
                            Bulan Ini
                        </button>
                    </div>

                    <!-- Filter Kelas Chip / Tab Kecil -->
                    <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mr-1">Kelas:</span>
                        <button
                            type="button"
                            @click="classFilter = ''"
                            :class="[
                                'inline-flex items-center px-3.5 py-1.5 rounded-full text-xs transition-all cursor-pointer border',
                                classFilter === ''
                                    ? 'bg-emerald-900 text-yellow-200 border-emerald-950 font-bold shadow-2xs'
                                    : 'bg-white hover:bg-slate-50 text-slate-700 border-slate-300 font-semibold',
                            ]"
                        >
                            <span>Semua Kelas</span>
                        </button>
                        <button
                            v-for="c in availableClassrooms"
                            :key="c.id"
                            type="button"
                            @click="classFilter = String(c.id)"
                            :class="[
                                'inline-flex items-center px-3.5 py-1.5 rounded-full text-xs transition-all cursor-pointer border',
                                classFilter === String(c.id)
                                    ? 'bg-emerald-900 text-yellow-200 border-emerald-950 font-bold shadow-2xs'
                                    : 'bg-white hover:bg-slate-50 text-slate-700 border-slate-300 font-semibold',
                            ]"
                        >
                            <span>{{ c.name }} ({{ classroomStudentCount(c.id) }})</span>
                        </button>
                        <button
                            v-if="unmappedStudentCount > 0"
                            type="button"
                            @click="classFilter = 'unmapped'"
                            :class="[
                                'inline-flex items-center px-3.5 py-1.5 rounded-full text-xs transition-all cursor-pointer border',
                                classFilter === 'unmapped'
                                    ? 'bg-emerald-900 text-yellow-200 border-emerald-950 font-bold shadow-2xs'
                                    : 'bg-white hover:bg-slate-50 text-slate-700 border-slate-300 font-semibold',
                            ]"
                        >
                            <span>Belum Dipetakan ({{ unmappedStudentCount }})</span>
                        </button>
                    </div>
                </div>

                <!-- Toolbar Filter -->
                <div class="space-y-2">
                    <div class="flex items-center gap-2">
                        <div class="relative flex-1 min-w-0">
                            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px] pointer-events-none">
                                search
                            </span>
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Cari santri, NISN, atau surah..."
                                class="w-full pl-9 pr-8 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-[13.5px] text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            />
                            <button
                                v-if="searchQuery"
                                type="button"
                                @click="searchQuery = ''"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 p-1 cursor-pointer"
                            >
                                <span class="material-symbols-outlined text-[16px]">close</span>
                            </button>
                        </div>

                        <!-- Tombol Icon Saringan Khusus Mobile (md:hidden) -->
                        <button
                            v-if="activeTab === 'harian'"
                            type="button"
                            @click="showMobileFilters = !showMobileFilters"
                            :class="[
                                'md:hidden relative w-10 h-10 rounded-xl border flex items-center justify-center shrink-0 cursor-pointer transition-colors',
                                showMobileFilters || activeExtraFilterCount > 0
                                    ? 'bg-emerald-50 border-emerald-500 text-emerald-900'
                                    : 'bg-white border-slate-300 text-slate-700',
                            ]"
                            title="Filter lainnya"
                            aria-label="Filter lainnya"
                        >
                            <span class="material-symbols-outlined text-[20px] block">tune</span>
                            <span
                                v-if="activeExtraFilterCount > 0"
                                class="absolute -top-1 -right-1 w-4 h-4 rounded-full bg-emerald-800 text-yellow-200 text-[9.5px] font-bold flex items-center justify-center"
                            >
                                {{ activeExtraFilterCount }}
                            </span>
                        </button>

                        <!-- Filter Tambahan Desktop (hidden md:flex) -->
                        <div v-if="activeTab === 'harian'" class="hidden md:flex items-center gap-2 shrink-0">
                            <select
                                v-model="statusSetorFilter"
                                class="py-2.5 pl-3 pr-8 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-600"
                            >
                                <option value="">Semua Status Hari Ini</option>
                                <option value="sudah">Sudah Setor</option>
                                <option value="belum">Belum Setor</option>
                            </select>

                            <select
                                v-model="jenisFilter"
                                class="py-2.5 pl-3 pr-8 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-600"
                            >
                                <option value="">Semua Jenis</option>
                                <option value="Tahsin">Tahsin</option>
                                <option value="Ziyadah">Ziyadah</option>
                                <option value="Murojaah">Murojaah</option>
                                <option value="Tasmi'">Tasmi'</option>
                            </select>
                        </div>
                    </div>

                    <!-- Panel Filter Lainnya untuk Mobile -->
                    <div
                        v-if="showMobileFilters && activeTab === 'harian'"
                        class="md:hidden p-3 rounded-2xl bg-slate-50 border border-slate-200 grid grid-cols-2 gap-2"
                    >
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                                Status Hari Ini
                            </label>
                            <select
                                v-model="statusSetorFilter"
                                class="w-full py-2 pl-2.5 pr-6 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-600"
                            >
                                <option value="">Semua Status</option>
                                <option value="sudah">Sudah Setor</option>
                                <option value="belum">Belum Setor</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                                Jenis Setoran
                            </label>
                            <select
                                v-model="jenisFilter"
                                class="w-full py-2 pl-2.5 pr-6 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-600"
                            >
                                <option value="">Semua Jenis</option>
                                <option value="Tahsin">Tahsin</option>
                                <option value="Ziyadah">Ziyadah</option>
                                <option value="Murojaah">Murojaah</option>
                                <option value="Tasmi'">Tasmi'</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Ringkasan Setoran Harian (Tab Panjang di atas Tabel / Kumpulan Card Siswa) -->
                <div
                    v-if="activeTab === 'harian'"
                    class="w-full rounded-2xl bg-emerald-50/80 border border-emerald-200 px-4 py-2.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs sm:text-[13px]"
                >
                    <span class="inline-flex items-center gap-1.5 font-extrabold text-emerald-950">
                        <span class="material-symbols-outlined text-[16px] text-emerald-700">task_alt</span>
                        <span>{{ dailyKpi.submittedStudents }}/{{ dailyKpi.totalStudents }} sudah setor</span>
                    </span>
                    <span class="text-emerald-300 font-bold">•</span>
                    <span class="font-bold text-slate-700">{{ dailyKpi.ziyadahStudents }} santri ziyadah</span>
                    <template v-if="dailyKpi.tahsinStudents > 0">
                        <span class="text-emerald-300 font-bold">•</span>
                        <span class="font-bold text-slate-700">{{ dailyKpi.tahsinStudents }} santri tahsin</span>
                    </template>
                    <span class="text-emerald-300 font-bold">•</span>
                    <span class="font-bold text-slate-700">{{ dailyKpi.murojaahStudents }} santri murojaah</span>
                    <template v-if="dailyKpi.tasmiStudents > 0">
                        <span class="text-emerald-300 font-bold">•</span>
                        <span class="font-bold text-slate-700">{{ dailyKpi.tasmiStudents }} santri tasmi'</span>
                    </template>
                </div>

                <!-- ============================================================ -->
                <!-- TAB 1: CAPAIAN HARIAN PER SANTRI                             -->
                <!-- ============================================================ -->
                <template v-if="activeTab === 'harian'">
                    <!-- Desktop Table (Style Jurnal KBM / Atur Mapel) -->
                    <div class="hidden md:block bg-white rounded-2xl border-[1.5px] border-slate-300/85 shadow-2xs overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                        <th class="py-3 pl-4 pr-2 w-12 text-center">No</th>
                                        <th class="py-3 px-4 w-px whitespace-nowrap">Santri</th>
                                        <th class="py-3 px-3 w-24 text-center">Kelas</th>
                                        <th class="py-3 px-4">Tahsin / Setoran Hafalan ({{ currentDate }})</th>
                                        <th class="py-3 px-3 w-48">Terakhir Tercatat</th>
                                        <th class="py-3 pl-3 pr-4 w-36 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-xs">
                                    <tr
                                        v-for="(student, idx) in filteredDailyRoster"
                                        :key="student.id"
                                        class="hover:bg-slate-50/90 transition-colors"
                                    >
                                        <td class="py-3.5 px-3 text-center font-medium text-slate-500">{{ idx + 1 }}</td>
                                        <td class="py-3.5 px-4 w-px whitespace-nowrap">
                                            <div class="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    @click="openStudentHistory(student)"
                                                    class="text-[13.5px] font-bold text-slate-900 hover:text-emerald-800 hover:underline text-left cursor-pointer"
                                                >
                                                    {{ student.nama }}
                                                </button>
                                                <span
                                                    v-if="student.jk"
                                                    :class="['px-1.5 py-0.2 rounded text-[10px] font-bold border shrink-0', getGenderBadgeClass(student.jk)]"
                                                >
                                                    {{ student.jk }}
                                                </span>
                                            </div>
                                            <div class="text-[11px] text-slate-400 font-mono mt-0.5">{{ student.nisn || '-' }}</div>
                                        </td>
                                        <td class="py-3.5 px-3 text-center">
                                            <span
                                                v-if="student.kelas"
                                                class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-slate-800 font-bold text-[11px]"
                                            >
                                                {{ student.kelas }}
                                            </span>
                                            <span
                                                v-else
                                                class="inline-flex px-2 py-0.5 rounded-md bg-amber-50 border border-amber-200 text-amber-800 font-semibold text-[10.5px] whitespace-nowrap"
                                            >
                                                Belum Dipetakan
                                            </span>
                                        </td>
                                        <td class="py-3.5 px-4">
                                            <div v-if="getStudentDailyEntries(student.id).length > 0" class="space-y-1.5">
                                                <div
                                                    v-for="entry in getStudentDailyEntries(student.id)"
                                                    :key="entry.id"
                                                    class="p-2.5 rounded-xl border flex items-start justify-between gap-2"
                                                    :class="entry.hadir ? 'bg-emerald-50/50 border-emerald-200' : 'bg-rose-50/50 border-rose-200'"
                                                >
                                                    <div class="min-w-0 space-y-1">
                                                        <!-- Baris 1: Jenis Sesi -->
                                                        <div class="flex items-center gap-1.5 flex-wrap">
                                                            <span
                                                                v-if="entry.hadir"
                                                                :class="['px-1.5 py-0.5 rounded border text-[10px] font-bold', getJenisBadgeClass(entry.jenis)]"
                                                            >
                                                                {{ entry.jenis }}
                                                            </span>
                                                            <span class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-[10px] font-bold text-slate-700">
                                                                {{ entry.sesi }}
                                                            </span>
                                                        </div>

                                                        <!-- Baris 2: Surah & Ayat -->
                                                        <p v-if="formatSurahRange(entry)" class="font-bold text-slate-900 text-[12.5px] leading-snug">
                                                            {{ formatSurahRange(entry) }}
                                                        </p>

                                                        <!-- Baris 3: Halaman • Juz -->
                                                        <div
                                                            v-if="entry.hadir && (entry.jumlah_halaman || entry.jumlah_baris || entry.juz)"
                                                            class="text-[11px] font-semibold text-emerald-800 flex flex-wrap items-center gap-x-1.5"
                                                        >
                                                            <span v-if="entry.jumlah_halaman">{{ entry.jumlah_halaman }} halaman</span>
                                                            <span v-if="entry.jumlah_halaman && (entry.jumlah_baris || entry.juz)" class="text-slate-400">•</span>
                                                            <span v-if="entry.jumlah_baris">{{ entry.jumlah_baris }} baris</span>
                                                            <span v-if="entry.jumlah_baris && entry.juz" class="text-slate-400">•</span>
                                                            <span v-if="entry.juz">Juz {{ entry.juz }}</span>
                                                        </div>

                                                        <!-- Baris 4: Predikat • Pembimbing -->
                                                        <div class="text-[11px] text-slate-600 flex flex-wrap items-center gap-x-1.5">
                                                            <span :class="['px-1.5 py-0.2 rounded border text-[10px] font-bold', getPredikatBadgeClass(entry.predikat)]">
                                                                {{ entry.predikat }}
                                                            </span>
                                                            <span v-if="entry.musyrif_name" class="text-slate-400">•</span>
                                                            <span v-if="entry.musyrif_name" class="font-medium text-slate-600">{{ entry.musyrif_name }}</span>
                                                        </div>

                                                        <p v-if="entry.catatan" class="text-[11px] italic text-slate-500 leading-snug">"{{ entry.catatan }}"</p>
                                                    </div>

                                                    <div class="flex items-center gap-1 shrink-0">
                                                        <button
                                                            type="button"
                                                            @click="openEditJournal(entry)"
                                                            class="p-1 rounded-lg bg-white hover:bg-slate-100 text-slate-600 border border-slate-200 cursor-pointer"
                                                            title="Edit capaian"
                                                        >
                                                            <span class="material-symbols-outlined text-[15px] block">edit</span>
                                                        </button>
                                                        <button
                                                            type="button"
                                                            @click="deleteConfirmJournal = entry"
                                                            class="p-1 rounded-lg bg-white hover:bg-rose-50 text-rose-600 border border-slate-200 cursor-pointer"
                                                            title="Hapus catatan"
                                                        >
                                                            <span class="material-symbols-outlined text-[15px] block">delete</span>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                            <span v-else class="text-slate-400 italic text-[11.5px]">Belum ada catatan pada tanggal ini</span>
                                        </td>
                                        <td class="py-3.5 px-3">
                                            <div v-if="latestByStudent[student.id]" class="text-[11px]">
                                                <div class="font-bold text-slate-800">
                                                    {{ formatLatestText(latestByStudent[student.id]) }}
                                                </div>
                                                <div class="text-slate-400">
                                                    {{ latestByStudent[student.id].tanggal_human }}
                                                    <template v-if="latestByStudent[student.id].juz"> • Juz {{ latestByStudent[student.id].juz }}</template>
                                                </div>
                                            </div>
                                            <span v-else class="text-slate-400 text-[11px]">Belum ada riwayat</span>
                                        </td>
                                        <td class="py-3.5 px-4 text-center">
                                            <div class="inline-flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    @click="openCreateForStudent(student)"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-[11px] font-bold cursor-pointer"
                                                    title="Catat capaian hafalan hari ini"
                                                >
                                                    <span class="material-symbols-outlined text-[15px]">add</span>
                                                    <span>Catat</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="openStudentHistory(student)"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-bold cursor-pointer"
                                                    title="Lihat riwayat hafalan santri"
                                                >
                                                    <span class="material-symbols-outlined text-[15px]">history</span>
                                                    <span>Riwayat</span>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>

                                    <tr v-if="filteredDailyRoster.length === 0">
                                        <td colspan="6" class="py-12 text-center text-slate-500">
                                            <span class="material-symbols-outlined text-4xl text-slate-300 mb-2 block">search_off</span>
                                            <p class="text-sm font-bold text-slate-700">Tidak ada data santri yang cocok</p>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Mobile Cards (md:hidden) -->
                    <div class="md:hidden pb-16 space-y-3">
                        <template v-if="filteredDailyRoster.length > 0">
                            <div
                                v-for="student in filteredDailyRoster"
                                :key="student.id"
                                class="bg-white rounded-2xl border-[1.5px] border-slate-300/85 p-3.5 shadow-xs space-y-2.5"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="text-sm font-extrabold text-slate-900 truncate">{{ student.nama }}</span>
                                            <span
                                                v-if="student.jk"
                                                :class="['px-1.5 py-0.2 rounded text-[9.5px] font-bold border', getGenderBadgeClass(student.jk)]"
                                            >
                                                {{ student.jk }}
                                            </span>
                                            <span v-if="student.kelas" class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[10px] font-bold text-slate-700">
                                                {{ student.kelas }}
                                            </span>
                                            <span v-else class="px-2 py-0.5 rounded-md bg-amber-50 border border-amber-200 text-[10px] font-semibold text-amber-800">
                                                Belum Dipetakan
                                            </span>
                                        </div>
                                        <p v-if="latestByStudent[student.id]" class="text-[11px] text-slate-900 font-medium mt-0.5">
                                            <span class="font-bold">Terakhir:</span> {{ formatLatestText(latestByStudent[student.id]) }} ({{ latestByStudent[student.id].tanggal_human }})
                                        </p>
                                    </div>

                                    <div class="flex items-center gap-1 shrink-0">
                                        <button
                                            type="button"
                                            @click="openStudentHistory(student)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-700 text-xs font-bold cursor-pointer"
                                            title="Riwayat"
                                        >
                                            <span class="material-symbols-outlined text-[15px]">history</span>
                                            <span>Riwayat</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="openCreateForStudent(student)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-emerald-900 text-yellow-200 text-xs font-bold cursor-pointer"
                                        >
                                            <span class="material-symbols-outlined text-[15px]">add</span>
                                            <span>Catat</span>
                                        </button>
                                    </div>
                                </div>

                                <div v-if="getStudentDailyEntries(student.id).length > 0" class="space-y-1.5 pt-2 border-t border-slate-100">
                                    <div
                                        v-for="entry in getStudentDailyEntries(student.id)"
                                        :key="entry.id"
                                        class="p-2.5 rounded-xl border flex items-start justify-between gap-2 text-xs"
                                        :class="entry.hadir ? 'bg-emerald-50/50 border-emerald-200' : 'bg-rose-50/50 border-rose-200'"
                                    >
                                        <div class="min-w-0 space-y-1">
                                            <!-- Baris 1: Jenis Sesi -->
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span
                                                    v-if="entry.hadir"
                                                    :class="['px-1.5 py-0.5 rounded border text-[10px] font-bold', getJenisBadgeClass(entry.jenis)]"
                                                >
                                                    {{ entry.jenis }}
                                                </span>
                                                <span class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-[10px] font-bold text-slate-700">
                                                    {{ entry.sesi }}
                                                </span>
                                            </div>

                                            <!-- Baris 2: Surah & Ayat -->
                                            <p v-if="formatSurahRange(entry)" class="font-bold text-slate-900 leading-snug">
                                                {{ formatSurahRange(entry) }}
                                            </p>

                                            <!-- Baris 3: Halaman • Juz -->
                                            <div
                                                v-if="entry.hadir && (entry.jumlah_halaman || entry.jumlah_baris || entry.juz)"
                                                class="text-[11px] font-semibold text-emerald-800 flex flex-wrap items-center gap-x-1.5"
                                            >
                                                <span v-if="entry.jumlah_halaman">{{ entry.jumlah_halaman }} halaman</span>
                                                <span v-if="entry.jumlah_halaman && (entry.jumlah_baris || entry.juz)" class="text-slate-400">•</span>
                                                <span v-if="entry.jumlah_baris">{{ entry.jumlah_baris }} baris</span>
                                                <span v-if="entry.jumlah_baris && entry.juz" class="text-slate-400">•</span>
                                                <span v-if="entry.juz">Juz {{ entry.juz }}</span>
                                            </div>

                                            <!-- Baris 4: Predikat • Pembimbing -->
                                            <div class="text-[11px] text-slate-600 flex flex-wrap items-center gap-x-1.5">
                                                <span :class="['px-1.5 py-0.2 rounded border text-[10px] font-bold', getPredikatBadgeClass(entry.predikat)]">
                                                    {{ entry.predikat }}
                                                </span>
                                                <span v-if="entry.musyrif_name" class="text-slate-400">•</span>
                                                <span v-if="entry.musyrif_name" class="font-medium text-slate-600">{{ entry.musyrif_name }}</span>
                                            </div>

                                            <p v-if="entry.catatan" class="text-[11px] text-slate-500 italic">"{{ entry.catatan }}"</p>
                                        </div>

                                        <div class="flex items-center gap-1 shrink-0">
                                            <button type="button" @click="openEditJournal(entry)" class="p-1 rounded-lg bg-white border border-slate-200 text-slate-600 cursor-pointer">
                                                <span class="material-symbols-outlined text-[15px] block">edit</span>
                                            </button>
                                            <button type="button" @click="deleteConfirmJournal = entry" class="p-1 rounded-lg bg-white border border-slate-200 text-rose-600 cursor-pointer">
                                                <span class="material-symbols-outlined text-[15px] block">delete</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div v-else class="pt-1.5 border-t border-slate-100 text-[11px] text-slate-400 italic">
                                    Belum ada setoran pada {{ currentDate }}
                                </div>
                            </div>
                        </template>
                        <div v-else class="py-10 text-center text-xs text-slate-400">
                            Tidak ada data santri yang cocok.
                        </div>
                    </div>
                </template>

                <!-- ============================================================ -->
                <!-- TAB 2: REKAP BULANAN                                         -->
                <!-- ============================================================ -->
                <template v-else>
                    <!-- Desktop Table (Style Jurnal KBM / Atur Mapel) -->
                    <div class="hidden md:block bg-white rounded-2xl border-[1.5px] border-slate-300/85 shadow-2xs overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                        <th class="py-3 pl-4 pr-2 w-12 text-center">No</th>
                                        <th class="py-3 px-4 w-px whitespace-nowrap">Santri</th>
                                        <th class="py-3 px-3 w-24 text-center">Kelas</th>
                                        <th class="py-3 px-4">Tahsin / Setoran Hafalan</th>
                                        <th class="py-3 px-3 text-center">Jumlah Halaman</th>
                                        <th class="py-3 px-3 text-center">Total Juz</th>
                                        <th class="py-3 px-3 text-center">Juziyah</th>
                                        <th class="py-3 pl-3 pr-4">Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-xs">
                                    <tr v-for="(student, idx) in filteredRekapRoster" :key="student.id" class="hover:bg-slate-50/90">
                                        <td class="py-3.5 px-3 text-center text-slate-500">{{ idx + 1 }}</td>
                                        <td class="py-3.5 px-4 w-px whitespace-nowrap">
                                            <div class="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    @click="openStudentHistory(student)"
                                                    class="text-[13px] font-bold text-slate-900 hover:text-emerald-800 hover:underline text-left cursor-pointer"
                                                >
                                                    {{ student.nama }}
                                                </button>
                                                <span
                                                    v-if="student.jk"
                                                    :class="['px-1.5 py-0.2 rounded text-[10px] font-bold border shrink-0', getGenderBadgeClass(student.jk)]"
                                                >
                                                    {{ student.jk }}
                                                </span>
                                            </div>
                                            <div class="text-[11px] text-slate-400 font-mono font-normal">{{ student.nisn || '-' }}</div>
                                        </td>
                                        <td class="py-3.5 px-3 text-center">
                                            <span v-if="student.kelas" class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 font-bold text-slate-700 whitespace-nowrap">
                                                {{ student.kelas }}
                                            </span>
                                            <span v-else class="inline-flex px-2 py-0.5 rounded-md bg-amber-50 border border-amber-200 text-amber-800 font-semibold text-[10.5px] whitespace-nowrap">
                                                Belum Dipetakan
                                            </span>
                                        </td>
                                        <td class="py-3.5 px-4">
                                            <div
                                                v-if="monthlyRekapByStudent[student.id]?.hafalan_summary || (monthlyRekapByStudent[student.id]?.tahsin_count || 0) > 0"
                                                class="space-y-1"
                                            >
                                                <div v-if="monthlyRekapByStudent[student.id]?.hafalan_summary" class="space-y-0.5">
                                                    <div class="font-bold text-slate-900">
                                                        {{ formatSurahRange({ hadir: true, ...monthlyRekapByStudent[student.id].hafalan_summary }) }}
                                                    </div>
                                                    <div class="text-[10.5px] font-semibold text-emerald-700">
                                                        {{ monthlyRekapByStudent[student.id].hafalan_count }}x setoran hafalan
                                                    </div>
                                                </div>
                                                <div v-if="(monthlyRekapByStudent[student.id]?.tahsin_count || 0) > 0" class="flex items-center gap-1.5">
                                                    <span class="px-1.5 py-0.5 rounded border text-[10px] font-bold bg-indigo-50 text-indigo-800 border-indigo-200">
                                                        Tahsin ({{ monthlyRekapByStudent[student.id].tahsin_count }}x)
                                                    </span>
                                                </div>
                                            </div>
                                            <span v-else class="text-slate-400">-</span>
                                        </td>
                                        <td class="py-3.5 px-3 text-center font-bold text-emerald-800 whitespace-nowrap">
                                            <template v-if="(monthlyRekapByStudent[student.id]?.jumlah_halaman || 0) > 0">
                                                {{ Number(monthlyRekapByStudent[student.id].jumlah_halaman).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }} halaman
                                            </template>
                                            <template v-else-if="(monthlyRekapByStudent[student.id]?.jumlah_baris || 0) > 0">
                                                {{ monthlyRekapByStudent[student.id].jumlah_baris }} baris
                                            </template>
                                            <span v-else class="text-slate-400 font-normal">-</span>
                                        </td>
                                        <td class="py-3.5 px-3 text-center whitespace-nowrap">
                                            <div class="font-bold text-slate-900">
                                                {{ formatTotalJuzLabel(rekapTotalJuzByStudent[student.id]) }}
                                            </div>
                                            <div
                                                v-if="rekapTotalJuzByStudent[student.id]?.completedSurahs > 0"
                                                class="text-[10.5px] text-slate-500 font-normal"
                                            >
                                                {{ rekapTotalJuzByStudent[student.id].completedSurahs }} surat selesai
                                            </div>
                                            <div
                                                v-else-if="rekapTotalJuzByStudent[student.id]?.partialSurahs > 0"
                                                class="text-[10.5px] text-amber-700 font-normal"
                                            >
                                                {{ rekapTotalJuzByStudent[student.id].partialSurahs }} surat berjalan
                                            </div>
                                        </td>
                                        <td class="py-3.5 px-3 text-center text-slate-400"></td>
                                        <td class="py-3.5 px-4 text-slate-500"></td>
                                    </tr>

                                    <tr v-if="filteredRekapRoster.length === 0">
                                        <td colspan="8" class="py-12 text-center text-slate-500">
                                            <span class="material-symbols-outlined text-4xl text-slate-300 mb-2 block">search_off</span>
                                            <p class="text-sm font-bold text-slate-700">Tidak ada data santri pada kelas atau pencarian ini</p>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Mobile Cards (md:hidden) -->
                    <div class="md:hidden pb-16 space-y-3">
                        <template v-if="filteredRekapRoster.length > 0">
                            <div
                                v-for="(student, idx) in filteredRekapRoster"
                                :key="`rekap-m-${student.id}`"
                                class="bg-white rounded-2xl border-[1.5px] border-slate-300/85 p-3.5 shadow-xs space-y-2.5"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="text-[11px] font-bold text-slate-400">#{{ idx + 1 }}</span>
                                            <button
                                                type="button"
                                                @click="openStudentHistory(student)"
                                                class="text-sm font-extrabold text-slate-900 hover:text-emerald-800 text-left cursor-pointer"
                                            >
                                                {{ student.nama }}
                                            </button>
                                            <span
                                                v-if="student.jk"
                                                :class="['px-1.5 py-0.2 rounded text-[9.5px] font-bold border shrink-0', getGenderBadgeClass(student.jk)]"
                                            >
                                                {{ student.jk }}
                                            </span>
                                            <span v-if="student.kelas" class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[10px] font-bold text-slate-700">
                                                {{ student.kelas }}
                                            </span>
                                            <span v-else class="px-2 py-0.5 rounded-md bg-amber-50 border border-amber-200 text-[10px] font-semibold text-amber-800">
                                                Belum Dipetakan
                                            </span>
                                        </div>
                                        <p v-if="student.nisn" class="text-[10.5px] text-slate-500 font-mono mt-0.5">{{ student.nisn }}</p>
                                    </div>

                                    <button
                                        type="button"
                                        @click="openStudentHistory(student)"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-700 text-xs font-bold cursor-pointer shrink-0"
                                        title="Lihat riwayat hafalan"
                                    >
                                        <span class="material-symbols-outlined text-[15px]">history</span>
                                        <span>Riwayat</span>
                                    </button>
                                </div>

                                <!-- Tahsin / Setoran Hafalan -->
                                <div class="p-2.5 rounded-xl bg-slate-50/90 border border-slate-200/80 space-y-1">
                                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                        Tahsin / Setoran Hafalan
                                    </div>
                                    <div
                                        v-if="monthlyRekapByStudent[student.id]?.hafalan_summary || (monthlyRekapByStudent[student.id]?.tahsin_count || 0) > 0"
                                        class="space-y-1 text-xs"
                                    >
                                        <div v-if="monthlyRekapByStudent[student.id]?.hafalan_summary" class="space-y-0.5">
                                            <p class="font-bold text-slate-900 leading-snug">
                                                {{ formatSurahRange({ hadir: true, ...monthlyRekapByStudent[student.id].hafalan_summary }) }}
                                            </p>
                                            <p class="text-[11px] font-semibold text-emerald-700">
                                                {{ monthlyRekapByStudent[student.id].hafalan_count }}x setoran hafalan
                                            </p>
                                        </div>
                                        <div v-if="(monthlyRekapByStudent[student.id]?.tahsin_count || 0) > 0">
                                            <span class="inline-flex px-1.5 py-0.5 rounded border text-[10px] font-bold bg-indigo-50 text-indigo-800 border-indigo-200">
                                                Tahsin ({{ monthlyRekapByStudent[student.id].tahsin_count }}x)
                                            </span>
                                        </div>
                                    </div>
                                    <p v-else class="text-xs text-slate-400 italic">Belum ada setoran pada bulan ini</p>
                                </div>

                                <!-- Ringkasan Halaman, Total Juz, Juziyah, Keterangan -->
                                <div class="grid grid-cols-2 gap-2 text-xs">
                                    <div class="px-2.5 py-2 rounded-xl bg-emerald-50/60 border border-emerald-200/80">
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-800/80">
                                            Jumlah Halaman
                                        </div>
                                        <div class="font-extrabold text-emerald-950 mt-0.5">
                                            <template v-if="(monthlyRekapByStudent[student.id]?.jumlah_halaman || 0) > 0">
                                                {{ Number(monthlyRekapByStudent[student.id].jumlah_halaman).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }} halaman
                                            </template>
                                            <template v-else-if="(monthlyRekapByStudent[student.id]?.jumlah_baris || 0) > 0">
                                                {{ monthlyRekapByStudent[student.id].jumlah_baris }} baris
                                            </template>
                                            <span v-else class="text-slate-400 font-semibold">-</span>
                                        </div>
                                    </div>

                                    <div class="px-2.5 py-2 rounded-xl bg-slate-50 border border-slate-200/80">
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                            Total Juz
                                        </div>
                                        <div class="font-extrabold text-slate-900 mt-0.5">
                                            {{ formatTotalJuzLabel(rekapTotalJuzByStudent[student.id]) }}
                                        </div>
                                        <div
                                            v-if="rekapTotalJuzByStudent[student.id]?.completedSurahs > 0"
                                            class="text-[10px] text-slate-600"
                                        >
                                            {{ rekapTotalJuzByStudent[student.id].completedSurahs }} surat selesai
                                        </div>
                                        <div
                                            v-else-if="rekapTotalJuzByStudent[student.id]?.partialSurahs > 0"
                                            class="text-[10px] text-amber-700"
                                        >
                                            {{ rekapTotalJuzByStudent[student.id].partialSurahs }} surat berjalan
                                        </div>
                                    </div>

                                    <div class="px-2.5 py-1.5 rounded-xl bg-white border border-slate-200/80">
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Juziyah</div>
                                        <div class="text-[11px] text-slate-400 min-h-[16px]"></div>
                                    </div>

                                    <div class="px-2.5 py-1.5 rounded-xl bg-white border border-slate-200/80">
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Keterangan</div>
                                        <div class="text-[11px] text-slate-400 min-h-[16px]"></div>
                                    </div>
                                </div>
                            </div>
                        </template>
                        <div v-else class="py-10 text-center text-xs text-slate-400">
                            Tidak ada data santri pada kelas atau pencarian ini.
                        </div>
                    </div>
                </template>
            </template>
        </div>

        <!-- Modal Input / Edit Jurnal -->
        <PptqJournalModal
            :show="showJournalModal"
            :editing="editingJournal"
            :preset-student="presetStudent"
            :selected-date="currentDate"
            :students="classFilteredStudents"
            :latest-by-student="latestByStudent"
            :setoran-by-student="setoranByStudent"
            :musyrif-suggestions="musyrifSuggestions"
            @close="showJournalModal = false"
        />

        <!-- Modal Riwayat Santri -->
        <Teleport to="body">
            <div
                v-if="historyModalStudent"
                class="fixed inset-0 z-[105] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/50 backdrop-blur-xs"
                @click.self="historyModalStudent = null"
            >
                <div class="w-full sm:max-w-3xl bg-white rounded-t-3xl sm:rounded-3xl max-h-[90vh] flex flex-col shadow-2xl border border-slate-200 overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-100 bg-slate-50/80 flex items-center justify-between gap-3 shrink-0">
                        <div class="min-w-0">
                            <h3 class="text-base font-extrabold text-slate-900 truncate">
                                Riwayat Hafalan — {{ historyModalStudent.nama }}
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                {{ historyModalStudent.kelas ? `Kelas ${historyModalStudent.kelas} • ` : '' }}
                                <span v-if="isLoadingHistory" class="inline-flex items-center gap-1 text-emerald-700 font-semibold">
                                    <span class="material-symbols-outlined text-[14px] animate-spin">progress_activity</span>
                                    <span>Memuat data surat...</span>
                                </span>
                                <template v-else>
                                    <strong class="text-emerald-800">{{ historyChecklist.totalCompletedSurahs }}/114 surah</strong> selesai disetor
                                </template>
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="historyModalStudent = null"
                            class="w-8 h-8 rounded-full hover:bg-slate-200/70 text-slate-500 flex items-center justify-center cursor-pointer shrink-0"
                        >
                            <span class="material-symbols-outlined text-[20px]">close</span>
                        </button>
                    </div>

                    <!-- Switcher Tab Checklist Juz vs Log Setoran -->
                    <div class="px-5 py-2.5 border-b border-slate-100 bg-white flex flex-wrap items-center justify-between gap-2 shrink-0">
                        <div class="bg-slate-100 p-0.5 rounded-full inline-flex items-center gap-0.5 border border-slate-200">
                            <button
                                type="button"
                                @click="historyTab = 'checklist'"
                                :class="[
                                    'inline-flex items-center gap-1.5 px-3.5 py-1 rounded-full text-xs transition-all cursor-pointer',
                                    historyTab === 'checklist'
                                        ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300 shadow-2xs'
                                        : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent',
                                ]"
                            >
                                <span class="material-symbols-outlined text-[15px]">checklist</span>
                                <span>Checklist Surat per Juz</span>
                                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold bg-emerald-900 text-yellow-200">
                                    {{ isLoadingHistory ? '...' : historyChecklist.totalCompletedSurahs }}
                                </span>
                            </button>
                            <button
                                type="button"
                                @click="historyTab = 'log'"
                                :class="[
                                    'inline-flex items-center gap-1.5 px-3.5 py-1 rounded-full text-xs transition-all cursor-pointer',
                                    historyTab === 'log'
                                        ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300 shadow-2xs'
                                        : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent',
                                ]"
                            >
                                <span class="material-symbols-outlined text-[15px]">history</span>
                                <span>Log Setoran ({{ isLoadingHistory ? '...' : historyEntries.length }})</span>
                            </button>
                        </div>

                        <div v-if="historyTab === 'checklist'" class="flex items-center gap-1.5">
                            <select
                                v-model="historyJenisScope"
                                class="py-1 pl-2.5 pr-6 rounded-lg border border-slate-200 bg-slate-50 text-[11px] font-bold text-slate-700 focus:outline-none"
                            >
                                <option value="all">Semua Jenis Setoran</option>
                                <option value="Ziyadah">Ziyadah Saja</option>
                            </select>
                            <button
                                type="button"
                                @click="showEmptyJuz = !showEmptyJuz"
                                class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-[11px] font-bold text-slate-600 cursor-pointer"
                            >
                                {{ showEmptyJuz ? 'Hanya Juz Terisi' : 'Lihat 30 Juz' }}
                            </button>
                        </div>
                    </div>

                    <div class="p-5 overflow-y-auto space-y-3">
                        <div v-if="isLoadingHistory" class="py-8 space-y-3">
                            <div class="flex flex-col items-center justify-center gap-2 text-center">
                                <div class="w-10 h-10 rounded-full bg-emerald-50 border border-emerald-200 flex items-center justify-center text-emerald-700">
                                    <span class="material-symbols-outlined text-[22px] animate-spin">progress_activity</span>
                                </div>
                                <div>
                                    <p class="text-xs sm:text-sm font-bold text-slate-700">Sedang memuat riwayat hafalan &amp; daftar surat...</p>
                                    <p class="text-[11px] text-slate-400 mt-0.5">Mohon tunggu sebentar</p>
                                </div>
                            </div>
                            <div class="space-y-2 animate-pulse pt-2">
                                <div v-for="n in 3" :key="`hist-skel-${n}`" class="h-14 rounded-2xl bg-slate-100 border border-slate-200/80"></div>
                            </div>
                        </div>

                        <!-- Tab 1: Checklist Surat per Juz -->
                        <template v-else-if="historyTab === 'checklist'">
                            <div v-if="visibleJuzList.length > 0" class="space-y-2.5">
                                <div
                                    v-for="juzItem in visibleJuzList"
                                    :key="`juz-${juzItem.juz}`"
                                    class="rounded-2xl border overflow-hidden"
                                    :class="juzItem.isJuzCompleted ? 'border-emerald-300 bg-emerald-50/40' : 'border-slate-200 bg-white'"
                                >
                                    <button
                                        type="button"
                                        @click="toggleJuzExpand(juzItem.juz)"
                                        class="w-full px-4 py-2.5 flex items-center justify-between gap-3 hover:bg-slate-50/80 transition-colors cursor-pointer text-left"
                                    >
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <span
                                                :class="[
                                                    'px-2.5 py-0.5 rounded-full text-xs font-extrabold border',
                                                    juzItem.isJuzCompleted
                                                        ? 'bg-emerald-900 text-yellow-200 border-emerald-950'
                                                        : juzItem.hasProgress
                                                            ? 'bg-emerald-100 text-emerald-900 border-emerald-300'
                                                            : 'bg-slate-100 text-slate-600 border-slate-200',
                                                ]"
                                            >
                                                Juz {{ juzItem.juz }}
                                            </span>
                                            <span class="text-xs font-bold text-slate-700">
                                                {{ juzItem.completedCount }}/{{ juzItem.totalItems }} surat selesai
                                            </span>
                                            <span
                                                v-if="juzItem.partialCount > 0"
                                                class="text-[10.5px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 px-1.5 py-0.2 rounded"
                                            >
                                                +{{ juzItem.partialCount }} berjalan
                                            </span>
                                        </div>
                                        <span class="material-symbols-outlined text-[18px] text-slate-400">
                                            {{ expandedJuzSet.has(juzItem.juz) ? 'expand_less' : 'expand_more' }}
                                        </span>
                                    </button>

                                    <div
                                        v-if="expandedJuzSet.has(juzItem.juz)"
                                        class="px-4 pb-3.5 pt-2 border-t border-slate-100 flex flex-wrap gap-1.5 bg-white/80"
                                    >
                                        <div
                                            v-for="item in juzItem.items"
                                            :key="`j-${juzItem.juz}-s-${item.no}`"
                                            :class="[
                                                'inline-flex items-center gap-1 px-2.5 py-1 rounded-xl border text-[11.5px] font-semibold',
                                                item.status === 'completed'
                                                    ? 'bg-emerald-50 border-emerald-300 text-emerald-950'
                                                    : item.status === 'partial'
                                                        ? 'bg-amber-50 border-amber-300 text-amber-900'
                                                        : 'bg-slate-50 border-slate-200 text-slate-400',
                                            ]"
                                            :title="
                                                item.status === 'completed'
                                                    ? `${item.name} selesai disetor`
                                                    : item.status === 'partial'
                                                        ? `${item.name}: ${item.covered}/${item.needed} ayat`
                                                        : `${item.name}: belum disetor`
                                            "
                                        >
                                            <span
                                                v-if="item.status === 'completed'"
                                                class="material-symbols-outlined text-[14px] text-emerald-700"
                                            >
                                                check_circle
                                            </span>
                                            <span
                                                v-else-if="item.status === 'partial'"
                                                class="material-symbols-outlined text-[14px] text-amber-600"
                                            >
                                                pending
                                            </span>
                                            <span
                                                v-else
                                                class="material-symbols-outlined text-[14px] text-slate-300"
                                            >
                                                radio_button_unchecked
                                            </span>
                                            <span>{{ item.no }}. {{ item.name }}</span>
                                            <span v-if="item.isSplitSurah" class="text-[10px] opacity-75">
                                                ({{ item.reqStart }}–{{ item.reqEnd }})
                                            </span>
                                            <span v-else-if="item.status === 'partial'" class="text-[10px] text-amber-700 font-bold">
                                                ({{ item.covered }}/{{ item.needed }})
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div v-else class="py-10 text-center space-y-2">
                                <p class="text-xs text-slate-400">Belum ada surat yang tercatat disetor.</p>
                                <button
                                    type="button"
                                    @click="showEmptyJuz = true"
                                    class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer"
                                >
                                    Tampilkan Semua 30 Juz
                                </button>
                            </div>
                        </template>

                        <!-- Tab 2: Log Setoran -->
                        <template v-else>
                            <div v-if="historyEntries.length > 0" class="space-y-2">
                                <div
                                    v-for="entry in historyEntries"
                                    :key="entry.id"
                                    class="p-3 rounded-2xl border flex items-start justify-between gap-3 text-xs"
                                    :class="entry.hadir ? 'bg-white border-slate-200' : 'bg-rose-50/50 border-rose-200'"
                                >
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="font-bold text-slate-500">{{ entry.tanggal_human }}</span>
                                            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-[10px] font-bold text-slate-700">{{ entry.sesi }}</span>
                                            <span
                                                v-if="entry.hadir"
                                                :class="['px-1.5 py-0.5 rounded border text-[10px] font-bold', getJenisBadgeClass(entry.jenis)]"
                                            >
                                                {{ entry.jenis }}
                                            </span>
                                            <span :class="['px-1.5 py-0.5 rounded border text-[10px] font-bold', getPredikatBadgeClass(entry.predikat)]">
                                                {{ entry.predikat }}
                                            </span>
                                        </div>
                                        <p class="font-extrabold text-slate-900 mt-1">
                                            {{ formatSurahRange(entry) }}
                                            <span v-if="entry.hadir && entry.juz" class="font-semibold text-emerald-800"> • Juz {{ entry.juz }}</span>
                                        </p>
                                        <div
                                            v-if="entry.hadir && getEntrySurahSpans(entry).filter((sp) => sp.isComplete).length > 0"
                                            class="flex flex-wrap items-center gap-1 mt-1"
                                        >
                                            <span
                                                v-for="sp in getEntrySurahSpans(entry).filter((sp) => sp.isComplete)"
                                                :key="`log-${entry.id}-s-${sp.surah.no}`"
                                                class="inline-flex items-center gap-0.5 px-1.5 py-0.2 rounded bg-emerald-50 border border-emerald-200 text-[10px] font-bold text-emerald-800"
                                            >
                                                <span class="material-symbols-outlined text-[12px]">check</span>
                                                {{ sp.surah.name }}
                                            </span>
                                        </div>
                                        <p v-if="entry.musyrif_name || entry.catatan" class="text-[11px] text-slate-500 mt-0.5">
                                            <span v-if="entry.musyrif_name">{{ entry.musyrif_name }}</span>
                                            <span v-if="entry.musyrif_name && entry.catatan"> • </span>
                                            <span v-if="entry.catatan" class="italic">"{{ entry.catatan }}"</span>
                                        </p>
                                    </div>
                                </div>
                            </div>
                            <div v-else class="py-10 text-center text-xs text-slate-400">
                                Belum ada riwayat capaian hafalan untuk santri ini.
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Konfirmasi Hapus Jurnal -->
        <Teleport to="body">
            <div
                v-if="deleteConfirmJournal"
                class="fixed inset-0 z-[110] flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
                @click.self="deleteConfirmJournal = null"
            >
                <div class="bg-white rounded-3xl max-w-sm w-full p-5 shadow-2xl border border-slate-200 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-rose-100 text-rose-700 flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[22px]">delete_forever</span>
                        </div>
                        <div>
                            <h3 class="text-base font-extrabold text-slate-900">Hapus Catatan Hafalan?</h3>
                            <p class="text-xs text-slate-500 mt-1">
                                Catatan {{ deleteConfirmJournal.student_name }} pada {{ deleteConfirmJournal.tanggal_human }} akan dihapus permanen.
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            @click="deleteConfirmJournal = null"
                            :disabled="isDeleting"
                            class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="executeDeleteJournal"
                            :disabled="isDeleting"
                            class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                        >
                            {{ isDeleting ? 'Menghapus...' : 'Ya, Hapus' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import CompetitionFormModal from './CompetitionFormModal.vue';
import CompetitionParticipantModal from './CompetitionParticipantModal.vue';
import { getGenderBadgeClass } from '@/Utils/studentBadges';

defineOptions({
    layout: AppLayout,
});

const props = defineProps({
    tableReady: {
        type: Boolean,
        default: true,
    },
    competitions: {
        type: Array,
        default: () => [],
    },
    students: {
        type: Array,
        default: () => [],
    },
    employees: {
        type: Array,
        default: () => [],
    },
    availableUnits: {
        type: Array,
        default: () => [],
    },
    kategoriOptions: {
        type: Array,
        default: () => ['Akademik', 'Tahfidz dan Agama', 'Seni', 'Olahraga'],
    },
    tingkatOptions: {
        type: Array,
        default: () => ['Sekolah', 'Kecamatan', 'Kabupaten/Kota', 'Karesidenan', 'Provinsi', 'Nasional', 'Internasional'],
    },
    academicYears: {
        type: Array,
        default: () => [],
    },
    selectedAcademicYearId: {
        type: [Number, String],
        default: 'all',
    },
    activeAcademicYear: {
        type: Object,
        default: null,
    },
});

const page = usePage();

// ============================================================
// Toast Notification (Konsisten dengan Submenu Lain)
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

// ============================================================
// Sticky Mobile Title Observer
// ============================================================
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
    if (toastTimer) clearTimeout(toastTimer);
    if (toastInterval) clearInterval(toastInterval);
});

// ============================================================
// State & Filters
// ============================================================
const viewMode = ref('list'); // 'list' | 'detail'
const selectedCompetitionId = ref(null);
const activeUnitTab = ref('all');
const searchQuery = ref('');
const kategoriFilter = ref('');
const jenisFilter = ref(''); // '' | 'berjenjang' | 'tidak'
const tingkatFilter = ref('');
const showMobileFilters = ref(false);
const yearFilter = ref(String(props.selectedAcademicYearId ?? 'all'));

watch(
    () => props.selectedAcademicYearId,
    (val) => {
        yearFilter.value = String(val ?? 'all');
    }
);

function handleAcademicYearChange() {
    router.get(
        '/kesiswaan/prestasi-siswa',
        { academic_year_id: yearFilter.value },
        { preserveState: true, preserveScroll: true }
    );
}

// Modals
const showCompetitionModal = ref(false);
const editingCompetition = ref(null);
const deleteConfirmCompetition = ref(null);
const isDeletingCompetition = ref(false);

const showParticipantModal = ref(false);
const editingParticipant = ref(null);
const deleteConfirmParticipant = ref(null);
const isDeletingParticipant = ref(false);
const participantStatusTab = ref('all'); // 'all' | 'winner' | 'participant'
const participantSearch = ref('');

function getShortUnitLabel(unitName) {
    const raw = String(unitName || '').trim();
    const upper = raw.toUpperCase();
    if (!raw) return '-';
    if (upper.includes('SDIT') || upper.includes('SD IT') || upper === 'SD') return 'SDIT';
    if (upper.includes('SMPIT') || upper.includes('SMP IT') || upper === 'SMP') return 'SMPIT';
    if (upper.includes('SMAIT') || upper.includes('SMA IT') || upper === 'SMA') return 'SMAIT';
    if (upper.includes('PPTQ') || upper.includes('PESANTREN') || upper.includes('PONDOK')) return 'PPTQ';
    return raw;
}

const unitTabs = computed(() => {
    const canonical = ['SDIT', 'SMPIT', 'SMAIT', 'PPTQ'];
    const presentSet = new Set();

    props.availableUnits.forEach((u) => presentSet.add(getShortUnitLabel(u)));
    props.competitions.forEach((c) => presentSet.add(getShortUnitLabel(c.unit)));

    const tabs = [
        { id: 'all', label: 'Semua', count: props.competitions.length },
    ];

    canonical.forEach((key) => {
        if (presentSet.has(key)) {
            tabs.push({
                id: key,
                label: key,
                count: props.competitions.filter((c) => getShortUnitLabel(c.unit) === key).length,
            });
            presentSet.delete(key);
        }
    });

    Array.from(presentSet).sort().forEach((extra) => {
        if (extra === '-') return;
        tabs.push({
            id: extra,
            label: extra,
            count: props.competitions.filter((c) => getShortUnitLabel(c.unit) === extra).length,
        });
    });

    return tabs;
});

const activeExtraFilterCount = computed(() => {
    let cnt = 0;
    if (kategoriFilter.value) cnt++;
    if (jenisFilter.value) cnt++;
    if (tingkatFilter.value) cnt++;
    return cnt;
});

const filteredCompetitions = computed(() => {
    const q = searchQuery.value.toLowerCase().trim();
    return props.competitions.filter((c) => {
        if (activeUnitTab.value !== 'all' && getShortUnitLabel(c.unit) !== activeUnitTab.value) {
            return false;
        }
        if (kategoriFilter.value && c.kategori !== kategoriFilter.value) {
            return false;
        }
        if (jenisFilter.value === 'berjenjang' && !c.is_berjenjang) {
            return false;
        }
        if (jenisFilter.value === 'tidak' && c.is_berjenjang) {
            return false;
        }
        if (tingkatFilter.value && c.tingkat !== tingkatFilter.value) {
            return false;
        }
        if (q) {
            const matchMeta =
                (c.nama_lomba || '').toLowerCase().includes(q) ||
                (c.mata_lomba || '').toLowerCase().includes(q) ||
                (c.penyelenggara || '').toLowerCase().includes(q) ||
                (c.pembina_name || '').toLowerCase().includes(q) ||
                (c.unit || '').toLowerCase().includes(q) ||
                (c.tingkat || '').toLowerCase().includes(q) ||
                (c.kategori || '').toLowerCase().includes(q) ||
                (c.lokasi || '').toLowerCase().includes(q);
            const matchParticipant = (c.participants || []).some(
                (p) =>
                    (p.student_name || '').toLowerCase().includes(q) ||
                    (p.cabang_lomba || '').toLowerCase().includes(q) ||
                    (p.peringkat || '').toLowerCase().includes(q)
            );
            if (!matchMeta && !matchParticipant) return false;
        }
        return true;
    });
});

const summaryStats = computed(() => {
    const list = filteredCompetitions.value;
    const totalLomba = list.length;
    const totalPeserta = list.reduce((sum, c) => sum + (c.participants_count || 0), 0);
    const totalPemenang = list.reduce((sum, c) => sum + (c.winners_count || 0), 0);
    return { totalLomba, totalPeserta, totalPemenang };
});

const selectedCompetition = computed(() => {
    if (!selectedCompetitionId.value) return null;
    return props.competitions.find((c) => Number(c.id) === Number(selectedCompetitionId.value)) || null;
});

watch(selectedCompetition, (val) => {
    if (viewMode.value === 'detail' && !val) {
        viewMode.value = 'list';
    }
});

const detailParticipants = computed(() => {
    const list = selectedCompetition.value?.participants || [];
    const q = participantSearch.value.toLowerCase().trim();

    return list.filter((p) => {
        if (participantStatusTab.value === 'winner' && !p.is_winner) return false;
        if (participantStatusTab.value === 'participant' && p.is_winner) return false;
        if (q) {
            return (
                (p.student_name || '').toLowerCase().includes(q) ||
                (p.student_nisn || '').toLowerCase().includes(q) ||
                (p.cabang_lomba || '').toLowerCase().includes(q) ||
                (p.peringkat || '').toLowerCase().includes(q)
            );
        }
        return true;
    });
});

function openDetail(competition) {
    selectedCompetitionId.value = competition.id;
    participantStatusTab.value = 'all';
    participantSearch.value = '';
    viewMode.value = 'detail';
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function backToList() {
    viewMode.value = 'list';
    selectedCompetitionId.value = null;
}

function openCreateCompetition() {
    editingCompetition.value = null;
    showCompetitionModal.value = true;
}

function openEditCompetition(comp) {
    editingCompetition.value = comp;
    showCompetitionModal.value = true;
}

function executeDeleteCompetition() {
    if (!deleteConfirmCompetition.value || isDeletingCompetition.value) return;
    isDeletingCompetition.value = true;
    const targetId = deleteConfirmCompetition.value.id;
    router.delete(`/kesiswaan/prestasi-siswa/${targetId}`, {
        preserveScroll: true,
        onSuccess: () => {
            deleteConfirmCompetition.value = null;
            if (Number(selectedCompetitionId.value) === Number(targetId)) {
                backToList();
            }
        },
        onFinish: () => {
            isDeletingCompetition.value = false;
        },
    });
}

function openCreateParticipant() {
    editingParticipant.value = null;
    showParticipantModal.value = true;
}

function openEditParticipant(participant) {
    editingParticipant.value = participant;
    showParticipantModal.value = true;
}

function executeDeleteParticipant() {
    if (!deleteConfirmParticipant.value || !selectedCompetition.value || isDeletingParticipant.value) return;
    isDeletingParticipant.value = true;
    router.delete(
        `/kesiswaan/prestasi-siswa/${selectedCompetition.value.id}/participants/${deleteConfirmParticipant.value.id}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                deleteConfirmParticipant.value = null;
            },
            onFinish: () => {
                isDeletingParticipant.value = false;
            },
        }
    );
}

// ============================================================
// Badge Helpers
// ============================================================
function getKategoriBadgeClass(kategori) {
    if (kategori === 'Akademik') return 'bg-sky-50 text-sky-800 border-sky-200';
    if (kategori === 'Tahfidz dan Agama') return 'bg-emerald-50 text-emerald-800 border-emerald-200';
    if (kategori === 'Seni') return 'bg-fuchsia-50 text-fuchsia-800 border-fuchsia-200';
    if (kategori === 'Olahraga') return 'bg-amber-50 text-amber-800 border-amber-200';
    return 'bg-slate-100 text-slate-700 border-slate-200';
}

function getTingkatBadgeClass(tingkat) {
    if (tingkat === 'Internasional') return 'bg-purple-50 text-purple-800 border-purple-200';
    if (tingkat === 'Nasional') return 'bg-rose-50 text-rose-800 border-rose-200';
    if (tingkat === 'Provinsi') return 'bg-amber-50 text-amber-900 border-amber-200';
    if (tingkat === 'Karesidenan' || tingkat === 'Kabupaten/Kota') return 'bg-teal-50 text-teal-800 border-teal-200';
    return 'bg-slate-100 text-slate-700 border-slate-200';
}

function formatDateRange(c) {
    if (!c.tanggal_mulai_human) return '-';
    if (c.tanggal_selesai_human && c.tanggal_selesai !== c.tanggal_mulai) {
        return `${c.tanggal_mulai_human} – ${c.tanggal_selesai_human}`;
    }
    return c.tanggal_mulai_human;
}

function getCompetitionWinners(c) {
    return (c.participants || []).filter((p) => p.is_winner);
}
</script>

<template>
    <div class="flex-1 overflow-y-auto p-4 md:p-margin-desktop bg-white min-h-screen">
        <Head title="Prestasi Siswa - Kesiswaan" />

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
                <h2 class="text-base font-bold text-slate-900 tracking-tight truncate">
                    {{ viewMode === 'detail' && selectedCompetition ? selectedCompetition.nama_lomba : 'Prestasi Siswa' }}
                </h2>
            </div>

            <!-- Warning jika migrasi belum dijalankan -->
            <div v-if="!tableReady" class="p-5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-950 text-sm">
                <p class="font-bold">Tabel prestasi siswa belum tersedia di database.</p>
                <p class="text-xs mt-1 text-amber-800">Jalankan migrasi terlebih dahulu agar fitur Prestasi Siswa aktif.</p>
            </div>

            <!-- ============================================================ -->
            <!-- VIEW 1: DAFTAR LOMBA PER UNIT                                -->
            <!-- ============================================================ -->
            <template v-else-if="viewMode === 'list'">
                <!-- Page Header -->
                <div class="flex items-center justify-between gap-3 pt-6 sm:pt-7 md:pt-0">
                    <div class="min-w-0">
                        <h1 ref="mainTitleRef" class="text-2xl md:text-[26px] font-extrabold md:font-bold text-slate-900 tracking-tight leading-tight">
                            Prestasi Siswa
                        </h1>
                        <p class="text-xs sm:text-[13.5px] text-slate-500 mt-1 font-medium truncate">
                            Daftar lomba per unit, peserta siswa, dan catatan pemenang
                            <template v-if="activeAcademicYear">
                                • <strong class="text-slate-700">{{ activeAcademicYear.name }} ({{ activeAcademicYear.semester }})</strong>
                            </template>
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="openCreateCompetition"
                        class="inline-flex items-center justify-center gap-1.5 px-3.5 sm:px-4 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs sm:text-[13px] shadow-xs border border-emerald-950/30 transition-all cursor-pointer active:scale-95 shrink-0"
                    >
                        <span class="material-symbols-outlined text-[18px]">add</span>
                        <span>Tambah Lomba</span>
                    </button>
                </div>

                <!-- Segmented Unit Tabs -->
                <div class="overflow-x-auto no-scrollbar max-w-full -mx-4 px-4 sm:mx-0 sm:px-0">
                    <div class="bg-slate-100 p-1 rounded-full inline-flex items-center gap-0.5 border border-slate-200/90 shrink-0">
                        <button
                            v-for="tab in unitTabs"
                            :key="tab.id"
                            type="button"
                            @click="activeUnitTab = tab.id"
                            :class="[
                                'inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs sm:text-[13px] transition-all duration-150 cursor-pointer shrink-0 whitespace-nowrap',
                                activeUnitTab === tab.id
                                    ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300 shadow-2xs'
                                    : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent',
                            ]"
                        >
                            <span>{{ tab.label }}</span>
                            <span
                                :class="[
                                    'px-2 py-0.5 rounded-full text-[10.5px] leading-none font-bold',
                                    activeUnitTab === tab.id ? 'bg-emerald-900 text-yellow-200' : 'bg-slate-200/90 text-slate-600',
                                ]"
                            >
                                {{ tab.count }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Toolbar Filter -->
                <div class="space-y-2">
                    <div class="flex items-center gap-2">
                        <div class="relative flex-1 min-w-0">
                            <span class="material-symbols-outlined text-[18px] text-slate-400 absolute left-3 top-1/2 -translate-y-1/2">search</span>
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Cari nama lomba, penyelenggara, atau nama siswa..."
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

                        <!-- Filter Tahun Ajaran -->
                        <select
                            v-model="yearFilter"
                            @change="handleAcademicYearChange"
                            aria-label="Filter Tahun Ajaran"
                            class="py-2.5 pl-2.5 pr-7 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-600 shrink-0 max-w-[140px] sm:max-w-none"
                        >
                            <option value="all">Semua TA</option>
                            <option v-for="ay in academicYears" :key="ay.id" :value="String(ay.id)">
                                {{ ay.name }} ({{ ay.semester }})
                            </option>
                        </select>

                        <!-- Tombol Icon Saringan Mobile -->
                        <button
                            type="button"
                            @click="showMobileFilters = !showMobileFilters"
                            :class="[
                                'md:hidden relative w-10 h-10 rounded-xl border flex items-center justify-center shrink-0 cursor-pointer transition-colors',
                                showMobileFilters || activeExtraFilterCount > 0
                                    ? 'bg-emerald-50 border-emerald-500 text-emerald-900'
                                    : 'bg-white border-slate-300 text-slate-700',
                            ]"
                            title="Filter lainnya"
                        >
                            <span class="material-symbols-outlined text-[20px] block">tune</span>
                            <span
                                v-if="activeExtraFilterCount > 0"
                                class="absolute -top-1 -right-1 w-4 h-4 rounded-full bg-emerald-800 text-yellow-200 text-[9.5px] font-bold flex items-center justify-center"
                            >
                                {{ activeExtraFilterCount }}
                            </span>
                        </button>

                        <!-- Filter Desktop -->
                        <div class="hidden md:flex items-center gap-2 shrink-0">
                            <select
                                v-model="kategoriFilter"
                                class="py-2.5 pl-3 pr-8 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-600"
                            >
                                <option value="">Semua Kategori</option>
                                <option v-for="k in kategoriOptions" :key="k" :value="k">{{ k }}</option>
                            </select>

                            <select
                                v-model="jenisFilter"
                                class="py-2.5 pl-3 pr-8 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-600"
                            >
                                <option value="">Semua Jenis</option>
                                <option value="berjenjang">Berjenjang</option>
                                <option value="tidak">Tidak Berjenjang</option>
                            </select>

                            <select
                                v-model="tingkatFilter"
                                class="py-2.5 pl-3 pr-8 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-600"
                            >
                                <option value="">Semua Tingkat</option>
                                <option v-for="tk in tingkatOptions" :key="tk" :value="tk">{{ tk }}</option>
                            </select>
                        </div>
                    </div>

                    <!-- Mobile Extra Filter Drawer -->
                    <div
                        v-if="showMobileFilters"
                        class="md:hidden p-3 rounded-2xl bg-slate-50 border border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-2"
                    >
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Kategori</label>
                            <select v-model="kategoriFilter" class="w-full py-2 pl-2.5 pr-6 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-700">
                                <option value="">Semua Kategori</option>
                                <option v-for="k in kategoriOptions" :key="k" :value="k">{{ k }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Jenis Lomba</label>
                            <select v-model="jenisFilter" class="w-full py-2 pl-2.5 pr-6 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-700">
                                <option value="">Semua Jenis</option>
                                <option value="berjenjang">Berjenjang</option>
                                <option value="tidak">Tidak Berjenjang</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Tingkat</label>
                            <select v-model="tingkatFilter" class="w-full py-2 pl-2.5 pr-6 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-700">
                                <option value="">Semua Tingkat</option>
                                <option v-for="tk in tingkatOptions" :key="tk" :value="tk">{{ tk }}</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Summary Bar -->
                <div class="w-full rounded-2xl bg-emerald-50/80 border border-emerald-200 px-4 py-2.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs sm:text-[13px]">
                    <span class="inline-flex items-center gap-1.5 font-extrabold text-emerald-950">
                        <span class="material-symbols-outlined text-[16px] text-emerald-700">emoji_events</span>
                        <span>{{ summaryStats.totalLomba }} lomba tercatat</span>
                    </span>
                    <span class="text-emerald-300 font-bold">•</span>
                    <span class="font-bold text-slate-700">{{ summaryStats.totalPeserta }} siswa peserta</span>
                    <span class="text-emerald-300 font-bold">•</span>
                    <span class="font-bold text-amber-800">{{ summaryStats.totalPemenang }} pemenang / juara</span>
                </div>

                <!-- Desktop Table -->
                <div class="hidden md:block bg-white rounded-xl border border-emerald-800 shadow-[0_4px_25px_rgba(0,40,20,0.08)] overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-emerald-800 text-white border-b border-emerald-900 text-[11.5px] font-bold uppercase tracking-wider">
                                    <th class="py-3.5 px-3 w-12 text-center">No</th>
                                    <th class="py-3.5 px-4">Nama Lomba</th>
                                    <th class="py-3.5 px-3 text-center whitespace-nowrap">Unit</th>
                                    <th class="py-3.5 px-3 text-center whitespace-nowrap">Jenis</th>
                                    <th class="py-3.5 px-3 text-center whitespace-nowrap">Tingkat</th>
                                    <th class="py-3.5 px-3 text-center whitespace-nowrap">Kategori</th>
                                    <th class="py-3.5 px-4">Peserta &amp; Pemenang</th>
                                    <th class="py-3.5 px-4 w-36 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 text-xs">
                                <tr v-for="(comp, idx) in filteredCompetitions" :key="comp.id" class="hover:bg-slate-50/90 transition-colors">
                                    <td class="py-3.5 px-3 text-center font-medium text-slate-500">{{ idx + 1 }}</td>
                                    <td class="py-3.5 px-4">
                                        <button
                                            type="button"
                                            @click="openDetail(comp)"
                                            class="text-[13.5px] font-bold text-slate-900 hover:text-emerald-800 hover:underline text-left cursor-pointer"
                                        >
                                            {{ comp.nama_lomba }}{{ comp.mata_lomba ? ` — ${comp.mata_lomba}` : '' }}
                                        </button>
                                        <div class="text-[11px] text-slate-500 mt-0.5 flex flex-wrap items-center gap-x-2">
                                            <span v-if="comp.penyelenggara">{{ comp.penyelenggara }}</span>
                                            <span v-if="comp.penyelenggara && comp.pembina_name" class="text-slate-300">•</span>
                                            <span v-if="comp.pembina_name">Pembina: {{ comp.pembina_name }}</span>
                                            <span v-if="(comp.penyelenggara || comp.pembina_name) && comp.tanggal_mulai_human" class="text-slate-300">•</span>
                                            <span v-if="comp.tanggal_mulai_human">{{ formatDateRange(comp) }}</span>
                                            <span v-if="comp.lokasi" class="text-slate-400">({{ comp.lokasi }})</span>
                                        </div>
                                    </td>
                                    <td class="py-3.5 px-3 text-center whitespace-nowrap">
                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-slate-800 font-bold text-[11px]">
                                            {{ getShortUnitLabel(comp.unit) }}
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-3 text-center whitespace-nowrap">
                                        <span
                                            :class="[
                                                'inline-flex px-2 py-0.5 rounded-md border text-[10.5px] font-bold',
                                                comp.is_berjenjang
                                                    ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                                    : 'bg-slate-100 text-slate-700 border-slate-200',
                                            ]"
                                        >
                                            {{ comp.is_berjenjang ? 'Berjenjang' : 'Tidak Berjenjang' }}
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-3 text-center whitespace-nowrap">
                                        <span :class="['inline-flex px-2 py-0.5 rounded-md border text-[10.5px] font-bold', getTingkatBadgeClass(comp.tingkat)]">
                                            {{ comp.tingkat }}
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-3 text-center whitespace-nowrap">
                                        <span :class="['inline-flex px-2 py-0.5 rounded-md border text-[10.5px] font-bold', getKategoriBadgeClass(comp.kategori)]">
                                            {{ comp.kategori }}
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <div class="space-y-1">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[10.5px] font-bold text-slate-700">
                                                    <span class="material-symbols-outlined text-[13px]">group</span>
                                                    <span>{{ comp.participants_count }} Peserta</span>
                                                </span>
                                                <span
                                                    v-if="comp.winners_count > 0"
                                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-100 border border-amber-300 text-[10.5px] font-bold text-amber-950"
                                                >
                                                    <span class="material-symbols-outlined text-[13px] text-amber-700">emoji_events</span>
                                                    <span>{{ comp.winners_count }} Pemenang</span>
                                                </span>
                                            </div>
                                            <div v-if="getCompetitionWinners(comp).length > 0" class="text-[11px] text-slate-700 space-y-0.5">
                                                <div
                                                    v-for="w in getCompetitionWinners(comp).slice(0, 2)"
                                                    :key="w.id"
                                                    class="truncate max-w-[260px]"
                                                >
                                                    <strong class="text-amber-900">{{ w.peringkat || 'Juara' }}:</strong>
                                                    {{ w.student_name }}
                                                </div>
                                                <div v-if="getCompetitionWinners(comp).length > 2" class="text-[10.5px] text-emerald-700 font-semibold">
                                                    +{{ getCompetitionWinners(comp).length - 2 }} pemenang lainnya
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-3.5 px-4 text-center">
                                        <div class="inline-flex items-center gap-1">
                                            <button
                                                type="button"
                                                @click="openDetail(comp)"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-[11px] font-bold cursor-pointer"
                                                title="Kelola peserta & pemenang"
                                            >
                                                <span class="material-symbols-outlined text-[14px]">groups</span>
                                                <span>Rincian</span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="openEditCompetition(comp)"
                                                class="p-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-600 border border-slate-200 cursor-pointer"
                                                title="Edit lomba"
                                            >
                                                <span class="material-symbols-outlined text-[15px] block">edit</span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="deleteConfirmCompetition = comp"
                                                class="p-1.5 rounded-lg bg-white hover:bg-rose-50 text-rose-600 border border-slate-200 cursor-pointer"
                                                title="Hapus lomba"
                                            >
                                                <span class="material-symbols-outlined text-[15px] block">delete</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="filteredCompetitions.length === 0">
                                    <td colspan="8" class="py-12 text-center text-slate-500">
                                        <span class="material-symbols-outlined text-4xl text-slate-300 mb-2 block">emoji_events</span>
                                        <p class="text-sm font-bold text-slate-700">Belum ada data lomba yang cocok</p>
                                        <p class="text-xs text-slate-400 mt-0.5">Klik tombol "Tambah Lomba" untuk mulai mencatat prestasi siswa.</p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Mobile Cards -->
                <div class="md:hidden pb-16 space-y-3">
                    <template v-if="filteredCompetitions.length > 0">
                        <div
                            v-for="comp in filteredCompetitions"
                            :key="`m-comp-${comp.id}`"
                            class="bg-white rounded-2xl border border-slate-200/90 p-3.5 shadow-2xs space-y-2.5"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5 flex-wrap mb-1">
                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[10px] font-bold text-slate-800">
                                            {{ getShortUnitLabel(comp.unit) }}
                                        </span>
                                        <span :class="['px-2 py-0.5 rounded-md border text-[10px] font-bold', getKategoriBadgeClass(comp.kategori)]">
                                            {{ comp.kategori }}
                                        </span>
                                        <span :class="['px-2 py-0.5 rounded-md border text-[10px] font-bold', getTingkatBadgeClass(comp.tingkat)]">
                                            {{ comp.tingkat }}
                                        </span>
                                    </div>
                                    <button
                                        type="button"
                                        @click="openDetail(comp)"
                                        class="text-sm font-extrabold text-slate-900 text-left leading-snug cursor-pointer"
                                    >
                                        {{ comp.nama_lomba }}{{ comp.mata_lomba ? ` — ${comp.mata_lomba}` : '' }}
                                    </button>
                                    <p class="text-[11px] text-slate-500 mt-0.5">
                                        {{ comp.is_berjenjang ? 'Berjenjang' : 'Tidak Berjenjang' }}
                                        <template v-if="comp.pembina_name"> • Pembina: {{ comp.pembina_name }}</template>
                                        <template v-if="comp.tanggal_mulai_human"> • {{ formatDateRange(comp) }}</template>
                                    </p>
                                </div>

                                <div class="flex items-center gap-1 shrink-0">
                                    <button
                                        type="button"
                                        @click="openEditCompetition(comp)"
                                        class="p-1.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-600 cursor-pointer"
                                    >
                                        <span class="material-symbols-outlined text-[15px] block">edit</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="deleteConfirmCompetition = comp"
                                        class="p-1.5 rounded-xl border border-slate-200 bg-slate-50 text-rose-600 cursor-pointer"
                                    >
                                        <span class="material-symbols-outlined text-[15px] block">delete</span>
                                    </button>
                                </div>
                            </div>

                            <div class="pt-2 border-t border-slate-100 flex items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[10.5px] font-bold text-slate-700">
                                        {{ comp.participants_count }} Peserta
                                    </span>
                                    <span
                                        v-if="comp.winners_count > 0"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-100 border border-amber-300 text-[10.5px] font-bold text-amber-950"
                                    >
                                        <span class="material-symbols-outlined text-[13px] text-amber-700">emoji_events</span>
                                        <span>{{ comp.winners_count }} Pemenang</span>
                                    </span>
                                </div>

                                <button
                                    type="button"
                                    @click="openDetail(comp)"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-emerald-900 text-yellow-200 text-xs font-bold cursor-pointer shrink-0"
                                >
                                    <span>Rincian</span>
                                    <span class="material-symbols-outlined text-[15px]">chevron_right</span>
                                </button>
                            </div>
                        </div>
                    </template>
                    <div v-else class="py-10 text-center text-xs text-slate-400">
                        Belum ada data lomba yang cocok.
                    </div>
                </div>
            </template>

            <!-- ============================================================ -->
            <!-- VIEW 2: DETAIL LOMBA — RINCIAN PESERTA & PEMENANG            -->
            <!-- ============================================================ -->
            <template v-else-if="selectedCompetition">
                <!-- Back & Actions -->
                <div class="flex flex-wrap items-center justify-between gap-3 pt-6 sm:pt-7 md:pt-0">
                    <button
                        type="button"
                        @click="backToList"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-colors cursor-pointer"
                    >
                        <span class="material-symbols-outlined text-[17px]">arrow_back</span>
                        <span>Kembali ke Daftar Lomba</span>
                    </button>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="openEditCompetition(selectedCompetition)"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 text-xs font-bold cursor-pointer"
                        >
                            <span class="material-symbols-outlined text-[16px]">edit</span>
                            <span>Edit Lomba</span>
                        </button>
                        <button
                            type="button"
                            @click="openCreateParticipant"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-xs font-bold shadow-xs cursor-pointer"
                        >
                            <span class="material-symbols-outlined text-[17px]">person_add</span>
                            <span>Tambah Peserta</span>
                        </button>
                    </div>
                </div>

                <!-- Header Card Detail Lomba -->
                <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-2xs space-y-3">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="px-2.5 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-slate-800 font-bold text-[11px]">
                            {{ selectedCompetition.unit }}
                        </span>
                        <span :class="['px-2.5 py-0.5 rounded-md border text-[11px] font-bold', getKategoriBadgeClass(selectedCompetition.kategori)]">
                            {{ selectedCompetition.kategori }}
                        </span>
                        <span
                            :class="[
                                'px-2.5 py-0.5 rounded-md border text-[11px] font-bold',
                                selectedCompetition.is_berjenjang
                                    ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                    : 'bg-slate-100 text-slate-700 border-slate-200',
                            ]"
                        >
                            {{ selectedCompetition.is_berjenjang ? 'Berjenjang' : 'Tidak Berjenjang' }}
                        </span>
                        <span :class="['px-2.5 py-0.5 rounded-md border text-[11px] font-bold', getTingkatBadgeClass(selectedCompetition.tingkat)]">
                            Tingkat {{ selectedCompetition.tingkat }}
                        </span>
                    </div>

                    <div>
                        <h1 ref="mainTitleRef" class="text-xl sm:text-2xl font-extrabold text-slate-900 leading-tight">
                            {{ selectedCompetition.nama_lomba }}{{ selectedCompetition.mata_lomba ? ` — ${selectedCompetition.mata_lomba}` : '' }}
                        </h1>
                        <div class="text-xs text-slate-500 mt-1 flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span v-if="selectedCompetition.penyelenggara">Penyelenggara: <strong class="text-slate-700">{{ selectedCompetition.penyelenggara }}</strong></span>
                            <span v-if="selectedCompetition.pembina_name">Pembina: <strong class="text-slate-700">{{ selectedCompetition.pembina_name }}</strong></span>
                            <span v-if="selectedCompetition.tanggal_mulai_human">Tanggal: <strong class="text-slate-700">{{ formatDateRange(selectedCompetition) }}</strong></span>
                            <span v-if="selectedCompetition.lokasi">Lokasi: <strong class="text-slate-700">{{ selectedCompetition.lokasi }}</strong></span>
                        </div>
                        <p v-if="selectedCompetition.catatan" class="text-xs text-slate-600 mt-2 bg-slate-50 border border-slate-200/80 rounded-xl px-3 py-2">
                            {{ selectedCompetition.catatan }}
                        </p>
                    </div>
                </div>

                <!-- Sub-tabs Peserta & Search -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="bg-slate-100 p-1 rounded-full inline-flex items-center gap-0.5 border border-slate-200/90 overflow-x-auto no-scrollbar max-w-full">
                        <button
                            type="button"
                            @click="participantStatusTab = 'all'"
                            :class="[
                                'px-3.5 py-1.5 rounded-full text-xs font-bold transition-all cursor-pointer shrink-0',
                                participantStatusTab === 'all' ? 'bg-emerald-100 text-emerald-950 border border-emerald-300' : 'text-slate-600 border border-transparent',
                            ]"
                        >
                            Semua ({{ selectedCompetition.participants_count }})
                        </button>
                        <button
                            type="button"
                            @click="participantStatusTab = 'winner'"
                            :class="[
                                'px-3.5 py-1.5 rounded-full text-xs font-bold transition-all cursor-pointer shrink-0',
                                participantStatusTab === 'winner' ? 'bg-amber-200 text-amber-950 border border-amber-300' : 'text-slate-600 border border-transparent',
                            ]"
                        >
                            Pemenang ({{ selectedCompetition.winners_count }})
                        </button>
                        <button
                            type="button"
                            @click="participantStatusTab = 'participant'"
                            :class="[
                                'px-3.5 py-1.5 rounded-full text-xs font-bold transition-all cursor-pointer shrink-0',
                                participantStatusTab === 'participant' ? 'bg-slate-800 text-white border border-slate-900' : 'text-slate-600 border border-transparent',
                            ]"
                        >
                            Peserta ({{ selectedCompetition.participants_count - selectedCompetition.winners_count }})
                        </button>
                    </div>

                    <div class="relative w-full sm:w-72">
                        <span class="material-symbols-outlined text-[17px] text-slate-400 absolute left-3 top-1/2 -translate-y-1/2">search</span>
                        <input
                            v-model="participantSearch"
                            type="text"
                            placeholder="Cari nama siswa, cabang, atau juara..."
                            class="w-full pl-9 pr-3 py-2 bg-white border border-slate-300 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-emerald-600"
                        />
                    </div>
                </div>

                <!-- Desktop Table Peserta & Pemenang -->
                <div class="hidden md:block bg-white rounded-xl border border-emerald-800 shadow-[0_4px_25px_rgba(0,40,20,0.08)] overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-emerald-800 text-white border-b border-emerald-900 text-[11.5px] font-bold uppercase tracking-wider">
                                    <th class="py-3.5 px-3 w-12 text-center">No</th>
                                    <th class="py-3.5 px-4">Siswa</th>
                                    <th class="py-3.5 px-3 text-center">Kelas</th>
                                    <th class="py-3.5 px-4">Cabang / Bidang</th>
                                    <th class="py-3.5 px-4">Status &amp; Peringkat</th>
                                    <th class="py-3.5 px-4">Catatan</th>
                                    <th class="py-3.5 px-4 w-28 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 text-xs">
                                <tr v-for="(p, idx) in detailParticipants" :key="p.id" class="hover:bg-slate-50/90">
                                    <td class="py-3.5 px-3 text-center text-slate-500">{{ idx + 1 }}</td>
                                    <td class="py-3.5 px-4">
                                        <div class="flex items-center gap-2">
                                            <span class="text-[13px] font-bold text-slate-900">{{ p.student_name }}</span>
                                            <span
                                                v-if="p.student_jk"
                                                :class="['px-1.5 py-0.2 rounded text-[10px] font-bold border', getGenderBadgeClass(p.student_jk)]"
                                            >
                                                {{ p.student_jk }}
                                            </span>
                                        </div>
                                        <div class="text-[11px] text-slate-400 font-mono">{{ p.student_nisn || '-' }}</div>
                                    </td>
                                    <td class="py-3.5 px-3 text-center">
                                        <span v-if="p.student_kelas" class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 font-bold text-slate-700">
                                            {{ p.student_kelas }}
                                        </span>
                                        <span v-else class="text-slate-400">-</span>
                                    </td>
                                    <td class="py-3.5 px-4 font-semibold text-slate-800">{{ p.cabang_lomba || '-' }}</td>
                                    <td class="py-3.5 px-4">
                                        <span
                                            v-if="p.is_winner"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-100 border border-amber-300 text-amber-950 font-extrabold text-[11px]"
                                        >
                                            <span class="material-symbols-outlined text-[15px] text-amber-700">emoji_events</span>
                                            <span>{{ p.peringkat || 'Pemenang' }}</span>
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex px-2.5 py-1 rounded-lg bg-slate-100 border border-slate-200 text-slate-700 font-bold text-[11px]"
                                        >
                                            Peserta
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4 text-slate-600">{{ p.catatan || '-' }}</td>
                                    <td class="py-3.5 px-4 text-center">
                                        <div class="inline-flex items-center gap-1">
                                            <button
                                                type="button"
                                                @click="openEditParticipant(p)"
                                                class="p-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-600 border border-slate-200 cursor-pointer"
                                                title="Edit status / peringkat"
                                            >
                                                <span class="material-symbols-outlined text-[15px] block">edit</span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="deleteConfirmParticipant = p"
                                                class="p-1.5 rounded-lg bg-white hover:bg-rose-50 text-rose-600 border border-slate-200 cursor-pointer"
                                                title="Hapus peserta"
                                            >
                                                <span class="material-symbols-outlined text-[15px] block">delete</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="detailParticipants.length === 0">
                                    <td colspan="7" class="py-12 text-center text-slate-500">
                                        <span class="material-symbols-outlined text-4xl text-slate-300 mb-2 block">group_off</span>
                                        <p class="text-sm font-bold text-slate-700">Belum ada peserta terdaftar pada lomba ini</p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Mobile Cards Peserta & Pemenang -->
                <div class="md:hidden pb-16 space-y-2.5">
                    <template v-if="detailParticipants.length > 0">
                        <div
                            v-for="p in detailParticipants"
                            :key="`m-p-${p.id}`"
                            class="bg-white rounded-2xl border p-3.5 shadow-2xs space-y-2"
                            :class="p.is_winner ? 'border-amber-300 bg-amber-50/30' : 'border-slate-200/90'"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="text-sm font-extrabold text-slate-900">{{ p.student_name }}</span>
                                        <span
                                            v-if="p.student_jk"
                                            :class="['px-1.5 py-0.2 rounded text-[9.5px] font-bold border', getGenderBadgeClass(p.student_jk)]"
                                        >
                                            {{ p.student_jk }}
                                        </span>
                                        <span v-if="p.student_kelas" class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[10px] font-bold text-slate-700">
                                            {{ p.student_kelas }}
                                        </span>
                                    </div>
                                    <p v-if="p.cabang_lomba" class="text-xs font-semibold text-slate-700 mt-0.5">{{ p.cabang_lomba }}</p>
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    <button type="button" @click="openEditParticipant(p)" class="p-1.5 rounded-xl bg-white border border-slate-200 text-slate-600 cursor-pointer">
                                        <span class="material-symbols-outlined text-[15px] block">edit</span>
                                    </button>
                                    <button type="button" @click="deleteConfirmParticipant = p" class="p-1.5 rounded-xl bg-white border border-slate-200 text-rose-600 cursor-pointer">
                                        <span class="material-symbols-outlined text-[15px] block">delete</span>
                                    </button>
                                </div>
                            </div>

                            <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-100">
                                <span
                                    v-if="p.is_winner"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-100 border border-amber-300 text-amber-950 font-extrabold text-[11px]"
                                >
                                    <span class="material-symbols-outlined text-[14px] text-amber-700">emoji_events</span>
                                    <span>{{ p.peringkat || 'Pemenang' }}</span>
                                </span>
                                <span v-else class="inline-flex px-2.5 py-1 rounded-lg bg-slate-100 border border-slate-200 text-slate-700 font-bold text-[11px]">
                                    Peserta
                                </span>
                                <span v-if="p.catatan" class="text-[11px] text-slate-500 italic truncate">{{ p.catatan }}</span>
                            </div>
                        </div>
                    </template>
                    <div v-else class="py-10 text-center text-xs text-slate-400">
                        Belum ada peserta terdaftar pada lomba ini.
                    </div>
                </div>
            </template>
        </div>

        <!-- Modals -->
        <CompetitionFormModal
            :show="showCompetitionModal"
            :editing="editingCompetition"
            :available-units="availableUnits"
            :employees="employees"
            :kategori-options="kategoriOptions"
            :tingkat-options="tingkatOptions"
            :academic-years="academicYears"
            :default-academic-year-id="activeAcademicYear?.id || ''"
            :default-unit="activeUnitTab !== 'all' ? activeUnitTab : ''"
            @close="showCompetitionModal = false"
        />

        <CompetitionParticipantModal
            :show="showParticipantModal"
            :competition="selectedCompetition"
            :editing="editingParticipant"
            :students="students"
            @close="showParticipantModal = false"
        />

        <!-- Delete Competition Confirmation -->
        <Teleport to="body">
            <div
                v-if="deleteConfirmCompetition"
                class="fixed inset-0 z-[115] flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
                @click.self="deleteConfirmCompetition = null"
            >
                <div class="w-full max-w-sm bg-white rounded-3xl p-5 shadow-2xl border border-slate-200 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-rose-100 text-rose-700 flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[22px]">delete</span>
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900">Hapus Data Lomba?</h3>
                            <p class="text-xs text-slate-600 mt-1">
                                Lomba <strong>{{ deleteConfirmCompetition.nama_lomba }}</strong> beserta seluruh daftar peserta dan pemenangnya akan dihapus permanen.
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="deleteConfirmCompetition = null"
                            class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="executeDeleteCompetition"
                            :disabled="isDeletingCompetition"
                            class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                        >
                            Hapus
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Delete Participant Confirmation -->
        <Teleport to="body">
            <div
                v-if="deleteConfirmParticipant"
                class="fixed inset-0 z-[115] flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
                @click.self="deleteConfirmParticipant = null"
            >
                <div class="w-full max-w-sm bg-white rounded-3xl p-5 shadow-2xl border border-slate-200 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-rose-100 text-rose-700 flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[22px]">person_remove</span>
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900">Hapus Peserta dari Lomba?</h3>
                            <p class="text-xs text-slate-600 mt-1">
                                Hapus <strong>{{ deleteConfirmParticipant.student_name }}</strong> dari daftar peserta lomba ini?
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="deleteConfirmParticipant = null"
                            class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="executeDeleteParticipant"
                            :disabled="isDeletingParticipant"
                            class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                        >
                            Hapus
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>

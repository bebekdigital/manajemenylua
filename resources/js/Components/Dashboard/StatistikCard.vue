<script setup>
import { ref, computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { buildEducationUnitTabs, matchesEducationUnit } from '@/Utils/studentUnits';

const props = defineProps({
    studentStats: {
        type: Object,
        default: () => ({
            academicYear: null,
            educationUnits: [],
            students: [],
        }),
    },
});

const selectedUnit = ref('all');

const unitTabs = computed(() => (
    buildEducationUnitTabs(props.studentStats?.educationUnits || [], 'Semua')
));

const filteredStudents = computed(() => {
    const list = Array.isArray(props.studentStats?.students) ? props.studentStats.students : [];
    if (selectedUnit.value === 'all') {
        return list;
    }
    return list.filter((student) => matchesEducationUnit(student, selectedUnit.value));
});

const totalActive = computed(() => filteredStudents.value.length);

const maleCount = computed(() => (
    filteredStudents.value.filter((s) => String(s.jk || '').toUpperCase() === 'L').length
));

const femaleCount = computed(() => (
    filteredStudents.value.filter((s) => String(s.jk || '').toUpperCase() === 'P').length
));

const malePercent = computed(() => (
    totalActive.value > 0 ? Math.round((maleCount.value / totalActive.value) * 100) : 0
));

const femalePercent = computed(() => (
    totalActive.value > 0 ? 100 - malePercent.value : 0
));

function shortUnitLabel(label) {
    const text = String(label || '').trim();
    if (text === 'Semua') return 'Semua';
    return text
        .replace(/Tahfidzul Quran/gi, 'TQ')
        .replace(/Ulil Albab Global School/gi, 'UAGS')
        .replace(/Ulil Albab/gi, '')
        .replace(/Karanganyar/gi, '')
        .replace(/\s+/g, ' ')
        .trim() || text;
}

function formatNumber(val) {
    return Number(val || 0).toLocaleString('id-ID');
}
</script>

<template>
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-[0_12px_36px_rgba(15,23,42,0.03)] flex flex-col h-full overflow-hidden">
        <!-- Header -->
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-[18px]">school</span>
                </span>
                <div class="min-w-0">
                    <h2 class="text-sm font-bold text-slate-900 truncate">Statistik Siswa</h2>
                    <p v-if="studentStats?.academicYear" class="text-[11px] text-slate-400 font-medium truncate">
                        TA {{ studentStats.academicYear }}
                    </p>
                </div>
            </div>
            <Link
                href="/statistics"
                class="text-xs font-semibold text-emerald-700 hover:text-emerald-800 flex items-center gap-0.5 shrink-0 transition-colors"
            >
                Detail
                <span class="material-symbols-outlined text-[14px]">chevron_right</span>
            </Link>
        </div>

        <!-- Tab Unit -->
        <div class="px-5 pt-3.5 pb-1 flex items-center gap-1.5 overflow-x-auto no-scrollbar">
            <button
                v-for="tab in unitTabs"
                :key="tab.id"
                type="button"
                @click="selectedUnit = tab.id"
                :class="[
                    'px-2.5 py-1 rounded-full text-[11px] font-semibold whitespace-nowrap transition-all border',
                    selectedUnit === tab.id
                        ? 'bg-emerald-700 text-white border-emerald-700 shadow-sm'
                        : 'bg-slate-50 text-slate-600 border-slate-200/80 hover:bg-slate-100 hover:text-slate-900',
                ]"
            >
                {{ shortUnitLabel(tab.label) }}
            </button>
        </div>

        <!-- Content -->
        <div class="flex-grow p-5 pt-3 flex flex-col justify-between gap-3.5">
            <!-- Total Siswa Aktif -->
            <div class="p-3.5 rounded-2xl bg-slate-50/90 border border-slate-100 flex items-center justify-between gap-3">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        Total Siswa Aktif
                    </p>
                    <p class="text-2xl font-extrabold text-slate-900 mt-0.5 leading-none">
                        {{ formatNumber(totalActive) }}
                    </p>
                </div>
                <span class="w-10 h-10 rounded-xl bg-emerald-100/80 text-emerald-700 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-[20px]">groups</span>
                </span>
            </div>

            <!-- Breakdown Putra & Putri -->
            <div class="grid grid-cols-2 gap-2.5">
                <div class="p-3 rounded-xl bg-sky-50/70 border border-sky-100">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-sky-700">Putra (L)</span>
                        <span class="text-[11px] font-bold text-sky-600">{{ malePercent }}%</span>
                    </div>
                    <p class="text-lg font-extrabold text-slate-900 mt-1">
                        {{ formatNumber(maleCount) }}
                    </p>
                </div>
                <div class="p-3 rounded-xl bg-rose-50/70 border border-rose-100">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-rose-700">Putri (P)</span>
                        <span class="text-[11px] font-bold text-rose-600">{{ femalePercent }}%</span>
                    </div>
                    <p class="text-lg font-extrabold text-slate-900 mt-1">
                        {{ formatNumber(femaleCount) }}
                    </p>
                </div>
            </div>

            <!-- Rasio Bar -->
            <div class="space-y-1.5">
                <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden flex">
                    <div
                        class="h-full bg-sky-500 transition-all duration-300"
                        :style="{ width: malePercent + '%' }"
                    ></div>
                    <div
                        class="h-full bg-rose-400 transition-all duration-300"
                        :style="{ width: femalePercent + '%' }"
                    ></div>
                </div>
                <p class="text-[11px] text-slate-400 font-medium text-right">
                    Data tersinkronisasi dari Statistik Siswa
                </p>
            </div>
        </div>
    </div>
</template>

<style scoped>
.no-scrollbar::-webkit-scrollbar {
    display: none;
}
.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
</style>

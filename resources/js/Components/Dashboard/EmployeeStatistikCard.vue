<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    employeeStats: {
        type: Object,
        default: () => ({
            total: 0,
            active: 0,
            inactive: 0,
            genderL: 0,
            genderP: 0,
            unitPositions: [],
            employmentTypes: [],
        }),
    },
    canViewEmployee: {
        type: Boolean,
        default: false,
    },
});

const totalEmployees = computed(() => Number(props.employeeStats?.total || 0));
const activeEmployees = computed(() => Number(props.employeeStats?.active || 0));
const genderL = computed(() => Number(props.employeeStats?.genderL || 0));
const genderP = computed(() => Number(props.employeeStats?.genderP || 0));

const unitRows = computed(() => {
    const units = Array.isArray(props.employeeStats?.unitPositions) ? props.employeeStats.unitPositions : [];
    const maxTotal = units.reduce((max, item) => Math.max(max, Number(item.total || 0)), 0);

    return units.map((item) => ({
        unit: item.unit,
        total: Number(item.total || 0),
        percent: maxTotal > 0 ? Math.max(8, Math.round((Number(item.total || 0) / maxTotal) * 100)) : 0,
    }));
});

function formatNumber(val) {
    return Number(val || 0).toLocaleString('id-ID');
}
</script>

<template>
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-[0_12px_36px_rgba(15,23,42,0.03)] flex flex-col h-full overflow-hidden">
        <!-- Header -->
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-[18px]">badge</span>
                </span>
                <div class="min-w-0">
                    <h2 class="text-sm font-bold text-slate-900 truncate">Statistik Pegawai</h2>
                    <p class="text-[11px] text-slate-400 font-medium truncate">
                        SDM &amp; Unit Kerja
                    </p>
                </div>
            </div>
            <Link
                v-if="canViewEmployee"
                href="/staff/statistics"
                class="text-xs font-semibold text-indigo-700 hover:text-indigo-800 flex items-center gap-0.5 shrink-0 transition-colors"
            >
                Detail
                <span class="material-symbols-outlined text-[14px]">chevron_right</span>
            </Link>
        </div>

        <!-- Content -->
        <div class="flex-grow p-5 flex flex-col justify-between gap-4">
            <!-- Summary -->
            <div class="grid grid-cols-3 gap-2">
                <div class="p-3 rounded-2xl bg-indigo-50/70 border border-indigo-100">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-indigo-700">Aktif</p>
                    <p class="text-xl font-extrabold text-slate-900 mt-0.5">
                        {{ formatNumber(activeEmployees) }}
                    </p>
                </div>
                <div class="p-3 rounded-2xl bg-slate-50 border border-slate-100">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Putra (L)</p>
                    <p class="text-xl font-extrabold text-slate-900 mt-0.5">
                        {{ formatNumber(genderL) }}
                    </p>
                </div>
                <div class="p-3 rounded-2xl bg-slate-50 border border-slate-100">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Putri (P)</p>
                    <p class="text-xl font-extrabold text-slate-900 mt-0.5">
                        {{ formatNumber(genderP) }}
                    </p>
                </div>
            </div>

            <!-- Unit Kerja Breakdown -->
            <div v-if="unitRows.length > 0" class="space-y-2.5">
                <div class="flex items-center justify-between text-[11px] font-semibold text-slate-500">
                    <span>Sebaran per Unit Kerja</span>
                    <span>Total {{ formatNumber(totalEmployees) }}</span>
                </div>
                <div v-for="row in unitRows" :key="row.unit" class="space-y-1">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-medium text-slate-700 truncate pr-2">{{ row.unit }}</span>
                        <span class="font-bold text-slate-800 shrink-0">{{ formatNumber(row.total) }}</span>
                    </div>
                    <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                        <div
                            class="h-full bg-indigo-500 rounded-full transition-all duration-300"
                            :style="{ width: row.percent + '%' }"
                        ></div>
                    </div>
                </div>
            </div>

            <div v-else class="flex-grow flex flex-col items-center justify-center text-center py-4">
                <p class="text-xs font-semibold text-slate-600">Belum ada data sebaran unit pegawai</p>
                <p class="text-[11px] text-slate-400 mt-0.5">Total terdaftar: {{ formatNumber(totalEmployees) }} pegawai</p>
            </div>
        </div>
    </div>
</template>

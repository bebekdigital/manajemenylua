<script setup>
import { ref, reactive, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    employees: { type: Array, required: true },
    availableUnits: { type: Array, default: () => [] },
    schoolUnits: { type: Array, default: () => [] },
    departments: { type: Array, default: () => [] },
});

const rows = reactive(props.employees.map((e) => ({ ...e })));
const searchQuery = ref('');
const statusFilter = ref('Aktif');
const unitFilter = ref('');
const isSaving = ref(false);
const saveError = ref('');
const successMessage = ref('');

const jkOptions = [
    { value: 'L', label: 'L' },
    { value: 'P', label: 'P' },
];
const bpjsOptions = ['Ya', 'Tidak'];
const statusOptions = ['Aktif', 'Pensiun', 'Non-Aktif'];
const dapodikOptions = ['Aktif', 'Tidak Aktif'];

const filteredRows = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return rows.filter((r) => {
        if (statusFilter.value && (r.status_keaktifan || 'Aktif').toLowerCase() !== statusFilter.value.toLowerCase()) {
            return false;
        }
        if (unitFilter.value && (r.unit_kerja || '').toLowerCase() !== unitFilter.value.toLowerCase()) {
            return false;
        }
        if (q) {
            return (
                (r.nama || '').toLowerCase().includes(q) ||
                (r.nik || '').toLowerCase().includes(q) ||
                (r.nipy || '').toLowerCase().includes(q) ||
                (r.jabatan || '').toLowerCase().includes(q) ||
                (r.skill || '').toLowerCase().includes(q)
            );
        }
        return true;
    });
});

function saveAll() {
    if (isSaving.value || rows.length === 0) return;
    saveError.value = '';
    successMessage.value = '';
    isSaving.value = true;

    router.post('/staff/inline-update', {
        employees: rows.map((r) => ({
            id: r.id,
            nipy: r.nipy || null,
            nama: r.nama || '',
            gelar_depan: r.gelar_depan || null,
            gelar_belakang: r.gelar_belakang || null,
            nik: r.nik || null,
            jk: r.jk || null,
            tempat_lahir: r.tempat_lahir || null,
            tanggal_lahir: r.tanggal_lahir || null,
            no_wa: r.no_wa || null,
            email: r.email || null,
            kepemilikan_bpjs: r.kepemilikan_bpjs || null,
            penanggung_bpjs: r.penanggung_bpjs || null,
            skill: r.skill || null,
            status_keaktifan: r.status_keaktifan || 'Aktif',
            keterangan_tidak_aktif: r.keterangan_tidak_aktif || null,
            keaktifan_dapodik: r.keaktifan_dapodik || null,
            unit_keaktifan_dapodik: r.unit_keaktifan_dapodik || null,
            tmt_pengangkatan: r.tmt_pengangkatan || null,
            tst_pengangkatan: r.tst_pengangkatan || null,
        })),
    }, {
        preserveScroll: true,
        onSuccess: (page) => {
            isSaving.value = false;
            successMessage.value = page.props.flash?.success || 'Perubahan data pegawai berhasil disimpan.';
        },
        onError: (errors) => {
            isSaving.value = false;
            saveError.value = Object.values(errors)[0] || 'Gagal menyimpan perubahan massal.';
        },
    });
}
</script>

<template>
    <div class="flex-1 overflow-y-auto p-4 md:p-margin-desktop pb-28 md:pb-margin-desktop bg-white min-h-screen">
        <Head title="Edit Massal Data Pegawai - Foundation Data Center" />

        <div class="max-w-[1600px] mx-auto space-y-4">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <Link
                        href="/staff"
                        class="inline-flex items-center gap-1.5 text-xs sm:text-sm font-semibold text-slate-600 hover:text-emerald-900 mb-1"
                    >
                        <span class="material-symbols-outlined text-[18px]">arrow_back</span>
                        <span>Kembali ke Data Pegawai</span>
                    </Link>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                        Edit Massal Data Pegawai
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-500">
                        Edit langsung tabel data pegawai lalu klik <strong>Simpan Perubahan</strong> sekaligus ({{ filteredRows.length }} dari {{ rows.length }} pegawai tampil).
                    </p>
                </div>

                <button
                    type="button"
                    :disabled="isSaving"
                    @click="saveAll"
                    class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-xs sm:text-sm font-bold shadow-xs cursor-pointer disabled:opacity-60 shrink-0"
                >
                    <span class="material-symbols-outlined text-[18px]" :class="{ 'animate-spin': isSaving }">
                        {{ isSaving ? 'sync' : 'save' }}
                    </span>
                    <span>{{ isSaving ? 'Menyimpan...' : 'Simpan Perubahan' }}</span>
                </button>
            </div>

            <!-- Alerts -->
            <div v-if="successMessage" class="p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200 text-xs sm:text-sm font-semibold text-emerald-900">
                {{ successMessage }}
            </div>
            <div v-if="saveError" class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-xs sm:text-sm font-semibold text-rose-800">
                {{ saveError }}
            </div>

            <!-- Filter Bar -->
            <div class="bg-slate-50 border border-slate-200 rounded-2xl p-3 flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                <div class="relative flex-1 min-w-0">
                    <span class="material-symbols-outlined text-[18px] text-slate-400 absolute left-3 top-1/2 -translate-y-1/2">search</span>
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari nama, NIK, NIPY, jabatan, atau skill..."
                        class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm focus:outline-none focus:border-emerald-700"
                    />
                </div>
                <select v-model="unitFilter" class="sm:w-48 px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-700">
                    <option value="">Semua Unit Kerja</option>
                    <option v-for="u in availableUnits" :key="u" :value="u">{{ u }}</option>
                </select>
                <select v-model="statusFilter" class="sm:w-40 px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-700">
                    <option value="">Semua Status</option>
                    <option v-for="s in statusOptions" :key="s" :value="s">{{ s }}</option>
                </select>
            </div>

            <!-- Editable Spreadsheet Table -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="overflow-x-auto max-h-[68vh]">
                    <table class="w-full border-collapse text-xs">
                        <thead class="sticky top-0 z-20 bg-emerald-900 text-white">
                            <tr>
                                <th class="sticky left-0 z-30 bg-emerald-900 py-3 px-3 text-left font-bold min-w-[200px] border-r border-emerald-800">Nama Lengkap</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[130px]">NIPY</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[110px]">Gelar Depan</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[120px]">Gelar Blkg</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[165px]">NIK</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[75px]">JK</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[140px]">Tempat Lahir</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[140px]">Tgl Lahir</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[140px]">No. WA</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[180px]">Email</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[100px]">BPJS</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[130px]">Penanggung BPJS</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[220px]">Skill / Keahlian</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[120px]">Status</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[120px]">Dapodik</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[140px]">TMT Pengangkatan</th>
                                <th class="py-3 px-2.5 text-left font-bold min-w-[140px]">TST Pengangkatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <tr v-for="row in filteredRows" :key="row.id" class="hover:bg-emerald-50/30">
                                <td class="sticky left-0 z-10 bg-white p-1.5 border-r border-slate-200">
                                    <input v-model="row.nama" type="text" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg font-semibold text-slate-900 focus:border-emerald-700 focus:outline-none" />
                                </td>
                                <td class="p-1.5"><input v-model="row.nipy" type="text" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg font-mono focus:border-emerald-700 focus:outline-none" /></td>
                                <td class="p-1.5"><input v-model="row.gelar_depan" type="text" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:border-emerald-700 focus:outline-none" /></td>
                                <td class="p-1.5"><input v-model="row.gelar_belakang" type="text" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:border-emerald-700 focus:outline-none" /></td>
                                <td class="p-1.5"><input v-model="row.nik" type="text" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg font-mono focus:border-emerald-700 focus:outline-none" /></td>
                                <td class="p-1.5">
                                    <select v-model="row.jk" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg bg-white focus:border-emerald-700 focus:outline-none">
                                        <option v-for="o in jkOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                                    </select>
                                </td>
                                <td class="p-1.5"><input v-model="row.tempat_lahir" type="text" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:border-emerald-700 focus:outline-none" /></td>
                                <td class="p-1.5"><input v-model="row.tanggal_lahir" type="date" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:border-emerald-700 focus:outline-none" /></td>
                                <td class="p-1.5"><input v-model="row.no_wa" type="text" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:border-emerald-700 focus:outline-none" /></td>
                                <td class="p-1.5"><input v-model="row.email" type="email" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:border-emerald-700 focus:outline-none" /></td>
                                <td class="p-1.5">
                                    <select v-model="row.kepemilikan_bpjs" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg bg-white focus:border-emerald-700 focus:outline-none">
                                        <option value="">-</option>
                                        <option v-for="b in bpjsOptions" :key="b" :value="b">{{ b }}</option>
                                    </select>
                                </td>
                                <td class="p-1.5"><input v-model="row.penanggung_bpjs" type="text" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:border-emerald-700 focus:outline-none" /></td>
                                <td class="p-1.5"><input v-model="row.skill" type="text" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:border-emerald-700 focus:outline-none" /></td>
                                <td class="p-1.5">
                                    <select v-model="row.status_keaktifan" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg bg-white focus:border-emerald-700 focus:outline-none">
                                        <option v-for="s in statusOptions" :key="s" :value="s">{{ s }}</option>
                                    </select>
                                </td>
                                <td class="p-1.5">
                                    <select v-model="row.keaktifan_dapodik" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg bg-white focus:border-emerald-700 focus:outline-none">
                                        <option value="">-</option>
                                        <option v-for="d in dapodikOptions" :key="d" :value="d">{{ d }}</option>
                                    </select>
                                </td>
                                <td class="p-1.5"><input v-model="row.tmt_pengangkatan" type="date" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:border-emerald-700 focus:outline-none" /></td>
                                <td class="p-1.5"><input v-model="row.tst_pengangkatan" type="date" class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:border-emerald-700 focus:outline-none" /></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, reactive, computed, nextTick, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    EMPLOYEE_SKILL_GROUPS,
    parseEmployeeSkills,
    serializeEmployeeSkills,
} from './staffHelpers';

defineOptions({ layout: AppLayout });

const props = defineProps({
    availableUnits: { type: Array, default: () => [] },
    schoolUnits: { type: Array, default: () => [] },
    departments: { type: Array, default: () => [] },
});

const activeTab = ref('identitas');
const tabs = [
    { id: 'identitas', label: 'Identitas', icon: 'badge' },
    { id: 'alamat', label: 'Alamat', icon: 'home' },
    { id: 'keluarga', label: 'Keluarga', icon: 'family_restroom' },
    { id: 'kepegawaian', label: 'Kepegawaian', icon: 'work' },
];

const toast = reactive({ show: false, type: 'success', title: '', message: '' });
let toastTimer = null;
function showToast(type, message, title = null) {
    if (!message) return;
    if (toastTimer) clearTimeout(toastTimer);
    toast.type = type;
    toast.title = title || (type === 'success' ? 'Berhasil' : 'Terjadi Kesalahan');
    toast.message = message;
    toast.show = true;
    toastTimer = setTimeout(() => {
        toast.show = false;
    }, 4500);
}

const form = useForm({
    // Identitas Pokok
    nama: '',
    gelar_depan: '',
    gelar_belakang: '',
    nipy: '',
    nik: '',
    jk: 'L',
    tempat_lahir: '',
    tanggal_lahir: '',
    no_wa: '',
    email: '',
    kepemilikan_bpjs: 'Tidak',
    penanggung_bpjs: 'Tidak Ada',
    skill: '',

    // Alamat
    jalan_domisili: '',
    rt_rw_domisili: '',
    dusun_domisili: '',
    desa_domisili: '',
    kecamatan_domisili: '',
    kab_domisili: '',
    provinsi_domisili: '',
    jalan_tinggal: '',
    rt_rw_tinggal: '',
    dusun_tinggal: '',
    desa_tinggal: '',
    kecamatan_tinggal: '',
    kabupaten_tinggal: '',
    provinsi_tinggal: '',
    status_rumah: '',

    // Keluarga
    status_pernikahan: '',
    nama_suami_istri: '',
    ttl_suami_istri: '',
    pekerjaan_suami_istri: '',
    tanggal_menikah: '',
    jumlah_anak: '',
    nama_ayah: '',
    nama_ibu: '',
    alamat_orangtua: '',
    kontak_darurat: '',
    hubungan_kontak_darurat: '',

    // Kepegawaian & Penugasan Awal
    status_keaktifan: 'Aktif',
    keterangan_tidak_aktif: '',
    tmt_pengangkatan: '',
    tst_pengangkatan: '',
    keaktifan_dapodik: 'Tidak Aktif',
    unit_keaktifan_dapodik: '',
    jenjang_kepegawaian: '',
    tmt_kenaikan_jenjang: '',
    unit_kerja: '',
    jabatan: '',
    jenis_kepegawaian: '',
    tmt_jabatan: '',
});

const statusKeaktifanOptions = ['Aktif', 'Pensiun', 'Non-Aktif'];
const statusPernikahanOptions = ['Belum Menikah', 'Menikah', 'Cerai Hidup', 'Cerai Mati'];
const jenjangOptions = ['GTY', 'GTT', 'PTY', 'PTT', 'Honorer'];
const jenisKepegawaianOptions = ['Tenaga Pendidik', 'Tenaga Kependidikan', 'Struktural / Manajemen'];

const jabatanOptions = computed(() => {
    const selectedUnit = form.unit_kerja.trim().toLowerCase();
    if (!selectedUnit) return [];
    const matchUnit = props.schoolUnits.find((u) => (u.name || '').toLowerCase() === selectedUnit);
    if (matchUnit?.positions?.length) return matchUnit.positions;
    const matchDept = props.departments.find((d) => (d.name || '').toLowerCase() === selectedUnit);
    return matchDept?.positions || [];
});

watch(
    () => form.kepemilikan_bpjs,
    (val) => {
        if (val === 'Tidak' && (!form.penanggung_bpjs || form.penanggung_bpjs === '')) {
            form.penanggung_bpjs = 'Tidak Ada';
        } else if (val === 'Ya' && form.penanggung_bpjs === 'Tidak Ada') {
            form.penanggung_bpjs = '';
        }
    }
);

function copyDomisiliToTinggal() {
    form.jalan_tinggal = form.jalan_domisili;
    form.rt_rw_tinggal = form.rt_rw_domisili;
    form.dusun_tinggal = form.dusun_domisili;
    form.desa_tinggal = form.desa_domisili;
    form.kecamatan_tinggal = form.kecamatan_domisili;
    form.kabupaten_tinggal = form.kab_domisili;
    form.provinsi_tinggal = form.provinsi_domisili;
    showToast('success', 'Alamat tinggal disamakan dengan alamat domisili.');
}

// Multi-select Skill / Keahlian Operasional
const selectedSkills = ref([]);
const skillDropdownOpen = ref(false);
const skillSearchQuery = ref('');

const filteredSkillGroups = computed(() => {
    const q = skillSearchQuery.value.trim().toLowerCase();
    if (!q) return EMPLOYEE_SKILL_GROUPS;
    return EMPLOYEE_SKILL_GROUPS
        .map((grp) => ({
            group: grp.group,
            items: grp.group.toLowerCase().includes(q)
                ? grp.items
                : grp.items.filter((item) => item.toLowerCase().includes(q)),
        }))
        .filter((grp) => grp.items.length > 0);
});

function isSkillSelected(itemName) {
    return selectedSkills.value.some((s) => s.name === itemName);
}

function syncFormSkill() {
    form.skill = serializeEmployeeSkills(selectedSkills.value);
}

function togglePresetSkill(itemName, groupName) {
    if (itemName === 'Lainnya') {
        const idx = selectedSkills.value.findIndex((s) => s.name === 'Lainnya');
        if (idx !== -1) {
            selectedSkills.value.splice(idx, 1);
            syncFormSkill();
        } else {
            addLainnyaSkill();
        }
        return;
    }

    const idx = selectedSkills.value.findIndex((s) => s.name === itemName);
    if (idx !== -1) {
        selectedSkills.value.splice(idx, 1);
    } else {
        selectedSkills.value.push({ uid: `${Date.now()}-${itemName}`, name: itemName, group: groupName, detail: '' });
    }
    syncFormSkill();
}

function addLainnyaSkill() {
    selectedSkills.value.push({ uid: `${Date.now()}-${Math.random()}`, name: 'Lainnya', group: 'Lainnya', detail: '' });
    syncFormSkill();
}

function removeSelectedSkill(idx) {
    selectedSkills.value.splice(idx, 1);
    syncFormSkill();
}

const currentTabIndex = computed(() => tabs.findIndex((t) => t.id === activeTab.value));

function validateAndSubmit() {
    form.clearErrors();
    syncFormSkill();

    const requiredFields = [
        { key: 'nama', label: 'Nama Lengkap' },
        { key: 'nik', label: 'NIK' },
        { key: 'jk', label: 'Jenis Kelamin' },
        { key: 'tempat_lahir', label: 'Tempat Lahir' },
        { key: 'tanggal_lahir', label: 'Tanggal Lahir' },
        { key: 'no_wa', label: 'No. WhatsApp' },
        { key: 'email', label: 'Email' },
        { key: 'kepemilikan_bpjs', label: 'Kepemilikan BPJS' },
        { key: 'penanggung_bpjs', label: 'Penanggung BPJS' },
    ];

    let firstMissing = null;
    for (const f of requiredFields) {
        if (!form[f.key] || String(form[f.key]).trim() === '') {
            form.setError(f.key, `${f.label} wajib diisi.`);
            if (!firstMissing) firstMissing = f;
        }
    }

    if (firstMissing) {
        activeTab.value = 'identitas';
        showToast('error', `Lengkapi kolom wajib pada tab Identitas (${firstMissing.label}).`, 'Data Belum Lengkap');
        nextTick(() => {
            const el = document.getElementById(`field-${firstMissing.key}`);
            if (el) {
                el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                el.focus();
            }
        });
        return;
    }

    form.post('/staff', {
        preserveScroll: true,
        onError: (errs) => {
            showToast('error', Object.values(errs)[0] || 'Terdapat isian yang belum valid.', 'Gagal Menyimpan');
            activeTab.value = 'identitas';
        },
    });
}
</script>

<template>
    <div class="flex-1 overflow-y-auto p-4 md:p-margin-desktop pb-28 md:pb-margin-desktop bg-white min-h-screen">
        <Head title="Tambah Pegawai Baru - Foundation Data Center" />

        <div class="max-w-[1200px] mx-auto space-y-5">
            <!-- Header Bar -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1">
                    <Link
                        href="/staff"
                        class="inline-flex items-center gap-1.5 text-xs sm:text-sm font-semibold text-slate-600 hover:text-emerald-900"
                    >
                        <span class="material-symbols-outlined text-[18px]">arrow_back</span>
                        <span>Kembali ke Data Pegawai</span>
                    </Link>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                        Tambah Pegawai Baru
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-500">
                        Input profil identitas, alamat, keluarga, dan kepegawaian awal secara manual.
                    </p>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <Link
                        href="/staff"
                        class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 text-xs sm:text-sm font-semibold"
                    >
                        Batal
                    </Link>
                    <button
                        type="button"
                        :disabled="form.processing"
                        @click="validateAndSubmit"
                        class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-xs sm:text-sm font-bold shadow-xs cursor-pointer disabled:opacity-60"
                    >
                        <span class="material-symbols-outlined text-[18px]" :class="{ 'animate-spin': form.processing }">
                            {{ form.processing ? 'sync' : 'save' }}
                        </span>
                        <span>{{ form.processing ? 'Menyimpan...' : 'Simpan Pegawai' }}</span>
                    </button>
                </div>
            </div>

            <!-- Tabs Navigation -->
            <div class="bg-slate-100 p-1.5 rounded-2xl sm:rounded-full inline-flex items-center gap-1 overflow-x-auto max-w-full border border-slate-200/90">
                <button
                    v-for="tab in tabs"
                    :key="tab.id"
                    type="button"
                    @click="activeTab = tab.id"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl sm:rounded-full text-xs sm:text-[13px] transition-all cursor-pointer shrink-0"
                    :class="activeTab === tab.id
                        ? 'bg-emerald-900 text-yellow-200 font-bold shadow-xs'
                        : 'text-slate-600 hover:text-slate-900 font-semibold'"
                >
                    <span class="material-symbols-outlined text-[17px]">{{ tab.icon }}</span>
                    <span>{{ tab.label }}</span>
                </button>
            </div>

            <!-- Form Container -->
            <div class="bg-white rounded-3xl border border-slate-200/90 p-5 sm:p-6 shadow-xs space-y-6">
                <!-- TAB 1: IDENTITAS -->
                <div v-show="activeTab === 'identitas'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="md:col-span-2 pb-2 border-b border-slate-100">
                        <h3 class="text-xs sm:text-sm font-bold text-slate-900 uppercase tracking-wider">Data Identitas Pokok</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Kolom bertanda <span class="text-rose-600 font-bold">*</span> wajib diisi.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            Nama Lengkap <span class="text-rose-600">*</span>
                        </label>
                        <input
                            id="field-nama"
                            v-model="form.nama"
                            type="text"
                            placeholder="Nama lengkap tanpa gelar"
                            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-sm focus:outline-none focus:border-emerald-700"
                            :class="{ 'border-rose-500': form.errors.nama }"
                        />
                        <p v-if="form.errors.nama" class="text-rose-600 text-xs mt-1">{{ form.errors.nama }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">NIPY</label>
                        <input
                            v-model="form.nipy"
                            type="text"
                            placeholder="Nomor Induk Pegawai Yayasan (opsional)"
                            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-sm font-mono focus:outline-none focus:border-emerald-700"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Gelar Depan</label>
                        <input v-model="form.gelar_depan" type="text" placeholder="Contoh: Dr., H." class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-sm focus:outline-none focus:border-emerald-700" />
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Gelar Belakang</label>
                        <input v-model="form.gelar_belakang" type="text" placeholder="Contoh: S.Pd., M.Pd." class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-sm focus:outline-none focus:border-emerald-700" />
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            NIK <span class="text-rose-600">*</span>
                        </label>
                        <input
                            id="field-nik"
                            v-model="form.nik"
                            type="text"
                            placeholder="16 digit NIK KTP"
                            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-sm font-mono focus:outline-none focus:border-emerald-700"
                            :class="{ 'border-rose-500': form.errors.nik }"
                        />
                        <p v-if="form.errors.nik" class="text-rose-600 text-xs mt-1">{{ form.errors.nik }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            Jenis Kelamin <span class="text-rose-600">*</span>
                        </label>
                        <select
                            id="field-jk"
                            v-model="form.jk"
                            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-sm focus:outline-none focus:border-emerald-700"
                        >
                            <option value="L">Laki-laki</option>
                            <option value="P">Perempuan</option>
                        </select>
                        <p v-if="form.errors.jk" class="text-rose-600 text-xs mt-1">{{ form.errors.jk }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            Tempat Lahir <span class="text-rose-600">*</span>
                        </label>
                        <input
                            id="field-tempat_lahir"
                            v-model="form.tempat_lahir"
                            type="text"
                            placeholder="Kota / Kabupaten"
                            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-sm focus:outline-none focus:border-emerald-700"
                            :class="{ 'border-rose-500': form.errors.tempat_lahir }"
                        />
                        <p v-if="form.errors.tempat_lahir" class="text-rose-600 text-xs mt-1">{{ form.errors.tempat_lahir }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            Tanggal Lahir <span class="text-rose-600">*</span>
                        </label>
                        <input
                            id="field-tanggal_lahir"
                            v-model="form.tanggal_lahir"
                            type="date"
                            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-sm focus:outline-none focus:border-emerald-700"
                            :class="{ 'border-rose-500': form.errors.tanggal_lahir }"
                        />
                        <p v-if="form.errors.tanggal_lahir" class="text-rose-600 text-xs mt-1">{{ form.errors.tanggal_lahir }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            No. WhatsApp <span class="text-rose-600">*</span>
                        </label>
                        <input
                            id="field-no_wa"
                            v-model="form.no_wa"
                            type="text"
                            placeholder="08xxxxxxxxxx"
                            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-sm focus:outline-none focus:border-emerald-700"
                            :class="{ 'border-rose-500': form.errors.no_wa }"
                        />
                        <p v-if="form.errors.no_wa" class="text-rose-600 text-xs mt-1">{{ form.errors.no_wa }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            Email <span class="text-rose-600">*</span>
                        </label>
                        <input
                            id="field-email"
                            v-model="form.email"
                            type="email"
                            placeholder="nama@email.com"
                            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-sm focus:outline-none focus:border-emerald-700"
                            :class="{ 'border-rose-500': form.errors.email }"
                        />
                        <p v-if="form.errors.email" class="text-rose-600 text-xs mt-1">{{ form.errors.email }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            Kepemilikan BPJS <span class="text-rose-600">*</span>
                        </label>
                        <select
                            id="field-kepemilikan_bpjs"
                            v-model="form.kepemilikan_bpjs"
                            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-sm focus:outline-none focus:border-emerald-700"
                        >
                            <option value="Ya">Ya</option>
                            <option value="Tidak">Tidak</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            Penanggung BPJS <span class="text-rose-600">*</span>
                        </label>
                        <input
                            id="field-penanggung_bpjs"
                            v-model="form.penanggung_bpjs"
                            type="text"
                            placeholder="Yayasan / Mandiri / Tidak Ada"
                            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-sm focus:outline-none focus:border-emerald-700"
                            :class="{ 'border-rose-500': form.errors.penanggung_bpjs }"
                        />
                        <p v-if="form.errors.penanggung_bpjs" class="text-rose-600 text-xs mt-1">{{ form.errors.penanggung_bpjs }}</p>
                    </div>

                    <!-- Skill / Keahlian Operasional -->
                    <div class="md:col-span-2 space-y-2.5 pt-2">
                        <div class="flex items-center justify-between gap-2">
                            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider">Skill / Keahlian Operasional</label>
                            <span class="text-[11px] text-slate-500">Bisa pilih lebih dari 1 + rincian langsung</span>
                        </div>

                        <div class="relative">
                            <button
                                type="button"
                                @click="skillDropdownOpen = !skillDropdownOpen"
                                class="w-full px-3.5 py-2.5 bg-white border border-slate-300 hover:border-emerald-700 rounded-xl text-xs sm:text-sm text-left flex items-center justify-between gap-2 cursor-pointer"
                            >
                                <span :class="selectedSkills.length > 0 ? 'font-semibold text-slate-900' : 'text-slate-400'">
                                    {{ selectedSkills.length > 0 ? `${selectedSkills.length} keahlian dipilih` : 'Pilih keahlian operasional sekolah...' }}
                                </span>
                                <span class="material-symbols-outlined text-[19px] text-slate-500" :class="{ 'rotate-180': skillDropdownOpen }">expand_more</span>
                            </button>

                            <div
                                v-if="skillDropdownOpen"
                                class="mt-1.5 bg-white rounded-2xl border border-slate-200 shadow-lg overflow-hidden"
                            >
                                <div class="p-2.5 border-b border-slate-100 bg-slate-50">
                                    <input
                                        v-model="skillSearchQuery"
                                        type="text"
                                        placeholder="Cari skill..."
                                        class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs sm:text-sm focus:outline-none focus:border-emerald-700"
                                    />
                                </div>
                                <div class="max-h-60 overflow-y-auto p-2 space-y-2">
                                    <div v-for="grp in filteredSkillGroups" :key="`c-${grp.group}`" class="space-y-1">
                                        <div class="px-2.5 py-1 text-[10.5px] font-extrabold uppercase tracking-wider text-emerald-800 bg-emerald-50 rounded-lg">{{ grp.group }}</div>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-1">
                                            <button
                                                v-for="item in grp.items"
                                                :key="`c-${grp.group}-${item}`"
                                                type="button"
                                                @click="togglePresetSkill(item, grp.group)"
                                                class="px-2.5 py-2 rounded-xl text-left text-xs font-semibold flex items-center justify-between gap-2 cursor-pointer"
                                                :class="isSkillSelected(item) ? 'bg-emerald-900 text-yellow-200' : 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-100'"
                                            >
                                                <span class="truncate">{{ item }}</span>
                                                <span class="material-symbols-outlined text-[16px]">{{ isSkillSelected(item) ? 'check_circle' : 'add_circle_outline' }}</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div class="px-3 py-2 border-t border-slate-100 bg-slate-50 flex items-center justify-between">
                                    <button type="button" @click="addLainnyaSkill()" class="px-2.5 py-1 rounded-lg bg-white border border-emerald-200 text-[11px] font-bold text-emerald-900 cursor-pointer">+ Tambah Lainnya</button>
                                    <button type="button" @click="skillDropdownOpen = false" class="px-3 py-1 rounded-lg bg-emerald-900 text-yellow-200 text-[11px] font-bold cursor-pointer">Selesai</button>
                                </div>
                            </div>
                        </div>

                        <div v-if="selectedSkills.length > 0" class="space-y-2">
                            <div
                                v-for="(entry, idx) in selectedSkills"
                                :key="entry.uid"
                                class="p-2.5 rounded-xl border border-emerald-200 bg-emerald-50/40 flex flex-col sm:flex-row sm:items-center gap-2"
                            >
                                <div class="sm:w-52 shrink-0">
                                    <span class="block text-[10px] font-bold uppercase text-emerald-700">{{ entry.group }}</span>
                                    <span class="block text-xs font-extrabold text-slate-900">{{ entry.name }}</span>
                                </div>
                                <div class="flex-1 flex items-center gap-2">
                                    <input
                                        v-model="entry.detail"
                                        @input="syncFormSkill"
                                        type="text"
                                        :placeholder="entry.name === 'Lainnya' ? 'Tuliskan nama/rincian keahlian...' : 'Rincian langsung (opsional)...'"
                                        class="flex-1 px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs focus:outline-none focus:border-emerald-700"
                                    />
                                    <button type="button" @click="removeSelectedSkill(idx)" class="p-2 rounded-xl bg-white border border-slate-200 text-slate-400 hover:text-rose-600 cursor-pointer">
                                        <span class="material-symbols-outlined text-[16px] leading-none">close</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB 2: ALAMAT -->
                <div v-show="activeTab === 'alamat'" class="space-y-5">
                    <div>
                        <h3 class="text-xs sm:text-sm font-bold text-slate-900 uppercase tracking-wider mb-3">Alamat Domisili (KTP)</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                            <input v-model="form.jalan_domisili" type="text" placeholder="Jalan / Perumahan" class="md:col-span-2 px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                            <input v-model="form.rt_rw_domisili" type="text" placeholder="RT / RW (contoh: 001/002)" class="px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                            <input v-model="form.dusun_domisili" type="text" placeholder="Dusun / Dukuh" class="px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                            <input v-model="form.desa_domisili" type="text" placeholder="Desa / Kelurahan" class="px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                            <input v-model="form.kecamatan_domisili" type="text" placeholder="Kecamatan" class="px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                            <input v-model="form.kab_domisili" type="text" placeholder="Kabupaten / Kota" class="px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                            <input v-model="form.provinsi_domisili" type="text" placeholder="Provinsi" class="px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                        </div>
                    </div>

                    <div class="pt-4 border-t border-slate-100">
                        <div class="flex items-center justify-between gap-2 mb-3">
                            <h3 class="text-xs sm:text-sm font-bold text-slate-900 uppercase tracking-wider">Alamat Tinggal Saat Ini</h3>
                            <button type="button" @click="copyDomisiliToTinggal" class="px-3 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-xs font-bold text-emerald-900 cursor-pointer">
                                Samakan dengan Domisili
                            </button>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                            <input v-model="form.jalan_tinggal" type="text" placeholder="Jalan / Perumahan" class="md:col-span-2 px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                            <input v-model="form.rt_rw_tinggal" type="text" placeholder="RT / RW" class="px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                            <input v-model="form.dusun_tinggal" type="text" placeholder="Dusun" class="px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                            <input v-model="form.desa_tinggal" type="text" placeholder="Desa / Kelurahan" class="px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                            <input v-model="form.kecamatan_tinggal" type="text" placeholder="Kecamatan" class="px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                            <input v-model="form.kabupaten_tinggal" type="text" placeholder="Kabupaten / Kota" class="px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                            <input v-model="form.provinsi_tinggal" type="text" placeholder="Provinsi" class="px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                            <input v-model="form.status_rumah" type="text" placeholder="Status Rumah (Milik Sendiri / Sewa / Asrama)" class="md:col-span-2 px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                        </div>
                    </div>
                </div>

                <!-- TAB 3: KELUARGA -->
                <div v-show="activeTab === 'keluarga'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="md:col-span-2 pb-2 border-b border-slate-100">
                        <h3 class="text-xs sm:text-sm font-bold text-slate-900 uppercase tracking-wider">Data Keluarga & Kontak Darurat</h3>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Status Pernikahan</label>
                        <select v-model="form.status_pernikahan" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm bg-white">
                            <option value="">-- Pilih Status --</option>
                            <option v-for="s in statusPernikahanOptions" :key="s" :value="s">{{ s }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Nama Suami / Istri</label>
                        <input v-model="form.nama_suami_istri" type="text" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Pekerjaan Suami / Istri</label>
                        <input v-model="form.pekerjaan_suami_istri" type="text" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Jumlah Anak</label>
                        <input v-model="form.jumlah_anak" type="number" min="0" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Nama Ayah Kandung</label>
                        <input v-model="form.nama_ayah" type="text" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Nama Ibu Kandung</label>
                        <input v-model="form.nama_ibu" type="text" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Kontak Darurat</label>
                        <input v-model="form.kontak_darurat" type="text" placeholder="Nomor HP keluarga dekat" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Hubungan Kontak Darurat</label>
                        <input v-model="form.hubungan_kontak_darurat" type="text" placeholder="Contoh: Istri / Ayah / Kakak" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                    </div>
                </div>

                <!-- TAB 4: KEPEGAWAIAN & PENUGASAN AWAL -->
                <div v-show="activeTab === 'kepegawaian'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="md:col-span-2 pb-2 border-b border-slate-100">
                        <h3 class="text-xs sm:text-sm font-bold text-slate-900 uppercase tracking-wider">Status Kepegawaian & Penugasan Awal</h3>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Status Keaktifan</label>
                        <select v-model="form.status_keaktifan" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm bg-white">
                            <option v-for="st in statusKeaktifanOptions" :key="st" :value="st">{{ st }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">TMT Pengangkatan</label>
                        <input v-model="form.tmt_pengangkatan" type="date" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Jenjang Kepegawaian Awal</label>
                        <select v-model="form.jenjang_kepegawaian" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm bg-white">
                            <option value="">-- Opsional --</option>
                            <option v-for="j in jenjangOptions" :key="j" :value="j">{{ j }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">TMT Kenaikan Jenjang</label>
                        <input v-model="form.tmt_kenaikan_jenjang" type="date" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Unit Kerja Awal</label>
                        <select v-model="form.unit_kerja" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm bg-white">
                            <option value="">-- Pilih Unit Kerja --</option>
                            <option v-for="u in availableUnits" :key="u" :value="u">{{ u }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Jabatan Awal</label>
                        <input
                            v-model="form.jabatan"
                            list="create-jabatan-list"
                            type="text"
                            placeholder="Guru Kelas / Kepala Unit / Staff TU"
                            class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm"
                        />
                        <datalist id="create-jabatan-list">
                            <option v-for="j in jabatanOptions" :key="j" :value="j" />
                        </datalist>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Jenis Kepegawaian</label>
                        <select v-model="form.jenis_kepegawaian" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm bg-white">
                            <option value="">-- Opsional --</option>
                            <option v-for="jp in jenisKepegawaianOptions" :key="jp" :value="jp">{{ jp }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Keaktifan Dapodik</label>
                        <select v-model="form.keaktifan_dapodik" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs sm:text-sm bg-white">
                            <option value="Aktif">Aktif</option>
                            <option value="Tidak Aktif">Tidak Aktif</option>
                        </select>
                    </div>
                </div>

                <!-- Tab Step Navigation -->
                <div class="pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
                    <button
                        v-if="currentTabIndex > 0"
                        type="button"
                        @click="activeTab = tabs[currentTabIndex - 1].id"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-slate-300 text-xs sm:text-sm font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                        <span class="material-symbols-outlined text-[17px]">chevron_left</span>
                        <span>Sebelumnya</span>
                    </button>
                    <div v-else></div>

                    <div class="flex items-center gap-2">
                        <button
                            v-if="currentTabIndex < tabs.length - 1"
                            type="button"
                            @click="activeTab = tabs[currentTabIndex + 1].id"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs sm:text-sm font-bold text-slate-800 cursor-pointer"
                        >
                            <span>Lanjut: {{ tabs[currentTabIndex + 1].label }}</span>
                            <span class="material-symbols-outlined text-[17px]">chevron_right</span>
                        </button>
                        <button
                            type="button"
                            :disabled="form.processing"
                            @click="validateAndSubmit"
                            class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-xs sm:text-sm font-bold shadow-xs cursor-pointer disabled:opacity-60"
                        >
                            <span class="material-symbols-outlined text-[18px]">save</span>
                            <span>{{ form.processing ? 'Menyimpan...' : 'Simpan Pegawai' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Toast Notification -->
        <Teleport to="body">
            <div
                v-if="toast.show"
                class="fixed top-5 right-4 z-[9999] max-w-sm bg-white rounded-2xl shadow-2xl border p-4 flex items-start gap-3"
                :class="toast.type === 'success' ? 'border-emerald-200' : 'border-rose-200'"
            >
                <span class="material-symbols-outlined text-[20px]" :class="toast.type === 'success' ? 'text-emerald-700' : 'text-rose-600'">
                    {{ toast.type === 'success' ? 'check_circle' : 'error' }}
                </span>
                <div class="text-xs">
                    <p class="font-bold text-slate-900">{{ toast.title }}</p>
                    <p class="text-slate-600 mt-0.5">{{ toast.message }}</p>
                </div>
            </div>
        </Teleport>
    </div>
</template>

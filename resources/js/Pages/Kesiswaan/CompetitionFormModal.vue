<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    editing: {
        type: Object,
        default: null,
    },
    availableUnits: {
        type: Array,
        default: () => [],
    },
    employees: {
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
    defaultAcademicYearId: {
        type: [Number, String],
        default: '',
    },
    defaultUnit: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['close', 'success']);

const NAMA_LOMBA_PRESETS = ['OSN', 'MAPSI', 'FLS2N'];
const PENYELENGGARA_PRESETS = ['Pemerintah', 'Sekolah Swasta', 'Sekolah Negeri', 'Organisasi'];

const isEditing = computed(() => Boolean(props.editing));

const namaLombaChoice = ref('');
const penyelenggaraChoice = ref('');

const form = useForm({
    academic_year_id: '',
    unit: '',
    nama_lomba: '',
    mata_lomba: '',
    penyelenggara: '',
    pembina_id: '',
    tanggal_mulai: '',
    tanggal_selesai: '',
    is_berjenjang: true,
    tingkat: 'Kabupaten/Kota',
    kategori: 'Akademik',
    lokasi: '',
    catatan: '',
});

const preservedLegacyPembina = computed(() => {
    if (!isEditing.value || !props.editing?.pembina_id || !props.editing?.pembina_name) return null;
    const pid = Number(props.editing.pembina_id);
    if (props.employees.some((e) => Number(e.id) === pid)) return null;
    return { id: pid, name: props.editing.pembina_name };
});

function onNamaLombaChoiceChange() {
    if (namaLombaChoice.value === '__custom__') {
        if (NAMA_LOMBA_PRESETS.includes(form.nama_lomba)) {
            form.nama_lomba = '';
        }
    } else {
        form.nama_lomba = namaLombaChoice.value;
    }
}

function onPenyelenggaraChoiceChange() {
    if (penyelenggaraChoice.value === '__custom__') {
        if (PENYELENGGARA_PRESETS.includes(form.penyelenggara)) {
            form.penyelenggara = '';
        }
    } else {
        form.penyelenggara = penyelenggaraChoice.value;
    }
}

watch(
    () => props.show,
    (open) => {
        if (!open) return;
        form.clearErrors();

        if (props.editing) {
            form.academic_year_id = props.editing.academic_year_id || '';
            form.unit = props.editing.unit || '';
            form.nama_lomba = props.editing.nama_lomba || '';
            form.mata_lomba = props.editing.mata_lomba || '';
            form.penyelenggara = props.editing.penyelenggara || '';
            form.pembina_id = props.editing.pembina_id ? Number(props.editing.pembina_id) : '';
            form.tanggal_mulai = props.editing.tanggal_mulai || '';
            form.tanggal_selesai = props.editing.tanggal_selesai || '';
            form.is_berjenjang = Boolean(props.editing.is_berjenjang);
            form.tingkat = props.editing.tingkat || 'Kabupaten/Kota';
            form.kategori = props.editing.kategori || 'Akademik';
            form.lokasi = props.editing.lokasi || '';
            form.catatan = props.editing.catatan || '';

            namaLombaChoice.value = !form.nama_lomba
                ? ''
                : (NAMA_LOMBA_PRESETS.includes(form.nama_lomba) ? form.nama_lomba : '__custom__');
            penyelenggaraChoice.value = !form.penyelenggara
                ? ''
                : (PENYELENGGARA_PRESETS.includes(form.penyelenggara) ? form.penyelenggara : '__custom__');
            return;
        }

        const matchedDefaultUnit = props.defaultUnit
            ? props.availableUnits.find((u) => u.toUpperCase().includes(props.defaultUnit.toUpperCase())) || props.availableUnits[0] || ''
            : props.availableUnits[0] || '';

        form.academic_year_id = props.defaultAcademicYearId || '';
        form.unit = matchedDefaultUnit;
        form.nama_lomba = '';
        form.mata_lomba = '';
        form.penyelenggara = '';
        form.pembina_id = '';
        form.tanggal_mulai = '';
        form.tanggal_selesai = '';
        form.is_berjenjang = true;
        form.tingkat = 'Kabupaten/Kota';
        form.kategori = 'Akademik';
        form.lokasi = '';
        form.catatan = '';

        namaLombaChoice.value = '';
        penyelenggaraChoice.value = '';
    }
);

function submit() {
    if (form.processing) return;

    const payloadForm = form.transform((data) => ({
        ...data,
        academic_year_id: data.academic_year_id ? Number(data.academic_year_id) : null,
        pembina_id: data.pembina_id ? Number(data.pembina_id) : null,
        tanggal_mulai: data.tanggal_mulai || null,
        tanggal_selesai: data.tanggal_selesai || null,
    }));

    if (isEditing.value) {
        payloadForm.put(`/kesiswaan/prestasi-siswa/${props.editing.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                emit('success');
                emit('close');
            },
        });
    } else {
        payloadForm.post('/kesiswaan/prestasi-siswa', {
            preserveScroll: true,
            onSuccess: () => {
                emit('success');
                emit('close');
            },
        });
    }
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            class="fixed inset-0 z-[100] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/50 backdrop-blur-xs"
            @click.self="emit('close')"
        >
            <div class="w-full sm:max-w-2xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200 overflow-hidden max-h-[92vh] flex flex-col">
                <!-- Header -->
                <div class="px-5 py-4 border-b border-slate-100 bg-slate-50/80 flex items-center justify-between gap-3 shrink-0">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-2xl bg-emerald-900 text-yellow-200 flex items-center justify-center shrink-0 shadow-2xs">
                            <span class="material-symbols-outlined text-[21px]">emoji_events</span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-base font-extrabold text-slate-900 truncate">
                                {{ isEditing ? 'Edit Data Lomba' : 'Tambah Daftar Lomba' }}
                            </h3>
                            <p class="text-[11.5px] text-slate-500 font-medium truncate">
                                Kesiswaan • Prestasi Siswa
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="emit('close')"
                        class="w-8 h-8 rounded-full hover:bg-slate-200/70 text-slate-400 hover:text-slate-700 flex items-center justify-center transition-colors cursor-pointer shrink-0"
                    >
                        <span class="material-symbols-outlined text-[20px]">close</span>
                    </button>
                </div>

                <!-- Form -->
                <form @submit.prevent="submit" class="p-5 sm:p-6 space-y-4 overflow-y-auto">
                    <!-- Unit & Tahun Ajaran -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Unit <span class="text-rose-500">*</span>
                            </label>
                            <select
                                v-model="form.unit"
                                required
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            >
                                <option value="">-- Pilih Unit --</option>
                                <option v-for="u in availableUnits" :key="u" :value="u">{{ u }}</option>
                                <option v-if="form.unit && !availableUnits.includes(form.unit)" :value="form.unit">{{ form.unit }}</option>
                            </select>
                            <p v-if="form.errors.unit" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.unit }}</p>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Tahun Ajaran
                            </label>
                            <select
                                v-model="form.academic_year_id"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            >
                                <option value="">-- Umum / Tanpa TA --</option>
                                <option v-for="ay in academicYears" :key="ay.id" :value="ay.id">
                                    {{ ay.name }} ({{ ay.semester }})
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Baris Kategori, Jenis Lomba, Tingkat -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Kategori <span class="text-rose-500">*</span>
                            </label>
                            <select
                                v-model="form.kategori"
                                required
                                class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                            >
                                <option v-for="kat in kategoriOptions" :key="kat" :value="kat">{{ kat }}</option>
                            </select>
                            <p v-if="form.errors.kategori" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.kategori }}</p>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Jenis Lomba <span class="text-rose-500">*</span>
                            </label>
                            <div class="grid grid-cols-2 gap-1.5">
                                <button
                                    type="button"
                                    @click="form.is_berjenjang = true"
                                    :class="[
                                        'py-2 px-2 rounded-xl border text-[11px] font-bold transition-all cursor-pointer',
                                        form.is_berjenjang
                                            ? 'bg-emerald-900 text-yellow-200 border-emerald-900'
                                            : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100',
                                    ]"
                                >
                                    Berjenjang
                                </button>
                                <button
                                    type="button"
                                    @click="form.is_berjenjang = false"
                                    :class="[
                                        'py-2 px-2 rounded-xl border text-[11px] font-bold transition-all cursor-pointer',
                                        !form.is_berjenjang
                                            ? 'bg-slate-800 text-white border-slate-800'
                                            : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100',
                                    ]"
                                >
                                    Non-Jenjang
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Tingkat <span class="text-rose-500">*</span>
                            </label>
                            <select
                                v-model="form.tingkat"
                                required
                                class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                            >
                                <option v-for="tk in tingkatOptions" :key="tk" :value="tk">{{ tk }}</option>
                                <option v-if="form.tingkat && !tingkatOptions.includes(form.tingkat)" :value="form.tingkat">{{ form.tingkat }}</option>
                            </select>
                            <p v-if="form.errors.tingkat" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.tingkat }}</p>
                        </div>
                    </div>

                    <!-- Nama Lomba / Kompetisi (Dropdown OSN/MAPSI/FLS2N + Isi Sendiri) -->
                    <div class="space-y-2">
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                            Nama Lomba / Kompetisi <span class="text-rose-500">*</span>
                        </label>
                        <select
                            v-model="namaLombaChoice"
                            @change="onNamaLombaChoiceChange"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                        >
                            <option value="">-- Pilih Nama Lomba --</option>
                            <option v-for="item in NAMA_LOMBA_PRESETS" :key="item" :value="item">{{ item }}</option>
                            <option value="__custom__">Isi Sendiri / Lainnya...</option>
                        </select>
                        <input
                            v-if="namaLombaChoice === '__custom__'"
                            v-model="form.nama_lomba"
                            type="text"
                            required
                            maxlength="180"
                            placeholder="Ketik nama lomba / kompetisi sendiri..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-emerald-400 bg-emerald-50/30 text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                        />
                        <p v-if="form.errors.nama_lomba" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.nama_lomba }}</p>
                    </div>

                    <!-- Cabang Lomba -->
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            Cabang Lomba
                        </label>
                        <input
                            v-model="form.mata_lomba"
                            type="text"
                            maxlength="150"
                            placeholder="Misal: Matematika, IPA, Tahfidz, Menyanyi Solo, Panahan..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                        />
                        <p v-if="form.errors.mata_lomba" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.mata_lomba }}</p>
                    </div>

                    <!-- Penyelenggara (Dropdown + Isi Sendiri) & Pembina (Dropdown Pegawai) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div class="space-y-2">
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                                Penyelenggara
                            </label>
                            <select
                                v-model="penyelenggaraChoice"
                                @change="onPenyelenggaraChoiceChange"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                            >
                                <option value="">-- Pilih Penyelenggara --</option>
                                <option v-for="p in PENYELENGGARA_PRESETS" :key="p" :value="p">{{ p }}</option>
                                <option value="__custom__">Isi Sendiri / Lainnya...</option>
                            </select>
                            <input
                                v-if="penyelenggaraChoice === '__custom__'"
                                v-model="form.penyelenggara"
                                type="text"
                                maxlength="150"
                                placeholder="Ketik nama penyelenggara..."
                                class="w-full px-3.5 py-2.5 rounded-xl border border-emerald-400 bg-emerald-50/30 text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-emerald-600"
                            />
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Pembina
                            </label>
                            <select
                                v-model="form.pembina_id"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            >
                                <option value="">-- Pilih Pembina (Daftar Pegawai) --</option>
                                <option v-if="preservedLegacyPembina" :value="preservedLegacyPembina.id">
                                    {{ preservedLegacyPembina.name }} (Saat ini)
                                </option>
                                <option v-for="emp in employees" :key="emp.id" :value="emp.id">
                                    {{ emp.name }}
                                </option>
                            </select>
                            <p v-if="form.errors.pembina_id" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.pembina_id }}</p>
                        </div>
                    </div>

                    <!-- Lokasi, Tanggal Mulai, Tanggal Selesai -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Lokasi
                            </label>
                            <input
                                v-model="form.lokasi"
                                type="text"
                                maxlength="150"
                                placeholder="Misal: Karanganyar / Daring"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-emerald-600"
                            />
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Tanggal Mulai
                            </label>
                            <input
                                v-model="form.tanggal_mulai"
                                type="date"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-emerald-600"
                            />
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Tanggal Selesai (Opsional)
                            </label>
                            <input
                                v-model="form.tanggal_selesai"
                                type="date"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-emerald-600"
                            />
                            <p v-if="form.errors.tanggal_selesai" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.tanggal_selesai }}</p>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            Catatan (Opsional)
                        </label>
                        <textarea
                            v-model="form.catatan"
                            rows="2"
                            maxlength="1000"
                            placeholder="Keterangan tambahan mengenai pelaksanaan lomba..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-emerald-600 resize-y"
                        ></textarea>
                    </div>

                    <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
                        <button
                            type="button"
                            @click="emit('close')"
                            :disabled="form.processing"
                            class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs sm:text-sm font-semibold transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-xs sm:text-sm font-bold shadow-xs border border-emerald-950/30 transition-all cursor-pointer disabled:opacity-50"
                        >
                            <span v-if="form.processing" class="material-symbols-outlined animate-spin text-[17px]">progress_activity</span>
                            <span v-else class="material-symbols-outlined text-[17px]">save</span>
                            <span>{{ isEditing ? 'Simpan Perubahan' : 'Simpan Lomba' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>

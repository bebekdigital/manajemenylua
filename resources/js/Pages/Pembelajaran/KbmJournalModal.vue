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
    presetClassroom: {
        type: Object,
        default: null,
    },
    selectedDate: {
        type: String,
        required: true,
    },
    classrooms: {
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

const emit = defineEmits(['close', 'success']);

const useManualGuru = ref(false);
const jamOptions = Array.from({ length: 12 }, (_, idx) => idx + 1);

const form = useForm({
    classroom_id: '',
    tanggal: props.selectedDate,
    jam_mulai: 1,
    jam_selesai: 2,
    employee_id: '',
    guru_name: '',
    mapel: '',
    materi: '',
    jumlah_hadir: '',
    jumlah_total: '',
    catatan: '',
});

const isEditing = computed(() => Boolean(props.editing));

const computedDurasiJp = computed(() => {
    const start = Number(form.jam_mulai);
    const end = Number(form.jam_selesai || form.jam_mulai);
    if (!start || start < 1) return null;
    if (!end || end < start) return 1;
    return end - start + 1;
});

const selectedClassroom = computed(() => {
    const cid = Number(form.classroom_id);
    if (!cid) return null;
    if (props.presetClassroom && Number(props.presetClassroom.id) === cid) {
        return props.presetClassroom;
    }
    return props.classrooms.find((c) => Number(c.id) === cid) || null;
});

watch(
    () => props.show,
    (visible) => {
        if (!visible) return;
        form.clearErrors();

        if (props.editing) {
            const hasEmpId = Boolean(props.editing.employee_id);
            useManualGuru.value = !hasEmpId;
            form.classroom_id = props.editing.classroom_id || '';
            form.tanggal = props.editing.tanggal || props.selectedDate;
            form.jam_mulai = props.editing.jam_mulai ?? '';
            form.jam_selesai = props.editing.jam_selesai ?? props.editing.jam_mulai ?? '';
            form.employee_id = props.editing.employee_id || '';
            form.guru_name = hasEmpId ? '' : (props.editing.guru_name || '');
            form.mapel = props.editing.mapel || '';
            form.materi = props.editing.materi || '';
            form.jumlah_hadir = props.editing.jumlah_hadir ?? '';
            form.jumlah_total = props.editing.jumlah_total ?? '';
            form.catatan = props.editing.catatan || '';
            return;
        }

        const initialClass = props.presetClassroom || props.classrooms[0] || null;
        const totalSiswa = initialClass?.total_siswa ?? '';
        useManualGuru.value = false;
        form.classroom_id = initialClass?.id || '';
        form.tanggal = props.selectedDate;
        form.jam_mulai = 1;
        form.jam_selesai = 2;
        form.employee_id = '';
        form.guru_name = '';
        form.mapel = '';
        form.materi = '';
        form.jumlah_hadir = totalSiswa !== '' && Number(totalSiswa) > 0 ? totalSiswa : '';
        form.jumlah_total = totalSiswa !== '' ? totalSiswa : '';
        form.catatan = '';
    }
);

watch(
    () => form.jam_mulai,
    (startVal) => {
        const start = Number(startVal);
        const end = Number(form.jam_selesai);
        if (start && (!end || end < start)) {
            form.jam_selesai = start;
        }
    }
);

watch(
    () => form.classroom_id,
    (newClassroomId) => {
        if (isEditing.value) return;
        const cls = props.classrooms.find((c) => Number(c.id) === Number(newClassroomId));
        if (!cls) return;
        const totalSiswa = cls.total_siswa ?? '';
        form.jumlah_total = totalSiswa !== '' ? totalSiswa : '';
        if (totalSiswa !== '' && Number(totalSiswa) > 0) {
            form.jumlah_hadir = totalSiswa;
        }
    }
);

watch(useManualGuru, (manual) => {
    if (manual) {
        form.employee_id = '';
    } else {
        form.guru_name = '';
    }
});

function setAllPresent() {
    const total = Number(form.jumlah_total || selectedClassroom.value?.total_siswa || 0);
    if (total > 0) {
        form.jumlah_hadir = total;
        if (!form.jumlah_total) {
            form.jumlah_total = total;
        }
    }
}

function submit() {
    form.clearErrors();

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            emit('success', isEditing.value ? 'Catatan Jurnal KBM berhasil diperbarui.' : 'Jurnal KBM berhasil dicatat.');
            emit('close');
        },
    };

    if (isEditing.value) {
        form.put(`/pembelajaran/jurnal-kbm/${props.editing.id}`, options);
    } else {
        form.post('/pembelajaran/jurnal-kbm', options);
    }
}
</script>

<template>
    <div>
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
                            <span class="material-symbols-outlined text-[21px]">edit_note</span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-base font-extrabold text-slate-900 truncate">
                                {{ isEditing ? 'Edit Jurnal KBM' : 'Catat Jurnal KBM Harian' }}
                            </h3>
                            <p class="text-[11.5px] text-slate-500 font-medium truncate">
                                Kegiatan Belajar Mengajar • {{ form.tanggal }}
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
                    <!-- Kelas & Tanggal -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Kelas <span class="text-rose-500">*</span>
                            </label>
                            <select
                                v-model="form.classroom_id"
                                :disabled="isEditing || Boolean(presetClassroom)"
                                required
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white disabled:bg-slate-100 text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            >
                                <option value="">-- Pilih Kelas --</option>
                                <option v-for="c in classrooms" :key="c.id" :value="c.id">
                                    {{ c.name }} ({{ c.unit }})
                                </option>
                            </select>
                            <p v-if="form.errors.classroom_id" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.classroom_id }}</p>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Tanggal <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="form.tanggal"
                                type="date"
                                required
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            />
                            <p v-if="form.errors.tanggal" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.tanggal }}</p>
                        </div>
                    </div>

                    <!-- Rentang Jam Ke & Durasi JP + Guru -->
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-3.5">
                        <div class="sm:col-span-5">
                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                                    Jam Ke s.d. Jam Ke
                                </label>
                                <span
                                    v-if="computedDurasiJp"
                                    class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-900 border border-emerald-300 text-[10.5px] font-extrabold"
                                >
                                    Durasi: {{ computedDurasiJp }} JP
                                </span>
                            </div>
                            <div class="flex items-center gap-2">
                                <select
                                    v-model="form.jam_mulai"
                                    class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                >
                                    <option value="">-</option>
                                    <option v-for="j in jamOptions" :key="`s-${j}`" :value="j">Jam {{ j }}</option>
                                </select>
                                <span class="text-xs font-bold text-slate-500 shrink-0">s.d.</span>
                                <select
                                    v-model="form.jam_selesai"
                                    class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                >
                                    <option value="">-</option>
                                    <option
                                        v-for="j in jamOptions"
                                        :key="`e-${j}`"
                                        :value="j"
                                        :disabled="form.jam_mulai && j < Number(form.jam_mulai)"
                                    >
                                        Jam {{ j }}
                                    </option>
                                </select>
                            </div>
                            <p v-if="form.errors.jam_mulai || form.errors.jam_selesai" class="text-[11px] text-rose-600 font-medium mt-1">
                                {{ form.errors.jam_mulai || form.errors.jam_selesai }}
                            </p>
                        </div>

                        <div class="sm:col-span-7">
                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                                    Guru Pengajar <span class="text-rose-500">*</span>
                                </label>
                                <button
                                    type="button"
                                    @click="useManualGuru = !useManualGuru"
                                    class="text-[11px] font-bold text-emerald-700 hover:text-emerald-900 cursor-pointer"
                                >
                                    {{ useManualGuru ? 'Pilih dari Pegawai' : 'Input Nama Manual' }}
                                </button>
                            </div>
                            <select
                                v-if="!useManualGuru"
                                v-model="form.employee_id"
                                :required="!useManualGuru"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            >
                                <option value="">-- Pilih Guru --</option>
                                <option v-for="emp in employees" :key="emp.id" :value="emp.id">
                                    {{ emp.name }}
                                </option>
                            </select>
                            <input
                                v-else
                                v-model="form.guru_name"
                                type="text"
                                :required="useManualGuru"
                                placeholder="Ketik nama guru pengajar..."
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            />
                            <p v-if="form.errors.employee_id || form.errors.guru_name" class="text-[11px] text-rose-600 font-medium mt-1">
                                {{ form.errors.employee_id || form.errors.guru_name }}
                            </p>
                        </div>
                    </div>

                    <!-- Mata Pelajaran & Jumlah Kehadiran -->
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-3.5">
                        <div class="sm:col-span-6">
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Mata Pelajaran <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="form.mapel"
                                type="text"
                                list="kbm-mapel-suggestions"
                                required
                                placeholder="Pilih atau ketik mapel..."
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            />
                            <datalist id="kbm-mapel-suggestions">
                                <option v-for="m in mapelSuggestions" :key="m" :value="m" />
                            </datalist>
                            <p v-if="form.errors.mapel" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.mapel }}</p>
                        </div>

                        <div class="sm:col-span-3">
                            <div class="flex items-center justify-between gap-1 mb-1.5">
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                                    Hadir <span class="text-rose-500">*</span>
                                </label>
                                <button
                                    v-if="selectedClassroom?.total_siswa > 0 || Number(form.jumlah_total) > 0"
                                    type="button"
                                    @click="setAllPresent"
                                    class="text-[10.5px] font-bold text-emerald-700 hover:text-emerald-900 cursor-pointer"
                                >
                                    Hadir Semua
                                </button>
                            </div>
                            <input
                                v-model="form.jumlah_hadir"
                                type="number"
                                min="0"
                                max="1000"
                                required
                                placeholder="0"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            />
                            <p v-if="form.errors.jumlah_hadir" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.jumlah_hadir }}</p>
                        </div>

                        <div class="sm:col-span-3">
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Total Siswa
                            </label>
                            <input
                                v-model="form.jumlah_total"
                                type="number"
                                min="0"
                                max="1000"
                                placeholder="Opsional"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            />
                            <p v-if="form.errors.jumlah_total" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.jumlah_total }}</p>
                        </div>
                    </div>

                    <!-- Materi Pembelajaran -->
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            Materi Pembelajaran <span class="text-rose-500">*</span>
                        </label>
                        <textarea
                            v-model="form.materi"
                            rows="3"
                            required
                            placeholder="Tuliskan pokok bahasan / materi yang diajarkan hari ini..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                        ></textarea>
                        <p v-if="form.errors.materi" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.materi }}</p>
                    </div>

                    <!-- Catatan -->
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            Catatan (Opsional)
                        </label>
                        <textarea
                            v-model="form.catatan"
                            rows="3"
                            placeholder="Catatan kejadian kelas, ketidakhadiran siswa, kendala KBM, atau tindak lanjut..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                        ></textarea>
                        <p v-if="form.errors.catatan" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.catatan }}</p>
                    </div>

                    <!-- Footer Actions -->
                    <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
                        <button
                            type="button"
                            @click="emit('close')"
                            class="px-4 py-2.5 rounded-full border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer transition-colors"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-full bg-emerald-900 hover:bg-emerald-800 disabled:opacity-60 text-xs font-bold text-yellow-200 cursor-pointer transition-colors shadow-xs"
                        >
                            <span class="material-symbols-outlined text-[16px]">save</span>
                            <span>{{ form.processing ? 'Menyimpan...' : isEditing ? 'Simpan Perubahan' : 'Simpan Jurnal' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

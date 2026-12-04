<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    competition: {
        type: Object,
        default: null,
    },
    editing: {
        type: Object,
        default: null,
    },
    students: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['close', 'success']);

const isEditing = computed(() => Boolean(props.editing));
const studentSearch = ref('');
const showAllUnits = ref(false);

const peringkatSuggestions = [
    'Juara 1',
    'Juara 2',
    'Juara 3',
    'Juara Harapan 1',
    'Juara Harapan 2',
    'Juara Harapan 3',
    'Medali Emas',
    'Medali Perak',
    'Medali Perunggu',
    'Juara Umum',
    'Finalis',
];

const form = useForm({
    student_id: '',
    cabang_lomba: '',
    is_winner: false,
    peringkat: '',
    catatan: '',
});

function getUnitKey(name) {
    const u = String(name || '').toUpperCase().trim();
    if (u.includes('SDIT') || u.includes('SD IT') || u === 'SD') return 'SDIT';
    if (u.includes('SMPIT') || u.includes('SMP IT') || u === 'SMP') return 'SMPIT';
    if (u.includes('SMAIT') || u.includes('SMA IT') || u === 'SMA') return 'SMAIT';
    if (u.includes('PPTQ') || u.includes('PESANTREN') || u.includes('PONDOK')) return 'PPTQ';
    return u;
}

const filteredStudents = computed(() => {
    const compUnitKey = getUnitKey(props.competition?.unit);
    const q = studentSearch.value.toLowerCase().trim();

    return props.students.filter((s) => {
        if (!showAllUnits.value && compUnitKey) {
            const matchFormal = getUnitKey(s.unit) === compUnitKey;
            const matchPesantren = compUnitKey === 'PPTQ' && (
                getUnitKey(s.unit_pesantren) === 'PPTQ' ||
                String(s.program || '').toUpperCase().includes('BOARDING')
            );
            if (!matchFormal && !matchPesantren && Number(s.id) !== Number(form.student_id)) {
                return false;
            }
        }

        if (q) {
            return (
                (s.nama || '').toLowerCase().includes(q) ||
                (s.nisn || '').toLowerCase().includes(q) ||
                (s.kelas || '').toLowerCase().includes(q)
            );
        }
        return true;
    });
});

watch(
    () => props.show,
    (open) => {
        if (!open) return;
        form.clearErrors();
        studentSearch.value = '';
        showAllUnits.value = false;

        if (props.editing) {
            form.student_id = props.editing.student_id || '';
            form.cabang_lomba = props.editing.cabang_lomba || '';
            form.is_winner = Boolean(props.editing.is_winner);
            form.peringkat = props.editing.peringkat || '';
            form.catatan = props.editing.catatan || '';
            return;
        }

        form.student_id = '';
        form.cabang_lomba = '';
        form.is_winner = false;
        form.peringkat = '';
        form.catatan = '';
    }
);

function submit() {
    if (form.processing || !props.competition) return;

    const payloadForm = form.transform((data) => ({
        ...data,
        peringkat: data.is_winner ? (data.peringkat || null) : null,
    }));

    if (isEditing.value) {
        payloadForm.put(`/kesiswaan/prestasi-siswa/${props.competition.id}/participants/${props.editing.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                emit('success');
                emit('close');
            },
        });
    } else {
        payloadForm.post(`/kesiswaan/prestasi-siswa/${props.competition.id}/participants`, {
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
            v-if="show && competition"
            class="fixed inset-0 z-[105] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/50 backdrop-blur-xs"
            @click.self="emit('close')"
        >
            <div class="w-full sm:max-w-lg bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200 overflow-hidden max-h-[92vh] flex flex-col">
                <!-- Header -->
                <div class="px-5 py-4 border-b border-slate-100 bg-slate-50/80 flex items-center justify-between gap-3 shrink-0">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-2xl bg-emerald-900 text-yellow-200 flex items-center justify-center shrink-0 shadow-2xs">
                            <span class="material-symbols-outlined text-[21px]">person_add</span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-base font-extrabold text-slate-900 truncate">
                                {{ isEditing ? 'Edit Peserta / Pemenang' : 'Tambah Peserta Lomba' }}
                            </h3>
                            <p class="text-[11.5px] text-slate-500 font-medium truncate">
                                {{ competition.nama_lomba }}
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
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                                Pilih Siswa <span class="text-rose-500">*</span>
                            </label>
                            <label v-if="!isEditing" class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-600 cursor-pointer">
                                <input v-model="showAllUnits" type="checkbox" class="rounded border-slate-300 text-emerald-700 focus:ring-emerald-600" />
                                <span>Semua Unit</span>
                            </label>
                        </div>

                        <div v-if="!isEditing" class="relative mb-2">
                            <span class="material-symbols-outlined text-[17px] text-slate-400 absolute left-3 top-1/2 -translate-y-1/2">search</span>
                            <input
                                v-model="studentSearch"
                                type="text"
                                placeholder="Cari nama, NISN, atau kelas..."
                                class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs text-slate-800 focus:bg-white focus:outline-none focus:border-emerald-600"
                            />
                        </div>

                        <select
                            v-model="form.student_id"
                            :disabled="isEditing"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white disabled:bg-slate-100 text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                        >
                            <option value="">-- Pilih Siswa ({{ filteredStudents.length }} tersedia) --</option>
                            <option v-for="s in filteredStudents" :key="s.id" :value="s.id">
                                {{ s.nama }}{{ s.kelas ? ` (${s.kelas})` : '' }} — {{ s.unit || '-' }}
                            </option>
                        </select>
                        <p v-if="form.errors.student_id" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.student_id }}</p>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            Cabang / Bidang Lomba (Opsional)
                        </label>
                        <input
                            v-model="form.cabang_lomba"
                            type="text"
                            maxlength="150"
                            placeholder="Misal: Matematika, MHQ 5 Juz, Kaligrafi, Panahan..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-emerald-600"
                        />
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            Status Keikutsertaan <span class="text-rose-500">*</span>
                        </label>
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                @click="form.is_winner = false"
                                :class="[
                                    'py-2.5 px-3 rounded-xl border text-xs font-bold flex items-center justify-center gap-1.5 transition-all cursor-pointer',
                                    !form.is_winner
                                        ? 'bg-slate-800 text-white border-slate-800'
                                        : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100',
                                ]"
                            >
                                <span class="material-symbols-outlined text-[16px]">person</span>
                                <span>Peserta</span>
                            </button>
                            <button
                                type="button"
                                @click="form.is_winner = true"
                                :class="[
                                    'py-2.5 px-3 rounded-xl border text-xs font-bold flex items-center justify-center gap-1.5 transition-all cursor-pointer',
                                    form.is_winner
                                        ? 'bg-amber-400 text-amber-950 border-amber-500'
                                        : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100',
                                ]"
                            >
                                <span class="material-symbols-outlined text-[16px]">emoji_events</span>
                                <span>Pemenang / Juara</span>
                            </button>
                        </div>
                    </div>

                    <div v-if="form.is_winner" class="p-3.5 rounded-2xl bg-amber-50/70 border border-amber-200 space-y-2">
                        <label class="block text-[11px] font-bold text-amber-900 uppercase tracking-wider">
                            Peringkat / Gelar Juara <span class="text-rose-500">*</span>
                        </label>
                        <input
                            v-model="form.peringkat"
                            list="peringkat-suggestions"
                            type="text"
                            required
                            maxlength="80"
                            placeholder="Misal: Juara 1, Juara 2, Medali Emas..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-amber-300 bg-white text-xs sm:text-sm font-bold text-slate-900 focus:outline-none focus:border-amber-500"
                        />
                        <datalist id="peringkat-suggestions">
                            <option v-for="p in peringkatSuggestions" :key="p" :value="p" />
                        </datalist>
                        <p v-if="form.errors.peringkat" class="text-[11px] text-rose-600 font-medium">{{ form.errors.peringkat }}</p>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                            Catatan (Opsional)
                        </label>
                        <textarea
                            v-model="form.catatan"
                            rows="2"
                            maxlength="255"
                            placeholder="Catatan prestasi atau pembinaan..."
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
                            <span>{{ isEditing ? 'Simpan Perubahan' : 'Tambahkan' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { getGenderBadgeClass } from '@/Utils/studentBadges';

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
    student_ids: [],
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

const existingStudentIds = computed(() => {
    const set = new Set();
    (props.competition?.participants || []).forEach((p) => {
        if (p.student_id) set.add(Number(p.student_id));
    });
    return set;
});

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
            if (!matchFormal && !matchPesantren) {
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

const selectableVisibleIds = computed(() => {
    return filteredStudents.value
        .filter((s) => !existingStudentIds.value.has(Number(s.id)))
        .map((s) => Number(s.id));
});

const allVisibleSelected = computed(() => {
    if (selectableVisibleIds.value.length === 0) return false;
    return selectableVisibleIds.value.every((id) => form.student_ids.includes(id));
});

function toggleStudent(studentId) {
    const id = Number(studentId);
    if (existingStudentIds.value.has(id)) return;
    const idx = form.student_ids.indexOf(id);
    if (idx === -1) {
        form.student_ids.push(id);
    } else {
        form.student_ids.splice(idx, 1);
    }
}

function toggleSelectAllVisible() {
    if (allVisibleSelected.value) {
        const visibleSet = new Set(selectableVisibleIds.value);
        form.student_ids = form.student_ids.filter((id) => !visibleSet.has(id));
    } else {
        const next = new Set(form.student_ids);
        selectableVisibleIds.value.forEach((id) => next.add(id));
        form.student_ids = Array.from(next);
    }
}

watch(
    () => props.show,
    (open) => {
        if (!open) return;
        form.clearErrors();
        studentSearch.value = '';
        showAllUnits.value = false;

        if (props.editing) {
            form.student_ids = props.editing.student_id ? [Number(props.editing.student_id)] : [];
            form.is_winner = Boolean(props.editing.is_winner);
            form.peringkat = props.editing.peringkat || '';
            form.catatan = props.editing.catatan || '';
            return;
        }

        form.student_ids = [];
        form.is_winner = false;
        form.peringkat = '';
        form.catatan = '';
    }
);

function submit() {
    if (form.processing || !props.competition) return;
    if (!isEditing.value && form.student_ids.length === 0) return;

    const payloadForm = form.transform((data) => ({
        student_ids: data.student_ids,
        is_winner: data.is_winner,
        peringkat: data.is_winner ? (data.peringkat || null) : null,
        catatan: data.catatan || null,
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
            <div class="w-full sm:max-w-xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200 overflow-hidden max-h-[92vh] flex flex-col">
                <!-- Header -->
                <div class="px-5 py-4 border-b border-slate-100 bg-slate-50/80 flex items-center justify-between gap-3 shrink-0">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-2xl bg-emerald-900 text-yellow-200 flex items-center justify-center shrink-0 shadow-2xs">
                            <span class="material-symbols-outlined text-[21px]">group_add</span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-base font-extrabold text-slate-900 truncate">
                                {{ isEditing ? 'Edit Peserta / Pemenang' : 'Tambah Peserta Lomba' }}
                            </h3>
                            <p class="text-[11.5px] text-slate-500 font-medium truncate">
                                {{ competition.nama_lomba }}{{ competition.mata_lomba ? ` — ${competition.mata_lomba}` : '' }}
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
                    <!-- Edit Mode: 1 Siswa Tetap -->
                    <div v-if="isEditing" class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200">
                        <div class="text-[10.5px] font-bold uppercase tracking-wider text-slate-500 mb-1">Siswa</div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-sm font-extrabold text-slate-900">{{ editing.student_name }}</span>
                            <span v-if="editing.student_kelas" class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[10.5px] font-bold text-slate-700">
                                {{ editing.student_kelas }}
                            </span>
                        </div>
                    </div>

                    <!-- Create Mode: Multi-Select Checklist Siswa -->
                    <div v-else class="space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                                Pilih Siswa <span class="text-rose-500">*</span>
                            </label>
                            <div class="flex items-center gap-3">
                                <span
                                    v-if="form.student_ids.length > 0"
                                    class="px-2 py-0.5 rounded-full bg-emerald-100 border border-emerald-300 text-[10.5px] font-bold text-emerald-950"
                                >
                                    {{ form.student_ids.length }} dipilih
                                </span>
                                <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-600 cursor-pointer">
                                    <input v-model="showAllUnits" type="checkbox" class="rounded border-slate-300 text-emerald-700 focus:ring-emerald-600" />
                                    <span>Semua Unit</span>
                                </label>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <div class="relative flex-1 min-w-0">
                                <span class="material-symbols-outlined text-[17px] text-slate-400 absolute left-3 top-1/2 -translate-y-1/2">search</span>
                                <input
                                    v-model="studentSearch"
                                    type="text"
                                    placeholder="Cari nama, NISN, atau kelas..."
                                    class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs text-slate-800 focus:bg-white focus:outline-none focus:border-emerald-600"
                                />
                            </div>
                            <button
                                v-if="selectableVisibleIds.length > 0"
                                type="button"
                                @click="toggleSelectAllVisible"
                                class="px-3 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 shrink-0 cursor-pointer"
                            >
                                {{ allVisibleSelected ? 'Batal Semua' : `Pilih Semua (${selectableVisibleIds.length})` }}
                            </button>
                        </div>

                        <div class="max-h-56 overflow-y-auto rounded-2xl border border-slate-200 divide-y divide-slate-100 bg-white">
                            <template v-if="filteredStudents.length > 0">
                                <label
                                    v-for="s in filteredStudents"
                                    :key="s.id"
                                    :class="[
                                        'flex items-center justify-between gap-2.5 px-3 py-2.5 text-xs transition-colors',
                                        existingStudentIds.has(Number(s.id))
                                            ? 'bg-slate-50 text-slate-400 cursor-not-allowed'
                                            : form.student_ids.includes(Number(s.id))
                                                ? 'bg-emerald-50/70 cursor-pointer'
                                                : 'hover:bg-slate-50 cursor-pointer',
                                    ]"
                                    @click.prevent="toggleStudent(s.id)"
                                >
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <input
                                            type="checkbox"
                                            :checked="form.student_ids.includes(Number(s.id)) || existingStudentIds.has(Number(s.id))"
                                            :disabled="existingStudentIds.has(Number(s.id))"
                                            class="rounded border-slate-300 text-emerald-700 focus:ring-emerald-600 shrink-0 pointer-events-none"
                                        />
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="font-bold truncate" :class="existingStudentIds.has(Number(s.id)) ? 'text-slate-400' : 'text-slate-900'">
                                                    {{ s.nama }}
                                                </span>
                                                <span
                                                    v-if="s.jk"
                                                    :class="['px-1.5 py-0.2 rounded text-[9.5px] font-bold border shrink-0', getGenderBadgeClass(s.jk)]"
                                                >
                                                    {{ s.jk }}
                                                </span>
                                            </div>
                                            <div class="text-[10.5px] text-slate-400 truncate">
                                                {{ s.kelas ? `Kelas ${s.kelas}` : 'Belum ada kelas' }} • {{ s.unit || '-' }}
                                            </div>
                                        </div>
                                    </div>
                                    <span
                                        v-if="existingStudentIds.has(Number(s.id))"
                                        class="px-2 py-0.5 rounded-md bg-slate-200/80 text-[10px] font-bold text-slate-500 shrink-0"
                                    >
                                        Sudah ikut
                                    </span>
                                </label>
                            </template>
                            <div v-else class="py-8 text-center text-xs text-slate-400">
                                Tidak ada siswa yang cocok dengan pencarian/unit ini.
                            </div>
                        </div>

                        <p v-if="form.errors.student_ids || form.errors.student_id" class="text-[11px] text-rose-600 font-medium">
                            {{ form.errors.student_ids || form.errors.student_id }}
                        </p>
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
                            :disabled="form.processing || (!isEditing && form.student_ids.length === 0)"
                            class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-xs sm:text-sm font-bold shadow-xs border border-emerald-950/30 transition-all cursor-pointer disabled:opacity-50"
                        >
                            <span v-if="form.processing" class="material-symbols-outlined animate-spin text-[17px]">progress_activity</span>
                            <span v-else class="material-symbols-outlined text-[17px]">save</span>
                            <span>
                                {{ isEditing ? 'Simpan Perubahan' : `Tambahkan${form.student_ids.length > 0 ? ` (${form.student_ids.length})` : ''}` }}
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>

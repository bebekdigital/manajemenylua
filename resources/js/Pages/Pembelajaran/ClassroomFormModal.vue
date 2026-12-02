<script setup>
import { computed, watch } from 'vue';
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
    academicYearId: {
        type: Number,
        default: null,
    },
    academicYearLabel: {
        type: String,
        default: '',
    },
    unitConfigs: {
        type: Array,
        default: () => [],
    },
    defaultUnit: {
        type: String,
        default: 'SDIT',
    },
    entityLabel: {
        type: String,
        default: 'Kelas',
    },
    mentorCandidates: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['close', 'success']);

const form = useForm({
    academic_year_id: props.academicYearId,
    unit: props.defaultUnit || 'SDIT',
    jenjang: 'SD',
    grade: 1,
    name: '',
    capacity: '',
    homeroom_teacher_id: '',
});

const isEditing = computed(() => Boolean(props.editing));
const mentorRoleLabel = computed(() => (props.entityLabel === 'Halaqah' ? 'Pembimbing Halaqah' : 'Wali Kelas'));

const availableUnits = computed(() => {
    const names = (props.unitConfigs || []).map((u) => u.name).filter(Boolean);
    if (form.unit && !names.includes(form.unit)) {
        names.push(form.unit);
    }
    return names.length > 0 ? names : ['SDIT', 'SMPIT', 'SMAIT', 'PPTQ'];
});

const availableJenjangs = ['SD', 'SMP', 'SMA', 'PPTQ'];

const gradeOptions = computed(() => {
    const j = (form.jenjang || '').toUpperCase();
    if (j === 'SD') return [1, 2, 3, 4, 5, 6];
    if (j === 'SMP') return [7, 8, 9];
    if (j === 'SMA') return [10, 11, 12];
    return [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
});

function inferJenjangFromUnit(unitName) {
    const cfg = (props.unitConfigs || []).find((u) => u.name === unitName);
    if (cfg?.levels?.length > 0) {
        return cfg.levels[0];
    }
    const upper = (unitName || '').toUpperCase();
    if (upper.includes('SD')) return 'SD';
    if (upper.includes('SMP')) return 'SMP';
    if (upper.includes('SMA')) return 'SMA';
    if (upper.includes('PPTQ')) return 'SMP';
    return 'SMP';
}

function detectUnitGroup(unitName) {
    const u = (unitName || '').toLowerCase().trim();
    if (!u) return '';
    if (u.includes('sdit') || u.includes('sd it') || /\bsd\b/.test(u)) return 'sdit';
    if (u.includes('smpit') || u.includes('smp it') || /\bsmp\b/.test(u)) return 'smpit';
    if (u.includes('smait') || u.includes('sma it') || /\bsma\b/.test(u)) return 'smait';
    if (u.includes('pptq') || u.includes('pesantren') || u.includes('pondok')) return 'pptq';
    return '';
}

function matchesUnitName(assignmentUnit, selectedUnit) {
    const a = (assignmentUnit || '').toLowerCase().trim();
    const b = (selectedUnit || '').toLowerCase().trim();
    if (!a || !b) return false;
    if (a === b) return true;
    if (a.length >= 4 && b.length >= 4 && (a.includes(b) || b.includes(a))) return true;
    const ga = detectUnitGroup(a);
    const gb = detectUnitGroup(b);
    return Boolean(ga && gb && ga === gb);
}

const eligibleMentors = computed(() => {
    const selectedUnit = form.unit;
    return (props.mentorCandidates || [])
        .map((candidate) => {
            const matched = (candidate.assignments || []).filter((asg) => matchesUnitName(asg.unit_kerja, selectedUnit));
            if (matched.length === 0) return null;
            const roleLabels = [...new Set(matched.map((m) => m.jabatan).filter(Boolean))];
            return {
                id: Number(candidate.id),
                name: candidate.name,
                roleLabel: roleLabels.join(', '),
            };
        })
        .filter(Boolean);
});

const preservedLegacyMentor = computed(() => {
    if (!isEditing.value || !props.editing?.homeroom_teacher_id) return null;
    const currentId = Number(props.editing.homeroom_teacher_id);
    if (eligibleMentors.value.some((m) => m.id === currentId)) return null;
    if (Number(form.homeroom_teacher_id) !== currentId) return null;
    return {
        id: currentId,
        name: props.editing.homeroom_teacher_name || `Pegawai #${currentId}`,
    };
});

function handleUnitChange() {
    const nextJenjang = inferJenjangFromUnit(form.unit);
    form.jenjang = nextJenjang;
    const validGrades = gradeOptions.value;
    if (!validGrades.includes(Number(form.grade))) {
        form.grade = validGrades[0];
    }
    if (form.homeroom_teacher_id && !eligibleMentors.value.some((m) => m.id === Number(form.homeroom_teacher_id))) {
        form.homeroom_teacher_id = '';
    }
}

function handleJenjangChange() {
    const validGrades = gradeOptions.value;
    if (!validGrades.includes(Number(form.grade))) {
        form.grade = validGrades[0];
    }
}

watch(
    () => props.show,
    (open) => {
        if (!open) return;
        form.clearErrors();

        if (props.editing) {
            form.academic_year_id = props.editing.academic_year_id || props.academicYearId;
            form.unit = props.editing.unit || 'SDIT';
            form.jenjang = props.editing.jenjang || inferJenjangFromUnit(form.unit);
            form.grade = Number(props.editing.grade || 1);
            form.name = props.editing.name || '';
            form.capacity = props.editing.capacity ?? '';
            form.homeroom_teacher_id = props.editing.homeroom_teacher_id ? Number(props.editing.homeroom_teacher_id) : '';
        } else {
            const initialUnit = props.defaultUnit && props.defaultUnit !== 'all'
                ? props.defaultUnit
                : (availableUnits.value[0] || 'SDIT');
            const initialJenjang = inferJenjangFromUnit(initialUnit);
            form.academic_year_id = props.academicYearId;
            form.unit = initialUnit;
            form.jenjang = initialJenjang;
            form.grade = initialJenjang === 'SD' ? 1 : (initialJenjang === 'SMP' ? 7 : 10);
            form.name = '';
            form.capacity = '';
            form.homeroom_teacher_id = '';
        }
    }
);

function submit() {
    if (form.processing) return;

    if (isEditing.value) {
        form.put(`/pembelajaran/kelas/${props.editing.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                emit('success');
                emit('close');
            },
        });
    } else {
        form.academic_year_id = props.academicYearId;
        form.post('/pembelajaran/kelas', {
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
            <div class="w-full sm:max-w-lg bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200 overflow-hidden max-h-[90vh] flex flex-col">
                <div class="px-5 py-4 border-b border-slate-100 bg-slate-50/80 flex items-center justify-between gap-3 shrink-0">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-2xl bg-emerald-900 text-yellow-200 flex items-center justify-center shrink-0 shadow-2xs">
                            <span class="material-symbols-outlined text-[20px]">
                                {{ isEditing ? 'edit_square' : 'meeting_room' }}
                            </span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-base font-extrabold text-slate-900 truncate">
                                {{ isEditing ? `Edit Data ${entityLabel}` : `Tambah ${entityLabel} Baru` }}
                            </h3>
                            <p class="text-[11.5px] text-slate-500 font-medium truncate">
                                Tahun Ajaran: <strong class="text-slate-700">{{ academicYearLabel || '-' }}</strong>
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

                <form @submit.prevent="submit" class="p-5 sm:p-6 space-y-4 overflow-y-auto">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Unit <span class="text-rose-500">*</span>
                            </label>
                            <select
                                v-model="form.unit"
                                @change="handleUnitChange"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            >
                                <option v-for="u in availableUnits" :key="u" :value="u">{{ u }}</option>
                            </select>
                            <p v-if="form.errors.unit" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.unit }}</p>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Jenjang <span class="text-rose-500">*</span>
                            </label>
                            <select
                                v-model="form.jenjang"
                                @change="handleJenjangChange"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            >
                                <option v-for="j in availableJenjangs" :key="j" :value="j">{{ j }}</option>
                            </select>
                            <p v-if="form.errors.jenjang" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.jenjang }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Tingkat <span class="text-rose-500">*</span>
                            </label>
                            <select
                                v-model.number="form.grade"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            >
                                <option v-for="g in gradeOptions" :key="g" :value="g">Tingkat {{ g }}</option>
                            </select>
                            <p v-if="form.errors.grade" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.grade }}</p>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Nama {{ entityLabel }} <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="form.name"
                                type="text"
                                required
                                :placeholder="entityLabel === 'Halaqah' ? 'Contoh: Halaqah Abiyu, Halaqah Umar' : 'Contoh: 7A, 5B, 8-Tahfidz'"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            />
                            <p v-if="form.errors.name" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.name }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                {{ mentorRoleLabel }} <span class="text-slate-400 font-normal normal-case">(Opsional)</span>
                            </label>
                            <select
                                v-model="form.homeroom_teacher_id"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            >
                                <option value="">-- Belum ditentukan --</option>
                                <option v-if="preservedLegacyMentor" :value="preservedLegacyMentor.id">
                                    {{ preservedLegacyMentor.name }} (Saat ini)
                                </option>
                                <option v-for="m in eligibleMentors" :key="m.id" :value="m.id">
                                    {{ m.name }}{{ m.roleLabel ? ` (${m.roleLabel})` : '' }}
                                </option>
                            </select>
                            <p v-if="eligibleMentors.length === 0" class="text-[10.5px] text-amber-700 font-medium mt-1 leading-snug">
                                Belum ada pegawai dengan penugasan {{ entityLabel === 'Halaqah' ? 'Musyrif / Pembimbing Halaqah' : 'Wali Kelas' }} pada unit {{ form.unit }}.
                            </p>
                            <p v-if="form.errors.homeroom_teacher_id" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.homeroom_teacher_id }}</p>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Kapasitas Maksimal Siswa <span class="text-slate-400 font-normal normal-case">(Opsional)</span>
                            </label>
                            <input
                                v-model="form.capacity"
                                type="number"
                                min="1"
                                max="500"
                                placeholder="Misal: 32"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            />
                            <p v-if="form.errors.capacity" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.capacity }}</p>
                        </div>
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
                            <span>{{ isEditing ? 'Simpan Perubahan' : `Simpan ${entityLabel}` }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { getGenderBadgeClass, getGenderLabel, getProgramBadgeClass } from '@/Utils/studentBadges';

const props = defineProps({
    show: Boolean,
    classId: Number,
    classroomName: {
        type: String,
        default: '',
    },
    classroomUnit: {
        type: String,
        default: '',
    },
    entityLabel: {
        type: String,
        default: 'Kelas',
    },
    academicYearId: Number,
    students: {
        type: Array,
        default: () => [],
    },
    programs: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['close', 'success']);

const filterUnit = ref('');
const filterProgram = ref('');
const filterAngkatan = ref('');
const filterJk = ref('');
const searchQuery = ref('');

const selectedStudentIds = ref([]);

function isStudentActive(student) {
    if (typeof student?.is_active_in_ta === 'boolean') {
        return student.is_active_in_ta;
    }
    const masterNorm = (student?.status_keaktifan || 'Aktif').toLowerCase().trim();
    return masterNorm === 'aktif';
}

const activeStudentsPool = computed(() => {
    return props.students.filter((student) => isStudentActive(student));
});

const availableAngkatan = computed(() => {
    const angkatans = new Set(activeStudentsPool.value.map((s) => s.angkatan).filter(Boolean));
    return Array.from(angkatans).sort((a, b) => b - a);
});

const availableUnits = computed(() => {
    const units = new Set(activeStudentsPool.value.map((s) => s.unit).filter(Boolean));
    return Array.from(units).sort();
});

const availablePrograms = computed(() => {
    const progs = new Set(activeStudentsPool.value.map((s) => s.program).filter(Boolean));
    (props.programs || []).forEach((p) => {
        if (p) progs.add(p);
    });
    return Array.from(progs).sort((a, b) => a.localeCompare(b, 'id'));
});

function getStudentClassroomIds(student) {
    if (Array.isArray(student?.classroom_ids) && student.classroom_ids.length > 0) {
        return student.classroom_ids.map(Number);
    }
    return student?.classroom_id ? [Number(student.classroom_id)] : [];
}

const availableStudentsToSelect = computed(() => {
    return activeStudentsPool.value.filter((student) => {
        if (getStudentClassroomIds(student).includes(Number(props.classId))) return false;

        if (filterUnit.value && student.unit !== filterUnit.value) return false;
        if (filterProgram.value && student.program !== filterProgram.value) return false;
        if (filterAngkatan.value && student.angkatan != filterAngkatan.value) return false;
        if (filterJk.value && student.jk !== filterJk.value) return false;
        if (searchQuery.value) {
            const query = searchQuery.value.toLowerCase();
            const matchName = student.nama && student.nama.toLowerCase().includes(query);
            const matchNisn = student.nisn && student.nisn.toLowerCase().includes(query);
            const matchKelas = student.kelas && student.kelas.toLowerCase().includes(query);
            const matchProgram = student.program && student.program.toLowerCase().includes(query);
            if (!matchName && !matchNisn && !matchKelas && !matchProgram) return false;
        }

        return true;
    });
});

const isAllSelected = computed(() => {
    return (
        availableStudentsToSelect.value.length > 0 &&
        availableStudentsToSelect.value.every((s) => selectedStudentIds.value.includes(s.id))
    );
});

function toggleAll() {
    if (isAllSelected.value) {
        selectedStudentIds.value = [];
    } else {
        selectedStudentIds.value = availableStudentsToSelect.value.map((s) => s.id);
    }
}

function toggleStudent(id) {
    const index = selectedStudentIds.value.indexOf(id);
    if (index === -1) {
        selectedStudentIds.value.push(id);
    } else {
        selectedStudentIds.value.splice(index, 1);
    }
}

const isSubmitting = ref(false);
const submitError = ref('');

function save() {
    if (selectedStudentIds.value.length === 0) return;
    if (isSubmitting.value) return;

    isSubmitting.value = true;
    submitError.value = '';

    router.post(
        '/pembelajaran/kelas/add-students',
        {
            student_ids: selectedStudentIds.value,
            target_academic_year_id: props.academicYearId,
            target_classroom_id: props.classId,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                isSubmitting.value = false;
                selectedStudentIds.value = [];
                closeModal();
                emit('success');
            },
            onError: (errors) => {
                isSubmitting.value = false;
                submitError.value = Object.values(errors).flat().join(', ');
            },
            onFinish: () => {
                isSubmitting.value = false;
            },
        }
    );
}

function closeModal() {
    emit('close');
}

watch([filterUnit, filterProgram, filterAngkatan, filterJk, searchQuery], () => {
    selectedStudentIds.value = [];
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            class="fixed inset-0 z-[100] flex items-end sm:items-center justify-center p-0 sm:p-4 lg:p-8 bg-slate-900/50 backdrop-blur-xs"
            @click.self="closeModal"
        >
            <div class="relative bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200 w-full max-w-5xl max-h-[92vh] flex flex-col overflow-hidden">
                <!-- Header -->
                <div class="px-5 py-4 border-b border-slate-100 bg-slate-50/80 flex items-center justify-between gap-4 shrink-0">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-2xl bg-emerald-900 text-yellow-200 flex items-center justify-center shrink-0 shadow-2xs">
                            <span class="material-symbols-outlined text-[21px]">group_add</span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-base sm:text-lg font-extrabold text-slate-900 truncate">
                                Tambah Anggota{{ classroomName ? ` — ${entityLabel} ${classroomName}` : '' }}
                            </h3>
                            <p class="text-[11.5px] text-slate-500 mt-0.5 truncate">
                                Pilih siswa dari database untuk dimasukkan ke {{ entityLabel.toLowerCase() }} ini{{ classroomUnit ? ` (${classroomUnit})` : '' }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="closeModal"
                        :disabled="isSubmitting"
                        class="w-8 h-8 rounded-full text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 flex items-center justify-center transition-colors disabled:opacity-50 cursor-pointer shrink-0"
                    >
                        <span class="material-symbols-outlined text-[20px]">close</span>
                    </button>
                </div>

                <!-- Filters -->
                <div class="p-4 sm:px-6 sm:py-3 border-b border-slate-100 bg-white shrink-0 space-y-2.5">
                    <div class="flex flex-col lg:flex-row gap-2 sm:gap-2.5">
                        <div class="flex-1 relative min-w-0">
                            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]">search</span>
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Cari nama, NISN, program, atau kelas saat ini..."
                                class="w-full pl-9 pr-4 py-2 bg-white border border-slate-300 rounded-xl text-xs sm:text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            />
                        </div>
                        <div class="flex gap-2 shrink-0 flex-wrap">
                            <select
                                v-model="filterUnit"
                                class="py-2 pl-3 pr-7 bg-white border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"
                            >
                                <option value="">Semua Unit</option>
                                <option v-for="u in availableUnits" :key="u" :value="u">{{ u }}</option>
                            </select>
                            <select
                                v-model="filterProgram"
                                class="py-2 pl-3 pr-7 bg-white border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"
                            >
                                <option value="">Semua Program</option>
                                <option v-for="p in availablePrograms" :key="p" :value="p">{{ p }}</option>
                            </select>
                            <select
                                v-model="filterAngkatan"
                                class="py-2 pl-3 pr-7 bg-white border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"
                            >
                                <option value="">Semua Angkatan</option>
                                <option v-for="a in availableAngkatan" :key="a" :value="a">Angkatan {{ a }}</option>
                            </select>
                            <select
                                v-model="filterJk"
                                class="py-2 pl-3 pr-7 bg-white border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"
                            >
                                <option value="">Semua L/P</option>
                                <option value="L">Laki-laki (L)</option>
                                <option value="P">Perempuan (P)</option>
                            </select>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                        <span class="inline-flex items-center gap-1.5 font-semibold text-emerald-800">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                            Menampilkan siswa berstatus Aktif pada Tahun Ajaran berjalan ({{ availableStudentsToSelect.length }} siswa)
                        </span>
                        <span class="text-slate-400 font-medium">
                            Program anggota otomatis mengikuti Data Siswa
                        </span>
                    </div>
                </div>

                <!-- Table List -->
                <div class="flex-1 overflow-y-auto bg-white relative">
                    <table class="w-full text-left text-xs sm:text-sm text-slate-800 border-collapse">
                        <thead class="bg-emerald-800 text-white sticky top-0 z-10 text-[11px] uppercase font-bold tracking-wider">
                            <tr>
                                <th scope="col" class="px-3 sm:px-4 py-3 w-11 text-center">
                                    <input
                                        type="checkbox"
                                        class="rounded border-white/60 text-emerald-600 focus:ring-emerald-400 w-4 h-4 cursor-pointer"
                                        :checked="isAllSelected"
                                        @change="toggleAll"
                                        :disabled="availableStudentsToSelect.length === 0"
                                    />
                                </th>
                                <th scope="col" class="px-3 py-3 w-28">NISN</th>
                                <th scope="col" class="px-3 py-3">Nama Lengkap</th>
                                <th scope="col" class="px-3 py-3">Unit</th>
                                <th scope="col" class="px-3 py-3">Program</th>
                                <th scope="col" class="px-3 py-3 w-24">Kelas Saat Ini</th>
                                <th scope="col" class="px-3 py-3 w-20 text-center">J.K</th>
                                <th scope="col" class="px-3 py-3 w-24 text-center">Angkatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="student in availableStudentsToSelect"
                                :key="student.id"
                                :class="[
                                    'hover:bg-slate-50 transition-colors cursor-pointer',
                                    selectedStudentIds.includes(student.id) ? 'bg-emerald-50/60' : ''
                                ]"
                                @click="toggleStudent(student.id)"
                            >
                                <td class="px-3 sm:px-4 py-2.5 text-center" @click.stop>
                                    <input
                                        type="checkbox"
                                        class="rounded border-slate-300 text-emerald-800 focus:ring-emerald-600 w-4 h-4 cursor-pointer"
                                        :checked="selectedStudentIds.includes(student.id)"
                                        @change="toggleStudent(student.id)"
                                    />
                                </td>
                                <td class="px-3 py-2.5 font-mono text-[11.5px] text-slate-500">{{ student.nisn || '-' }}</td>
                                <td class="px-3 py-2.5 font-bold text-slate-900">{{ student.nama }}</td>
                                <td class="px-3 py-2.5 text-xs text-slate-600">{{ student.unit || '-' }}</td>
                                <td class="px-3 py-2.5 text-xs">
                                    <span
                                        v-if="student.program"
                                        :class="['inline-flex items-center px-2 py-0.5 rounded-md text-[10.5px] font-bold border', getProgramBadgeClass(student.program)]"
                                    >
                                        {{ student.program }}
                                    </span>
                                    <span v-else class="text-slate-400">-</span>
                                </td>
                                <td class="px-3 py-2.5 text-xs">
                                    <div v-if="student.classrooms && student.classrooms.length > 0" class="flex flex-wrap gap-1">
                                        <span
                                            v-for="cls in student.classrooms"
                                            :key="cls.id"
                                            :class="[
                                                'px-2 py-0.5 rounded-md border font-semibold whitespace-nowrap',
                                                cls.is_pesantren
                                                    ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                                                    : 'bg-slate-100 border-slate-200 text-slate-700',
                                            ]"
                                        >
                                            {{ cls.name }}
                                        </span>
                                    </div>
                                    <span
                                        v-else-if="student.kelas"
                                        class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-slate-700 font-semibold"
                                    >
                                        {{ student.kelas }}
                                    </span>
                                    <span v-else class="text-slate-400">Belum ada</span>
                                </td>
                                <td class="px-3 py-2.5 text-center">
                                    <span
                                        :class="[
                                            'inline-flex items-center px-2 py-0.5 rounded text-[10.5px] font-bold border',
                                            getGenderBadgeClass(student.jk)
                                        ]"
                                    >
                                        {{ getGenderLabel(student.jk) }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 text-center text-xs font-semibold text-slate-600">{{ student.angkatan || '-' }}</td>
                            </tr>

                            <!-- Empty State -->
                            <tr v-if="availableStudentsToSelect.length === 0">
                                <td colspan="8" class="px-4 py-14 text-center text-slate-500 bg-slate-50/40">
                                    <span class="material-symbols-outlined text-4xl mb-2 text-slate-300 block">search_off</span>
                                    <p class="font-bold text-slate-700 text-sm">Tidak ada siswa yang sesuai filter</p>
                                    <p class="text-xs text-slate-400 mt-1">Coba sesuaikan filter pencarian, unit, program, angkatan, atau jenis kelamin.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Error Banner -->
                <div
                    v-if="submitError"
                    class="px-6 py-3 bg-rose-50 border-t border-rose-200 text-rose-700 text-xs sm:text-sm font-medium flex items-center gap-2 shrink-0"
                >
                    <span class="material-symbols-outlined text-[18px]">error</span>
                    {{ submitError }}
                </div>

                <!-- Footer Actions -->
                <div class="p-4 sm:px-6 sm:py-4 border-t border-slate-100 bg-slate-50/80 shrink-0 flex items-center justify-between gap-3">
                    <div class="text-xs sm:text-sm font-bold text-emerald-900">
                        {{ selectedStudentIds.length }} Siswa Terpilih
                    </div>
                    <div class="flex items-center gap-2 sm:gap-2.5">
                        <button
                            type="button"
                            @click="closeModal"
                            :disabled="isSubmitting"
                            class="px-4 py-2 text-xs sm:text-sm font-semibold text-slate-600 hover:text-slate-900 hover:bg-slate-200/70 rounded-xl transition-all cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="save"
                            :disabled="isSubmitting || selectedStudentIds.length === 0"
                            class="px-4 sm:px-5 py-2 text-xs sm:text-sm font-bold text-yellow-200 bg-emerald-900 hover:bg-emerald-800 rounded-xl transition-all shadow-xs active:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-1.5 cursor-pointer"
                        >
                            <span v-if="isSubmitting" class="material-symbols-outlined animate-spin text-[17px]">progress_activity</span>
                            <span v-else class="material-symbols-outlined text-[17px]">check_circle</span>
                            <span>Tambahkan<span class="hidden sm:inline"> ke Kelas</span></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>

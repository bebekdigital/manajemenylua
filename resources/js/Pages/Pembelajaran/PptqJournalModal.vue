<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import {
    QURAN_SURAHS,
    buildCompletedSurahSet,
    getEntrySurahSpans,
    getNextSurahStart,
    getSurahByName,
} from '@/Utils/quranSurahs';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    editing: {
        type: Object,
        default: null,
    },
    presetStudent: {
        type: Object,
        default: null,
    },
    selectedDate: {
        type: String,
        required: true,
    },
    students: {
        type: Array,
        default: () => [],
    },
    latestByStudent: {
        type: Object,
        default: () => ({}),
    },
    setoranByStudent: {
        type: Object,
        default: () => ({}),
    },
    musyrifSuggestions: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['close', 'success']);

const form = useForm({
    student_id: '',
    tanggal: props.selectedDate,
    sesi: 'Pagi',
    jenis: 'Ziyadah',
    hadir: true,
    surah_mulai: 'An-Naba',
    ayat_mulai: '',
    surah_selesai: 'An-Naba',
    ayat_selesai: '',
    juz: 30,
    jumlah_baris: '',
    jumlah_halaman: '',
    predikat: 'Lancar',
    musyrif_name: '',
    catatan: '',
});

const isEditing = computed(() => Boolean(props.editing));
const isTahsin = computed(() => form.jenis === 'Tahsin');
const localAyatError = ref('');

function resolveStudentPembimbing(studentId) {
    if (!studentId) return '';
    if (props.presetStudent && Number(props.presetStudent.id) === Number(studentId)) {
        return props.presetStudent.pembimbing_name || '';
    }
    const found = props.students.find((s) => Number(s.id) === Number(studentId));
    return found?.pembimbing_name || '';
}

function resolveHafalanLatest(studentId) {
    if (!studentId) return null;
    const latest = props.latestByStudent?.[studentId];
    if (latest?.surah_mulai) return latest;
    const history = Array.isArray(props.setoranByStudent?.[studentId]) ? props.setoranByStudent[studentId] : [];
    return history.find((e) => Boolean(e?.surah_mulai)) || null;
}

const startSurahObj = computed(() => getSurahByName(form.surah_mulai) || QURAN_SURAHS[77]);
const endSurahObj = computed(
    () => getSurahByName(form.surah_selesai || form.surah_mulai) || startSurahObj.value
);
const startMaxAyat = computed(() => startSurahObj.value?.verses || 286);
const endMaxAyat = computed(() => endSurahObj.value?.verses || 286);

const ayatMulaiExceeded = computed(
    () => Boolean(form.hadir && form.ayat_mulai && Number(form.ayat_mulai) > startMaxAyat.value)
);
const ayatSelesaiExceeded = computed(
    () => Boolean(form.hadir && form.ayat_selesai && Number(form.ayat_selesai) > endMaxAyat.value)
);

const coveredSurahsPreview = computed(() => {
    if (!form.hadir || !form.surah_mulai) return [];
    const currentEntry = {
        hadir: true,
        surah_mulai: form.surah_mulai,
        ayat_mulai: form.ayat_mulai,
        surah_selesai: form.surah_selesai || form.surah_mulai,
        ayat_selesai: form.ayat_selesai,
    };
    const spans = getEntrySurahSpans(currentEntry);
    const sid = form.student_id;
    const priorEntries = sid && Array.isArray(props.setoranByStudent?.[sid]) ? props.setoranByStudent[sid] : [];
    const completedSet = buildCompletedSurahSet([...priorEntries, currentEntry]);

    return spans.map((sp) => {
        const isMergedComplete = sp.isComplete || completedSet.has(sp.surah.no);
        const isExitedStart = spans.length > 1 && sp.surah.no === startSurahObj.value?.no && sp.ayatEnd >= sp.surah.verses;
        return {
            ...sp,
            isComplete: isMergedComplete || isExitedStart,
        };
    });
});

function formatLatestSummary(latest) {
    if (!latest) return '';
    if (latest.jenis === 'Tahsin' && !latest.surah_mulai) {
        return latest.predikat || 'Tahsin';
    }
    const s1 = latest.surah_mulai || '-';
    const s2 = latest.surah_selesai && latest.surah_selesai !== s1 ? latest.surah_selesai : '';
    const a1 = latest.ayat_mulai;
    const a2 = latest.ayat_selesai;

    if (s2) {
        const left = a1 ? `${s1} : ${a1}` : s1;
        const right = a2 ? `${s2} : ${a2}` : s2;
        return `${left} s.d. ${right}`;
    }

    let ayat = '';
    if (a1 && a2) {
        ayat = a1 === a2 ? ` ayat ${a1}` : ` ayat ${a1}–${a2}`;
    } else if (a1) {
        ayat = ` mulai ayat ${a1}`;
    } else if (a2) {
        ayat = ` s.d. ayat ${a2}`;
    }
    return `${s1}${ayat}`;
}

const selectedStudentLatest = computed(() => {
    const sid = form.student_id;
    if (!sid) return null;
    return props.latestByStudent?.[sid] || null;
});

function onSurahMulaiChange() {
    localAyatError.value = '';
    const matched = getSurahByName(form.surah_mulai);
    if (matched) {
        form.juz = matched.juz;
        if (form.ayat_mulai && Number(form.ayat_mulai) > matched.verses) {
            form.ayat_mulai = 1;
        }
    }
    if (!form.surah_selesai) {
        form.surah_selesai = form.surah_mulai;
    }
}

function onSurahSelesaiChange() {
    localAyatError.value = '';
    const matched = getSurahByName(form.surah_selesai);
    if (matched && form.ayat_selesai && Number(form.ayat_selesai) > matched.verses) {
        form.ayat_selesai = matched.verses;
    }
}

watch(
    () => form.surah_mulai,
    (newVal, oldVal) => {
        if (!isEditing.value && oldVal && (form.surah_selesai === oldVal || !form.surah_selesai)) {
            form.surah_selesai = newVal;
        }
    }
);

watch(
    () => props.show,
    (open) => {
        if (!open) return;
        form.clearErrors();
        localAyatError.value = '';

        if (props.editing) {
            form.student_id = props.editing.student_id;
            form.tanggal = props.editing.tanggal || props.selectedDate;
            form.sesi = props.editing.sesi || 'Pagi';
            form.jenis = props.editing.jenis || 'Ziyadah';
            form.hadir = Boolean(props.editing.hadir);
            form.surah_mulai = props.editing.surah_mulai || 'An-Naba';
            form.ayat_mulai = props.editing.ayat_mulai ?? '';
            form.surah_selesai = props.editing.surah_selesai || props.editing.surah_mulai || 'An-Naba';
            form.ayat_selesai = props.editing.ayat_selesai ?? '';
            form.juz = props.editing.juz ?? 30;
            form.jumlah_baris = props.editing.jumlah_baris ?? '';
            form.jumlah_halaman = props.editing.jumlah_halaman ?? '';
            form.predikat = props.editing.predikat || 'Lancar';
            form.musyrif_name = props.editing.musyrif_name || '';
            form.catatan = props.editing.catatan || '';
            return;
        }

        const presetSid = props.presetStudent?.id || '';
        const latestHafalan = resolveHafalanLatest(presetSid);
        const nextStart = getNextSurahStart(latestHafalan);

        form.student_id = presetSid;
        form.tanggal = props.selectedDate;
        form.sesi = 'Pagi';
        form.jenis = 'Ziyadah';
        form.hadir = true;
        form.surah_mulai = nextStart.surah;
        form.ayat_mulai = nextStart.ayat;
        form.surah_selesai = nextStart.surah;
        form.ayat_selesai = '';
        form.juz = nextStart.juz;
        form.jumlah_baris = '';
        form.jumlah_halaman = '';
        form.predikat = 'Lancar';
        form.musyrif_name = resolveStudentPembimbing(presetSid);
        form.catatan = '';
    }
);

watch(
    () => form.student_id,
    (newSid) => {
        if (isEditing.value || !props.show) return;
        form.musyrif_name = resolveStudentPembimbing(newSid);
        if (!newSid) return;

        const latestHafalan = resolveHafalanLatest(newSid);
        if (latestHafalan) {
            const nextStart = getNextSurahStart(latestHafalan);
            form.surah_mulai = nextStart.surah;
            form.surah_selesai = nextStart.surah;
            form.ayat_mulai = nextStart.ayat;
            form.juz = nextStart.juz;
        }
    }
);

function submit() {
    if (form.processing) return;
    localAyatError.value = '';

    if (form.hadir && !isTahsin.value) {
        if (ayatMulaiExceeded.value) {
            localAyatError.value = `Ayat Mulai tidak boleh melebihi batas maksimal ${form.surah_mulai} (${startMaxAyat.value} ayat).`;
            return;
        }
        if (ayatSelesaiExceeded.value) {
            localAyatError.value = `Ayat Akhir tidak boleh melebihi batas maksimal ${endSurahObj.value.name} (${endMaxAyat.value} ayat).`;
            return;
        }
    }

    const submitForm = form.transform((data) => {
        if (!data.hadir || data.jenis === 'Tahsin') {
            return {
                ...data,
                surah_mulai: null,
                ayat_mulai: null,
                surah_selesai: null,
                ayat_selesai: null,
                juz: null,
                jumlah_baris: null,
                jumlah_halaman: null,
            };
        }
        return data;
    });

    if (isEditing.value) {
        submitForm.put(`/pembelajaran/jurnal-halaqah/${props.editing.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                emit('success');
                emit('close');
            },
        });
    } else {
        submitForm.post('/pembelajaran/jurnal-halaqah', {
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
                            <span class="material-symbols-outlined text-[21px]">auto_stories</span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-base font-extrabold text-slate-900 truncate">
                                {{ isEditing ? 'Edit Capaian Hafalan' : 'Catat Capaian Hafalan Al-Qur\'an' }}
                            </h3>
                            <p class="text-[11.5px] text-slate-500 font-medium truncate">
                                Jurnal Harian PPTQ • {{ form.tanggal }}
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
                    <!-- Pilih Santri & Tanggal -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Santri / Siswa <span class="text-rose-500">*</span>
                            </label>
                            <select
                                v-model="form.student_id"
                                :disabled="isEditing || Boolean(presetStudent)"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white disabled:bg-slate-100 text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
                            >
                                <option value="">-- Pilih Santri --</option>
                                <option v-for="s in students" :key="s.id" :value="s.id">
                                    {{ s.nama }} ({{ s.kelas || 'Belum Dipetakan' }})
                                </option>
                            </select>
                            <p v-if="form.errors.student_id" class="text-[11px] text-rose-600 font-medium mt-1">{{ form.errors.student_id }}</p>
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

                    <!-- Info Capaian Terakhir Santri -->
                    <div
                        v-if="selectedStudentLatest && !isEditing"
                        class="px-3.5 py-2.5 rounded-xl bg-emerald-50/70 border border-emerald-200 text-xs text-emerald-950 flex flex-wrap items-center gap-x-2 gap-y-1"
                    >
                        <span class="font-bold text-emerald-800">Capaian Terakhir ({{ selectedStudentLatest.tanggal_human }}):</span>
                        <span>
                            {{ selectedStudentLatest.jenis }} —
                            <strong>{{ formatLatestSummary(selectedStudentLatest) }}</strong>
                        </span>
                    </div>

                    <!-- Jenis Capaian + Status Setoran + Sesi Halaqah -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Jenis Capaian
                            </label>
                            <select
                                v-model="form.jenis"
                                class="w-full pl-3 pr-8 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                            >
                                <option value="Tahsin">Tahsin</option>
                                <option value="Ziyadah">Ziyadah</option>
                                <option
                                    v-if="isEditing && form.jenis && !['Tahsin', 'Ziyadah'].includes(form.jenis)"
                                    :value="form.jenis"
                                >
                                    {{ form.jenis }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Status Setoran
                            </label>
                            <div class="grid grid-cols-2 gap-1.5">
                                <button
                                    type="button"
                                    @click="form.hadir = true"
                                    :class="[
                                        'py-2 px-2 rounded-xl border text-xs font-bold transition-all cursor-pointer',
                                        form.hadir
                                            ? 'bg-emerald-900 text-yellow-200 border-emerald-900'
                                            : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100',
                                    ]"
                                >
                                    Setor
                                </button>
                                <button
                                    type="button"
                                    @click="form.hadir = false"
                                    :class="[
                                        'py-2 px-2 rounded-xl border text-xs font-bold transition-all cursor-pointer',
                                        !form.hadir
                                            ? 'bg-rose-600 text-white border-rose-600'
                                            : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100',
                                    ]"
                                >
                                    Tidak Setor
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Sesi Halaqah
                            </label>
                            <select
                                v-model="form.sesi"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                            >
                                <option value="Pagi">Pagi</option>
                                <option value="Siang">Siang</option>
                                <option value="Sore">Sore</option>
                                <option value="Malam">Malam</option>
                                <option value="Harian">Harian</option>
                            </select>
                        </div>
                    </div>

                    <!-- Detail Surah, Ayat, Juz, Halaman/Baris (Hanya jika Setor dan bukan Tahsin) -->
                    <template v-if="form.hadir && !isTahsin">
                        <div class="p-4 rounded-2xl bg-slate-50/90 border border-slate-200 space-y-3.5">
                            <!-- Baris 1: Mulai Dari -->
                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-start">
                                <div class="sm:col-span-7">
                                    <label class="flex items-center gap-1.5 text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                        <span class="w-2 h-2 rounded-full bg-emerald-600 inline-block"></span>
                                        <span>Dari Surah <span class="text-rose-500">*</span></span>
                                    </label>
                                    <select
                                        v-model="form.surah_mulai"
                                        @change="onSurahMulaiChange"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                    >
                                        <option v-for="s in QURAN_SURAHS" :key="`m-${s.no}`" :value="s.name">
                                            {{ s.no }}. {{ s.name }} ({{ s.verses }} ayat)
                                        </option>
                                    </select>
                                    <p v-if="form.errors.surah_mulai" class="text-[11px] text-rose-600 mt-1">{{ form.errors.surah_mulai }}</p>
                                </div>

                                <div class="sm:col-span-5">
                                    <div class="flex items-center justify-between gap-2 mb-1.5">
                                        <label class="text-[11px] font-bold text-slate-600 uppercase tracking-wider whitespace-nowrap">
                                            Ayat Mulai
                                        </label>
                                        <button
                                            type="button"
                                            @click="form.ayat_mulai = 1"
                                            class="px-2 py-0.5 rounded-md bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-[10.5px] font-bold text-emerald-800 cursor-pointer whitespace-nowrap"
                                            title="Isi ayat 1"
                                        >
                                            Ayat 1
                                        </button>
                                    </div>
                                    <input
                                        v-model.number="form.ayat_mulai"
                                        type="number"
                                        min="1"
                                        :max="startMaxAyat"
                                        :placeholder="`1–${startMaxAyat}`"
                                        :class="[
                                            'w-full px-3 py-2.5 rounded-xl border bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none',
                                            ayatMulaiExceeded
                                                ? 'border-rose-500 focus:border-rose-600 ring-2 ring-rose-500/20'
                                                : 'border-slate-300 focus:border-emerald-600',
                                        ]"
                                    />
                                    <p class="text-[10.5px] mt-1" :class="ayatMulaiExceeded ? 'text-rose-600 font-bold' : 'text-slate-400'">
                                        Maks {{ startMaxAyat }} ayat
                                    </p>
                                </div>
                            </div>

                            <!-- Garis Pembatas & Konektor Dari -> Ke -->
                            <div class="relative flex items-center">
                                <div class="flex-1 border-t border-dashed border-slate-300"></div>
                                <span class="mx-3 inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-white border border-slate-200 text-[10.5px] font-bold text-slate-500 shadow-2xs">
                                    <span class="material-symbols-outlined text-[13px] text-emerald-700">arrow_downward</span>
                                    <span>Sampai Ke</span>
                                </span>
                                <div class="flex-1 border-t border-dashed border-slate-300"></div>
                            </div>

                            <!-- Baris 2: Sampai Ke -->
                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-start">
                                <div class="sm:col-span-7">
                                    <label class="flex items-center gap-1.5 text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                        <span class="w-2 h-2 rounded-full bg-teal-600 inline-block"></span>
                                        <span>Ke Surah</span>
                                    </label>
                                    <select
                                        v-model="form.surah_selesai"
                                        @change="onSurahSelesaiChange"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                    >
                                        <option v-for="s in QURAN_SURAHS" :key="`s-${s.no}`" :value="s.name">
                                            {{ s.no }}. {{ s.name }} ({{ s.verses }} ayat)
                                        </option>
                                    </select>
                                </div>

                                <div class="sm:col-span-5">
                                    <div class="flex items-center justify-between gap-2 mb-1.5">
                                        <label class="text-[11px] font-bold text-slate-600 uppercase tracking-wider whitespace-nowrap">
                                            Ayat Akhir
                                        </label>
                                        <button
                                            type="button"
                                            @click="form.ayat_selesai = endMaxAyat"
                                            class="px-2 py-0.5 rounded-md bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-[10.5px] font-bold text-emerald-800 cursor-pointer whitespace-nowrap"
                                            :title="`Isi ayat terakhir (${endMaxAyat})`"
                                        >
                                            Selesai ({{ endMaxAyat }})
                                        </button>
                                    </div>
                                    <input
                                        v-model.number="form.ayat_selesai"
                                        type="number"
                                        min="1"
                                        :max="endMaxAyat"
                                        :placeholder="String(endMaxAyat)"
                                        :class="[
                                            'w-full px-3 py-2.5 rounded-xl border bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none',
                                            ayatSelesaiExceeded
                                                ? 'border-rose-500 focus:border-rose-600 ring-2 ring-rose-500/20'
                                                : 'border-slate-300 focus:border-emerald-600',
                                        ]"
                                    />
                                    <p class="text-[10.5px] mt-1" :class="ayatSelesaiExceeded ? 'text-rose-600 font-bold' : 'text-slate-400'">
                                        Maks {{ endMaxAyat }} ayat
                                    </p>
                                </div>
                            </div>

                            <p v-if="localAyatError" class="text-xs font-bold text-rose-600 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2">
                                {{ localAyatError }}
                            </p>

                            <!-- Preview cakupan multi-surah / surah selesai -->
                            <div
                                v-if="coveredSurahsPreview.length > 1 || (coveredSurahsPreview.length === 1 && coveredSurahsPreview[0].isComplete)"
                                class="flex flex-wrap items-center gap-1.5 px-3 py-2 rounded-xl bg-emerald-50/80 border border-emerald-200 text-[11px]"
                            >
                                <span class="font-bold text-emerald-900 mr-0.5">Cakupan Surah:</span>
                                <span
                                    v-for="span in coveredSurahsPreview"
                                    :key="`cov-${span.surah.no}`"
                                    :class="[
                                        'inline-flex items-center gap-1 px-2 py-0.5 rounded-full border font-semibold',
                                        span.isComplete
                                            ? 'bg-emerald-100 border-emerald-300 text-emerald-950'
                                            : 'bg-white border-amber-300 text-amber-900',
                                    ]"
                                >
                                    <span v-if="span.isComplete" class="material-symbols-outlined text-[13px] text-emerald-700">check_circle</span>
                                    <span>{{ span.surah.name }}</span>
                                    <span v-if="!span.isComplete" class="text-[10px] text-amber-700">({{ span.ayatStart }}–{{ span.ayatEnd }}/{{ span.surah.verses }})</span>
                                </span>
                            </div>

                            <div class="pt-3 border-t border-slate-200/80 grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                        Jml Halaman
                                    </label>
                                    <input
                                        v-model="form.jumlah_halaman"
                                        type="number"
                                        step="0.5"
                                        min="0"
                                        max="604"
                                        placeholder="Misal: 1"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-emerald-600"
                                    />
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                        Predikat
                                    </label>
                                    <select
                                        v-model="form.predikat"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                    >
                                        <option value="Mumtaz">Mumtaz</option>
                                        <option value="Lancar">Lancar</option>
                                        <option value="Kurang Lancar">Kurang Lancar</option>
                                        <option value="Mengulang">Mengulang</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </template>

                    <!-- Muhafidz / Pembimbing (+ Predikat jika Tahsin) & Catatan -->
                    <div class="space-y-3.5">
                        <div :class="form.hadir && isTahsin ? 'grid grid-cols-1 sm:grid-cols-2 gap-3.5' : ''">
                            <div v-if="form.hadir && isTahsin">
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                    Predikat
                                </label>
                                <select
                                    v-model="form.predikat"
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                >
                                    <option value="Mumtaz">Mumtaz</option>
                                    <option value="Lancar">Lancar</option>
                                    <option value="Kurang Lancar">Kurang Lancar</option>
                                    <option value="Mengulang">Mengulang</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                    Muhafidz / Pembimbing
                                </label>
                                <input
                                    v-model="form.musyrif_name"
                                    list="musyrif-list"
                                    type="text"
                                    placeholder="Kosongkan jika belum dipetakan atau isi manual..."
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-emerald-600"
                                />
                                <datalist id="musyrif-list">
                                    <option v-for="m in musyrifSuggestions" :key="m" :value="m" />
                                </datalist>
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                Catatan {{ !form.hadir ? '(Alasan Izin / Sakit)' : '(Opsional)' }}
                            </label>
                            <textarea
                                v-model="form.catatan"
                                rows="3"
                                maxlength="255"
                                :placeholder="form.hadir ? 'Misal: Perbaiki makhraj / tajwid idgham, atau catatan bimbingan lainnya...' : 'Misal: Sakit di asrama / izin pulang'"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 resize-y min-h-[96px]"
                            ></textarea>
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
                            <span>{{ isEditing ? 'Simpan Perubahan' : 'Simpan Capaian' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>

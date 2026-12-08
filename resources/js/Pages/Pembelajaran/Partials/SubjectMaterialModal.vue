<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    subject: {
        type: Object,
        default: null,
    },
    gradeOptions: {
        type: Array,
        default: () => ['7', '8', '9'],
    },
    initialMaterials: {
        type: Array,
        default: () => [],
    },
    aiReady: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close', 'updated', 'notify']);

const selectedGrade = ref(props.gradeOptions?.[0] || '7');
const allMaterials = ref([]);
const editableGradeRows = ref([]);
const isDirty = ref(false);
const isLoading = ref(false);
const isSaving = ref(false);
const isGenerating = ref(false);
const showGenerateConfirm = ref(false);
const errorBanner = ref('');
const regulationInfo = ref('');
let localUid = 1;

function getRequestHeaders() {
    const headers = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    if (match?.[1]) {
        headers['X-XSRF-TOKEN'] = decodeURIComponent(match[1]);
    }
    return headers;
}

const normalizedGrades = computed(() => {
    const opts = Array.isArray(props.gradeOptions) && props.gradeOptions.length > 0
        ? props.gradeOptions.map(String)
        : ['7', '8', '9'];
    return opts;
});

function countByGrade(grade) {
    return allMaterials.value.filter((m) => String(m.grade_level) === String(grade)).length;
}

function parseSubtopicItems(raw) {
    const lines = String(raw || '')
        .split(/\r?\n/)
        .map((line) => line.replace(/^[\s\-\•\*]+/, '').trim())
        .filter((line) => line !== '');

    if (lines.length === 0) {
        return [{ _key: `sub-${localUid++}`, text: '' }];
    }

    return lines.map((text) => ({
        _key: `sub-${localUid++}`,
        text,
    }));
}

function addSubtopicItem(row) {
    if (!Array.isArray(row.subtopicItems)) {
        row.subtopicItems = [];
    }
    row.subtopicItems.push({
        _key: `sub-${localUid++}`,
        text: '',
    });
    isDirty.value = true;
}

function removeSubtopicItem(row, itemKey) {
    if (!Array.isArray(row.subtopicItems)) return;
    if (row.subtopicItems.length <= 1) {
        row.subtopicItems[0].text = '';
        isDirty.value = true;
        return;
    }
    row.subtopicItems = row.subtopicItems.filter((item) => item._key !== itemKey);
    isDirty.value = true;
}

function handleSubtopicPaste(event, row, idx) {
    const pasted = event?.clipboardData?.getData('text') || '';
    if (!/\r?\n/.test(pasted)) return;

    const lines = pasted
        .split(/\r?\n/)
        .map((line) => line.replace(/^[\s\-\•\*]+/, '').trim())
        .filter((line) => line !== '');

    if (lines.length <= 1) return;

    event.preventDefault();
    const currentItem = row.subtopicItems[idx];
    if (currentItem) {
        currentItem.text = currentItem.text ? `${currentItem.text} ${lines[0]}` : lines[0];
    }
    const extra = lines.slice(1).map((text) => ({
        _key: `sub-${localUid++}`,
        text,
    }));
    row.subtopicItems.splice(idx + 1, 0, ...extra);
    isDirty.value = true;
}

function syncEditableGradeRows() {
    errorBanner.value = '';
    showGenerateConfirm.value = false;
    isDirty.value = false;

    const rows = allMaterials.value
        .filter((m) => String(m.grade_level) === String(selectedGrade.value))
        .sort((a, b) => Number(a.chapter_number) - Number(b.chapter_number) || Number(a.id || 0) - Number(b.id || 0))
        .map((m) => ({
            _key: `mat-${m.id || localUid++}`,
            id: m.id || null,
            chapter_number: Number(m.chapter_number) || 1,
            topic: m.topic || '',
            subtopicItems: parseSubtopicItems(m.subtopics),
            source: m.source || 'manual',
        }));

    editableGradeRows.value = rows;
}

watch(
    () => [props.open, props.subject?.id],
    async ([isOpen, subjectId]) => {
        if (!isOpen || !subjectId) return;
        selectedGrade.value = normalizedGrades.value[0] || '7';
        allMaterials.value = Array.isArray(props.initialMaterials) ? [...props.initialMaterials] : [];
        syncEditableGradeRows();
        regulationInfo.value = '';

        // Fetch fresh materials from server to ensure latest state
        isLoading.value = true;
        try {
            const res = await fetch(`/pembelajaran/mapel/${subjectId}/materials`, {
                headers: getRequestHeaders(),
            });
            if (res.ok) {
                const json = await res.json();
                if (Array.isArray(json.materials)) {
                    allMaterials.value = json.materials;
                    syncEditableGradeRows();
                }
            }
        } catch {
            // Keep initialMaterials fallback
        } finally {
            isLoading.value = false;
        }
    },
    { immediate: true }
);

function selectGrade(grade) {
    selectedGrade.value = String(grade);
    syncEditableGradeRows();
}

function addChapterRow() {
    const maxChapter = editableGradeRows.value.reduce(
        (max, r) => Math.max(max, Number(r.chapter_number) || 0),
        0
    );
    editableGradeRows.value.push({
        _key: `new-mat-${localUid++}`,
        id: null,
        chapter_number: maxChapter + 1,
        topic: '',
        subtopicItems: [{ _key: `sub-${localUid++}`, text: '' }],
        source: 'manual',
    });
    isDirty.value = true;
    errorBanner.value = '';
}

function removeChapterRow(key) {
    const idx = editableGradeRows.value.findIndex((r) => r._key === key);
    if (idx !== -1) {
        editableGradeRows.value.splice(idx, 1);
        isDirty.value = true;
    }
}

async function saveMaterials() {
    if (!props.subject?.id || isSaving.value) return;
    errorBanner.value = '';

    const prepared = [];
    for (const row of editableGradeRows.value) {
        const topic = String(row.topic || '').trim();
        if (topic === '') {
            errorBanner.value = `Bab ke-${row.chapter_number || '?'} wajib memiliki nama Topik.`;
            return;
        }
        const subLines = (row.subtopicItems || [])
            .map((item) => String(item.text || '').replace(/^[\s\-\•\*]+/, '').trim())
            .filter((line) => line !== '');
        prepared.push({
            chapter_number: Math.max(1, Number(row.chapter_number) || 1),
            topic,
            subtopics: subLines.join('\n'),
            source: row.source || 'manual',
        });
    }

    isSaving.value = true;
    try {
        const res = await fetch(`/pembelajaran/mapel/${props.subject.id}/materials/save`, {
            method: 'POST',
            headers: getRequestHeaders(),
            body: JSON.stringify({
                grade_level: selectedGrade.value,
                items: prepared,
            }),
        });
        const json = await res.json();
        if (!res.ok) {
            errorBanner.value = json?.message || 'Gagal menyimpan materi pelajaran.';
            return;
        }

        allMaterials.value = json.materials || [];
        syncEditableGradeRows();
        emit('updated', {
            subjectId: props.subject.id,
            materials: allMaterials.value,
            materialsCount: json.materials_count ?? allMaterials.value.length,
        });
        emit('notify', 'success', json.message || 'Materi berhasil disimpan.');
    } catch {
        errorBanner.value = 'Terjadi gangguan koneksi saat menyimpan materi.';
    } finally {
        isSaving.value = false;
    }
}

function requestGenerate() {
    if (isGenerating.value) return;
    if (editableGradeRows.value.length > 0) {
        showGenerateConfirm.value = true;
        return;
    }
    executeGenerate('replace');
}

async function executeGenerate(mode = 'replace', preferAi = false) {
    if (!props.subject?.id || isGenerating.value) return;
    showGenerateConfirm.value = false;
    errorBanner.value = '';
    isGenerating.value = true;

    try {
        const res = await fetch(`/pembelajaran/mapel/${props.subject.id}/materials/generate`, {
            method: 'POST',
            headers: getRequestHeaders(),
            body: JSON.stringify({
                grade_level: selectedGrade.value,
                mode,
                prefer_ai: preferAi,
            }),
        });
        const json = await res.json();
        if (!res.ok || !json.ok) {
            errorBanner.value = json?.message || 'Gagal melakukan generate materi.';
            return;
        }

        allMaterials.value = json.materials || [];
        regulationInfo.value = json.regulation_label || '';
        syncEditableGradeRows();
        emit('updated', {
            subjectId: props.subject.id,
            materials: allMaterials.value,
            materialsCount: json.materials_count ?? allMaterials.value.length,
        });
        emit('notify', 'success', json.message || 'Materi berhasil di-generate.');
    } catch {
        errorBanner.value = 'Terjadi gangguan koneksi saat melakukan generate materi.';
    } finally {
        isGenerating.value = false;
    }
}

function handleKeydown(e) {
    if (e.key === 'Escape' && props.open) {
        emit('close');
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open && subject"
                class="fixed inset-0 z-[120] bg-slate-900/55 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4"
                @click.self="emit('close')"
            >
                <div class="w-full sm:max-w-4xl bg-white rounded-t-3xl sm:rounded-2xl shadow-2xl border border-slate-200 flex flex-col max-h-[92vh] overflow-hidden">
                    <!-- Modal Header -->
                    <div class="bg-emerald-900 text-white px-4 sm:px-6 py-4 flex items-start justify-between gap-3 shrink-0">
                        <div class="min-w-0">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-800 border border-emerald-700 text-[10px] font-bold text-yellow-200 uppercase tracking-wider">
                                Materi Pembelajaran per Tingkat
                            </span>
                            <h3 class="text-base sm:text-lg font-extrabold tracking-tight mt-1 truncate">
                                {{ subject.name }}
                            </h3>
                            <p class="text-[11.5px] text-emerald-100/85">
                                {{ subject.unit }} • {{ subject.jp_per_week }} JP / minggu
                            </p>
                        </div>

                        <button
                            type="button"
                            @click="emit('close')"
                            class="w-8 h-8 rounded-full bg-emerald-800/80 hover:bg-emerald-700 text-emerald-100 flex items-center justify-center cursor-pointer shrink-0"
                            title="Tutup"
                        >
                            <span class="material-symbols-outlined text-[20px]">close</span>
                        </button>
                    </div>

                    <!-- Filter Tingkat + Generate Controls -->
                    <div class="px-4 sm:px-6 py-3 bg-slate-50 border-b border-slate-200 flex flex-col md:flex-row md:items-center justify-between gap-3 shrink-0">
                        <!-- Filter Tingkat -->
                        <div class="flex items-center gap-2 overflow-x-auto no-scrollbar">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 shrink-0">
                                Tingkat:
                            </span>
                            <div class="bg-white p-1 rounded-full inline-flex items-center gap-1 border border-slate-200 shrink-0">
                                <button
                                    v-for="grade in normalizedGrades"
                                    :key="grade"
                                    type="button"
                                    @click="selectGrade(grade)"
                                    :class="[
                                        'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold transition-all cursor-pointer whitespace-nowrap',
                                        selectedGrade === grade
                                            ? 'bg-emerald-900 text-yellow-200 shadow-2xs'
                                            : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    <span>Kelas {{ grade }}</span>
                                    <span
                                        :class="[
                                            'px-1.5 py-0.5 rounded-full text-[10px] leading-none font-extrabold',
                                            selectedGrade === grade
                                                ? 'bg-emerald-700 text-yellow-100'
                                                : 'bg-slate-100 text-slate-600',
                                        ]"
                                    >
                                        {{ countByGrade(grade) }}
                                    </span>
                                </button>
                            </div>
                        </div>

                        <!-- Generate & Tambah Bab -->
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <button
                                type="button"
                                :disabled="isGenerating"
                                @click="requestGenerate"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-amber-100 hover:bg-amber-200 border border-amber-300 text-amber-950 font-bold text-xs cursor-pointer transition-colors disabled:opacity-60"
                            >
                                <span class="material-symbols-outlined text-[16px]">
                                    {{ isGenerating ? 'progress_activity' : 'auto_awesome' }}
                                </span>
                                <span>{{ isGenerating ? 'Menggenerate...' : 'Generate Peraturan Pemerintah' }}</span>
                            </button>

                            <button
                                type="button"
                                @click="addChapterRow"
                                class="inline-flex items-center gap-1 px-3 py-2 rounded-xl bg-white hover:bg-slate-100 border border-slate-300 text-slate-800 font-bold text-xs cursor-pointer"
                            >
                                <span class="material-symbols-outlined text-[16px]">add</span>
                                <span>Tambah Bab</span>
                            </button>
                        </div>
                    </div>

                    <!-- Modal Scrollable Content -->
                    <div class="flex-1 overflow-y-auto px-4 sm:px-6 py-4 space-y-3">
                        <!-- Confirm overwrite banner if chapters already exist -->
                        <div
                            v-if="showGenerateConfirm"
                            class="p-3.5 rounded-xl bg-amber-50 border border-amber-300 flex flex-wrap items-center justify-between gap-2 text-xs"
                        >
                            <p class="font-bold text-amber-950">
                                Kelas {{ selectedGrade }} sudah memiliki {{ editableGradeRows.length }} Bab. Pilih aksi generate:
                            </p>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="executeGenerate('replace')"
                                    class="px-3 py-1.5 rounded-lg bg-amber-900 hover:bg-amber-800 text-yellow-100 font-bold cursor-pointer"
                                >
                                    Timpa Daftar Saat Ini
                                </button>
                                <button
                                    type="button"
                                    @click="executeGenerate('append')"
                                    class="px-3 py-1.5 rounded-lg bg-white hover:bg-amber-100 border border-amber-300 text-amber-950 font-bold cursor-pointer"
                                >
                                    Tambahkan di Bawah
                                </button>
                                <button
                                    type="button"
                                    @click="showGenerateConfirm = false"
                                    class="px-2.5 py-1.5 rounded-lg text-slate-600 hover:text-slate-900 font-bold cursor-pointer"
                                >
                                    Batal
                                </button>
                            </div>
                        </div>

                        <!-- Regulation Info Notice -->
                        <div
                            v-if="regulationInfo"
                            class="px-3.5 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-[11.5px] font-semibold text-emerald-950 flex items-center gap-2"
                        >
                            <span class="material-symbols-outlined text-[17px] text-emerald-700">verified</span>
                            <span>Sumber Kurikulum: {{ regulationInfo }}</span>
                        </div>

                        <!-- Error Banner -->
                        <div
                            v-if="errorBanner"
                            class="px-3.5 py-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs font-bold text-rose-800 flex items-center gap-2"
                        >
                            <span class="material-symbols-outlined text-[18px] text-rose-600">error</span>
                            <span>{{ errorBanner }}</span>
                        </div>

                        <!-- Loading State -->
                        <div v-if="isLoading" class="py-10 text-center text-xs font-semibold text-slate-500">
                            Memuat daftar materi...
                        </div>

                        <!-- Empty State -->
                        <div
                            v-else-if="editableGradeRows.length === 0"
                            class="rounded-2xl border border-dashed border-slate-300 bg-slate-50/70 p-8 text-center space-y-3"
                        >
                            <span class="material-symbols-outlined text-[38px] text-slate-300">menu_book</span>
                            <div>
                                <p class="text-sm font-extrabold text-slate-800">
                                    Belum ada materi untuk {{ subject.name }} — Kelas {{ selectedGrade }}
                                </p>
                                <p class="text-xs text-slate-500 mt-1 max-w-md mx-auto">
                                    Klik tombol <strong>Generate Peraturan Pemerintah</strong> untuk mengisi otomatis Bab, Topik, dan Sub-topik sesuai Permendikbudristek No. 12 Tahun 2024 &amp; Keputusan Kepala BSKAP No. 032/H/KR/2024, atau tambahkan Bab secara manual.
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center justify-center gap-2">
                                <button
                                    type="button"
                                    :disabled="isGenerating"
                                    @click="executeGenerate('replace')"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[17px]">auto_awesome</span>
                                    <span>Generate Materi Kelas {{ selectedGrade }}</span>
                                </button>
                                <button
                                    type="button"
                                    @click="addChapterRow"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 font-bold text-xs cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[17px]">add</span>
                                    <span>Tambah Bab Manual</span>
                                </button>
                            </div>
                        </div>

                        <!-- Tabel Bab ke-, Topik, Sub-topik (Desktop Table + Mobile Cards) -->
                        <template v-else>
                            <div class="hidden sm:block rounded-xl border border-slate-200 overflow-hidden bg-white">
                                <table class="w-full text-left border-collapse">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-200 text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500">
                                            <th class="py-2.5 pl-3 pr-2 w-24 text-center">Bab ke-</th>
                                            <th class="py-2.5 px-3 w-[34%]">Topik</th>
                                            <th class="py-2.5 px-3">Sub-topik</th>
                                            <th class="py-2.5 pl-2 pr-3 w-14 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 text-xs">
                                        <tr
                                            v-for="row in editableGradeRows"
                                            :key="row._key"
                                            class="align-top hover:bg-slate-50/70"
                                        >
                                            <td class="py-2.5 pl-3 pr-2 text-center">
                                                <input
                                                    v-model.number="row.chapter_number"
                                                    type="number"
                                                    min="1"
                                                    max="99"
                                                    @input="isDirty = true"
                                                    class="w-16 text-center py-1.5 rounded-lg border border-slate-300 bg-white font-extrabold text-emerald-950 focus:outline-none focus:border-emerald-600"
                                                />
                                            </td>
                                            <td class="py-2.5 px-3">
                                                <textarea
                                                    v-model="row.topic"
                                                    rows="2"
                                                    @input="isDirty = true"
                                                    placeholder="Judul Bab / Topik..."
                                                    class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600 resize-y"
                                                ></textarea>
                                            </td>
                                            <td class="py-2.5 px-3">
                                                <div class="space-y-1.5">
                                                    <div
                                                        v-for="(item, sIdx) in row.subtopicItems"
                                                        :key="item._key"
                                                        class="flex items-center gap-1.5"
                                                    >
                                                        <span class="w-5 h-5 rounded-md bg-emerald-50 border border-emerald-200 text-[10px] font-extrabold text-emerald-800 flex items-center justify-center shrink-0">
                                                            {{ sIdx + 1 }}
                                                        </span>
                                                        <input
                                                            v-model="item.text"
                                                            type="text"
                                                            @input="isDirty = true"
                                                            @keydown.enter.prevent="addSubtopicItem(row)"
                                                            @paste="handleSubtopicPaste($event, row, sIdx)"
                                                            :placeholder="`Poin sub-topik ke-${sIdx + 1}...`"
                                                            class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs text-slate-800 focus:outline-none focus:border-emerald-600"
                                                        />
                                                        <button
                                                            type="button"
                                                            @click="removeSubtopicItem(row, item._key)"
                                                            class="w-7 h-7 rounded-lg border border-slate-200 hover:border-rose-300 hover:bg-rose-50 text-slate-400 hover:text-rose-700 inline-flex items-center justify-center cursor-pointer shrink-0"
                                                            title="Hapus baris sub-topik"
                                                        >
                                                            <span class="material-symbols-outlined text-[15px]">close</span>
                                                        </button>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        @click="addSubtopicItem(row)"
                                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-emerald-50 border border-slate-200 hover:border-emerald-300 text-[11px] font-bold text-slate-700 hover:text-emerald-900 cursor-pointer transition-colors"
                                                    >
                                                        <span class="material-symbols-outlined text-[14px]">add</span>
                                                        <span>Tambah Sub-topik</span>
                                                    </button>
                                                </div>
                                            </td>
                                            <td class="py-2.5 pl-2 pr-3 text-right">
                                                <button
                                                    type="button"
                                                    @click="removeChapterRow(row._key)"
                                                    class="w-8 h-8 rounded-lg border border-slate-200 hover:border-rose-300 hover:bg-rose-50 text-slate-500 hover:text-rose-700 inline-flex items-center justify-center cursor-pointer"
                                                    title="Hapus Bab ini"
                                                >
                                                    <span class="material-symbols-outlined text-[17px]">delete</span>
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Mobile Cards -->
                            <div class="sm:hidden space-y-2.5">
                                <div
                                    v-for="row in editableGradeRows"
                                    :key="`m-${row._key}`"
                                    class="rounded-xl border-[1.5px] border-slate-300/85 bg-white p-3.5 shadow-xs space-y-2.5"
                                >
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-2">
                                            <span class="text-[11px] font-bold text-slate-500 uppercase">Bab ke-</span>
                                            <input
                                                v-model.number="row.chapter_number"
                                                type="number"
                                                min="1"
                                                max="99"
                                                @input="isDirty = true"
                                                class="w-16 text-center py-1 rounded-lg border border-slate-300 text-xs font-extrabold text-emerald-950"
                                            />
                                        </div>
                                        <button
                                            type="button"
                                            @click="removeChapterRow(row._key)"
                                            class="w-8 h-8 rounded-lg border border-slate-200 text-rose-600 flex items-center justify-center cursor-pointer"
                                        >
                                            <span class="material-symbols-outlined text-[17px]">delete</span>
                                        </button>
                                    </div>
                                    <div>
                                        <label class="block text-[10.5px] font-bold uppercase text-slate-500 mb-1">Topik</label>
                                        <input
                                            v-model="row.topic"
                                            type="text"
                                            @input="isDirty = true"
                                            placeholder="Judul Bab / Topik..."
                                            class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-800"
                                        />
                                    </div>
                                    <div>
                                        <label class="block text-[10.5px] font-bold uppercase text-slate-500 mb-1.5">Sub-topik (1 baris per poin)</label>
                                        <div class="space-y-1.5">
                                            <div
                                                v-for="(item, sIdx) in row.subtopicItems"
                                                :key="item._key"
                                                class="flex items-center gap-1.5"
                                            >
                                                <span class="w-5 h-5 rounded-md bg-emerald-50 border border-emerald-200 text-[10px] font-extrabold text-emerald-800 flex items-center justify-center shrink-0">
                                                    {{ sIdx + 1 }}
                                                </span>
                                                <input
                                                    v-model="item.text"
                                                    type="text"
                                                    @input="isDirty = true"
                                                    @keydown.enter.prevent="addSubtopicItem(row)"
                                                    @paste="handleSubtopicPaste($event, row, sIdx)"
                                                    :placeholder="`Poin sub-topik ke-${sIdx + 1}...`"
                                                    class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs text-slate-800"
                                                />
                                                <button
                                                    type="button"
                                                    @click="removeSubtopicItem(row, item._key)"
                                                    class="w-7 h-7 rounded-lg border border-slate-200 text-slate-400 hover:text-rose-600 inline-flex items-center justify-center cursor-pointer shrink-0"
                                                    title="Hapus baris sub-topik"
                                                >
                                                    <span class="material-symbols-outlined text-[15px]">close</span>
                                                </button>
                                            </div>
                                            <button
                                                type="button"
                                                @click="addSubtopicItem(row)"
                                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-emerald-50 border border-slate-200 text-[11px] font-bold text-slate-700 cursor-pointer"
                                            >
                                                <span class="material-symbols-outlined text-[14px]">add</span>
                                                <span>Tambah Sub-topik</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Modal Footer -->
                    <div class="px-4 sm:px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2.5 shrink-0">
                        <p class="text-[11px] font-medium text-slate-500">
                            Acuan: Permendikbudristek No. 12/2024 &amp; BSKAP No. 032/H/KR/2024
                            <template v-if="aiReady"> • Dukungan AI Aktif</template>
                        </p>

                        <div class="flex items-center gap-2 ml-auto">
                            <button
                                v-if="aiReady"
                                type="button"
                                :disabled="isGenerating"
                                @click="executeGenerate('replace', true)"
                                class="hidden sm:inline-flex items-center gap-1 px-3 py-2 rounded-xl bg-white hover:bg-slate-100 border border-slate-300 text-slate-700 text-xs font-bold cursor-pointer disabled:opacity-60"
                                title="Susun ulang/perkaya daftar materi dengan AI sesuai regulasi pemerintah"
                            >
                                <span class="material-symbols-outlined text-[15px]">psychology</span>
                                <span>Generate via AI</span>
                            </button>

                            <button
                                type="button"
                                @click="emit('close')"
                                class="px-4 py-2 rounded-xl bg-white hover:bg-slate-100 border border-slate-300 text-slate-700 text-xs font-bold cursor-pointer"
                            >
                                Tutup
                            </button>

                            <button
                                type="button"
                                :disabled="isSaving"
                                @click="saveMaterials"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-xs font-bold shadow-xs cursor-pointer disabled:opacity-60"
                            >
                                <span class="material-symbols-outlined text-[16px]">{{ isSaving ? 'progress_activity' : 'save' }}</span>
                                <span>{{ isSaving ? 'Menyimpan...' : `Simpan Materi (Kelas ${selectedGrade})` }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

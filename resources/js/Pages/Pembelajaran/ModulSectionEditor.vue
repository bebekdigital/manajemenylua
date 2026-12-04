<script setup>
import { computed, ref, watch } from 'vue';
import {
    hasMathExpression,
    parseRichBlocks,
    renderRichSectionHtml,
    serializeRichBlocks,
} from '@/Utils/modulRichText';

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    label: {
        type: String,
        required: true,
    },
    required: {
        type: Boolean,
        default: false,
    },
    rows: {
        type: Number,
        default: 3,
    },
    placeholder: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['update:modelValue']);

const rawMode = ref(false);
const blocks = ref([]);
let lastEmitted = null;

function syncBlocksFromProp(value) {
    const parsed = parseRichBlocks(value);
    blocks.value = parsed.length > 0 ? parsed : [{ type: 'text', content: '' }];
}

watch(
    () => props.modelValue,
    (newVal) => {
        const normalized = String(newVal ?? '');
        if (lastEmitted !== null && normalized === lastEmitted) {
            return;
        }
        lastEmitted = normalized;
        syncBlocksFromProp(normalized);
    },
    { immediate: true }
);

function commitBlocks() {
    const serialized = serializeRichBlocks(blocks.value);
    lastEmitted = serialized;
    emit('update:modelValue', serialized);
}

function handleRawInput(value) {
    lastEmitted = value;
    emit('update:modelValue', value);
    syncBlocksFromProp(value);
}

const hasAnyTable = computed(() => blocks.value.some((b) => b.type === 'table'));

function estimateRows(content, fallbackRows = 2) {
    const lineCount = String(content ?? '').split('\n').length;
    return Math.min(12, Math.max(fallbackRows, lineCount));
}

function insertTableBlock() {
    rawMode.value = false;
    const newTable = {
        type: 'table',
        headers: ['Aspek / Kriteria', 'Sangat Baik (4)', 'Baik (3)', 'Perlu Bimbingan (2/1)'],
        alignments: ['left', 'left', 'left', 'left'],
        rows: [
            ['', '', '', ''],
            ['', '', '', ''],
        ],
    };

    if (blocks.value.length === 1 && blocks.value[0].type === 'text' && blocks.value[0].content.trim() === '') {
        blocks.value = [newTable];
    } else {
        blocks.value.push(newTable);
    }
    commitBlocks();
}

function appendTextBlockAfter(blockIdx) {
    blocks.value.splice(blockIdx + 1, 0, { type: 'text', content: '' });
    commitBlocks();
}

function removeBlock(blockIdx) {
    blocks.value.splice(blockIdx, 1);
    if (blocks.value.length === 0) {
        blocks.value = [{ type: 'text', content: '' }];
    }
    commitBlocks();
}

function addTableRow(blockIdx) {
    const table = blocks.value[blockIdx];
    if (!table || table.type !== 'table') return;
    table.rows.push(Array.from({ length: table.headers.length }, () => ''));
    commitBlocks();
}

function removeTableRow(blockIdx, rowIdx) {
    const table = blocks.value[blockIdx];
    if (!table || table.type !== 'table') return;
    if (table.rows.length <= 1) {
        table.rows[0] = Array.from({ length: table.headers.length }, () => '');
    } else {
        table.rows.splice(rowIdx, 1);
    }
    commitBlocks();
}

function addTableColumn(blockIdx) {
    const table = blocks.value[blockIdx];
    if (!table || table.type !== 'table') return;
    const nextNum = table.headers.length + 1;
    table.headers.push(`Kolom ${nextNum}`);
    table.alignments.push('left');
    table.rows.forEach((row) => row.push(''));
    commitBlocks();
}

function removeTableColumn(blockIdx, colIdx) {
    const table = blocks.value[blockIdx];
    if (!table || table.type !== 'table' || table.headers.length <= 1) return;
    table.headers.splice(colIdx, 1);
    table.alignments.splice(colIdx, 1);
    table.rows.forEach((row) => row.splice(colIdx, 1));
    commitBlocks();
}

function tableHasMath(table) {
    if (!table || table.type !== 'table') return false;
    if ((table.headers || []).some((h) => hasMathExpression(h))) return true;
    return (table.rows || []).some((row) => (row || []).some((cell) => hasMathExpression(cell)));
}

function renderMathPreview(text) {
    return renderRichSectionHtml(text, { mathMode: 'katex' });
}

function serializeSingleTable(table) {
    return serializeRichBlocks([table]);
}
</script>

<template>
    <div class="space-y-1.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                {{ label }} <span v-if="required" class="text-rose-500">*</span>
            </label>

            <div class="flex items-center gap-1.5">
                <button
                    type="button"
                    @click="insertTableBlock"
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[10.5px] font-bold transition-colors"
                    title="Tambahkan tabel interaktif ke bagian ini"
                >
                    <span class="material-symbols-outlined text-[13px]">table_chart</span>
                    + Tabel
                </button>
                <button
                    v-if="hasAnyTable || rawMode"
                    type="button"
                    @click="rawMode = !rawMode"
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 text-[10.5px] font-bold transition-colors"
                    :title="rawMode ? 'Beralih ke editor visual & tabel' : 'Edit teks mentah Markdown / LaTeX'"
                >
                    <span class="material-symbols-outlined text-[13px]">{{ rawMode ? 'grid_view' : 'code' }}</span>
                    {{ rawMode ? 'Mode Visual' : 'Teks Mentah' }}
                </button>
            </div>
        </div>

        <!-- Mode Teks Mentah -->
        <textarea
            v-if="rawMode"
            :value="modelValue"
            @input="handleRawInput($event.target.value)"
            :rows="Math.max(rows, 5)"
            :placeholder="placeholder"
            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-mono text-slate-800 leading-relaxed focus:outline-none focus:border-emerald-600"
        ></textarea>

        <!-- Mode Visual Blok (Teks + Tabel Interaktif) -->
        <div v-else class="space-y-2.5">
            <template v-for="(block, bIdx) in blocks" :key="`blk-${bIdx}-${block.type}`">
                <!-- Blok Teks / Rumus -->
                <div v-if="block.type === 'text'" class="space-y-1.5">
                    <div class="relative group">
                        <textarea
                            v-model="block.content"
                            @input="commitBlocks"
                            :rows="estimateRows(block.content, blocks.length === 1 ? rows : 2)"
                            :placeholder="placeholder || 'Tulis uraian atau rumus LaTeX seperti $x^2 + y^2 = r^2$...'"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 leading-relaxed focus:outline-none focus:border-emerald-600"
                        ></textarea>
                        <button
                            v-if="blocks.length > 1"
                            type="button"
                            @click="removeBlock(bIdx)"
                            class="absolute top-1.5 right-1.5 opacity-0 group-hover:opacity-100 focus:opacity-100 p-1 rounded-md bg-white/90 hover:bg-rose-50 text-slate-400 hover:text-rose-600 border border-slate-200 transition-opacity"
                            title="Hapus blok teks ini"
                        >
                            <span class="material-symbols-outlined text-[14px] leading-none">close</span>
                        </button>
                    </div>

                    <!-- Live KaTeX preview ketika teks mengandung rumus $...$ -->
                    <div
                        v-if="hasMathExpression(block.content)"
                        class="px-3 py-2 rounded-xl bg-sky-50/70 border border-sky-200/80 text-xs text-slate-800"
                    >
                        <div class="text-[10px] font-bold uppercase tracking-wider text-sky-700 mb-1 flex items-center gap-1">
                            <span class="material-symbols-outlined text-[13px]">functions</span>
                            Pratinjau Rumus
                        </div>
                        <div class="modul-rich-content text-xs" v-html="renderMathPreview(block.content)"></div>
                    </div>
                </div>

                <!-- Blok Tabel Interaktif -->
                <div
                    v-else
                    class="rounded-xl border border-emerald-200 bg-white shadow-sm overflow-hidden"
                >
                    <div class="px-3 py-1.5 bg-emerald-50/80 border-b border-emerald-200 flex flex-wrap items-center justify-between gap-2">
                        <span class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-900">
                            <span class="material-symbols-outlined text-[14px]">table_view</span>
                            Tabel ({{ block.headers.length }} kolom × {{ block.rows.length }} baris)
                        </span>
                        <div class="flex flex-wrap items-center gap-1">
                            <button
                                type="button"
                                @click="addTableRow(bIdx)"
                                class="px-2 py-0.5 rounded bg-white hover:bg-emerald-100 border border-emerald-200 text-emerald-800 text-[10.5px] font-bold"
                            >
                                + Baris
                            </button>
                            <button
                                type="button"
                                @click="addTableColumn(bIdx)"
                                class="px-2 py-0.5 rounded bg-white hover:bg-emerald-100 border border-emerald-200 text-emerald-800 text-[10.5px] font-bold"
                            >
                                + Kolom
                            </button>
                            <button
                                type="button"
                                @click="appendTextBlockAfter(bIdx)"
                                class="px-2 py-0.5 rounded bg-white hover:bg-slate-100 border border-slate-200 text-slate-700 text-[10.5px] font-semibold"
                                title="Tambahkan paragraf teks setelah tabel ini"
                            >
                                + Paragraf
                            </button>
                            <button
                                type="button"
                                @click="removeBlock(bIdx)"
                                class="px-2 py-0.5 rounded bg-white hover:bg-rose-50 border border-rose-200 text-rose-700 text-[10.5px] font-bold"
                                title="Hapus tabel ini"
                            >
                                Hapus
                            </button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200">
                                    <th
                                        v-for="(header, cIdx) in block.headers"
                                        :key="`th-${bIdx}-${cIdx}`"
                                        class="p-1.5 border-r border-slate-200 min-w-[130px] align-top"
                                    >
                                        <div class="flex items-center gap-1">
                                            <input
                                                v-model="block.headers[cIdx]"
                                                @input="commitBlocks"
                                                type="text"
                                                :placeholder="`Header ${cIdx + 1}`"
                                                class="w-full px-2 py-1 rounded border border-slate-200 focus:border-emerald-600 focus:outline-none bg-white text-[11.5px] font-bold text-slate-800"
                                            />
                                            <button
                                                v-if="block.headers.length > 1"
                                                type="button"
                                                @click="removeTableColumn(bIdx, cIdx)"
                                                class="shrink-0 p-0.5 rounded text-slate-400 hover:text-rose-600 hover:bg-rose-50"
                                                title="Hapus kolom ini"
                                            >
                                                <span class="material-symbols-outlined text-[14px] leading-none">close</span>
                                            </button>
                                        </div>
                                    </th>
                                    <th class="w-8 p-1 text-center text-[10px] font-bold text-slate-400">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(row, rIdx) in block.rows"
                                    :key="`tr-${bIdx}-${rIdx}`"
                                    class="border-b border-slate-100 last:border-b-0 hover:bg-slate-50/40"
                                >
                                    <td
                                        v-for="(_, cIdx) in block.headers"
                                        :key="`td-${bIdx}-${rIdx}-${cIdx}`"
                                        class="p-1.5 border-r border-slate-200 align-top"
                                    >
                                        <textarea
                                            v-model="row[cIdx]"
                                            @input="commitBlocks"
                                            rows="2"
                                            placeholder="Isi sel..."
                                            class="w-full px-2 py-1 rounded border border-slate-200 focus:border-emerald-600 focus:outline-none bg-white text-[11.5px] text-slate-800 leading-snug resize-y"
                                        ></textarea>
                                    </td>
                                    <td class="p-1 text-center align-middle">
                                        <button
                                            type="button"
                                            @click="removeTableRow(bIdx, rIdx)"
                                            class="p-1 rounded text-slate-400 hover:text-rose-600 hover:bg-rose-50"
                                            title="Hapus baris ini"
                                        >
                                            <span class="material-symbols-outlined text-[15px] leading-none">delete</span>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div
                        v-if="tableHasMath(block)"
                        class="px-3 py-2 bg-sky-50/70 border-t border-sky-200/80 text-xs text-slate-800"
                    >
                        <div class="text-[10px] font-bold uppercase tracking-wider text-sky-700 mb-1 flex items-center gap-1">
                            <span class="material-symbols-outlined text-[13px]">functions</span>
                            Pratinjau Rumus pada Tabel
                        </div>
                        <div class="modul-rich-content text-xs" v-html="renderMathPreview(serializeSingleTable(block))"></div>
                    </div>
                </div>
            </template>
        </div>
    </div>
</template>

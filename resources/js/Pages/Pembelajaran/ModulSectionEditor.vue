<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import {
    MATH_SYMBOL_GROUPS,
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
    canAiImage: {
        type: Boolean,
        default: false,
    },
    hasPixabayKey: {
        type: Boolean,
        default: false,
    },
    imageProvider: {
        type: String,
        default: 'cloudflare',
    },
    defaultQuery: {
        type: String,
        default: '',
    },
    requestHeaders: {
        type: Object,
        default: () => ({}),
    },
});

const emit = defineEmits(['update:modelValue', 'image-usage-updated']);

const rawMode = ref(false);
const showSymbolPalette = ref(false);
const activeSymbolCat = ref(0);
const showAiImageBox = ref(false);
const showImageModal = ref(false);
const activeImageTab = ref('upload');
const stockSearchQuery = ref('');
const pixabayImageType = ref('all');
const stockResults = ref([]);
const stockHasSearched = ref(false);
const isSearchingStock = ref(false);
const stockError = ref('');
const importingImageId = ref('');
const aiImagePrompt = ref('');
const aiImageCaption = ref('');
const isGeneratingImage = ref(false);
const isUploadingImage = ref(false);
const imageActionError = ref('');
const fileInputRef = ref(null);
const replaceTargetIdx = ref(null);
const blocks = ref([]);
let lastEmitted = null;
let lastTarget = null;

function trackTarget(event, meta) {
    const el = event?.target;
    if (!el) return;
    lastTarget = {
        ...meta,
        el,
        start: typeof el.selectionStart === 'number' ? el.selectionStart : (el.value?.length ?? 0),
        end: typeof el.selectionEnd === 'number' ? el.selectionEnd : (el.value?.length ?? 0),
    };
}

async function insertMathSymbol(snippet) {
    const token = String(snippet ?? '');
    if (!token) return;

    const targetEl = lastTarget?.el && document.body.contains(lastTarget.el) ? lastTarget.el : null;

    if (rawMode.value) {
        const current = String(props.modelValue ?? '');
        const start = targetEl ? (targetEl.selectionStart ?? current.length) : current.length;
        const end = targetEl ? (targetEl.selectionEnd ?? current.length) : current.length;
        const nextVal = current.slice(0, start) + token + current.slice(end);
        handleRawInput(nextVal);
        await nextTick();
        if (targetEl) {
            targetEl.focus();
            const pos = start + token.length;
            targetEl.setSelectionRange(pos, pos);
        }
        return;
    }

    if (lastTarget?.kind === 'header') {
        const table = blocks.value[lastTarget.bIdx];
        if (table?.type === 'table' && table.headers?.[lastTarget.cIdx] !== undefined) {
            const cur = String(table.headers[lastTarget.cIdx] ?? '');
            const start = targetEl ? (targetEl.selectionStart ?? cur.length) : cur.length;
            const end = targetEl ? (targetEl.selectionEnd ?? cur.length) : cur.length;
            table.headers[lastTarget.cIdx] = cur.slice(0, start) + token + cur.slice(end);
            commitBlocks();
            await nextTick();
            if (targetEl) {
                targetEl.focus();
                const pos = start + token.length;
                targetEl.setSelectionRange(pos, pos);
            }
            return;
        }
    }

    if (lastTarget?.kind === 'cell') {
        const table = blocks.value[lastTarget.bIdx];
        const row = table?.rows?.[lastTarget.rIdx];
        if (table?.type === 'table' && row && row[lastTarget.cIdx] !== undefined) {
            const cur = String(row[lastTarget.cIdx] ?? '');
            const start = targetEl ? (targetEl.selectionStart ?? cur.length) : cur.length;
            const end = targetEl ? (targetEl.selectionEnd ?? cur.length) : cur.length;
            row[lastTarget.cIdx] = cur.slice(0, start) + token + cur.slice(end);
            commitBlocks();
            await nextTick();
            if (targetEl) {
                targetEl.focus();
                const pos = start + token.length;
                targetEl.setSelectionRange(pos, pos);
            }
            return;
        }
    }

    // Fallback or active text block
    let textIdx = lastTarget?.kind === 'text' ? lastTarget.bIdx : -1;
    if (textIdx < 0 || !blocks.value[textIdx] || blocks.value[textIdx].type !== 'text') {
        textIdx = blocks.value.findIndex((b) => b.type === 'text');
    }
    if (textIdx < 0) {
        blocks.value.push({ type: 'text', content: '' });
        textIdx = blocks.value.length - 1;
    }

    const block = blocks.value[textIdx];
    const cur = String(block.content ?? '');
    const start = targetEl && lastTarget?.kind === 'text' ? (targetEl.selectionStart ?? cur.length) : cur.length;
    const end = targetEl && lastTarget?.kind === 'text' ? (targetEl.selectionEnd ?? cur.length) : cur.length;
    block.content = cur.slice(0, start) + token + cur.slice(end);
    commitBlocks();

    await nextTick();
    if (targetEl && lastTarget?.kind === 'text') {
        targetEl.focus();
        const pos = start + token.length;
        targetEl.setSelectionRange(pos, pos);
    }
}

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

function openImageModal(targetBlockIdx = null, initialTab = 'upload') {
    imageActionError.value = '';
    stockError.value = '';
    replaceTargetIdx.value = targetBlockIdx;
    activeImageTab.value = initialTab;
    if (!stockSearchQuery.value.trim() && props.defaultQuery) {
        stockSearchQuery.value = props.defaultQuery;
    }
    showImageModal.value = true;
}

function closeImageModal() {
    if (isUploadingImage.value || importingImageId.value || isGeneratingImage.value) return;
    showImageModal.value = false;
    replaceTargetIdx.value = null;
}

function switchImageModalTab(tab) {
    if (activeImageTab.value === tab) return;
    activeImageTab.value = tab;
    stockError.value = '';
    imageActionError.value = '';
    if (tab === 'wikimedia' || tab === 'pixabay') {
        stockResults.value = [];
        stockHasSearched.value = false;
    }
}

function triggerLocalFileBrowse() {
    imageActionError.value = '';
    fileInputRef.value?.click();
}

function buildJsonHeaders() {
    const out = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    if (props.requestHeaders?.['X-XSRF-TOKEN']) {
        out['X-XSRF-TOKEN'] = props.requestHeaders['X-XSRF-TOKEN'];
    }
    return out;
}

function buildUploadHeaders() {
    const out = {};
    if (props.requestHeaders?.['X-XSRF-TOKEN']) {
        out['X-XSRF-TOKEN'] = props.requestHeaders['X-XSRF-TOKEN'];
    }
    out.Accept = 'application/json';
    out['X-Requested-With'] = 'XMLHttpRequest';
    return out;
}

function appendOrReplaceImageBlock(url, alt) {
    const imageBlock = {
        type: 'image',
        alt: alt || 'Ilustrasi Materi',
        src: url,
    };

    if (replaceTargetIdx.value !== null && blocks.value[replaceTargetIdx.value]?.type === 'image') {
        blocks.value[replaceTargetIdx.value] = imageBlock;
    } else if (blocks.value.length === 1 && blocks.value[0].type === 'text' && blocks.value[0].content.trim() === '') {
        blocks.value = [imageBlock];
    } else {
        blocks.value.push(imageBlock);
    }

    replaceTargetIdx.value = null;
    rawMode.value = false;
    showImageModal.value = false;
    commitBlocks();
}

async function searchCatalogImages(source) {
    stockError.value = '';
    const query = stockSearchQuery.value.trim();
    if (query.length < 2) {
        stockError.value = 'Masukkan kata kunci pencarian minimal 2 karakter.';
        return;
    }

    isSearchingStock.value = true;
    stockHasSearched.value = true;
    try {
        const response = await fetch('/pembelajaran/perangkat/rpp/search-images', {
            method: 'POST',
            credentials: 'same-origin',
            headers: buildJsonHeaders(),
            body: JSON.stringify({
                source,
                query,
                image_type: source === 'pixabay' ? pixabayImageType.value : 'all',
            }),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            stockResults.value = [];
            stockError.value = data?.message || 'Gagal mencari gambar.';
            return;
        }
        stockResults.value = Array.isArray(data?.items) ? data.items : [];
    } catch {
        stockResults.value = [];
        stockError.value = 'Koneksi terputus saat mencari gambar.';
    } finally {
        isSearchingStock.value = false;
    }
}

async function pickAndImportStockImage(item) {
    if (!item?.download_url || importingImageId.value) return;
    stockError.value = '';
    importingImageId.value = String(item.id || item.download_url);

    try {
        const response = await fetch('/pembelajaran/perangkat/rpp/import-image', {
            method: 'POST',
            credentials: 'same-origin',
            headers: buildJsonHeaders(),
            body: JSON.stringify({
                url: item.download_url,
                caption: item.title || 'Ilustrasi Materi',
            }),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data?.url) {
            stockError.value = data?.message || 'Gagal mengimpor gambar terpilih.';
            return;
        }
        appendOrReplaceImageBlock(data.url, data.caption || item.title || 'Ilustrasi Materi');
    } catch {
        stockError.value = 'Koneksi terputus saat menyimpan gambar terpilih.';
    } finally {
        importingImageId.value = '';
    }
}

async function handleImageFileSelected(event) {
    const file = event?.target?.files?.[0];
    if (event?.target) {
        event.target.value = '';
    }
    if (!file) return;

    isUploadingImage.value = true;
    imageActionError.value = '';

    try {
        const formData = new FormData();
        formData.append('image', file);
        formData.append('caption', file.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').slice(0, 100));

        const response = await fetch('/pembelajaran/perangkat/rpp/upload-image', {
            method: 'POST',
            credentials: 'same-origin',
            headers: buildUploadHeaders(),
            body: formData,
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data?.url) {
            imageActionError.value = data?.message || 'Gagal mengunggah gambar.';
            return;
        }

        appendOrReplaceImageBlock(data.url, data.caption || 'Ilustrasi Materi');
    } catch {
        imageActionError.value = 'Koneksi terputus saat mengunggah gambar.';
    } finally {
        isUploadingImage.value = false;
    }
}

async function generateSectionAiImage() {
    imageActionError.value = '';
    const prompt = aiImagePrompt.value.trim();
    if (prompt.length < 4) {
        imageActionError.value = 'Tuliskan deskripsi gambar minimal 4 karakter.';
        return;
    }

    isGeneratingImage.value = true;
    try {
        const response = await fetch('/pembelajaran/perangkat/rpp/generate-image', {
            method: 'POST',
            credentials: 'same-origin',
            headers: buildJsonHeaders(),
            body: JSON.stringify({
                prompt,
                keywords: prompt,
                caption: aiImageCaption.value.trim() || 'Ilustrasi Materi',
            }),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data?.url) {
            imageActionError.value = data?.message || 'Gagal menyiapkan gambar materi.';
            return;
        }

        appendOrReplaceImageBlock(data.url, data.caption || aiImageCaption.value.trim() || 'Ilustrasi Materi');
        emit('image-usage-updated', {
            used_images_today: data.used_images_today,
            remaining_images_today: data.remaining_images_today,
            school_images_today: data.school_images_today,
        });
        aiImagePrompt.value = '';
        aiImageCaption.value = '';
        showAiImageBox.value = false;
    } catch {
        imageActionError.value = 'Koneksi terputus saat menyiapkan gambar materi.';
    } finally {
        isGeneratingImage.value = false;
    }
}
</script>

<template>
    <div class="space-y-1.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                {{ label }} <span v-if="required" class="text-rose-500">*</span>
            </label>

            <div class="flex flex-wrap items-center gap-1.5">
                <button
                    type="button"
                    @mousedown.prevent
                    @click="showSymbolPalette = !showSymbolPalette"
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border text-[10.5px] font-bold transition-colors"
                    :class="showSymbolPalette ? 'border-sky-500 bg-sky-100 text-sky-900' : 'border-sky-200 bg-sky-50 hover:bg-sky-100 text-sky-800'"
                    title="Sisipkan simbol & rumus matematika langsung ke kursor"
                >
                    <span class="material-symbols-outlined text-[13px]">functions</span>
                    Simbol MTK
                </button>
                <button
                    v-if="canAiImage"
                    type="button"
                    @click="showAiImageBox = !showAiImageBox; imageActionError = ''"
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border text-[10.5px] font-bold transition-colors"
                    :class="showAiImageBox ? 'border-indigo-500 bg-indigo-100 text-indigo-900' : 'border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-800'"
                    title="Siapkan ilustrasi otomatis sesuai deskripsi materi"
                >
                    <span class="material-symbols-outlined text-[13px]">auto_awesome</span>
                    Ilustrasi Cepat
                </button>
                <button
                    type="button"
                    :disabled="isUploadingImage"
                    @click="openImageModal(null, 'upload')"
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border border-amber-200 bg-amber-50 hover:bg-amber-100 disabled:opacity-50 text-amber-900 text-[10.5px] font-bold transition-colors"
                    title="Unggah gambar dari komputer atau cari dari Wikimedia Commons & Pixabay"
                >
                    <span class="material-symbols-outlined text-[13px]">add_photo_alternate</span>
                    {{ isUploadingImage ? 'Mengunggah...' : '+ Gambar' }}
                </button>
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
                    v-if="hasAnyTable || blocks.some((b) => b.type === 'image') || rawMode"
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

        <input
            ref="fileInputRef"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            class="hidden"
            @change="handleImageFileSelected"
        />

        <!-- Panel Generator Gambar Cepat (Mengikuti Penyedia Aktif) -->
        <div
            v-if="showAiImageBox && canAiImage"
            class="rounded-xl border border-indigo-200 bg-indigo-50/70 p-2.5 space-y-2"
        >
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-bold text-indigo-950 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[14px]">image</span>
                    Siapkan Ilustrasi Otomatis ({{ imageProvider === 'pixabay' ? 'Pixabay' : imageProvider === 'wikimedia' ? 'Wikimedia' : 'Cloudflare AI' }})
                </span>
                <button
                    type="button"
                    @click="showAiImageBox = false"
                    class="text-slate-400 hover:text-slate-700 p-0.5"
                >
                    <span class="material-symbols-outlined text-[15px] leading-none">close</span>
                </button>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                <input
                    v-model="aiImagePrompt"
                    type="text"
                    :disabled="isGeneratingImage"
                    @keydown.enter.prevent="generateSectionAiImage"
                    placeholder="Contoh: Clean illustration of solar water cycle with clouds and river, no text..."
                    class="sm:col-span-7 px-2.5 py-1.5 rounded-lg border border-indigo-200 bg-white text-xs text-slate-800 focus:outline-none focus:border-indigo-500"
                />
                <input
                    v-model="aiImageCaption"
                    type="text"
                    :disabled="isGeneratingImage"
                    placeholder="Keterangan / Caption gambar (opsional)"
                    class="sm:col-span-3 px-2.5 py-1.5 rounded-lg border border-indigo-200 bg-white text-xs text-slate-800 focus:outline-none focus:border-indigo-500"
                />
                <button
                    type="button"
                    :disabled="isGeneratingImage"
                    @click="generateSectionAiImage"
                    class="sm:col-span-2 px-3 py-1.5 rounded-lg bg-indigo-700 hover:bg-indigo-800 disabled:opacity-60 text-white text-xs font-bold cursor-pointer"
                >
                    {{ isGeneratingImage ? 'Menggambar...' : 'Buat Gambar' }}
                </button>
            </div>
        </div>

        <p
            v-if="imageActionError"
            class="px-2.5 py-1.5 rounded-lg bg-rose-50 border border-rose-200 text-[11px] font-semibold text-rose-700"
        >
            {{ imageActionError }}
        </p>

        <!-- Panel Pilihan Simbol & Rumus Matematika -->
        <div
            v-if="showSymbolPalette"
            class="rounded-xl border border-sky-200 bg-sky-50/80 p-2.5 space-y-2"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-1">
                    <button
                        v-for="(grp, gIdx) in MATH_SYMBOL_GROUPS"
                        :key="grp.category"
                        type="button"
                        @mousedown.prevent
                        @click="activeSymbolCat = gIdx"
                        class="px-2 py-0.5 rounded-full text-[10.5px] font-bold transition-colors"
                        :class="activeSymbolCat === gIdx ? 'bg-sky-700 text-white' : 'bg-white text-slate-700 border border-sky-200 hover:bg-sky-100'"
                    >
                        {{ grp.category }}
                    </button>
                </div>
                <button
                    type="button"
                    @click="showSymbolPalette = false"
                    class="text-slate-400 hover:text-slate-700 p-0.5"
                    title="Tutup panel simbol"
                >
                    <span class="material-symbols-outlined text-[15px] leading-none">close</span>
                </button>
            </div>

            <div class="flex flex-wrap gap-1.5">
                <button
                    v-for="item in (MATH_SYMBOL_GROUPS[activeSymbolCat]?.items || [])"
                    :key="`${item.label}-${item.title}`"
                    type="button"
                    @mousedown.prevent
                    @click="insertMathSymbol(item.insert)"
                    class="px-2.5 py-1 rounded-lg bg-white hover:bg-sky-100 border border-sky-200 text-xs font-bold text-slate-800 shadow-2xs transition-colors"
                    :title="`${item.title} — klik untuk sisipkan`"
                >
                    {{ item.label }}
                </button>
            </div>
            <p class="text-[10px] text-sky-800/80">
                Letakkan kursor pada kotak teks atau sel tabel lalu klik simbol/rumus di atas untuk langsung menyisipkan. Rumus ber-tag <code>$...$</code> dirender otomatis di Pratinjau &amp; Cetak.
            </p>
        </div>

        <!-- Mode Teks Mentah -->
        <textarea
            v-if="rawMode"
            :value="modelValue"
            @focus="trackTarget($event, { kind: 'raw' })"
            @click="trackTarget($event, { kind: 'raw' })"
            @keyup="trackTarget($event, { kind: 'raw' })"
            @input="trackTarget($event, { kind: 'raw' }); handleRawInput($event.target.value)"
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
                            @focus="trackTarget($event, { kind: 'text', bIdx })"
                            @click="trackTarget($event, { kind: 'text', bIdx })"
                            @keyup="trackTarget($event, { kind: 'text', bIdx })"
                            @input="trackTarget($event, { kind: 'text', bIdx }); commitBlocks()"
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

                <!-- Blok Gambar Ilustrasi -->
                <div
                    v-else-if="block.type === 'image'"
                    class="rounded-xl border border-amber-200 bg-amber-50/40 p-3 space-y-2"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-[11px] font-bold text-amber-900 inline-flex items-center gap-1">
                            <span class="material-symbols-outlined text-[14px]">image</span>
                            Gambar Materi / Ilustrasi
                        </span>
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                @click="openImageModal(bIdx, 'upload')"
                                class="px-2 py-0.5 rounded bg-white hover:bg-amber-100 border border-amber-200 text-amber-900 text-[10.5px] font-bold"
                            >
                                Ganti Gambar
                            </button>
                            <button
                                type="button"
                                @click="appendTextBlockAfter(bIdx)"
                                class="px-2 py-0.5 rounded bg-white hover:bg-slate-100 border border-slate-200 text-slate-700 text-[10.5px] font-semibold"
                            >
                                + Paragraf
                            </button>
                            <button
                                type="button"
                                @click="removeBlock(bIdx)"
                                class="px-2 py-0.5 rounded bg-white hover:bg-rose-50 border border-rose-200 text-rose-700 text-[10.5px] font-bold"
                            >
                                Hapus
                            </button>
                        </div>
                    </div>

                    <div class="flex justify-center bg-white rounded-lg border border-slate-200 p-2">
                        <img
                            :src="block.src"
                            :alt="block.alt || 'Ilustrasi Materi'"
                            class="max-h-56 w-auto object-contain rounded"
                        />
                    </div>

                    <input
                        v-model="block.alt"
                        @input="commitBlocks"
                        type="text"
                        placeholder="Keterangan gambar (caption)..."
                        class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 focus:border-emerald-600 focus:outline-none bg-white text-xs text-slate-800"
                    />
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
                                                @focus="trackTarget($event, { kind: 'header', bIdx, cIdx })"
                                                @click="trackTarget($event, { kind: 'header', bIdx, cIdx })"
                                                @keyup="trackTarget($event, { kind: 'header', bIdx, cIdx })"
                                                @input="trackTarget($event, { kind: 'header', bIdx, cIdx }); commitBlocks()"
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
                                            @focus="trackTarget($event, { kind: 'cell', bIdx, rIdx, cIdx })"
                                            @click="trackTarget($event, { kind: 'cell', bIdx, rIdx, cIdx })"
                                            @keyup="trackTarget($event, { kind: 'cell', bIdx, rIdx, cIdx })"
                                            @input="trackTarget($event, { kind: 'cell', bIdx, rIdx, cIdx }); commitBlocks()"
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

        <!-- Modal Pemilih Gambar Multi-Sumber -->
        <Teleport to="body">
            <div
                v-if="showImageModal"
                class="fixed inset-0 z-[120] flex items-center justify-center p-3 sm:p-4 bg-slate-900/60 backdrop-blur-xs"
                @click.self="closeImageModal"
                @keydown.esc="closeImageModal"
            >
                <div class="w-full max-w-3xl max-h-[90vh] flex flex-col bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
                    <!-- Modal Header -->
                    <div class="px-4 sm:px-5 py-3.5 bg-emerald-900 text-white flex items-center justify-between gap-3 shrink-0">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="material-symbols-outlined text-[20px] text-yellow-200 shrink-0">add_photo_alternate</span>
                            <div class="min-w-0">
                                <h3 class="text-xs sm:text-sm font-extrabold truncate">
                                    {{ replaceTargetIdx !== null ? 'Ganti Gambar pada Modul Ajar' : 'Sisipkan Gambar ke Modul Ajar' }}
                                </h3>
                                <p class="text-[11px] text-emerald-100 truncate">
                                    Bagian: {{ label }} — otomatis tersimpan lokal agar tampil rapi di PDF &amp; Word
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="closeImageModal"
                            class="p-1.5 rounded-lg hover:bg-emerald-800 text-emerald-100 hover:text-white cursor-pointer"
                            title="Tutup"
                        >
                            <span class="material-symbols-outlined text-[18px] leading-none">close</span>
                        </button>
                    </div>

                    <!-- Source Tabs -->
                    <div class="px-4 sm:px-5 pt-2.5 pb-0 border-b border-slate-200 bg-slate-50 flex flex-wrap gap-1.5 shrink-0">
                        <button
                            type="button"
                            @click="switchImageModalTab('upload')"
                            :class="[
                                'inline-flex items-center gap-1.5 px-3 py-2 rounded-t-xl text-xs font-bold border border-b-0 transition-colors cursor-pointer',
                                activeImageTab === 'upload'
                                    ? 'bg-white text-emerald-900 border-slate-200 -mb-px'
                                    : 'bg-transparent text-slate-600 border-transparent hover:text-slate-900',
                            ]"
                        >
                            <span class="material-symbols-outlined text-[15px]">upload_file</span>
                            <span>Upload Lokal</span>
                        </button>

                        <button
                            type="button"
                            @click="switchImageModalTab('wikimedia')"
                            :class="[
                                'inline-flex items-center gap-1.5 px-3 py-2 rounded-t-xl text-xs font-bold border border-b-0 transition-colors cursor-pointer',
                                activeImageTab === 'wikimedia'
                                    ? 'bg-white text-emerald-900 border-slate-200 -mb-px'
                                    : 'bg-transparent text-slate-600 border-transparent hover:text-slate-900',
                            ]"
                        >
                            <span class="material-symbols-outlined text-[15px]">public</span>
                            <span>Wikimedia Commons</span>
                            <span class="px-1.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[9.5px] font-extrabold">Gratis</span>
                        </button>

                        <button
                            type="button"
                            @click="switchImageModalTab('pixabay')"
                            :class="[
                                'inline-flex items-center gap-1.5 px-3 py-2 rounded-t-xl text-xs font-bold border border-b-0 transition-colors cursor-pointer',
                                activeImageTab === 'pixabay'
                                    ? 'bg-white text-emerald-900 border-slate-200 -mb-px'
                                    : 'bg-transparent text-slate-600 border-transparent hover:text-slate-900',
                            ]"
                        >
                            <span class="material-symbols-outlined text-[15px]">photo_library</span>
                            <span>Pixabay</span>
                        </button>

                        <button
                            v-if="canAiImage && imageProvider === 'cloudflare'"
                            type="button"
                            @click="switchImageModalTab('ai')"
                            :class="[
                                'inline-flex items-center gap-1.5 px-3 py-2 rounded-t-xl text-xs font-bold border border-b-0 transition-colors cursor-pointer',
                                activeImageTab === 'ai'
                                    ? 'bg-white text-indigo-900 border-slate-200 -mb-px'
                                    : 'bg-transparent text-slate-600 border-transparent hover:text-slate-900',
                            ]"
                        >
                            <span class="material-symbols-outlined text-[15px]">auto_awesome</span>
                            <span>Cloudflare AI</span>
                        </button>
                    </div>

                    <!-- Modal Body -->
                    <div class="p-4 sm:p-5 overflow-y-auto space-y-4 flex-1">
                        <!-- TAB UPLOAD LOKAL -->
                        <div v-if="activeImageTab === 'upload'" class="space-y-3">
                            <div
                                @click="triggerLocalFileBrowse"
                                class="border-2 border-dashed border-emerald-300 hover:border-emerald-600 bg-emerald-50/40 hover:bg-emerald-50/70 rounded-2xl p-8 text-center cursor-pointer transition-colors space-y-2.5"
                            >
                                <div class="w-12 h-12 mx-auto rounded-2xl bg-emerald-100 text-emerald-800 flex items-center justify-center">
                                    <span class="material-symbols-outlined text-[26px]">cloud_upload</span>
                                </div>
                                <p class="text-xs sm:text-sm font-extrabold text-slate-900">
                                    {{ isUploadingImage ? 'Sedang mengunggah & mengompresi gambar...' : 'Klik untuk Memilih File Gambar dari Perangkat' }}
                                </p>
                                <p class="text-[11.5px] text-slate-500">
                                    Mendukung format <strong>JPG, PNG, WEBP</strong> (maks. 4 MB). Otomatis dioptimalkan untuk Modul Ajar.
                                </p>
                                <div>
                                    <span class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-emerald-900 text-yellow-200 text-xs font-bold">
                                        <span class="material-symbols-outlined text-[15px]">folder_open</span>
                                        <span>{{ isUploadingImage ? 'Memproses...' : 'Pilih Berkas Gambar' }}</span>
                                    </span>
                                </div>
                            </div>
                            <p
                                v-if="imageActionError"
                                class="px-3 py-2 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700"
                            >
                                {{ imageActionError }}
                            </p>
                        </div>

                        <!-- TAB WIKIMEDIA / PIXABAY -->
                        <div v-else-if="activeImageTab === 'wikimedia' || activeImageTab === 'pixabay'" class="space-y-3">
                            <div
                                v-if="activeImageTab === 'pixabay' && !hasPixabayKey"
                                class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-950 space-y-1.5"
                            >
                                <p class="font-extrabold">API Key Pixabay Belum Diatur oleh Admin</p>
                                <p class="text-[11.5px] leading-relaxed">
                                    Superadmin perlu mengisi <strong>Pixabay API Key</strong> (gratis di <code>pixabay.com/api/docs/</code>) pada tab <strong>Pengaturan AI</strong>. Anda tetap bisa langsung mencari gambar gratis melalui tab <strong>Wikimedia Commons</strong> tanpa API key.
                                </p>
                                <button
                                    type="button"
                                    @click="switchImageModalTab('wikimedia')"
                                    class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-emerald-800 text-white text-[11px] font-bold cursor-pointer"
                                >
                                    Pindah ke Wikimedia Commons (Gratis)
                                </button>
                            </div>

                            <div class="flex flex-col sm:flex-row gap-2">
                                <input
                                    v-model="stockSearchQuery"
                                    type="text"
                                    :disabled="isSearchingStock || Boolean(importingImageId)"
                                    @keydown.enter.prevent="searchCatalogImages(activeImageTab)"
                                    :placeholder="activeImageTab === 'wikimedia' ? 'Contoh: photosynthesis plant, human heart, pyramid, kaaba...' : 'Contoh: photosynthesis, water cycle, laboratory, mosque...'"
                                    class="flex-1 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-emerald-600"
                                />
                                <select
                                    v-if="activeImageTab === 'pixabay'"
                                    v-model="pixabayImageType"
                                    class="sm:w-36 px-2.5 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                >
                                    <option value="all">Semua Tipe</option>
                                    <option value="illustration">Ilustrasi</option>
                                    <option value="photo">Foto</option>
                                    <option value="vector">Vektor</option>
                                </select>
                                <button
                                    type="button"
                                    :disabled="isSearchingStock || Boolean(importingImageId)"
                                    @click="searchCatalogImages(activeImageTab)"
                                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 disabled:opacity-60 text-xs font-bold text-yellow-200 cursor-pointer shrink-0"
                                >
                                    <span class="material-symbols-outlined text-[16px]" :class="isSearchingStock ? 'animate-spin' : ''">
                                        {{ isSearchingStock ? 'sync' : 'search' }}
                                    </span>
                                    <span>{{ isSearchingStock ? 'Mencari...' : 'Cari Gambar' }}</span>
                                </button>
                            </div>

                            <p class="text-[11px] text-slate-500">
                                {{ activeImageTab === 'wikimedia' ? 'Tips: Kata kunci bahasa Inggris (misal: "water cycle diagram", "solar system") menghasilkan lebih banyak diagram ilmiah bebas hak cipta.' : 'Tips: Klik gambar untuk langsung mengimpor ke Modul Ajar agar tampil offline di Cetak, PDF, dan Word.' }}
                            </p>

                            <p
                                v-if="stockError"
                                class="px-3 py-2 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700"
                            >
                                {{ stockError }}
                            </p>

                            <div v-if="isSearchingStock" class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                <div v-for="n in 6" :key="`sk-${n}`" class="h-36 rounded-xl bg-slate-100 animate-pulse"></div>
                            </div>

                            <div v-else-if="stockResults.length > 0" class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                <button
                                    v-for="item in stockResults"
                                    :key="item.id"
                                    type="button"
                                    :disabled="Boolean(importingImageId)"
                                    @click="pickAndImportStockImage(item)"
                                    class="group text-left rounded-xl border border-slate-200 hover:border-emerald-600 bg-white overflow-hidden shadow-2xs hover:shadow-md transition-all cursor-pointer disabled:opacity-60 relative flex flex-col"
                                >
                                    <div class="relative aspect-[4/3] bg-slate-100 overflow-hidden">
                                        <img
                                            :src="item.thumb_url"
                                            :alt="item.title"
                                            loading="lazy"
                                            class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-200"
                                        />
                                        <div
                                            v-if="importingImageId === String(item.id || item.download_url)"
                                            class="absolute inset-0 bg-emerald-950/75 text-white flex flex-col items-center justify-center gap-1 text-xs font-bold"
                                        >
                                            <span class="material-symbols-outlined text-[20px] animate-spin">sync</span>
                                            <span>Menyimpan...</span>
                                        </div>
                                    </div>
                                    <div class="p-2 space-y-0.5 flex-1">
                                        <p class="text-[11px] font-bold text-slate-800 line-clamp-1">{{ item.title }}</p>
                                        <p class="text-[10px] text-slate-500 line-clamp-1">{{ item.credit }}</p>
                                    </div>
                                </button>
                            </div>

                            <div
                                v-else-if="stockHasSearched"
                                class="p-6 rounded-xl border border-slate-200 bg-slate-50 text-center text-xs text-slate-600"
                            >
                                Tidak ada gambar ditemukan. Coba gunakan kata kunci yang lebih singkat atau dalam bahasa Inggris.
                            </div>
                        </div>

                        <!-- TAB CLOUDFLARE AI -->
                        <div v-else-if="activeImageTab === 'ai'" class="space-y-3">
                            <p class="text-xs text-slate-600">
                                Jelaskan ilustrasi yang ingin dibuat (disarankan bahasa Inggris singkat agar detail lebih akurat).
                            </p>
                            <div class="space-y-2.5">
                                <input
                                    v-model="aiImagePrompt"
                                    type="text"
                                    :disabled="isGeneratingImage"
                                    @keydown.enter.prevent="generateSectionAiImage"
                                    placeholder="Contoh: Flat vector illustration of plant photosynthesis process, clean diagram, no text..."
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-indigo-200 bg-white text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-indigo-500"
                                />
                                <input
                                    v-model="aiImageCaption"
                                    type="text"
                                    :disabled="isGeneratingImage"
                                    placeholder="Keterangan / Caption gambar (opsional)"
                                    class="w-full px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-xs text-slate-800 focus:outline-none focus:border-indigo-500"
                                />
                                <button
                                    type="button"
                                    :disabled="isGeneratingImage"
                                    @click="generateSectionAiImage"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-700 hover:bg-indigo-800 disabled:opacity-60 text-white text-xs font-bold cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[15px]" :class="isGeneratingImage ? 'animate-spin' : ''">
                                        {{ isGeneratingImage ? 'sync' : 'auto_awesome' }}
                                    </span>
                                    <span>{{ isGeneratingImage ? 'Sedang Menggambar...' : 'Buat & Sisipkan Gambar AI' }}</span>
                                </button>
                            </div>
                            <p
                                v-if="imageActionError"
                                class="px-3 py-2 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700"
                            >
                                {{ imageActionError }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>

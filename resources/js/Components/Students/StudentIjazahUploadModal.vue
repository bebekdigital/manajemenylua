<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { compressImageToJpeg } from '@/Utils/imageCompressor';

defineProps({
    show: { type: Boolean, default: false },
});

const emit = defineEmits(['close', 'success']);

// Mode: 'files' atau 'zip'
const mode = ref('zip');
const files = ref([]);
const zipFile = ref(null);
const isDragging = ref(false);
const isUploading = ref(false);
const isCompressing = ref(false);
const uploadProgress = ref(0);

const fileCount = computed(() => files.value.length);

function setMode(m) {
    mode.value = m;
    files.value = [];
    zipFile.value = null;
}

function onDragOver(e) {
    e.preventDefault();
    isDragging.value = true;
}

function onDragLeave() {
    isDragging.value = false;
}

function onDrop(e) {
    e.preventDefault();
    isDragging.value = false;
    if (mode.value === 'zip') {
        handleZipDrop(e.dataTransfer.files);
    } else {
        addFiles(e.dataTransfer.files);
    }
}

function onFileSelect(e) {
    if (mode.value === 'zip') {
        handleZipDrop(e.target.files);
    } else {
        addFiles(e.target.files);
    }
    e.target.value = '';
}

function handleZipDrop(fileList) {
    const zip = Array.from(fileList).find(f =>
        f.type === 'application/zip' ||
        f.type === 'application/x-zip-compressed' ||
        f.name.toLowerCase().endsWith('.zip')
    );
    if (zip) zipFile.value = zip;
}

async function addFiles(fileList) {
    const allowedImages = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
    isCompressing.value = true;
    try {
        for (const file of fileList) {
            if (files.value.length >= 20) break;

            const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
            const isImg = allowedImages.includes(file.type) || /\.(jpe?g|png|webp)$/i.test(file.name);

            if (!isPdf && !isImg) continue;

            let processedFile = file;
            if (isImg) {
                processedFile = await compressImageToJpeg(file, {
                    maxWidth: 1600,
                    maxHeight: 1600,
                    quality: 0.82,
                });
            }

            const dup = files.value.some(f => f.name === processedFile.name && f.size === processedFile.size);
            if (!dup) files.value.push(processedFile);
        }
    } finally {
        isCompressing.value = false;
    }
}

function removeFile(index) {
    files.value.splice(index, 1);
}

function clearAll() {
    files.value = [];
    zipFile.value = null;
}

function formatSize(bytes) {
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
    return (bytes / 1048576).toFixed(1) + ' MB';
}

function extractNisn(filename) {
    const name = filename.replace(/\.[^/.]+$/, '');
    const match = name.match(/\d{10}/);
    return match ? match[0] : null;
}

function isPdfFile(file) {
    return file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
}

const canUpload = computed(() => {
    if (isUploading.value || isCompressing.value) return false;
    if (mode.value === 'zip') return !!zipFile.value;
    return files.value.length > 0;
});

function upload() {
    if (!canUpload.value) return;

    isUploading.value = true;
    uploadProgress.value = 0;

    const formData = new FormData();

    if (mode.value === 'zip') {
        formData.append('zip', zipFile.value);
    } else {
        files.value.forEach(file => formData.append('files[]', file));
    }

    router.post('/students/upload-ijazah', formData, {
        forceFormData: true,
        onProgress: (progress) => {
            uploadProgress.value = progress.percentage ?? 0;
        },
        onSuccess: () => {
            isUploading.value = false;
            files.value = [];
            zipFile.value = null;
            emit('success');
            emit('close');
        },
        onError: () => {
            isUploading.value = false;
        },
    });
}

function close() {
    if (!isUploading.value) {
        files.value = [];
        zipFile.value = null;
        emit('close');
    }
}
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition-opacity duration-200"
            enter-from-class="opacity-0"
            leave-active-class="transition-opacity duration-150"
            leave-to-class="opacity-0"
        >
            <div
                v-if="show"
                class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm"
                @click.self="close"
            >
                <Transition
                    enter-active-class="transition-all duration-200"
                    enter-from-class="opacity-0 scale-95"
                    leave-active-class="transition-all duration-150"
                    leave-to-class="opacity-0 scale-95"
                >
                    <div
                        v-if="show"
                        class="relative w-full max-w-2xl bg-surface rounded-3xl shadow-2xl overflow-hidden"
                    >
                        <!-- Header -->
                        <div class="flex items-center justify-between px-6 py-4 border-b border-outline-variant/30 bg-surface-container-low">
                            <div class="flex items-center gap-3">
                                <span class="w-9 h-9 bg-primary-container text-on-primary-container rounded-xl flex items-center justify-center">
                                    <span class="material-symbols-outlined text-lg">upload_file</span>
                                </span>
                                <div>
                                    <h3 class="text-base font-bold text-on-surface">Upload Ijazah Siswa</h3>
                                    <p class="text-xs text-on-surface-variant">Nama file harus mengandung NISN siswa (10 digit)</p>
                                </div>
                            </div>
                            <button
                                @click="close"
                                :disabled="isUploading"
                                class="p-1.5 rounded-xl text-on-surface-variant hover:text-on-surface hover:bg-surface-container transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <span class="material-symbols-outlined text-xl">close</span>
                            </button>
                        </div>

                        <!-- Mode Switcher -->
                        <div class="px-6 pt-5 pb-0 flex gap-2">
                            <button
                                @click="setMode('zip')"
                                :class="[
                                    'flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-semibold border transition-all cursor-pointer',
                                    mode === 'zip'
                                        ? 'bg-primary text-on-primary border-primary shadow-sm'
                                        : 'bg-surface-container text-on-surface-variant border-outline-variant/30 hover:border-primary/40'
                                ]"
                            >
                                <span class="material-symbols-outlined text-base">folder_zip</span>
                                Upload ZIP
                                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded-md" :class="mode === 'zip' ? 'bg-white/20' : 'bg-primary/10 text-primary'">Rekomendasi</span>
                            </button>
                            <button
                                @click="setMode('files')"
                                :class="[
                                    'flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-semibold border transition-all cursor-pointer',
                                    mode === 'files'
                                        ? 'bg-primary text-on-primary border-primary shadow-sm'
                                        : 'bg-surface-container text-on-surface-variant border-outline-variant/30 hover:border-primary/40'
                                ]"
                            >
                                <span class="material-symbols-outlined text-base">description</span>
                                Berkas Individu
                                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded-md" :class="mode === 'files' ? 'bg-white/20' : 'bg-surface-container-high text-on-surface-variant'">Maks. 20</span>
                            </button>
                        </div>

                        <!-- Content -->
                        <div class="p-6 space-y-4 max-h-[65vh] overflow-y-auto">
                            <!-- Info Banner -->
                            <div class="flex items-start gap-3 p-3 rounded-xl border" :class="mode === 'zip' ? 'bg-primary/5 border-primary/15' : 'bg-amber-500/5 border-amber-500/20'">
                                <span class="material-symbols-outlined text-lg mt-0.5 shrink-0" :class="mode === 'zip' ? 'text-primary' : 'text-amber-500'">info</span>
                                <div class="text-xs text-on-surface-variant leading-relaxed">
                                    <template v-if="mode === 'zip'">
                                        <p class="font-semibold text-on-surface mb-0.5">Format ZIP (Tanpa batas jumlah):</p>
                                        <p>Kumpulkan semua file ijazah (PDF/JPG/PNG/WEBP) ke dalam 1 file <strong>.zip</strong>. Nama setiap file di dalam ZIP harus <strong>mengandung NISN</strong>. Contoh: <code class="bg-surface-container px-1.5 py-0.5 rounded text-primary font-mono text-[11px]">0051234001.pdf</code>, <code class="bg-surface-container px-1.5 py-0.5 rounded text-primary font-mono text-[11px]">0051234002_Budi.jpg</code></p>
                                    </template>
                                    <template v-else>
                                        <p class="font-semibold text-amber-600 mb-0.5">Mode ini dibatasi maksimal 20 berkas per upload</p>
                                        <p>Untuk jumlah lebih banyak, gunakan mode <strong>Upload ZIP</strong>. Nama file harus mengandung NISN 10 digit.</p>
                                    </template>
                                </div>
                            </div>

                            <!-- Drop Zone -->
                            <div
                                @dragover="onDragOver"
                                @dragleave="onDragLeave"
                                @drop="onDrop"
                                :class="[
                                    'relative border-2 border-dashed rounded-2xl p-8 text-center transition-all cursor-pointer',
                                    isDragging
                                        ? 'border-primary bg-primary/5 scale-[1.01]'
                                        : 'border-outline-variant/50 hover:border-primary/40 hover:bg-primary/[0.02]',
                                ]"
                                @click="$refs.fileInput.click()"
                            >
                                <input
                                    ref="fileInput"
                                    type="file"
                                    class="hidden"
                                    v-bind="mode === 'zip'
                                        ? { accept: '.zip,application/zip,application/x-zip-compressed' }
                                        : { accept: '.pdf,application/pdf,image/jpeg,image/png,image/webp', multiple: true }"
                                    @change="onFileSelect"
                                />

                                <!-- ZIP mode preview -->
                                <template v-if="mode === 'zip' && zipFile">
                                    <span class="material-symbols-outlined text-5xl text-primary mb-2">folder_zip</span>
                                    <p class="text-sm font-bold text-on-surface">{{ zipFile.name }}</p>
                                    <p class="text-xs text-on-surface-variant mt-1">{{ formatSize(zipFile.size) }}</p>
                                    <button
                                        @click.stop="zipFile = null"
                                        class="mt-3 text-xs text-error font-medium hover:underline cursor-pointer"
                                    >Ganti file</button>
                                </template>

                                <!-- Default drop zone -->
                                <template v-else>
                                    <span class="material-symbols-outlined text-4xl mb-2" :class="isDragging ? 'text-primary' : 'text-on-surface-variant/50'">
                                        {{ mode === 'zip' ? 'folder_zip' : 'cloud_upload' }}
                                    </span>
                                    <p class="text-sm font-semibold text-on-surface">
                                        {{ mode === 'zip' ? 'Drag & drop file ZIP ke sini' : 'Drag & drop berkas ijazah ke sini' }}
                                    </p>
                                    <p class="text-xs text-on-surface-variant mt-1">
                                        atau <span class="text-primary font-semibold underline cursor-pointer">klik untuk pilih file</span>
                                    </p>
                                    <p class="text-[11px] text-on-surface-variant/60 mt-2">
                                        {{ mode === 'zip' ? 'Format: ZIP — Tidak ada batasan jumlah berkas di dalamnya' : 'Format: PDF, JPG, PNG, WEBP — Maks 10MB per file, maks 20 file' }}
                                    </p>
                                </template>
                            </div>

                            <!-- File List (mode individu) -->
                            <div v-if="mode === 'files' && fileCount > 0" class="space-y-2">
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-semibold text-on-surface">
                                        {{ fileCount }} berkas dipilih
                                        <span v-if="fileCount >= 20" class="text-amber-500 font-bold"> (batas tercapai!)</span>
                                    </p>
                                    <button @click="clearAll" class="text-xs text-error font-medium hover:underline cursor-pointer">
                                        Hapus Semua
                                    </button>
                                </div>

                                <div class="max-h-48 overflow-y-auto space-y-1.5 pr-1">
                                    <div
                                        v-for="(file, index) in files"
                                        :key="index"
                                        class="flex items-center gap-3 p-2.5 bg-surface-container-low rounded-xl border border-outline-variant/20 group"
                                    >
                                        <span class="w-8 h-8 bg-primary/10 rounded-lg flex items-center justify-center shrink-0">
                                            <span class="material-symbols-outlined text-primary text-base">
                                                {{ isPdfFile(file) ? 'picture_as_pdf' : 'image' }}
                                            </span>
                                        </span>
                                        <div class="flex-1 min-w-0">
                                            <p class="text-xs font-medium text-on-surface truncate">{{ file.name }}</p>
                                            <div class="flex items-center gap-2 mt-0.5">
                                                <span class="text-[10px] text-on-surface-variant">{{ formatSize(file.size) }}</span>
                                                <span
                                                    v-if="extractNisn(file.name)"
                                                    class="text-[10px] font-mono px-1.5 py-0.5 bg-primary/10 text-primary rounded-md"
                                                >NISN: {{ extractNisn(file.name) }}</span>
                                                <span
                                                    v-else
                                                    class="text-[10px] px-1.5 py-0.5 bg-error/10 text-error rounded-md font-medium"
                                                >NISN tidak terdeteksi</span>
                                            </div>
                                        </div>
                                        <button
                                            @click.stop="removeFile(index)"
                                            class="p-1 rounded-lg text-on-surface-variant/50 hover:text-error hover:bg-error/10 transition-colors cursor-pointer opacity-0 group-hover:opacity-100"
                                        >
                                            <span class="material-symbols-outlined text-base">close</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- Upload Progress -->
                            <div v-if="isUploading" class="space-y-2">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="text-on-surface-variant font-medium">
                                        {{ mode === 'zip' ? 'Mengupload & mengekstrak ZIP...' : 'Mengupload ijazah...' }}
                                    </span>
                                    <span class="text-primary font-bold">{{ Math.round(uploadProgress) }}%</span>
                                </div>
                                <div class="w-full h-2 bg-surface-container rounded-full overflow-hidden">
                                    <div
                                        class="h-full bg-primary rounded-full transition-all duration-300"
                                        :style="{ width: uploadProgress + '%' }"
                                    ></div>
                                </div>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-outline-variant/30 bg-surface-container-low">
                            <button
                                @click="close"
                                :disabled="isUploading"
                                class="px-4 py-2 rounded-xl text-sm font-medium text-on-surface-variant hover:text-on-surface hover:bg-surface-container transition-colors cursor-pointer disabled:opacity-50"
                            >
                                Batal
                            </button>
                            <button
                                @click="upload"
                                :disabled="!canUpload"
                                class="flex items-center gap-2 px-5 py-2 bg-primary hover:bg-primary/90 text-on-primary rounded-xl text-sm font-bold transition-all active:scale-95 cursor-pointer shadow-sm disabled:opacity-50 disabled:cursor-not-allowed disabled:active:scale-100"
                            >
                                <span class="material-symbols-outlined text-base" :class="isCompressing ? 'animate-spin' : ''">
                                    {{ isCompressing ? 'sync' : (mode === 'zip' ? 'folder_zip' : 'upload') }}
                                </span>
                                <span v-if="isCompressing">Mengompres Gambar...</span>
                                <span v-else-if="!isUploading">
                                    {{ mode === 'zip' ? 'Upload ZIP' : `Upload ${fileCount} Berkas` }}
                                </span>
                                <span v-else>Memproses...</span>
                            </button>
                        </div>
                    </div>
                </Transition>
            </div>
        </Transition>
    </Teleport>
</template>

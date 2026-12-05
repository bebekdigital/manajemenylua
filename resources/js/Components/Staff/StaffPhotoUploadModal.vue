<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { compressImageToJpeg } from '@/Utils/imageCompressor';

defineProps({
    show: { type: Boolean, default: false },
});

const emit = defineEmits(['close', 'success']);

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
        addImages(e.dataTransfer.files);
    }
}

function onFileSelect(e) {
    if (mode.value === 'zip') {
        handleZipDrop(e.target.files);
    } else {
        addImages(e.target.files);
    }
    e.target.value = '';
}

function handleZipDrop(fileList) {
    const zip = Array.from(fileList).find((f) =>
        f.type === 'application/zip' ||
        f.type === 'application/x-zip-compressed' ||
        f.name.toLowerCase().endsWith('.zip')
    );
    if (zip) zipFile.value = zip;
}

async function addImages(fileList) {
    const allowed = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
    isCompressing.value = true;
    try {
        for (const file of fileList) {
            if (allowed.includes(file.type) || /\.(jpe?g|png|webp)$/i.test(file.name)) {
                const compressed = await compressImageToJpeg(file, {
                    maxWidth: 1000,
                    maxHeight: 1000,
                    quality: 0.82,
                });
                const dup = files.value.some((f) => f.name === compressed.name && f.size === compressed.size);
                if (!dup) files.value.push(compressed);
            }
        }
    } finally {
        isCompressing.value = false;
    }
}

function removeImage(index) {
    files.value.splice(index, 1);
}

function clearAll() {
    files.value = [];
    zipFile.value = null;
}

function formatSize(bytes) {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1048576) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / 1048576).toFixed(1)} MB`;
}

function extractNik(filename) {
    const name = filename.replace(/\.[^/.]+$/, '');
    const match16 = name.match(/\d{16}/);
    if (match16) return match16[0];
    const matchDigits = name.match(/\d{6,20}/);
    return matchDigits ? matchDigits[0] : null;
}

const canUpload = computed(() => {
    if (isUploading.value || isCompressing.value) return false;
    if (mode.value === 'zip') return Boolean(zipFile.value);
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
        files.value.forEach((file) => formData.append('photos[]', file));
    }

    router.post('/staff/upload-photos', formData, {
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
                class="fixed inset-0 z-[80] flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm"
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
                        class="relative w-full max-w-2xl bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden"
                    >
                        <!-- Header -->
                        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 bg-slate-50/80">
                            <div class="flex items-center gap-3">
                                <span class="w-9 h-9 bg-emerald-100 text-emerald-900 rounded-xl flex items-center justify-center">
                                    <span class="material-symbols-outlined text-lg">add_a_photo</span>
                                </span>
                                <div>
                                    <h3 class="text-base font-bold text-slate-900">Upload Foto Pegawai</h3>
                                    <p class="text-xs text-slate-500">Nama file otomatis dicocokkan berdasarkan <strong>NIK pegawai</strong></p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="close"
                                :disabled="isUploading"
                                class="p-1.5 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <span class="material-symbols-outlined text-xl">close</span>
                            </button>
                        </div>

                        <!-- Mode Switcher -->
                        <div class="px-6 pt-5 pb-0 flex flex-wrap gap-2">
                            <button
                                type="button"
                                @click="setMode('zip')"
                                :class="[
                                    'flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold border transition-all cursor-pointer',
                                    mode === 'zip'
                                        ? 'bg-emerald-900 text-yellow-200 border-emerald-900 shadow-sm'
                                        : 'bg-slate-100 text-slate-700 border-slate-200 hover:border-emerald-300',
                                ]"
                            >
                                <span class="material-symbols-outlined text-base">folder_zip</span>
                                <span>Upload ZIP</span>
                                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded-md" :class="mode === 'zip' ? 'bg-white/20 text-yellow-100' : 'bg-emerald-100 text-emerald-800'">
                                    Rekomendasi
                                </span>
                            </button>
                            <button
                                type="button"
                                @click="setMode('images')"
                                :class="[
                                    'flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold border transition-all cursor-pointer',
                                    mode === 'images'
                                        ? 'bg-emerald-900 text-yellow-200 border-emerald-900 shadow-sm'
                                        : 'bg-slate-100 text-slate-700 border-slate-200 hover:border-emerald-300',
                                ]"
                            >
                                <span class="material-symbols-outlined text-base">photo_library</span>
                                <span>Foto Individu</span>
                                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded-md" :class="mode === 'images' ? 'bg-white/20 text-yellow-100' : 'bg-slate-200 text-slate-700'">
                                    Maks. 20
                                </span>
                            </button>
                        </div>

                        <!-- Content -->
                        <div class="p-6 space-y-4 max-h-[65vh] overflow-y-auto">
                            <div class="flex items-start gap-3 p-3.5 rounded-2xl border" :class="mode === 'zip' ? 'bg-emerald-50/70 border-emerald-200' : 'bg-amber-50/80 border-amber-200'">
                                <span class="material-symbols-outlined text-lg mt-0.5 shrink-0" :class="mode === 'zip' ? 'text-emerald-700' : 'text-amber-600'">info</span>
                                <div class="text-xs text-slate-600 leading-relaxed">
                                    <template v-if="mode === 'zip'">
                                        <p class="font-bold text-slate-900 mb-0.5">Format ZIP (Tanpa batas jumlah):</p>
                                        <p>
                                            Kumpulkan semua foto pegawai dalam 1 file <strong>.zip</strong>. Nama setiap file foto harus <strong>mengandung NIK (16 digit)</strong>. Contoh:
                                            <code class="bg-white px-1.5 py-0.5 rounded border border-emerald-200 text-emerald-900 font-mono text-[11px]">3313090707050003.jpg</code>,
                                            <code class="bg-white px-1.5 py-0.5 rounded border border-emerald-200 text-emerald-900 font-mono text-[11px]">3313090707050003_Ahmad.png</code>
                                        </p>
                                    </template>
                                    <template v-else>
                                        <p class="font-bold text-amber-800 mb-0.5">Mode foto langsung (maksimal 20 file sekaligus):</p>
                                        <p>Untuk unggah massal lebih banyak gunakan tab <strong>Upload ZIP</strong>. Pastikan nama file mengandung NIK pegawai.</p>
                                    </template>
                                </div>
                            </div>

                            <!-- Drop Zone -->
                            <div
                                @dragover="onDragOver"
                                @dragleave="onDragLeave"
                                @drop="onDrop"
                                @click="$refs.fileInput.click()"
                                :class="[
                                    'relative border-2 border-dashed rounded-2xl p-8 text-center transition-all cursor-pointer',
                                    isDragging
                                        ? 'border-emerald-600 bg-emerald-50/80 scale-[1.01]'
                                        : 'border-slate-300 hover:border-emerald-500 hover:bg-emerald-50/30',
                                ]"
                            >
                                <input
                                    ref="fileInput"
                                    type="file"
                                    class="hidden"
                                    v-bind="mode === 'zip'
                                        ? { accept: '.zip,application/zip,application/x-zip-compressed' }
                                        : { accept: 'image/jpeg,image/png,image/webp', multiple: true }"
                                    @change="onFileSelect"
                                />

                                <template v-if="mode === 'zip' && zipFile">
                                    <span class="material-symbols-outlined text-5xl text-emerald-700 mb-2">folder_zip</span>
                                    <p class="text-sm font-bold text-slate-900">{{ zipFile.name }}</p>
                                    <p class="text-xs text-slate-500 mt-1">{{ formatSize(zipFile.size) }}</p>
                                    <button
                                        type="button"
                                        @click.stop="zipFile = null"
                                        class="mt-3 text-xs text-rose-600 font-bold hover:underline cursor-pointer"
                                    >
                                        Ganti file
                                    </button>
                                </template>

                                <template v-else>
                                    <span class="material-symbols-outlined text-4xl mb-2" :class="isDragging ? 'text-emerald-700' : 'text-slate-400'">
                                        {{ mode === 'zip' ? 'folder_zip' : 'cloud_upload' }}
                                    </span>
                                    <p class="text-sm font-bold text-slate-800">
                                        {{ mode === 'zip' ? 'Drag & drop file ZIP ke sini' : 'Drag & drop foto pegawai ke sini' }}
                                    </p>
                                    <p class="text-xs text-slate-500 mt-1">
                                        atau <span class="text-emerald-800 font-bold underline">klik untuk pilih berkas</span>
                                    </p>
                                    <p class="text-[11px] text-slate-400 mt-2">
                                        {{ mode === 'zip' ? 'Format: .zip — Otomatis dipasangkan via NIK pegawai' : 'Format: JPG, PNG, WEBP — Maks 5MB per file' }}
                                    </p>
                                </template>
                            </div>

                            <!-- Preview Antrean Foto Individu -->
                            <div v-if="mode === 'images' && fileCount > 0" class="space-y-2">
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-bold text-slate-700">{{ fileCount }} foto dipilih</p>
                                    <button type="button" @click="clearAll" class="text-xs text-rose-600 font-bold hover:underline cursor-pointer">
                                        Hapus Semua
                                    </button>
                                </div>

                                <div class="max-h-48 overflow-y-auto space-y-1.5 pr-1">
                                    <div
                                        v-for="(file, index) in files"
                                        :key="`${file.name}-${index}`"
                                        class="flex items-center gap-3 p-2.5 bg-slate-50 rounded-xl border border-slate-200/80"
                                    >
                                        <span class="w-8 h-8 bg-emerald-100 rounded-lg flex items-center justify-center shrink-0">
                                            <span class="material-symbols-outlined text-emerald-800 text-base">image</span>
                                        </span>
                                        <div class="flex-1 min-w-0">
                                            <p class="text-xs font-semibold text-slate-900 truncate">{{ file.name }}</p>
                                            <div class="flex items-center gap-2 mt-0.5">
                                                <span class="text-[10px] text-slate-500">{{ formatSize(file.size) }}</span>
                                                <span
                                                    v-if="extractNik(file.name)"
                                                    class="text-[10px] font-mono px-1.5 py-0.5 bg-emerald-100 text-emerald-900 rounded font-bold"
                                                >
                                                    NIK: {{ extractNik(file.name) }}
                                                </span>
                                                <span
                                                    v-else
                                                    class="text-[10px] px-1.5 py-0.5 bg-rose-100 text-rose-700 rounded font-semibold"
                                                >
                                                    NIK tidak terdeteksi
                                                </span>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            @click.stop="removeImage(index)"
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                        >
                                            <span class="material-symbols-outlined text-base">close</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- Upload Progress -->
                            <div v-if="isUploading" class="space-y-2">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="text-slate-600 font-semibold">
                                        {{ mode === 'zip' ? 'Mengunggah & mengekstrak ZIP...' : 'Mengunggah foto...' }}
                                    </span>
                                    <span class="text-emerald-800 font-bold">{{ Math.round(uploadProgress) }}%</span>
                                </div>
                                <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                                    <div
                                        class="h-full bg-emerald-700 rounded-full transition-all duration-300"
                                        :style="{ width: uploadProgress + '%' }"
                                    ></div>
                                </div>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-slate-100 bg-slate-50/80">
                            <button
                                type="button"
                                @click="close"
                                :disabled="isUploading"
                                class="px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold text-slate-700 hover:bg-slate-200/70 transition-colors cursor-pointer disabled:opacity-50"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                @click="upload"
                                :disabled="!canUpload"
                                class="flex items-center gap-2 px-5 py-2 bg-emerald-900 hover:bg-emerald-800 text-yellow-200 rounded-xl text-xs sm:text-sm font-bold transition-all active:scale-95 cursor-pointer shadow-sm disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <span class="material-symbols-outlined text-base" :class="isCompressing ? 'animate-spin' : ''">
                                    {{ isCompressing ? 'sync' : (mode === 'zip' ? 'folder_zip' : 'upload') }}
                                </span>
                                <span v-if="isCompressing">Mengompres Foto...</span>
                                <span v-else-if="!isUploading">
                                    {{ mode === 'zip' ? 'Upload ZIP' : `Upload ${fileCount} Foto` }}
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

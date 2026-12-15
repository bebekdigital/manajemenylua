<script setup>
import { ref, computed, inject } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { compressImageToJpeg } from '@/Utils/imageCompressor';

const props = defineProps({
    student: {
        type: Object,
        required: true,
    },
    canEdit: {
        type: Boolean,
        default: true,
    },
    permissions: {
        type: Object,
        default: () => ({
            can_view: true,
            can_create: false,
            can_update: false,
            can_delete: false,
            can_export: false,
        }),
    },
});

const canUploadDoc = computed(() => Boolean(props.permissions?.can_create || props.permissions?.can_update) && props.canEdit);
const canUpdateDoc = computed(() => Boolean(props.permissions?.can_update) && props.canEdit);
const canDeleteDoc = computed(() => Boolean(props.permissions?.can_delete || props.permissions?.can_update) && props.canEdit);
const canExportDoc = computed(() => Boolean(props.permissions?.can_export ?? props.permissions?.can_view ?? true));

const page = usePage();
const openPreview = inject('openPreview', () => {});
const requestDeleteConfirm = inject('requestDeleteConfirm', () => {});
const closeDeleteConfirmModal = inject('closeDeleteConfirmModal', () => {});
const showToast = inject('showToast', () => {});

const studentRouteId = computed(() => props.student.id || props.student.nisn);

const dokumenSiswaList = computed(() => {
    return [
        {
            id: 'kk',
            no: 1,
            nama: 'KK (Kartu Keluarga)',
            keterangan: props.student.no_kk ? `No. KK: ${props.student.no_kk}` : 'Nomor KK belum diisi',
            document: props.student.dokumen_kk || null,
            uploadCategory: 'kk',
            uploadTitle: `KK - ${props.student.nama}`,
            icon: 'family_restroom',
        },
        {
            id: 'ijazah',
            no: 2,
            nama: 'Ijazah',
            keterangan: props.student.sekolah_asal
                ? `Sekolah Asal: ${props.student.sekolah_asal}`
                : 'Berkas Ijazah / Surat Keterangan Lulus jenjang sebelumnya',
            document: props.student.dokumen_ijazah || null,
            uploadCategory: 'ijazah',
            uploadTitle: `Ijazah - ${props.student.nama}`,
            icon: 'school',
        },
    ];
});

// ==========================================
// MODAL UPLOAD STATE & ACTIONS
// ==========================================
const showUploadModal = ref(false);
const uploadCategory = ref('');
const uploadDocumentId = ref(null);
const uploadTitle = ref('');
const uploadFile = ref(null);
const uploadFileError = ref('');
const isUploading = ref(false);
const isCompressing = ref(false);
const isDragging = ref(false);
const fileInput = ref(null);

function openUploadModal({ category, title = '', documentId = null }) {
    if (!canUploadDoc.value && !canUpdateDoc.value) {
        showToast('error', 'Anda tidak memiliki hak akses untuk mengunggah atau mengganti dokumen.');
        return;
    }
    uploadCategory.value = category;
    uploadDocumentId.value = documentId;
    uploadTitle.value = title;
    uploadFile.value = null;
    uploadFileError.value = '';
    isCompressing.value = false;
    showUploadModal.value = true;
}

function closeUploadModal() {
    if (isUploading.value || isCompressing.value) return;
    showUploadModal.value = false;
    uploadFile.value = null;
    uploadFileError.value = '';
    uploadDocumentId.value = null;
    isCompressing.value = false;
}

function handleFileChange(event) {
    const file = event.target.files?.[0];
    validateAndSetFile(file);
}

function handleDrop(event) {
    isDragging.value = false;
    const file = event.dataTransfer.files?.[0];
    validateAndSetFile(file);
}

async function validateAndSetFile(file) {
    if (!file) return;
    const allowed = ['application/pdf', 'image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
    if (!allowed.includes(file.type) && !/\.(pdf|jpe?g|png|webp)$/i.test(file.name)) {
        uploadFileError.value = 'Format berkas tidak didukung. Harap pilih berkas PDF, JPG, PNG, atau WEBP.';
        uploadFile.value = null;
        return;
    }
    if (file.size > 10 * 1024 * 1024) {
        uploadFileError.value = 'Ukuran berkas melebihi batas maksimal 10 MB.';
        uploadFile.value = null;
        return;
    }
    uploadFileError.value = '';

    if (file.type.startsWith('image/') || /\.(jpe?g|png|webp)$/i.test(file.name)) {
        isCompressing.value = true;
        try {
            const compressed = await compressImageToJpeg(file, {
                maxWidth: 1600,
                maxHeight: 1600,
                quality: 0.82,
            });
            uploadFile.value = compressed;
        } catch {
            uploadFile.value = file;
        } finally {
            isCompressing.value = false;
        }
    } else {
        uploadFile.value = file;
    }
}

function formatBytes(bytes) {
    if (!bytes) return '0 B';
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' KB';
    return bytes + ' B';
}

function submitDocument() {
    if (!uploadFile.value) {
        uploadFileError.value = 'Silakan pilih berkas dokumen terlebih dahulu.';
        return;
    }

    const isReplacing = Boolean(uploadDocumentId.value);
    isUploading.value = true;

    const formData = new FormData();
    formData.append('file', uploadFile.value);
    formData.append('category', uploadCategory.value);
    formData.append('title', uploadTitle.value);
    if (uploadDocumentId.value) {
        formData.append('document_id', uploadDocumentId.value);
    }

    router.post(`/students/${studentRouteId.value}/documents`, formData, {
        preserveScroll: true,
        only: ['student', 'flash'],
        onSuccess: () => {
            showUploadModal.value = false;
            uploadFile.value = null;
            uploadDocumentId.value = null;
            isUploading.value = false;
            showToast('success', page.props.flash?.success || (isReplacing ? 'Dokumen pengganti berhasil disimpan.' : 'Dokumen berhasil diunggah.'));
        },
        onError: (errors) => {
            isUploading.value = false;
            uploadFileError.value = Object.values(errors).join(' ') || 'Gagal mengunggah dokumen.';
        },
    });
}

function deleteDocument(doc) {
    if (!doc) return;
    if (!canDeleteDoc.value) {
        showToast('error', 'Anda tidak memiliki hak akses untuk menghapus dokumen.');
        return;
    }
    requestDeleteConfirm({
        title: 'Hapus Dokumen',
        message: 'Apakah Anda yakin ingin menghapus berkas dokumen ini?',
        itemLabel: doc.title || 'Dokumen Siswa',
        onConfirm: () => {
            router.delete(`/students/${studentRouteId.value}/documents/${doc.id}`, {
                preserveScroll: true,
                only: ['student', 'flash'],
                onSuccess: () => {
                    showToast('success', page.props.flash?.success || 'Dokumen berhasil dihapus.');
                },
                onError: () => {
                    showToast('error', page.props.flash?.error || 'Gagal menghapus dokumen.');
                },
                onFinish: () => {
                    closeDeleteConfirmModal(true);
                },
            });
        },
    });
}
</script>

<template>
    <div class="space-y-6 mb-4">
        <!-- KOTAK SECTION: DOKUMEN SISWA (IDENTIK DENGAN TAB DOKUMEN PEGAWAI) -->
        <div class="bg-white rounded-3xl border-[1.5px] border-slate-300/85 p-4 sm:p-7 shadow-xs">
            <div class="flex items-center justify-between gap-3 pb-3 mb-4 border-b border-slate-100">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <div class="inline-flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-600 shrink-0"></span>
                            <h4 class="text-xs sm:text-sm font-bold text-slate-900 uppercase tracking-wider leading-tight">
                                Dokumen Siswa
                            </h4>
                        </div>
                        <span class="text-[10px] sm:text-xs font-semibold px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-600 shrink-0">
                            {{ dokumenSiswaList.length }} Dokumen
                        </span>
                    </div>
                    <p class="text-[11px] sm:text-xs text-slate-500 font-medium mt-1">
                        Berkas resmi siswa berupa Kartu Keluarga (KK) dan Ijazah
                    </p>
                </div>
            </div>

            <!-- DESKTOP VIEW -->
            <div class="hidden md:block">
                <div class="overflow-x-auto rounded-2xl border-[1.5px] border-slate-300/85 bg-white shadow-2xs">
                    <table class="w-full text-xs sm:text-sm border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold text-[11px] uppercase tracking-wider">
                                <th class="px-4 py-3 text-center w-12">No</th>
                                <th class="px-4 py-3 text-left">Nama Dokumen</th>
                                <th class="px-4 py-3 text-center w-36">Status Unggah</th>
                                <th class="px-4 py-3 text-center w-52">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="item in dokumenSiswaList"
                                :key="item.id"
                                class="hover:bg-slate-50/80 transition-colors"
                            >
                                <td class="px-4 py-3 text-center text-slate-500 font-mono text-xs">{{ item.no }}</td>
                                <td class="px-4 py-3 font-semibold text-slate-800">
                                    <div>{{ item.nama }}</div>
                                    <div v-if="item.keterangan" class="text-[11px] text-slate-500 font-normal mt-0.5">
                                        {{ item.keterangan }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span
                                        v-if="item.document"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Sudah Diunggah
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                        Belum Diunggah
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <div v-if="item.document" class="inline-flex items-center gap-1.5 justify-center flex-wrap">
                                        <button
                                            type="button"
                                            @click="openPreview(item.document)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-50 text-emerald-700 hover:bg-emerald-100 transition-colors border border-emerald-200 cursor-pointer"
                                            title="Lihat Pratinjau Dokumen"
                                        >
                                            <span class="material-symbols-outlined text-[15px]">visibility</span>
                                            <span>Lihat</span>
                                        </button>
                                        <a
                                            v-if="canExportDoc && item.document.download_url"
                                            :href="item.document.download_url"
                                            target="_blank"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 transition-colors cursor-pointer"
                                            title="Unduh Berkas"
                                        >
                                            <span class="material-symbols-outlined text-[15px]">download</span>
                                            <span>Unduh</span>
                                        </a>
                                        <button
                                            v-if="canUpdateDoc"
                                            type="button"
                                            @click="openUploadModal({ category: item.uploadCategory, title: item.uploadTitle, documentId: item.document?.id })"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 transition-colors cursor-pointer"
                                            title="Unggah Ulang / Ganti Berkas"
                                        >
                                            <span class="material-symbols-outlined text-[15px]">sync</span>
                                            <span>Ganti</span>
                                        </button>
                                        <button
                                            v-if="canDeleteDoc"
                                            type="button"
                                            @click="deleteDocument(item.document)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold bg-white border border-rose-200 text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                            title="Hapus Berkas Dokumen"
                                        >
                                            <span class="material-symbols-outlined text-[15px]">delete</span>
                                            <span>Hapus</span>
                                        </button>
                                    </div>
                                    <div v-else class="inline-flex items-center gap-1.5 justify-center flex-wrap">
                                        <button
                                            v-if="canUploadDoc"
                                            type="button"
                                            @click="openUploadModal({ category: item.uploadCategory, title: item.uploadTitle })"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-900 hover:bg-emerald-800 text-yellow-200 shadow-xs border border-emerald-950/30 transition-all cursor-pointer active:scale-95"
                                            title="Unggah Dokumen"
                                        >
                                            <span class="material-symbols-outlined text-[15px]">upload_file</span>
                                            <span>Unggah</span>
                                        </button>
                                        <span v-else class="text-xs text-slate-400 italic">Belum ada berkas</span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- MOBILE VIEW -->
            <div class="md:hidden space-y-3">
                <div
                    v-for="item in dokumenSiswaList"
                    :key="item.id"
                    class="bg-white rounded-2xl border-[1.5px] border-slate-300/85 p-4 shadow-2xs space-y-3"
                >
                    <div class="flex items-start justify-between gap-2 border-b border-slate-100 pb-2.5">
                        <div class="flex items-center gap-2">
                            <span class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200/80 flex items-center justify-center shrink-0">
                                <span class="material-symbols-outlined text-[16px]">{{ item.icon }}</span>
                            </span>
                            <div>
                                <h5 class="text-xs sm:text-sm font-bold text-slate-900 leading-snug">{{ item.nama }}</h5>
                                <span class="text-[10px] text-slate-400 font-mono">No. {{ item.no }}</span>
                            </div>
                        </div>
                        <span
                            v-if="item.document"
                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0"
                        >
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                            Sudah Ada
                        </span>
                        <span
                            v-else
                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 shrink-0"
                        >
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                            Belum Ada
                        </span>
                    </div>

                    <div v-if="item.keterangan" class="bg-slate-50 rounded-xl p-2.5 border border-slate-100">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Keterangan / Rincian</span>
                        <p class="text-xs font-semibold text-slate-700 mt-0.5 break-words">{{ item.keterangan }}</p>
                    </div>

                    <div class="pt-2 border-t border-slate-100 flex items-center justify-end gap-2 flex-wrap">
                        <template v-if="item.document">
                            <button
                                type="button"
                                @click="openPreview(item.document)"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-800 border border-emerald-200"
                            >
                                <span class="material-symbols-outlined text-[15px]">visibility</span>
                                <span>Lihat</span>
                            </button>
                            <a
                                v-if="canExportDoc && item.document.download_url"
                                :href="item.document.download_url"
                                target="_blank"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-xs font-semibold bg-white border border-slate-200 text-slate-700"
                            >
                                <span class="material-symbols-outlined text-[15px]">download</span>
                                <span>Unduh</span>
                            </a>
                            <button
                                v-if="canUpdateDoc"
                                type="button"
                                @click="openUploadModal({ category: item.uploadCategory, title: item.uploadTitle, documentId: item.document?.id })"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-xs font-semibold bg-white border border-slate-200 text-slate-700"
                            >
                                <span class="material-symbols-outlined text-[15px]">sync</span>
                                <span>Ganti</span>
                            </button>
                            <button
                                v-if="canDeleteDoc"
                                type="button"
                                @click="deleteDocument(item.document)"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-xs font-semibold bg-white border border-rose-200 text-rose-600"
                            >
                                <span class="material-symbols-outlined text-[15px]">delete</span>
                                <span>Hapus</span>
                            </button>
                        </template>
                        <template v-else>
                            <button
                                v-if="canUploadDoc"
                                type="button"
                                @click="openUploadModal({ category: item.uploadCategory, title: item.uploadTitle })"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-900 text-yellow-200 border border-emerald-950/30"
                            >
                                <span class="material-symbols-outlined text-[15px]">upload_file</span>
                                <span>Unggah</span>
                            </button>
                            <span v-else class="text-xs text-slate-400 italic">Belum ada berkas</span>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL UPLOAD DOKUMEN -->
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
                    v-if="showUploadModal"
                    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs"
                    @click.self="closeUploadModal"
                >
                    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-lg overflow-hidden animate-in fade-in zoom-in-95 duration-200">
                        <!-- Modal Header -->
                        <div class="flex items-center justify-between p-5 border-b border-slate-100 bg-white">
                            <div class="flex items-center gap-2.5">
                                <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-800 flex items-center justify-center">
                                    <span class="material-symbols-outlined text-[20px]">{{ uploadDocumentId ? 'sync' : 'upload_file' }}</span>
                                </div>
                                <div>
                                    <h3 class="text-sm font-bold text-slate-900">{{ uploadDocumentId ? 'Ganti / Perbarui Berkas Dokumen' : 'Unggah Dokumen Siswa' }}</h3>
                                    <p class="text-xs text-slate-500 truncate max-w-[280px] sm:max-w-xs">{{ uploadTitle || 'Pilih berkas untuk diunggah' }}</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="closeUploadModal"
                                class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer"
                            >
                                <span class="material-symbols-outlined text-[20px]">close</span>
                            </button>
                        </div>

                        <!-- Modal Form -->
                        <form @submit.prevent="submitDocument" class="p-5 space-y-4">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Judul Dokumen</label>
                                <input
                                    v-model="uploadTitle"
                                    type="text"
                                    placeholder="Contoh: KK Siswa, Ijazah SD/SMP"
                                    class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600"
                                    required
                                />
                            </div>

                            <!-- Dropzone -->
                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Berkas Dokumen</label>
                                <div
                                    @dragover.prevent="isDragging = true"
                                    @dragleave.prevent="isDragging = false"
                                    @drop.prevent="handleDrop"
                                    :class="[
                                        'border-2 border-dashed rounded-2xl p-6 text-center transition-all cursor-pointer relative',
                                        isDragging ? 'border-emerald-600 bg-emerald-50/20' : 'border-slate-300 hover:border-emerald-600/50 bg-white',
                                        uploadFile ? 'border-emerald-500 bg-emerald-50/20' : ''
                                    ]"
                                    @click="fileInput?.click()"
                                >
                                    <input
                                        ref="fileInput"
                                        type="file"
                                        accept=".pdf,image/jpeg,image/png,image/webp"
                                        class="hidden"
                                        @change="handleFileChange"
                                    />

                                    <div v-if="isCompressing" class="flex flex-col items-center">
                                        <span class="material-symbols-outlined text-4xl text-emerald-600 mb-2 animate-spin">sync</span>
                                        <span class="text-xs font-bold text-slate-800">Mengoptimalkan gambar...</span>
                                        <span class="text-[11px] text-slate-500 mt-0.5">Memperkecil ukuran tanpa mengurangi ketajaman dokumen</span>
                                    </div>
                                    <div v-else-if="uploadFile" class="flex flex-col items-center">
                                        <span class="material-symbols-outlined text-4xl text-emerald-600 mb-2">task_alt</span>
                                        <span class="text-xs font-bold text-slate-800 max-w-full truncate px-2">{{ uploadFile.name }}</span>
                                        <span class="text-[11px] text-slate-500 mt-0.5">{{ formatBytes(uploadFile.size) }}</span>
                                        <span class="mt-2 text-[11px] text-emerald-700 font-semibold hover:underline">Klik untuk mengganti berkas</span>
                                    </div>
                                    <div v-else class="flex flex-col items-center">
                                        <span class="material-symbols-outlined text-4xl text-emerald-700/70 mb-2">cloud_upload</span>
                                        <p class="text-xs font-bold text-slate-800">Klik atau seret berkas ke sini</p>
                                        <p class="text-[11px] text-slate-500 mt-1">Format didukung: PDF, JPG, PNG, WEBP (Maksimal 10 MB)</p>
                                    </div>
                                </div>
                                <p v-if="uploadFileError" class="mt-1.5 text-xs text-rose-600 font-medium flex items-center gap-1">
                                    <span class="material-symbols-outlined text-[14px]">error</span>
                                    {{ uploadFileError }}
                                </p>
                            </div>

                            <!-- Actions -->
                            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                                <button
                                    type="button"
                                    @click="closeUploadModal"
                                    class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 hover:text-slate-900 hover:bg-slate-100 border border-slate-300 transition-colors cursor-pointer"
                                    :disabled="isUploading || isCompressing"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    :disabled="isUploading || isCompressing || !uploadFile"
                                    class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs shadow-xs transition-all disabled:opacity-50 cursor-pointer"
                                >
                                    <span v-if="isUploading || isCompressing" class="material-symbols-outlined text-[16px] animate-spin">sync</span>
                                    <span>{{ isUploading ? 'Mengunggah...' : (isCompressing ? 'Mengompres...' : (uploadDocumentId ? 'Simpan Berkas Pengganti' : 'Unggah Dokumen')) }}</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { getUnitBadgeClass } from '@/Utils/studentBadges';
import { downloadRppAsWord, openRppPrintWindow } from '@/Utils/rppExport';

defineOptions({
    layout: AppLayout,
});

const props = defineProps({
    tablesReady: {
        type: Boolean,
        default: true,
    },
    isSuperadmin: {
        type: Boolean,
        default: false,
    },
    activeAcademicYear: {
        type: Object,
        default: null,
    },
    classrooms: {
        type: Array,
        default: () => [],
    },
    mapelSuggestions: {
        type: Array,
        default: () => [],
    },
    recentKbmTopics: {
        type: Array,
        default: () => [],
    },
    lessonPlans: {
        type: Array,
        default: () => [],
    },
    aiConfig: {
        type: Object,
        default: () => ({}),
    },
    teacherDefaultName: {
        type: String,
        default: '',
    },
});

const page = usePage();
const activeTab = ref('susun'); // 'susun' | 'arsip' | 'pengaturan'

// Toast notification
const toast = reactive({
    show: false,
    type: 'success',
    title: '',
    message: '',
    progress: 100,
});
let toastTimer = null;
let toastInterval = null;

function showToast(type, message, title = null) {
    if (!message) return;
    if (toastTimer) clearTimeout(toastTimer);
    if (toastInterval) clearInterval(toastInterval);

    toast.type = type;
    toast.title = title || (type === 'success' ? 'Berhasil' : 'Terjadi Kesalahan');
    toast.message = message;
    toast.progress = 100;
    toast.show = true;

    const duration = 3800;
    const startTime = Date.now();
    toastInterval = setInterval(() => {
        const remaining = Math.max(0, 100 - ((Date.now() - startTime) / duration) * 100);
        toast.progress = remaining;
        if (remaining <= 0) {
            clearInterval(toastInterval);
            toastInterval = null;
        }
    }, 25);

    toastTimer = setTimeout(() => {
        toast.show = false;
    }, duration);
}

watch(
    () => page.props.flash?.success,
    (msg) => {
        if (msg) showToast('success', msg);
    },
    { immediate: true }
);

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

function extractError(data, fallbackMsg) {
    if (data?.errors) {
        const firstKey = Object.keys(data.errors)[0];
        if (firstKey && Array.isArray(data.errors[firstKey]) && data.errors[firstKey][0]) {
            return data.errors[firstKey][0];
        }
    }
    return data?.message || fallbackMsg;
}

// ============================================================
// Local State: Arsip & AI Quota
// ============================================================
const plans = ref([...(props.lessonPlans || [])]);
watch(
    () => props.lessonPlans,
    (list) => {
        plans.value = [...(list || [])];
    }
);

const aiState = reactive({
    is_enabled: Boolean(props.aiConfig?.is_enabled ?? true),
    has_api_key: Boolean(props.aiConfig?.has_api_key),
    provider: props.aiConfig?.provider || 'gemini',
    model: props.aiConfig?.model || 'gemini-3.5-flash-lite',
    daily_limit_per_user: Number(props.aiConfig?.daily_limit_per_user ?? 10),
    used_today: Number(props.aiConfig?.used_today ?? 0),
    remaining_today: Number(props.aiConfig?.remaining_today ?? 10),
    masked_api_key: props.aiConfig?.masked_api_key || '',
    fallback_provider: props.aiConfig?.fallback_provider || '',
    fallback_model: props.aiConfig?.fallback_model || '',
    has_fallback_key: Boolean(props.aiConfig?.has_fallback_key),
    masked_fallback_key: props.aiConfig?.masked_fallback_key || '',
});

const providersCatalog = computed(() => props.aiConfig?.providers_catalog || {});
const activeProviderLabel = computed(() => providersCatalog.value[aiState.provider]?.label || aiState.provider);

// ============================================================
// Unit & Classroom Helpers
// ============================================================
const UNIT_ORDER = ['KBIT', 'TKIT', 'SDIT', 'SMPIT', 'SMAIT'];
const unitOptions = computed(() => {
    const set = new Set();
    for (const c of props.classrooms) {
        if (c.unit) set.add(c.unit);
    }
    return Array.from(set).sort((a, b) => {
        const ia = UNIT_ORDER.indexOf(a);
        const ib = UNIT_ORDER.indexOf(b);
        if (ia !== -1 && ib !== -1) return ia - ib;
        if (ia !== -1) return -1;
        if (ib !== -1) return 1;
        return a.localeCompare(b);
    });
});

const modelPembelajaranOptions = [
    'Problem Based Learning (PBL)',
    'Project Based Learning (PjBL)',
    'Discovery Learning',
    'Cooperative Learning',
    'Inquiry Learning',
    'Direct Instruction / Ekspositori',
    'Talaqqi & Pembiasaan Islami',
];

const alokasiOptions = [
    '2 JP (2 x 35 menit)',
    '2 JP (2 x 40 menit)',
    '2 JP (2 x 45 menit)',
    '3 JP (3 x 35 menit)',
    '3 JP (3 x 40 menit)',
    '4 JP (4 x 35 menit)',
];

// ============================================================
// Susun RPP Form & Editor State
// ============================================================
const defaultClass = props.classrooms?.[0] || null;
const rppForm = reactive({
    id: null,
    classroom_id: defaultClass ? defaultClass.id : '',
    unit: defaultClass?.unit || '',
    jenjang: defaultClass?.jenjang || '',
    kelas: defaultClass?.name || '',
    fase: defaultClass?.fase || '',
    mapel: '',
    topik_materi: '',
    alokasi_waktu: '2 JP (2 x 35 menit)',
    model_pembelajaran: 'Problem Based Learning (PBL)',
    guru_name: props.teacherDefaultName || '',
    catatan_tambahan: '',
    capaian_pembelajaran: '',
    tujuan_pembelajaran: '',
    profil_pelajar: '',
    sarana_prasarana: '',
    pemahaman_bermakna: '',
    pertanyaan_pemantik: '',
    kegiatan_pendahuluan: '',
    kegiatan_inti: '',
    kegiatan_penutup: '',
    asesmen: '',
    lkpd_ringkas: '',
    refleksi_guru: '',
    generated_by_ai: false,
    ai_provider: '',
    ai_model: '',
});

const showEditor = ref(false);
const previewMode = ref(false);
const isGenerating = ref(false);
const isSavingPlan = ref(false);
const generatorError = ref('');
const editorError = ref('');
const editorRef = ref(null);

const classroomsInSelectedUnit = computed(() => {
    if (!rppForm.unit) return props.classrooms;
    return props.classrooms.filter((c) => c.unit === rppForm.unit);
});

watch(
    () => rppForm.unit,
    (newUnit) => {
        const list = props.classrooms.filter((c) => c.unit === newUnit);
        if (list.length > 0 && !list.some((c) => Number(c.id) === Number(rppForm.classroom_id))) {
            selectClassroom(list[0].id);
        }
    }
);

function selectClassroom(classroomId) {
    rppForm.classroom_id = classroomId || '';
    const cls = props.classrooms.find((c) => Number(c.id) === Number(classroomId));
    if (cls) {
        rppForm.unit = cls.unit;
        rppForm.jenjang = cls.jenjang;
        rppForm.kelas = cls.name;
        rppForm.fase = cls.fase || '';
    }
}

function applyKbmTopicShortcut(topic) {
    if (topic.classroom_id) {
        selectClassroom(topic.classroom_id);
    } else if (topic.unit) {
        rppForm.unit = topic.unit;
    }
    if (topic.mapel) rppForm.mapel = topic.mapel;
    if (topic.materi) rppForm.topik_materi = topic.materi;
    if (topic.durasi_jp) {
        const mins = String(rppForm.jenjang || '').toUpperCase() === 'SD' ? 35 : 40;
        rppForm.alokasi_waktu = `${topic.durasi_jp} JP (${topic.durasi_jp} x ${mins} menit)`;
    }
    showToast('success', `Data dari Jurnal KBM (${topic.mapel}) dimuat ke form.`);
}

function startManualDraft() {
    rppForm.id = null;
    rppForm.generated_by_ai = false;
    rppForm.ai_provider = '';
    rppForm.ai_model = '';
    rppForm.capaian_pembelajaran = rppForm.capaian_pembelajaran || '';
    rppForm.tujuan_pembelajaran = rppForm.tujuan_pembelajaran || '1. Peserta didik mampu memahami konsep utama materi dengan baik.\n2. Peserta didik mampu mengaplikasikan materi dalam latihan terbimbing.';
    rppForm.profil_pelajar = rppForm.profil_pelajar || 'Beriman & Bertakwa kepada Allah SWT, Bernalar Kritis, Mandiri, Gotong Royong';
    rppForm.sarana_prasarana = rppForm.sarana_prasarana || 'Papan tulis, spidol, buku paket, lembar kerja siswa (LKPD)';
    rppForm.pemahaman_bermakna = rppForm.pemahaman_bermakna || '';
    rppForm.pertanyaan_pemantik = rppForm.pertanyaan_pemantik || '';
    rppForm.kegiatan_pendahuluan = rppForm.kegiatan_pendahuluan || '1. Guru membuka pembelajaran dengan salam, doa bersama, dan mengecek kehadiran siswa.\n2. Guru melakukan apersepsi dan menyampaikan tujuan pembelajaran.';
    rppForm.kegiatan_inti = rppForm.kegiatan_inti || '1. Guru menjelaskan konsep inti materi.\n2. Siswa berdiskusi / mengerjakan aktivitas pembelajaran secara aktif.\n3. Siswa mempresentasikan hasil dan guru memberikan penguatan.';
    rppForm.kegiatan_penutup = rppForm.kegiatan_penutup || '1. Guru dan siswa menyimpulkan materi hari ini.\n2. Refleksi singkat, doa penutup majelis, dan salam.';
    rppForm.asesmen = rppForm.asesmen || 'Asesmen formatif berupa observasi keaktifan diskusi serta tes tertulis / praktik singkat.';
    rppForm.lkpd_ringkas = rppForm.lkpd_ringkas || '';
    rppForm.refleksi_guru = rppForm.refleksi_guru || '1. Apakah seluruh siswa terlibat aktif selama pembelajaran?\n2. Bagian materi mana yang perlu penguatan pada pertemuan berikutnya?';
    previewMode.value = false;
    showEditor.value = true;
}

async function generateWithAi() {
    generatorError.value = '';
    if (!rppForm.unit.trim() || !rppForm.kelas.trim() || !rppForm.mapel.trim() || !rppForm.topik_materi.trim()) {
        generatorError.value = 'Lengkapi Unit, Kelas, Mata Pelajaran, dan Topik/Materi sebelum menyusun dengan AI.';
        return;
    }

    isGenerating.value = true;
    try {
        const response = await fetch('/pembelajaran/perangkat/rpp/generate', {
            method: 'POST',
            credentials: 'same-origin',
            headers: getRequestHeaders(),
            body: JSON.stringify({
                unit: rppForm.unit,
                jenjang: rppForm.jenjang,
                kelas: rppForm.kelas,
                fase: rppForm.fase,
                mapel: rppForm.mapel,
                topik_materi: rppForm.topik_materi,
                alokasi_waktu: rppForm.alokasi_waktu,
                model_pembelajaran: rppForm.model_pembelajaran,
                catatan_tambahan: rppForm.catatan_tambahan,
            }),
        });
        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            generatorError.value = extractError(data, 'Gagal menyusun RPP dengan AI.');
            return;
        }

        const draft = data?.draft || {};
        rppForm.capaian_pembelajaran = draft.capaian_pembelajaran || '';
        rppForm.tujuan_pembelajaran = draft.tujuan_pembelajaran || '';
        rppForm.profil_pelajar = draft.profil_pelajar || '';
        rppForm.sarana_prasarana = draft.sarana_prasarana || '';
        rppForm.pemahaman_bermakna = draft.pemahaman_bermakna || '';
        rppForm.pertanyaan_pemantik = draft.pertanyaan_pemantik || '';
        rppForm.kegiatan_pendahuluan = draft.kegiatan_pendahuluan || '';
        rppForm.kegiatan_inti = draft.kegiatan_inti || '';
        rppForm.kegiatan_penutup = draft.kegiatan_penutup || '';
        rppForm.asesmen = draft.asesmen || '';
        rppForm.lkpd_ringkas = draft.lkpd_ringkas || '';
        rppForm.refleksi_guru = draft.refleksi_guru || '';
        rppForm.generated_by_ai = true;
        rppForm.ai_provider = data?.ai_provider || aiState.provider;
        rppForm.ai_model = data?.ai_model || aiState.model;

        if (typeof data?.used_today === 'number') {
            aiState.used_today = data.used_today;
            aiState.remaining_today = data.remaining_today ?? Math.max(0, aiState.daily_limit_per_user - data.used_today);
        }

        showEditor.value = true;
        previewMode.value = false;
        showToast('success', data?.message || 'Draft RPP berhasil disusun oleh AI.');
        setTimeout(() => {
            editorRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }, 120);
    } catch {
        generatorError.value = 'Koneksi terputus saat menghubungi layanan AI. Coba lagi beberapa saat.';
    } finally {
        isGenerating.value = false;
    }
}

async function savePlan() {
    if (isSavingPlan.value) return;
    editorError.value = '';

    const isUpdate = Boolean(rppForm.id);
    const url = isUpdate ? `/pembelajaran/perangkat/rpp/${rppForm.id}` : '/pembelajaran/perangkat/rpp';
    const method = isUpdate ? 'PUT' : 'POST';

    isSavingPlan.value = true;
    try {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: getRequestHeaders(),
            body: JSON.stringify({
                classroom_id: rppForm.classroom_id ? Number(rppForm.classroom_id) : null,
                unit: rppForm.unit,
                jenjang: rppForm.jenjang,
                kelas: rppForm.kelas,
                fase: rppForm.fase,
                mapel: rppForm.mapel,
                topik_materi: rppForm.topik_materi,
                alokasi_waktu: rppForm.alokasi_waktu,
                model_pembelajaran: rppForm.model_pembelajaran,
                guru_name: rppForm.guru_name,
                capaian_pembelajaran: rppForm.capaian_pembelajaran,
                tujuan_pembelajaran: rppForm.tujuan_pembelajaran,
                profil_pelajar: rppForm.profil_pelajar,
                sarana_prasarana: rppForm.sarana_prasarana,
                pemahaman_bermakna: rppForm.pemahaman_bermakna,
                pertanyaan_pemantik: rppForm.pertanyaan_pemantik,
                kegiatan_pendahuluan: rppForm.kegiatan_pendahuluan,
                kegiatan_inti: rppForm.kegiatan_inti,
                kegiatan_penutup: rppForm.kegiatan_penutup,
                asesmen: rppForm.asesmen,
                lkpd_ringkas: rppForm.lkpd_ringkas,
                refleksi_guru: rppForm.refleksi_guru,
                generated_by_ai: Boolean(rppForm.generated_by_ai),
                ai_provider: rppForm.ai_provider || null,
                ai_model: rppForm.ai_model || null,
            }),
        });
        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            editorError.value = extractError(data, 'Gagal menyimpan RPP.');
            return;
        }

        if (data?.plan) {
            rppForm.id = data.plan.id;
            const existingIdx = plans.value.findIndex((p) => Number(p.id) === Number(data.plan.id));
            if (existingIdx !== -1) {
                plans.value.splice(existingIdx, 1);
            }
            plans.value.unshift(data.plan);
        }

        showToast('success', data?.message || 'RPP berhasil disimpan ke arsip.');
    } catch {
        editorError.value = 'Koneksi terputus saat menyimpan RPP.';
    } finally {
        isSavingPlan.value = false;
    }
}

function loadPlanIntoEditor(plan, duplicate = false) {
    rppForm.id = duplicate ? null : plan.id;
    rppForm.classroom_id = plan.classroom_id || '';
    rppForm.unit = plan.unit || '';
    rppForm.jenjang = plan.jenjang || '';
    rppForm.kelas = plan.kelas || '';
    rppForm.fase = plan.fase || '';
    rppForm.mapel = plan.mapel || '';
    rppForm.topik_materi = duplicate ? `${plan.topik_materi} (Salinan)` : (plan.topik_materi || '');
    rppForm.alokasi_waktu = plan.alokasi_waktu || '';
    rppForm.model_pembelajaran = plan.model_pembelajaran || '';
    rppForm.guru_name = plan.guru_name || props.teacherDefaultName || '';
    rppForm.capaian_pembelajaran = plan.capaian_pembelajaran || '';
    rppForm.tujuan_pembelajaran = plan.tujuan_pembelajaran || '';
    rppForm.profil_pelajar = plan.profil_pelajar || '';
    rppForm.sarana_prasarana = plan.sarana_prasarana || '';
    rppForm.pemahaman_bermakna = plan.pemahaman_bermakna || '';
    rppForm.pertanyaan_pemantik = plan.pertanyaan_pemantik || '';
    rppForm.kegiatan_pendahuluan = plan.kegiatan_pendahuluan || '';
    rppForm.kegiatan_inti = plan.kegiatan_inti || '';
    rppForm.kegiatan_penutup = plan.kegiatan_penutup || '';
    rppForm.asesmen = plan.asesmen || '';
    rppForm.lkpd_ringkas = plan.lkpd_ringkas || '';
    rppForm.refleksi_guru = plan.refleksi_guru || '';
    rppForm.generated_by_ai = Boolean(plan.generated_by_ai);
    rppForm.ai_provider = plan.ai_provider || '';
    rppForm.ai_model = plan.ai_model || '';

    showEditor.value = true;
    previewMode.value = false;
    activeTab.value = 'susun';
    showToast('success', duplicate ? 'Draft RPP diduplikasi. Ubah detail lalu klik Simpan.' : 'RPP dibuka di editor.');
}

function handlePrintRpp(targetPlan = null) {
    const ok = openRppPrintWindow(targetPlan || rppForm, props.activeAcademicYear);
    if (!ok) {
        showToast('error', 'Pop-up diblokir oleh browser. Izinkan pop-up untuk mencetak / simpan PDF.');
    }
}

function handleExportWord(targetPlan = null) {
    downloadRppAsWord(targetPlan || rppForm, props.activeAcademicYear);
}

// ============================================================
// Arsip RPP Filters & Delete
// ============================================================
const arsipSearch = ref('');
const arsipUnit = ref('ALL');
const deleteTarget = ref(null);
const isDeleting = ref(false);

const arsipUnitOptions = computed(() => {
    const set = new Set(unitOptions.value);
    for (const p of plans.value) {
        if (p.unit) set.add(p.unit);
    }
    return Array.from(set);
});

const filteredPlans = computed(() => {
    const q = arsipSearch.value.trim().toLowerCase();
    return plans.value.filter((p) => {
        if (arsipUnit.value !== 'ALL' && p.unit !== arsipUnit.value) return false;
        if (!q) return true;
        return (
            (p.mapel || '').toLowerCase().includes(q) ||
            (p.topik_materi || '').toLowerCase().includes(q) ||
            (p.kelas || '').toLowerCase().includes(q) ||
            (p.guru_name || '').toLowerCase().includes(q)
        );
    });
});

async function executeDeletePlan() {
    if (!deleteTarget.value || isDeleting.value) return;
    isDeleting.value = true;
    const targetId = deleteTarget.value.id;

    try {
        const response = await fetch(`/pembelajaran/perangkat/rpp/${targetId}`, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: getRequestHeaders(),
        });
        const data = await response.json().catch(() => ({}));
        if (response.ok) {
            plans.value = plans.value.filter((p) => Number(p.id) !== Number(targetId));
            if (Number(rppForm.id) === Number(targetId)) {
                rppForm.id = null;
            }
            showToast('success', data?.message || 'RPP berhasil dihapus.');
        } else {
            showToast('error', extractError(data, 'Gagal menghapus RPP.'));
        }
    } catch {
        showToast('error', 'Koneksi terputus saat menghapus RPP.');
    } finally {
        isDeleting.value = false;
        deleteTarget.value = null;
    }
}

// ============================================================
// Pengaturan AI (Superadmin)
// ============================================================
const settingsForm = reactive({
    is_enabled: aiState.is_enabled,
    provider: aiState.provider,
    model: aiState.model,
    api_key: '',
    clear_api_key: false,
    fallback_provider: aiState.fallback_provider,
    fallback_model: aiState.fallback_model,
    fallback_api_key: '',
    clear_fallback_key: false,
    daily_limit_per_user: aiState.daily_limit_per_user,
});
const showPrimaryKey = ref(false);
const showFallbackKey = ref(false);
const isSavingSettings = ref(false);
const isTestingAi = ref(false);
const testResult = ref(null);

watch(
    () => settingsForm.provider,
    (nextProvider) => {
        const defaultModel = providersCatalog.value[nextProvider]?.default_model;
        if (defaultModel) {
            settingsForm.model = defaultModel;
        }
    }
);

async function saveAiSettings() {
    if (isSavingSettings.value) return;
    isSavingSettings.value = true;

    try {
        const response = await fetch('/pembelajaran/perangkat/rpp/settings', {
            method: 'POST',
            credentials: 'same-origin',
            headers: getRequestHeaders(),
            body: JSON.stringify({
                is_enabled: Boolean(settingsForm.is_enabled),
                provider: settingsForm.provider,
                model: settingsForm.model,
                api_key: settingsForm.api_key || null,
                clear_api_key: Boolean(settingsForm.clear_api_key),
                fallback_provider: settingsForm.fallback_provider || null,
                fallback_model: settingsForm.fallback_model || null,
                fallback_api_key: settingsForm.fallback_api_key || null,
                clear_fallback_key: Boolean(settingsForm.clear_fallback_key),
                daily_limit_per_user: Number(settingsForm.daily_limit_per_user),
            }),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            showToast('error', extractError(data, 'Gagal menyimpan pengaturan AI.'));
            return;
        }

        aiState.is_enabled = Boolean(settingsForm.is_enabled);
        aiState.provider = settingsForm.provider;
        aiState.model = settingsForm.model;
        aiState.daily_limit_per_user = Number(settingsForm.daily_limit_per_user);
        aiState.remaining_today = Math.max(0, aiState.daily_limit_per_user - aiState.used_today);
        aiState.has_api_key = Boolean(data?.has_api_key);
        aiState.masked_api_key = data?.masked_api_key || '';
        aiState.has_fallback_key = Boolean(data?.has_fallback_key);
        aiState.masked_fallback_key = data?.masked_fallback_key || '';

        settingsForm.api_key = '';
        settingsForm.clear_api_key = false;
        settingsForm.fallback_api_key = '';
        settingsForm.clear_fallback_key = false;
        showToast('success', data?.message || 'Pengaturan AI berhasil disimpan.');
    } catch {
        showToast('error', 'Koneksi terputus saat menyimpan pengaturan AI.');
    } finally {
        isSavingSettings.value = false;
    }
}

async function testAiConnection() {
    if (isTestingAi.value) return;
    isTestingAi.value = true;
    testResult.value = null;

    try {
        const response = await fetch('/pembelajaran/perangkat/rpp/test-ai', {
            method: 'POST',
            credentials: 'same-origin',
            headers: getRequestHeaders(),
            body: JSON.stringify({
                provider: settingsForm.provider,
                model: settingsForm.model,
                api_key: settingsForm.api_key || null,
            }),
        });
        const data = await response.json().catch(() => ({}));
        testResult.value = {
            ok: Boolean(response.ok && data?.ok),
            message: data?.message || 'Gagal menguji koneksi.',
        };
    } catch {
        testResult.value = {
            ok: false,
            message: 'Gagal menghubungi server aplikasi saat menguji koneksi AI.',
        };
    } finally {
        isTestingAi.value = false;
    }
}

// Sticky mobile header check
const mainTitleRef = ref(null);
const isScrolledPastTitle = ref(false);
function checkScroll() {
    if (mainTitleRef.value) {
        isScrolledPastTitle.value = mainTitleRef.value.getBoundingClientRect().bottom < 15;
    }
}
onMounted(() => {
    window.addEventListener('scroll', checkScroll, { passive: true });
});
onUnmounted(() => {
    window.removeEventListener('scroll', checkScroll);
});
</script>

<template>
    <div class="flex-1 overflow-y-auto p-4 md:p-margin-desktop bg-white min-h-screen">
        <Head title="Pembelajaran - Susun RPP & Perangkat Ajar" />

        <datalist id="rpp-mapel-list">
            <option v-for="m in mapelSuggestions" :key="m" :value="m" />
        </datalist>

        <datalist id="rpp-alokasi-list">
            <option v-for="a in alokasiOptions" :key="a" :value="a" />
        </datalist>

        <div class="max-w-[1440px] mx-auto space-y-5">
            <!-- Toast -->
            <Teleport to="body">
                <Transition
                    enter-active-class="transition duration-200 ease-out"
                    enter-from-class="translate-y-4 opacity-0"
                    enter-to-class="translate-y-0 opacity-100"
                    leave-active-class="transition duration-150 ease-in"
                    leave-from-class="translate-y-0 opacity-100"
                    leave-to-class="translate-y-4 opacity-0"
                >
                    <div
                        v-if="toast.show"
                        :class="[
                            'fixed bottom-24 md:bottom-6 right-4 md:right-6 z-[110] w-[calc(100%-2rem)] sm:w-96 rounded-2xl border shadow-xl overflow-hidden backdrop-blur-md',
                            toast.type === 'success'
                                ? 'bg-emerald-950/95 border-emerald-700 text-white'
                                : 'bg-rose-950/95 border-rose-700 text-white',
                        ]"
                    >
                        <div class="p-3.5 flex items-start gap-3">
                            <span
                                class="material-symbols-outlined text-[20px] shrink-0 mt-0.5"
                                :class="toast.type === 'success' ? 'text-emerald-300' : 'text-rose-300'"
                            >
                                {{ toast.type === 'success' ? 'check_circle' : 'error' }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-bold">{{ toast.title }}</p>
                                <p class="text-[11.5px] text-white/85 mt-0.5 leading-snug">{{ toast.message }}</p>
                            </div>
                        </div>
                        <div class="h-1 bg-white/10">
                            <div
                                class="h-full transition-all duration-75"
                                :class="toast.type === 'success' ? 'bg-emerald-400' : 'bg-rose-400'"
                                :style="{ width: `${toast.progress}%` }"
                            ></div>
                        </div>
                    </div>
                </Transition>
            </Teleport>

            <!-- Sticky Mobile Header -->
            <div
                v-if="isScrolledPastTitle"
                class="md:hidden fixed top-0 inset-x-0 z-40 bg-white/95 backdrop-blur-md px-4 py-3 flex items-center justify-center pt-[max(0.85rem,env(safe-area-inset-top))] shadow-2xs border-b border-slate-100"
            >
                <h2 class="text-base font-bold text-slate-900 tracking-tight truncate">Pembelajaran</h2>
            </div>

            <!-- Page Header -->
            <div class="pt-6 sm:pt-7 md:pt-0">
                <h1 ref="mainTitleRef" class="text-2xl md:text-[26px] font-extrabold md:font-bold text-slate-900 tracking-tight leading-tight">
                    Pembelajaran
                </h1>
                <p class="text-xs sm:text-[13.5px] text-slate-500 mt-1 font-medium">
                    Penyusunan RPP / Modul Ajar kurikulum guru, arsip perangkat ajar, dan ekspor dokumen
                    <template v-if="activeAcademicYear">
                        • <strong class="text-slate-700">{{ activeAcademicYear.name }} ({{ activeAcademicYear.semester }})</strong>
                    </template>
                </p>
            </div>

            <!-- Segmented Tabs (Style Identik Submenu Lainnya) -->
            <div class="overflow-x-auto no-scrollbar max-w-full -mx-4 px-4 sm:mx-0 sm:px-0">
                <div class="bg-slate-100 p-1 rounded-full inline-flex items-center gap-0.5 border border-slate-200/90 shrink-0">
                    <button
                        type="button"
                        @click="activeTab = 'susun'"
                        :class="[
                            'inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full text-xs sm:text-[13px] transition-all cursor-pointer shrink-0 whitespace-nowrap',
                            activeTab === 'susun'
                                ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300 shadow-2xs'
                                : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent',
                        ]"
                    >
                        <span class="material-symbols-outlined text-[16px]">auto_awesome</span>
                        <span>Susun RPP</span>
                    </button>

                    <button
                        type="button"
                        @click="activeTab = 'arsip'"
                        :class="[
                            'inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full text-xs sm:text-[13px] transition-all cursor-pointer shrink-0 whitespace-nowrap',
                            activeTab === 'arsip'
                                ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300 shadow-2xs'
                                : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent',
                        ]"
                    >
                        <span class="material-symbols-outlined text-[16px]">folder_open</span>
                        <span>Arsip RPP</span>
                        <span
                            :class="[
                                'px-2 py-0.5 rounded-full text-[10.5px] leading-none font-bold',
                                activeTab === 'arsip' ? 'bg-emerald-900 text-yellow-200' : 'bg-slate-200 text-slate-600',
                            ]"
                        >
                            {{ plans.length }}
                        </span>
                    </button>

                    <button
                        v-if="isSuperadmin"
                        type="button"
                        @click="activeTab = 'pengaturan'"
                        :class="[
                            'inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full text-xs sm:text-[13px] transition-all cursor-pointer shrink-0 whitespace-nowrap',
                            activeTab === 'pengaturan'
                                ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300 shadow-2xs'
                                : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent',
                        ]"
                    >
                        <span class="material-symbols-outlined text-[16px]">tune</span>
                        <span>Pengaturan AI</span>
                    </button>
                </div>
            </div>

            <!-- Warning jika migrasi belum dijalankan -->
            <div v-if="!tablesReady" class="p-5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-950 text-sm">
                <p class="font-bold">Tabel modul RPP belum tersedia di database.</p>
                <p class="text-xs mt-1 text-amber-800">Jalankan migrasi terlebih dahulu untuk mengaktifkan penyusunan dan arsip RPP.</p>
            </div>

            <template v-else>
                <!-- ============================================================ -->
                <!-- TAB 1: SUSUN RPP                                             -->
                <!-- ============================================================ -->
                <div v-if="activeTab === 'susun'" class="space-y-5">
                    <!-- Status & Kuota AI Banner -->
                    <div class="w-full rounded-2xl bg-emerald-50/80 border border-emerald-200 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs sm:text-[13px]">
                        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                            <span class="inline-flex items-center gap-1.5 font-extrabold text-emerald-950">
                                <span class="material-symbols-outlined text-[17px] text-emerald-700">psychology</span>
                                <span>Asisten AI RPP: {{ aiState.is_enabled && aiState.has_api_key ? 'Aktif' : 'Belum Aktif / Mode Manual' }}</span>
                            </span>
                            <template v-if="aiState.is_enabled && aiState.has_api_key">
                                <span class="text-emerald-300 font-bold">•</span>
                                <span class="font-semibold text-slate-700">{{ activeProviderLabel }}</span>
                                <span class="text-emerald-300 font-bold">•</span>
                                <span class="font-bold text-emerald-900">
                                    Sisa kuota hari ini: {{ isSuperadmin ? 'Tak terbatas (Admin)' : `${aiState.remaining_today}/${aiState.daily_limit_per_user}` }}
                                </span>
                            </template>
                        </div>

                        <button
                            v-if="isSuperadmin && !aiState.has_api_key"
                            type="button"
                            @click="activeTab = 'pengaturan'"
                            class="px-3 py-1 rounded-full bg-amber-100 hover:bg-amber-200 border border-amber-300 text-xs font-bold text-amber-950 cursor-pointer"
                        >
                            Atur API Key AI →
                        </button>
                    </div>

                    <!-- Shortcut dari Jurnal KBM Terbaru -->
                    <div v-if="recentKbmTopics.length > 0" class="space-y-1.5">
                        <div class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            <span class="material-symbols-outlined text-[15px] text-emerald-700">bolt</span>
                            <span>Ambil Cepat Topik dari Jurnal KBM Terbaru:</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <button
                                v-for="topic in recentKbmTopics.slice(0, 6)"
                                :key="topic.id"
                                type="button"
                                @click="applyKbmTopicShortcut(topic)"
                                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white hover:bg-emerald-50 border border-slate-300 hover:border-emerald-400 text-xs font-semibold text-slate-700 hover:text-emerald-900 cursor-pointer transition-colors"
                                :title="`${topic.tanggal_human || ''} • ${topic.materi}`"
                            >
                                <span class="font-extrabold text-emerald-800">{{ topic.classroom_name || topic.unit }}</span>
                                <span class="text-slate-300">•</span>
                                <span>{{ topic.mapel }}:</span>
                                <span class="truncate max-w-[160px] text-slate-500">{{ topic.materi }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Step 1: Parameter Pembelajaran -->
                    <div class="bg-white rounded-xl border border-emerald-800 shadow-[0_4px_25px_rgba(0,40,20,0.08)] overflow-hidden">
                        <div class="bg-emerald-800 text-white px-4 sm:px-5 py-3.5 border-b border-emerald-900 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="material-symbols-outlined text-[20px] text-yellow-200">edit_document</span>
                                <h2 class="text-xs sm:text-sm font-bold uppercase tracking-wider">1. Parameter RPP / Modul Ajar</h2>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full bg-emerald-950/70 border border-emerald-700 text-[10.5px] font-bold text-yellow-200">
                                Kurikulum Merdeka • SIT
                            </span>
                        </div>

                        <div class="p-4 sm:p-5 space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                        Unit Pendidikan <span class="text-rose-500">*</span>
                                    </label>
                                    <select
                                        v-if="unitOptions.length > 0"
                                        v-model="rppForm.unit"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                    >
                                        <option v-for="u in unitOptions" :key="u" :value="u">{{ u }}</option>
                                    </select>
                                    <input
                                        v-else
                                        v-model="rppForm.unit"
                                        type="text"
                                        placeholder="Contoh: SDIT / SMPIT / SMAIT"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                    />
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                        Kelas <span class="text-rose-500">*</span>
                                    </label>
                                    <select
                                        v-if="classroomsInSelectedUnit.length > 0"
                                        :value="rppForm.classroom_id"
                                        @change="selectClassroom($event.target.value)"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                    >
                                        <option v-for="c in classroomsInSelectedUnit" :key="c.id" :value="c.id">
                                            {{ c.name }} ({{ c.fase }})
                                        </option>
                                    </select>
                                    <input
                                        v-else
                                        v-model="rppForm.kelas"
                                        type="text"
                                        placeholder="Contoh: 7A"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                    />
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                        Mata Pelajaran <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        v-model="rppForm.mapel"
                                        type="text"
                                        list="rpp-mapel-list"
                                        placeholder="Pilih atau ketik mapel..."
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                    />
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                        Alokasi Waktu <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        v-model="rppForm.alokasi_waktu"
                                        type="text"
                                        list="rpp-alokasi-list"
                                        placeholder="2 JP (2 x 35 menit)"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                    />
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-3.5">
                                <div class="sm:col-span-5">
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                        Topik / Materi Pokok <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        v-model="rppForm.topik_materi"
                                        type="text"
                                        placeholder="Contoh: Operasi Hitung Bilangan Bulat / Adab Bertamu"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                    />
                                </div>

                                <div class="sm:col-span-4">
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                        Model Pembelajaran
                                    </label>
                                    <select
                                        v-model="rppForm.model_pembelajaran"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                    >
                                        <option v-for="mdl in modelPembelajaranOptions" :key="mdl" :value="mdl">
                                            {{ mdl }}
                                        </option>
                                    </select>
                                </div>

                                <div class="sm:col-span-3">
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                        Guru Penyusun
                                    </label>
                                    <input
                                        v-model="rppForm.guru_name"
                                        type="text"
                                        placeholder="Nama guru..."
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                    />
                                </div>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                    Catatan / Konteks Tambahan untuk AI (Opsional)
                                </label>
                                <textarea
                                    v-model="rppForm.catatan_tambahan"
                                    rows="2"
                                    placeholder="Misal: Integrasikan hadits adab menuntut ilmu, sertakan kegiatan diskusi kelompok berpasangan..."
                                    class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600"
                                ></textarea>
                            </div>

                            <p v-if="generatorError" class="px-3.5 py-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700">
                                {{ generatorError }}
                            </p>

                            <div class="flex flex-wrap items-center gap-2.5 pt-1">
                                <button
                                    type="button"
                                    :disabled="isGenerating || !aiState.is_enabled || !aiState.has_api_key"
                                    @click="generateWithAi"
                                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-emerald-900 hover:bg-emerald-800 disabled:opacity-55 text-xs sm:text-[13px] font-bold text-yellow-200 cursor-pointer transition-colors shadow-xs"
                                >
                                    <span class="material-symbols-outlined text-[18px]" :class="isGenerating ? 'animate-spin' : ''">
                                        {{ isGenerating ? 'sync' : 'auto_awesome' }}
                                    </span>
                                    <span>{{ isGenerating ? 'Sedang Menyusun RPP...' : 'Susun RPP dengan AI' }}</span>
                                </button>

                                <button
                                    type="button"
                                    @click="startManualDraft"
                                    class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-full bg-white hover:bg-slate-50 border border-slate-300 text-xs sm:text-[13px] font-bold text-slate-700 cursor-pointer transition-colors"
                                >
                                    <span class="material-symbols-outlined text-[17px]">edit_note</span>
                                    <span>Buat / Edit Draft Manual</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Step 2: Editor & Pratinjau RPP -->
                    <div
                        v-if="showEditor"
                        ref="editorRef"
                        class="bg-white rounded-xl border border-emerald-800 shadow-[0_4px_25px_rgba(0,40,20,0.08)] overflow-hidden"
                    >
                        <div class="bg-emerald-800 text-white px-4 sm:px-5 py-3.5 border-b border-emerald-900 flex flex-wrap items-center justify-between gap-2.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="material-symbols-outlined text-[20px] text-yellow-200">description</span>
                                <h2 class="text-xs sm:text-sm font-bold uppercase tracking-wider">
                                    2. {{ previewMode ? 'Pratinjau Dokumen RPP' : 'Editor RPP (Siap Edit & Simpan)' }}
                                </h2>
                                <span
                                    v-if="rppForm.generated_by_ai"
                                    class="px-2 py-0.5 rounded-full bg-emerald-950 text-yellow-200 text-[10px] font-bold border border-emerald-700"
                                >
                                    Disusun AI ({{ rppForm.ai_provider }})
                                </span>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="previewMode = !previewMode"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-emerald-950/60 hover:bg-emerald-950 border border-emerald-700 text-xs font-bold text-white cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[15px]">{{ previewMode ? 'edit' : 'visibility' }}</span>
                                    <span>{{ previewMode ? 'Mode Edit' : 'Pratinjau' }}</span>
                                </button>

                                <button
                                    type="button"
                                    @click="handleExportWord()"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-700 text-xs font-bold text-white cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[15px]">article</span>
                                    <span>Word</span>
                                </button>

                                <button
                                    type="button"
                                    @click="handlePrintRpp()"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-xs font-bold text-slate-950 cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[15px]">print</span>
                                    <span>Cetak / PDF</span>
                                </button>

                                <button
                                    type="button"
                                    :disabled="isSavingPlan"
                                    @click="savePlan"
                                    class="inline-flex items-center gap-1 px-3.5 py-1.5 rounded-lg bg-yellow-300 hover:bg-yellow-200 disabled:opacity-60 text-xs font-extrabold text-emerald-950 cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[15px]">save</span>
                                    <span>{{ isSavingPlan ? 'Menyimpan...' : rppForm.id ? 'Simpan Perubahan' : 'Simpan ke Arsip' }}</span>
                                </button>
                            </div>
                        </div>

                        <p v-if="editorError" class="mx-4 sm:mx-5 mt-4 px-3.5 py-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700">
                            {{ editorError }}
                        </p>

                        <!-- Mode Pratinjau Formal -->
                        <div v-if="previewMode" class="p-5 sm:p-8 space-y-5 text-slate-900">
                            <div class="text-center border-b-2 border-emerald-800 pb-4">
                                <p class="text-xs font-bold uppercase tracking-widest text-emerald-800">Yayasan Li Ulil Albab Karanganyar</p>
                                <p class="text-base font-extrabold mt-0.5">{{ rppForm.unit || 'Satuan Pendidikan' }}</p>
                                <p class="text-sm font-bold underline mt-1">MODUL AJAR / RENCANA PELAKSANAAN PEMBELAJARAN (RPP)</p>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs bg-slate-50 p-4 rounded-xl border border-slate-200">
                                <div><span class="font-bold text-slate-600">Mata Pelajaran:</span> {{ rppForm.mapel || '-' }}</div>
                                <div><span class="font-bold text-slate-600">Kelas / Fase:</span> {{ rppForm.kelas }} {{ rppForm.fase ? `(${rppForm.fase})` : '' }}</div>
                                <div><span class="font-bold text-slate-600">Topik / Materi:</span> {{ rppForm.topik_materi || '-' }}</div>
                                <div><span class="font-bold text-slate-600">Alokasi Waktu:</span> {{ rppForm.alokasi_waktu || '-' }}</div>
                                <div><span class="font-bold text-slate-600">Model Belajar:</span> {{ rppForm.model_pembelajaran || '-' }}</div>
                                <div><span class="font-bold text-slate-600">Penyusun:</span> {{ rppForm.guru_name || '-' }}</div>
                            </div>

                            <div
                                v-for="sec in [
                                    ['Capaian Pembelajaran', rppForm.capaian_pembelajaran],
                                    ['Tujuan Pembelajaran', rppForm.tujuan_pembelajaran],
                                    ['Profil Pelajar & Nilai Keislaman', rppForm.profil_pelajar],
                                    ['Pemahaman Bermakna', rppForm.pemahaman_bermakna],
                                    ['Pertanyaan Pemantik', rppForm.pertanyaan_pemantik],
                                    ['Sarana & Prasarana', rppForm.sarana_prasarana],
                                    ['Kegiatan Pendahuluan', rppForm.kegiatan_pendahuluan],
                                    ['Kegiatan Inti', rppForm.kegiatan_inti],
                                    ['Kegiatan Penutup', rppForm.kegiatan_penutup],
                                    ['Asesmen & Penilaian', rppForm.asesmen],
                                    ['LKPD Ringkas', rppForm.lkpd_ringkas],
                                    ['Refleksi Guru', rppForm.refleksi_guru],
                                ]"
                                :key="sec[0]"
                                class="space-y-1.5"
                            >
                                <h3 class="text-xs font-extrabold uppercase tracking-wider text-emerald-900 bg-emerald-50 border-l-4 border-emerald-700 px-3 py-1.5 rounded-r-lg">
                                    {{ sec[0] }}
                                </h3>
                                <p class="text-xs sm:text-[13px] text-slate-800 whitespace-pre-line leading-relaxed px-2">
                                    {{ sec[1] || '-' }}
                                </p>
                            </div>
                        </div>

                        <!-- Mode Edit Inline -->
                        <div v-else class="p-4 sm:p-5 space-y-4">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                        Capaian Pembelajaran (CP)
                                    </label>
                                    <textarea
                                        v-model="rppForm.capaian_pembelajaran"
                                        rows="3"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 leading-relaxed focus:outline-none focus:border-emerald-600"
                                    ></textarea>
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                        Tujuan Pembelajaran (TP) <span class="text-rose-500">*</span>
                                    </label>
                                    <textarea
                                        v-model="rppForm.tujuan_pembelajaran"
                                        rows="3"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 leading-relaxed focus:outline-none focus:border-emerald-600"
                                    ></textarea>
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                        Profil Pelajar & Nilai Keislaman
                                    </label>
                                    <input
                                        v-model="rppForm.profil_pelajar"
                                        type="text"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 focus:outline-none focus:border-emerald-600"
                                    />
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                        Sarana & Prasarana
                                    </label>
                                    <input
                                        v-model="rppForm.sarana_prasarana"
                                        type="text"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 focus:outline-none focus:border-emerald-600"
                                    />
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                        Pemahaman Bermakna
                                    </label>
                                    <textarea
                                        v-model="rppForm.pemahaman_bermakna"
                                        rows="2"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 leading-relaxed focus:outline-none focus:border-emerald-600"
                                    ></textarea>
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                        Pertanyaan Pemantik
                                    </label>
                                    <textarea
                                        v-model="rppForm.pertanyaan_pemantik"
                                        rows="2"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 leading-relaxed focus:outline-none focus:border-emerald-600"
                                    ></textarea>
                                </div>
                            </div>

                            <div class="space-y-3.5 pt-2 border-t border-slate-100">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                        Kegiatan Pendahuluan <span class="text-rose-500">*</span>
                                    </label>
                                    <textarea
                                        v-model="rppForm.kegiatan_pendahuluan"
                                        rows="3"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 leading-relaxed focus:outline-none focus:border-emerald-600"
                                    ></textarea>
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                        Kegiatan Inti <span class="text-rose-500">*</span>
                                    </label>
                                    <textarea
                                        v-model="rppForm.kegiatan_inti"
                                        rows="6"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 leading-relaxed focus:outline-none focus:border-emerald-600"
                                    ></textarea>
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                        Kegiatan Penutup <span class="text-rose-500">*</span>
                                    </label>
                                    <textarea
                                        v-model="rppForm.kegiatan_penutup"
                                        rows="3"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 leading-relaxed focus:outline-none focus:border-emerald-600"
                                    ></textarea>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2 border-t border-slate-100">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                        Asesmen & Rubrik <span class="text-rose-500">*</span>
                                    </label>
                                    <textarea
                                        v-model="rppForm.asesmen"
                                        rows="4"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 leading-relaxed focus:outline-none focus:border-emerald-600"
                                    ></textarea>
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                        LKPD Ringkas (Siap Pakai)
                                    </label>
                                    <textarea
                                        v-model="rppForm.lkpd_ringkas"
                                        rows="4"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 leading-relaxed focus:outline-none focus:border-emerald-600"
                                    ></textarea>
                                </div>

                                <div class="md:col-span-2">
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                        Refleksi Guru
                                    </label>
                                    <textarea
                                        v-model="rppForm.refleksi_guru"
                                        rows="2"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 leading-relaxed focus:outline-none focus:border-emerald-600"
                                    ></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ============================================================ -->
                <!-- TAB 2: ARSIP RPP                                             -->
                <!-- ============================================================ -->
                <div v-else-if="activeTab === 'arsip'" class="space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center gap-2.5">
                        <div class="relative flex-1 sm:max-w-md">
                            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]">search</span>
                            <input
                                v-model="arsipSearch"
                                type="text"
                                placeholder="Cari mapel, topik materi, kelas, atau nama guru..."
                                class="w-full pl-9 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl text-xs sm:text-[13px] text-slate-800 focus:outline-none focus:border-emerald-600"
                            />
                        </div>

                        <select
                            v-model="arsipUnit"
                            class="py-2.5 px-3 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-600"
                        >
                            <option value="ALL">Semua Unit</option>
                            <option v-for="u in arsipUnitOptions" :key="u" :value="u">{{ u }}</option>
                        </select>
                    </div>

                    <div
                        v-if="filteredPlans.length === 0"
                        class="p-10 rounded-3xl border border-dashed border-slate-300 bg-slate-50/50 text-center"
                    >
                        <span class="material-symbols-outlined text-[40px] text-slate-300">folder_open</span>
                        <p class="text-sm font-bold text-slate-700 mt-2">Belum ada arsip RPP tersimpan.</p>
                        <p class="text-xs text-slate-500 mt-1">Susun RPP di tab Susun RPP lalu klik Simpan ke Arsip.</p>
                    </div>

                    <template v-else>
                        <!-- Desktop Table -->
                        <div class="hidden md:block bg-white rounded-xl border border-emerald-800 shadow-[0_4px_25px_rgba(0,40,20,0.08)] overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full min-w-[960px] text-left border-collapse">
                                    <thead>
                                        <tr class="bg-emerald-800 text-white border-b border-emerald-900 text-[11.5px] font-bold uppercase tracking-wider">
                                            <th class="py-3.5 px-3 w-12 text-center">No</th>
                                            <th class="py-3.5 px-4 min-w-[230px]">Mapel &amp; Topik Materi</th>
                                            <th class="py-3.5 px-3 min-w-[150px]">Unit &amp; Kelas</th>
                                            <th class="py-3.5 px-3 min-w-[170px]">Alokasi &amp; Model</th>
                                            <th class="py-3.5 px-3 min-w-[150px]">Penyusun</th>
                                            <th class="py-3.5 px-3 w-52 text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200 text-xs">
                                        <tr v-for="(plan, idx) in filteredPlans" :key="plan.id" class="hover:bg-slate-50/90 transition-colors">
                                            <td class="py-3.5 px-3 text-center font-bold text-slate-500">{{ idx + 1 }}</td>
                                            <td class="py-3.5 px-4">
                                                <button
                                                    type="button"
                                                    @click="loadPlanIntoEditor(plan, false)"
                                                    class="text-[13.5px] font-bold text-slate-900 hover:text-emerald-800 hover:underline text-left cursor-pointer"
                                                >
                                                    {{ plan.mapel }}
                                                </button>
                                                <p class="text-xs text-slate-600 mt-0.5 line-clamp-2">{{ plan.topik_materi }}</p>
                                                <span
                                                    v-if="plan.generated_by_ai"
                                                    class="inline-block mt-1 px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold"
                                                >
                                                    AI ({{ plan.ai_provider || 'AI' }})
                                                </span>
                                            </td>
                                            <td class="py-3.5 px-3">
                                                <div class="font-bold text-slate-900">{{ plan.kelas }}</div>
                                                <span :class="['inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-bold border', getUnitBadgeClass(plan.unit)]">
                                                    {{ plan.unit }}
                                                </span>
                                            </td>
                                            <td class="py-3.5 px-3">
                                                <div class="font-semibold text-slate-800">{{ plan.alokasi_waktu }}</div>
                                                <div class="text-[11px] text-slate-500 mt-0.5">{{ plan.model_pembelajaran || '-' }}</div>
                                            </td>
                                            <td class="py-3.5 px-3">
                                                <div class="font-semibold text-slate-800">{{ plan.guru_name || '-' }}</div>
                                                <div class="text-[10.5px] text-slate-400 mt-0.5">{{ plan.updated_at_human }}</div>
                                            </td>
                                            <td class="py-3.5 px-3 text-center">
                                                <div class="inline-flex items-center justify-center gap-1 whitespace-nowrap">
                                                    <button
                                                        type="button"
                                                        @click="loadPlanIntoEditor(plan, false)"
                                                        class="px-2.5 py-1.5 rounded-lg bg-emerald-800 hover:bg-emerald-900 text-yellow-200 text-[11px] font-bold cursor-pointer"
                                                        title="Buka & Edit"
                                                    >
                                                        Edit
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click="handleExportWord(plan)"
                                                        class="px-2.5 py-1.5 rounded-lg bg-sky-50 hover:bg-sky-100 border border-sky-200 text-sky-800 text-[11px] font-bold cursor-pointer"
                                                        title="Unduh Word"
                                                    >
                                                        Word
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click="loadPlanIntoEditor(plan, true)"
                                                        class="p-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 cursor-pointer"
                                                        title="Duplikat RPP"
                                                    >
                                                        <span class="material-symbols-outlined text-[16px]">content_copy</span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click="deleteTarget = plan"
                                                        class="p-1.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white border border-rose-200 cursor-pointer transition-colors"
                                                        title="Hapus RPP"
                                                    >
                                                        <span class="material-symbols-outlined text-[16px]">delete</span>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Mobile Cards -->
                        <div class="md:hidden space-y-3">
                            <div
                                v-for="plan in filteredPlans"
                                :key="`m-${plan.id}`"
                                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-2.5"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <h3 class="text-sm font-extrabold text-slate-900">{{ plan.mapel }}</h3>
                                        <p class="text-xs text-slate-600 mt-0.5">{{ plan.topik_materi }}</p>
                                    </div>
                                    <span :class="['px-2 py-0.5 rounded-full text-[10px] font-bold border shrink-0', getUnitBadgeClass(plan.unit)]">
                                        {{ plan.kelas }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-500">
                                    {{ plan.alokasi_waktu }} • {{ plan.guru_name || '-' }}
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5 pt-1">
                                    <button
                                        type="button"
                                        @click="loadPlanIntoEditor(plan, false)"
                                        class="px-3 py-1.5 rounded-lg bg-emerald-900 text-yellow-200 text-xs font-bold"
                                    >
                                        Buka / Edit
                                    </button>
                                    <button
                                        type="button"
                                        @click="handleExportWord(plan)"
                                        class="px-3 py-1.5 rounded-lg bg-sky-50 border border-sky-200 text-sky-800 text-xs font-bold"
                                    >
                                        Word
                                    </button>
                                    <button
                                        type="button"
                                        @click="handlePrintRpp(plan)"
                                        class="px-3 py-1.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-xs font-bold"
                                    >
                                        PDF
                                    </button>
                                    <button
                                        type="button"
                                        @click="deleteTarget = plan"
                                        class="px-2.5 py-1.5 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-xs font-bold ml-auto"
                                    >
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- ============================================================ -->
                <!-- TAB 3: PENGATURAN AI (SUPERADMIN)                            -->
                <!-- ============================================================ -->
                <div v-else-if="activeTab === 'pengaturan' && isSuperadmin" class="space-y-4">
                    <div class="p-4 rounded-2xl bg-sky-50 border border-sky-200 text-xs sm:text-[13px] text-sky-950 leading-relaxed">
                        <strong>Aman untuk Shared Hosting &amp; .env:</strong> API Key disimpan <strong>terenkripsi di database</strong> (tidak menyentuh file <code>.env</code>). Anda dapat mengganti provider free tier atau mematikan fitur ini kapan saja.
                    </div>

                    <div class="bg-white rounded-xl border border-emerald-800 shadow-[0_4px_25px_rgba(0,40,20,0.08)] overflow-hidden">
                        <div class="bg-emerald-800 text-white px-5 py-3.5 border-b border-emerald-900">
                            <h2 class="text-xs sm:text-sm font-bold uppercase tracking-wider">Konfigurasi Layanan AI Free Tier</h2>
                        </div>

                        <div class="p-5 space-y-5">
                            <div class="flex items-center justify-between gap-4 p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                <div>
                                    <p class="text-xs sm:text-sm font-extrabold text-slate-900">Aktifkan Fitur AI Susun RPP</p>
                                    <p class="text-[11.5px] text-slate-500">Jika dimatikan, tombol AI dinonaktifkan namun arsip &amp; editor manual tetap berjalan.</p>
                                </div>
                                <input
                                    v-model="settingsForm.is_enabled"
                                    type="checkbox"
                                    class="w-5 h-5 accent-emerald-800 cursor-pointer"
                                />
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                        Provider AI Utama
                                    </label>
                                    <select
                                        v-model="settingsForm.provider"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800"
                                    >
                                        <option v-for="(info, key) in providersCatalog" :key="key" :value="key">
                                            {{ info.label }}
                                        </option>
                                    </select>
                                    <p class="text-[11px] text-slate-500 mt-1">{{ providersCatalog[settingsForm.provider]?.free_note }}</p>
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                        Nama Model AI
                                    </label>
                                    <input
                                        v-model="settingsForm.model"
                                        type="text"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800"
                                    />
                                    <div class="flex flex-wrap gap-1 mt-1.5">
                                        <button
                                            v-for="m in providersCatalog[settingsForm.provider]?.suggested_models || []"
                                            :key="m"
                                            type="button"
                                            @click="settingsForm.model = m"
                                            class="px-2 py-0.5 rounded bg-slate-100 hover:bg-emerald-100 text-[10px] font-semibold text-slate-700 cursor-pointer"
                                        >
                                            {{ m }}
                                        </button>
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                        Batas Kuota Guru / Hari
                                    </label>
                                    <input
                                        v-model="settingsForm.daily_limit_per_user"
                                        type="number"
                                        min="1"
                                        max="200"
                                        class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-bold text-slate-800"
                                    />
                                    <p class="text-[11px] text-slate-500 mt-1">Jumlah maksimal generate AI per akun guru per hari.</p>
                                </div>
                            </div>

                            <div>
                                <div class="flex items-center justify-between gap-2 mb-1.5">
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                                        API Key Utama
                                    </label>
                                    <span v-if="aiState.has_api_key" class="text-[11px] font-bold text-emerald-700">
                                        Tersimpan: {{ aiState.masked_api_key }}
                                    </span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <input
                                        v-model="settingsForm.api_key"
                                        :type="showPrimaryKey ? 'text' : 'password'"
                                        :placeholder="aiState.has_api_key ? 'Biarkan kosong jika tidak ingin mengganti API Key' : 'Tempel API Key di sini...'"
                                        class="flex-1 px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-mono text-slate-800"
                                    />
                                    <button
                                        type="button"
                                        @click="showPrimaryKey = !showPrimaryKey"
                                        class="px-3 py-2.5 rounded-xl border border-slate-300 bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer"
                                    >
                                        {{ showPrimaryKey ? 'Sembunyikan' : 'Lihat' }}
                                    </button>
                                </div>
                                <label v-if="aiState.has_api_key" class="inline-flex items-center gap-1.5 mt-2 text-xs text-rose-700 font-semibold cursor-pointer">
                                    <input v-model="settingsForm.clear_api_key" type="checkbox" class="accent-rose-600" />
                                    <span>Hapus API Key tersimpan</span>
                                </label>
                            </div>

                            <!-- Fallback Provider Opsional -->
                            <div class="pt-4 border-t border-slate-200 space-y-3">
                                <p class="text-xs font-extrabold text-slate-700 uppercase tracking-wider">Provider Cadangan / Fallback (Opsional)</p>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
                                    <select
                                        v-model="settingsForm.fallback_provider"
                                        class="px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                    >
                                        <option value="">-- Tidak Pakai Fallback --</option>
                                        <option v-for="(info, key) in providersCatalog" :key="`fb-${key}`" :value="key">
                                            {{ info.label }}
                                        </option>
                                    </select>
                                    <input
                                        v-model="settingsForm.fallback_model"
                                        type="text"
                                        placeholder="Model cadangan (opsional)"
                                        class="px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                    />
                                    <input
                                        v-model="settingsForm.fallback_api_key"
                                        :type="showFallbackKey ? 'text' : 'password'"
                                        :placeholder="aiState.has_fallback_key ? `Tersimpan: ${aiState.masked_fallback_key}` : 'API Key cadangan (opsional)'"
                                        class="px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs font-mono text-slate-800"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="testResult"
                                :class="[
                                    'p-3 rounded-xl border text-xs font-semibold',
                                    testResult.ok
                                        ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
                                        : 'bg-rose-50 border-rose-200 text-rose-800',
                                ]"
                            >
                                {{ testResult.message }}
                            </div>

                            <div class="flex flex-wrap items-center gap-2.5 pt-1">
                                <button
                                    type="button"
                                    :disabled="isSavingSettings"
                                    @click="saveAiSettings"
                                    class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-full bg-emerald-900 hover:bg-emerald-800 disabled:opacity-60 text-xs font-bold text-yellow-200 cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[17px]">save</span>
                                    <span>{{ isSavingSettings ? 'Menyimpan...' : 'Simpan Pengaturan AI' }}</span>
                                </button>

                                <button
                                    type="button"
                                    :disabled="isTestingAi"
                                    @click="testAiConnection"
                                    class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-full bg-white hover:bg-slate-50 border border-slate-300 text-xs font-bold text-slate-700 cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[17px]">wifi_tethering</span>
                                    <span>{{ isTestingAi ? 'Menguji Koneksi...' : 'Tes Koneksi AI' }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <!-- Confirm Delete Modal -->
        <Teleport to="body">
            <div
                v-if="deleteTarget"
                class="fixed inset-0 z-[105] flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
                @click.self="deleteTarget = null"
            >
                <div class="w-full max-w-sm bg-white rounded-3xl p-5 shadow-2xl border border-slate-200 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[22px]">delete_forever</span>
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900">Hapus Arsip RPP?</h3>
                            <p class="text-xs text-slate-600 mt-1">
                                RPP <strong>{{ deleteTarget.mapel }}</strong> ({{ deleteTarget.topik_materi }}) akan dihapus permanen.
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="deleteTarget = null"
                            class="px-4 py-2 rounded-full border border-slate-300 text-xs font-bold text-slate-700 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            :disabled="isDeleting"
                            @click="executeDeletePlan"
                            class="px-4 py-2 rounded-full bg-rose-600 hover:bg-rose-700 disabled:opacity-60 text-xs font-bold text-white cursor-pointer"
                        >
                            {{ isDeleting ? 'Menghapus...' : 'Hapus' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>

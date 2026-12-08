<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { getUnitBadgeClass } from '@/Utils/studentBadges';
import { downloadModulAjarAsDocx, downloadModulAjarAsPdf, openRppPrintWindow } from '@/Utils/rppExport';
import { renderRichSectionHtml } from '@/Utils/modulRichText';
import ModulSectionEditor from '@/Pages/Pembelajaran/ModulSectionEditor.vue';
import PembagianJpTab from '@/Pages/Pembelajaran/Partials/PembagianJpTab.vue';
import 'katex/dist/katex.min.css';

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
    subjectsByUnit: {
        type: Object,
        default: () => ({}),
    },
    subjectMaterialsBySubject: {
        type: Object,
        default: () => ({}),
    },
    pembagianJpData: {
        type: Object,
        default: () => ({}),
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
const initialTabParam = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tab') : null;
const activeTab = ref(
    ['susun', 'arsip', 'pembagian_jp', 'pengaturan'].includes(initialTabParam) ? initialTabParam : 'susun'
); // 'susun' | 'arsip' | 'pembagian_jp' | 'pengaturan'
const susunStep = ref('choose'); // 'choose' | 'ai-params' | 'generating' | 'result'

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
    image_enabled: Boolean(props.aiConfig?.image_enabled ?? false),
    has_image_key: Boolean(props.aiConfig?.has_image_key ?? false),
    has_cf_key: Boolean(props.aiConfig?.has_cf_key ?? false),
    has_pixabay_key: Boolean(props.aiConfig?.has_pixabay_key ?? false),
    image_provider: props.aiConfig?.image_provider || 'cloudflare',
    image_model: props.aiConfig?.image_model || '@cf/black-forest-labs/flux-1-schnell',
    image_daily_limit_per_user: Number(props.aiConfig?.image_daily_limit_per_user ?? 5),
    used_images_today: Number(props.aiConfig?.used_images_today ?? 0),
    remaining_images_today: Number(props.aiConfig?.remaining_images_today ?? 5),
    cf_account_id: props.aiConfig?.cf_account_id || '',
    masked_cf_api_token: props.aiConfig?.masked_cf_api_token || '',
    masked_pixabay_api_key: props.aiConfig?.masked_pixabay_api_key || '',
    school_images_today: Number(props.aiConfig?.school_images_today ?? 0),
    school_requests_today: Number(props.aiConfig?.school_requests_today ?? 0),
});

const providersCatalog = computed(() => props.aiConfig?.providers_catalog || {});
const imageModelsCatalog = computed(() => props.aiConfig?.image_models_catalog || {});
const imageProvidersCatalog = computed(() => props.aiConfig?.image_providers_catalog || {});
const activeProviderLabel = computed(() => providersCatalog.value[aiState.provider]?.label || aiState.provider);
const activeImageProviderShortLabel = computed(() => {
    if (aiState.image_provider === 'pixabay') return 'Pixabay + Wikimedia';
    if (aiState.image_provider === 'wikimedia') return 'Wikimedia Commons';
    return 'Cloudflare AI';
});
const canUseAiImage = computed(() => Boolean(aiState.image_enabled && (aiState.image_provider === 'wikimedia' || aiState.has_image_key)));
const hasImageQuotaOrUnlimited = computed(() => Boolean(props.isSuperadmin || aiState.image_provider === 'wikimedia' || aiState.remaining_images_today > 0));
const includeIllustration = ref(true);
const customAiProgressText = ref('');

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

const baseAlokasiOptions = [
    '2 JP (2 x 35 menit)',
    '2 JP (2 x 40 menit)',
    '2 JP (2 x 45 menit)',
    '3 JP (3 x 35 menit)',
    '3 JP (3 x 40 menit)',
    '4 JP (4 x 35 menit)',
    '4 JP (4 x 40 menit)',
    '5 JP (5 x 40 menit)',
    '6 JP (6 x 40 menit)',
];

// ============================================================
// Susun Modul Ajar Form & Step State
// ============================================================
const defaultClass = props.classrooms?.[0] || null;
const modulForm = reactive({
    id: null,
    classroom_id: defaultClass ? defaultClass.id : '',
    unit: defaultClass?.unit || '',
    jenjang: defaultClass?.jenjang || '',
    kelas: defaultClass?.name || '',
    fase: defaultClass?.fase || '',
    mapel: '',
    topik_materi: '',
    subtopik: '',
    alokasi_waktu: '2 JP (2 x 40 menit)',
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

const previewMode = ref(true);
const isGenerating = ref(false);
const isRefining = ref(false);
const isSavingPlan = ref(false);
const isDownloadingPdf = ref(false);
const showDownloadMenu = ref(false);
const showResetConfirmModal = ref(false);
const generatorError = ref('');
const editorError = ref('');
const refineError = ref('');
const refineInstruction = ref('');
const refineTargetSection = ref('all');

// Rotating status text during AI generation
const AI_PROGRESS_STAGES = [
    'Menganalisis parameter Unit, Kelas/Fase, & Topik Materi...',
    'Merumuskan Capaian Pembelajaran (CP) & Tujuan Pembelajaran (TP)...',
    'Menyusun skenario Pendahuluan, Kegiatan Inti, & Penutup...',
    'Menyiapkan Asesmen, Rubrik Penilaian, & LKPD siap pakai...',
    'Menyelaraskan penguatan nilai keislaman & memfinalisasi Modul Ajar...',
];
const aiProgressIndex = ref(0);
let aiProgressTimer = null;

function startAiProgressRotation() {
    aiProgressIndex.value = 0;
    if (aiProgressTimer) clearInterval(aiProgressTimer);
    aiProgressTimer = setInterval(() => {
        if (aiProgressIndex.value < AI_PROGRESS_STAGES.length - 1) {
            aiProgressIndex.value += 1;
        } else {
            aiProgressIndex.value = 0;
        }
    }, 2200);
}

function stopAiProgressRotation() {
    if (aiProgressTimer) {
        clearInterval(aiProgressTimer);
        aiProgressTimer = null;
    }
}

const currentAiStageText = computed(() => AI_PROGRESS_STAGES[aiProgressIndex.value] || AI_PROGRESS_STAGES[0]);

const unitSubjects = computed(() => {
    const unitName = modulForm.unit;
    if (unitName && Array.isArray(props.subjectsByUnit?.[unitName]) && props.subjectsByUnit[unitName].length > 0) {
        return props.subjectsByUnit[unitName];
    }
    return [];
});

const effectiveMapelSuggestions = computed(() => {
    if (unitSubjects.value.length > 0) {
        return unitSubjects.value.map((s) => s.name);
    }
    return props.mapelSuggestions;
});

const alokasiOptions = computed(() => {
    const list = [...baseAlokasiOptions];
    const matched = unitSubjects.value.find(
        (s) => String(s.name).toLowerCase() === String(modulForm.mapel || '').trim().toLowerCase()
    );
    if (matched) {
        const label = `${matched.jp_per_week} JP (${matched.jp_per_week} x ${matched.minutes_per_jp} menit)`;
        if (!list.includes(label)) {
            list.unshift(label);
        }
    }
    return list;
});

const classroomsInSelectedUnit = computed(() => {
    if (!modulForm.unit) return props.classrooms;
    return props.classrooms.filter((c) => c.unit === modulForm.unit);
});

const selectedClassroomObj = computed(() =>
    props.classrooms.find((c) => Number(c.id) === Number(modulForm.classroom_id)) || null
);

const selectedGradeLevel = computed(() => {
    if (selectedClassroomObj.value?.grade !== undefined && selectedClassroomObj.value?.grade !== null) {
        return String(selectedClassroomObj.value.grade);
    }
    const match = String(modulForm.kelas || '').match(/\d+/);
    return match ? match[0] : '';
});

const selectedSubjectObj = computed(() =>
    unitSubjects.value.find(
        (s) => String(s.name).toLowerCase() === String(modulForm.mapel || '').trim().toLowerCase()
    ) || null
);

const effectiveMinutesPerJp = computed(() => {
    if (selectedSubjectObj.value?.minutes_per_jp) {
        return Number(selectedSubjectObj.value.minutes_per_jp);
    }
    const jenjang = String(modulForm.jenjang || selectedClassroomObj.value?.jenjang || '').toUpperCase();
    if (jenjang === 'SD') return 35;
    if (jenjang === 'SMA') return 45;
    return 40;
});

const alokasiJpCount = ref(2);
const selectedMaterialId = ref('');
const useManualTopic = ref(false);
const selectedSubtopics = ref([]);
const useManualSubtopic = ref(false);

const availableMaterialsForSelection = computed(() => {
    const subjectId = selectedSubjectObj.value?.id;
    if (!subjectId) return [];
    const list = props.subjectMaterialsBySubject?.[String(subjectId)] || [];
    const grade = selectedGradeLevel.value;
    if (!grade) return list;
    return list.filter((m) => String(m.grade_level) === String(grade));
});

const selectedMaterialObj = computed(() =>
    availableMaterialsForSelection.value.find((m) => String(m.id) === String(selectedMaterialId.value)) || null
);

function extractSubtopicLines(material) {
    if (!material) return [];
    if (Array.isArray(material.subtopic_list) && material.subtopic_list.length > 0) {
        return material.subtopic_list;
    }
    return String(material.subtopics || '')
        .split(/\r?\n/)
        .map((line) => line.replace(/^[\s\-\•\*]+/, '').trim())
        .filter((line) => line !== '');
}

const availableSubtopicsForSelection = computed(() => {
    if (useManualTopic.value || !selectedMaterialObj.value) return [];
    return extractSubtopicLines(selectedMaterialObj.value);
});

function applyMaterialSelection(material) {
    if (!material) {
        modulForm.topik_materi = '';
        selectedSubtopics.value = [];
        modulForm.subtopik = '';
        return;
    }
    modulForm.topik_materi = material.topic || '';
    useManualSubtopic.value = false;
    const lines = extractSubtopicLines(material);
    if (lines.length > 0) {
        selectedSubtopics.value = [lines[0]];
        modulForm.subtopik = lines[0];
    } else {
        selectedSubtopics.value = [];
        modulForm.subtopik = '';
    }
}

function toggleSubtopicChoice(subText) {
    const current = new Set(selectedSubtopics.value);
    if (current.has(subText)) {
        current.delete(subText);
    } else {
        current.add(subText);
    }
    const ordered = availableSubtopicsForSelection.value.filter((item) => current.has(item));
    selectedSubtopics.value = ordered;
    modulForm.subtopik = ordered.join('\n');
}

function selectAllSubtopics() {
    const all = [...availableSubtopicsForSelection.value];
    selectedSubtopics.value = all;
    modulForm.subtopik = all.join('\n');
}

function switchToManualSubtopic() {
    useManualSubtopic.value = true;
}

function switchToSubtopicPicker() {
    useManualSubtopic.value = false;
    const lines = availableSubtopicsForSelection.value;
    if (selectedSubtopics.value.length === 0 && lines.length > 0) {
        selectedSubtopics.value = [lines[0]];
        modulForm.subtopik = lines[0];
    } else {
        modulForm.subtopik = selectedSubtopics.value.join('\n');
    }
}

function updateAlokasiFromJp(jpVal) {
    const clamped = Math.max(1, Math.min(20, Number(jpVal) || 1));
    alokasiJpCount.value = clamped;
    modulForm.alokasi_waktu = `${clamped} JP (${clamped} x ${effectiveMinutesPerJp.value} menit)`;
}

function onSelectMaterialOption(val) {
    if (val === '__manual__') {
        useManualTopic.value = true;
        selectedMaterialId.value = '';
        useManualSubtopic.value = true;
        selectedSubtopics.value = [];
        modulForm.topik_materi = '';
        modulForm.subtopik = '';
        return;
    }
    useManualTopic.value = false;
    selectedMaterialId.value = String(val || '');
    const found = availableMaterialsForSelection.value.find((m) => String(m.id) === String(val));
    if (found) {
        applyMaterialSelection(found);
    }
}

function switchToMaterialSelect() {
    useManualTopic.value = false;
    const first = availableMaterialsForSelection.value[0];
    if (first) {
        selectedMaterialId.value = String(first.id);
        applyMaterialSelection(first);
    }
}

function syncAiParamMaterials(forceFirst = false) {
    const materials = availableMaterialsForSelection.value;
    if (materials.length === 0) {
        selectedMaterialId.value = '';
        selectedSubtopics.value = [];
        useManualSubtopic.value = false;
        if (forceFirst) {
            modulForm.topik_materi = '';
            modulForm.subtopik = '';
        }
        return;
    }
    const existing = materials.find((m) => String(m.id) === String(selectedMaterialId.value));
    if (existing && !forceFirst) {
        return;
    }
    useManualTopic.value = false;
    selectedMaterialId.value = String(materials[0].id);
    applyMaterialSelection(materials[0]);
}

watch(
    () => modulForm.unit,
    (newUnit) => {
        const list = props.classrooms.filter((c) => c.unit === newUnit);
        if (list.length > 0 && !list.some((c) => Number(c.id) === Number(modulForm.classroom_id))) {
            selectClassroom(list[0].id);
        }
        if (modulForm.id) return;
        if (unitSubjects.value.length > 0) {
            const exists = unitSubjects.value.some(
                (s) => String(s.name).toLowerCase() === String(modulForm.mapel || '').trim().toLowerCase()
            );
            if (!exists) {
                modulForm.mapel = unitSubjects.value[0].name;
            }
        } else {
            modulForm.mapel = '';
        }
    },
    { immediate: true }
);

watch(
    () => [selectedSubjectObj.value?.id || '', selectedGradeLevel.value],
    () => {
        if (modulForm.id) return;
        const targetJp = selectedSubjectObj.value?.jp_per_week || alokasiJpCount.value || 2;
        updateAlokasiFromJp(targetJp);
        syncAiParamMaterials(true);
    },
    { immediate: true }
);

function selectClassroom(classroomId) {
    modulForm.classroom_id = classroomId || '';
    const cls = props.classrooms.find((c) => Number(c.id) === Number(classroomId));
    if (cls) {
        modulForm.unit = cls.unit;
        modulForm.jenjang = cls.jenjang;
        modulForm.kelas = cls.name;
        modulForm.fase = cls.fase || '';
    }
}

function normalizeMarkdownImages(text) {
    return String(text || '').replace(
        /^!\(\s*((?:\/pembelajaran\/perangkat\/rpp\/images\/|https?:\/\/)[^)\s]+)\s*\)$/gm,
        '![Ilustrasi Materi]($1)'
    );
}

function applyDraftContent(draft) {
    modulForm.capaian_pembelajaran = normalizeMarkdownImages(draft.capaian_pembelajaran);
    modulForm.tujuan_pembelajaran = normalizeMarkdownImages(draft.tujuan_pembelajaran);
    modulForm.profil_pelajar = draft.profil_pelajar || '';
    modulForm.sarana_prasarana = draft.sarana_prasarana || '';
    modulForm.pemahaman_bermakna = normalizeMarkdownImages(draft.pemahaman_bermakna);
    modulForm.pertanyaan_pemantik = normalizeMarkdownImages(draft.pertanyaan_pemantik);
    modulForm.kegiatan_pendahuluan = normalizeMarkdownImages(draft.kegiatan_pendahuluan);
    modulForm.kegiatan_inti = normalizeMarkdownImages(draft.kegiatan_inti);
    modulForm.kegiatan_penutup = normalizeMarkdownImages(draft.kegiatan_penutup);
    modulForm.asesmen = normalizeMarkdownImages(draft.asesmen);
    modulForm.lkpd_ringkas = normalizeMarkdownImages(draft.lkpd_ringkas);
    modulForm.refleksi_guru = normalizeMarkdownImages(draft.refleksi_guru);
}

function openCreateWithAi() {
    generatorError.value = '';
    if (!modulForm.mapel && unitSubjects.value.length > 0) {
        modulForm.mapel = unitSubjects.value[0].name;
    }
    updateAlokasiFromJp(selectedSubjectObj.value?.jp_per_week || alokasiJpCount.value || 2);
    if (!modulForm.topik_materi) {
        syncAiParamMaterials(true);
    }
    susunStep.value = 'ai-params';
}

function startManualDraft() {
    modulForm.id = null;
    modulForm.generated_by_ai = false;
    modulForm.ai_provider = '';
    modulForm.ai_model = '';
    modulForm.capaian_pembelajaran = '';
    modulForm.tujuan_pembelajaran = '1. Peserta didik mampu memahami konsep utama materi dengan baik.\n2. Peserta didik mampu mengaplikasikan materi dalam latihan terbimbing.';
    modulForm.profil_pelajar = 'Beriman & Bertakwa kepada Allah SWT, Bernalar Kritis, Mandiri, Gotong Royong';
    modulForm.sarana_prasarana = 'Papan tulis, spidol, buku paket, lembar kerja siswa (LKPD)';
    modulForm.pemahaman_bermakna = '';
    modulForm.pertanyaan_pemantik = '';
    modulForm.kegiatan_pendahuluan = '1. Guru membuka pembelajaran dengan salam, doa bersama, dan mengecek kehadiran siswa.\n2. Guru melakukan apersepsi dan menyampaikan tujuan pembelajaran.';
    modulForm.kegiatan_inti = '1. Guru menjelaskan konsep inti materi.\n2. Siswa berdiskusi / mengerjakan aktivitas pembelajaran secara aktif.\n3. Siswa mempresentasikan hasil dan guru memberikan penguatan.';
    modulForm.kegiatan_penutup = '1. Guru dan siswa menyimpulkan materi hari ini.\n2. Refleksi singkat, doa penutup majelis, dan salam.';
    modulForm.asesmen = 'Asesmen formatif berupa observasi keaktifan diskusi serta tes tertulis / praktik singkat.';
    modulForm.lkpd_ringkas = '';
    modulForm.refleksi_guru = '1. Apakah seluruh siswa terlibat aktif selama pembelajaran?\n2. Bagian materi mana yang perlu penguatan pada pertemuan berikutnya?';
    editorError.value = '';
    refineError.value = '';
    previewMode.value = false;
    susunStep.value = 'result';
}

function executeResetToChooser() {
    showResetConfirmModal.value = false;
    showDownloadMenu.value = false;
    generatorError.value = '';
    editorError.value = '';
    refineError.value = '';
    refineInstruction.value = '';
    refineTargetSection.value = 'all';
    modulForm.id = null;
    modulForm.generated_by_ai = false;
    modulForm.ai_provider = '';
    modulForm.ai_model = '';
    susunStep.value = 'choose';
}

function handleImageUsageUpdated(stats) {
    if (typeof stats?.used_images_today === 'number') {
        aiState.used_images_today = stats.used_images_today;
    }
    if (typeof stats?.remaining_images_today === 'number') {
        aiState.remaining_images_today = stats.remaining_images_today;
    }
    if (typeof stats?.school_images_today === 'number') {
        aiState.school_images_today = stats.school_images_today;
    }
}

async function generateWithAi() {
    generatorError.value = '';
    if (!modulForm.unit.trim() || !modulForm.kelas.trim() || !modulForm.mapel.trim() || !modulForm.topik_materi.trim()) {
        generatorError.value = 'Lengkapi Unit, Kelas, Mata Pelajaran, dan Topik/Materi sebelum menyusun dengan AI.';
        return;
    }

    const wantIllustration = canUseAiImage.value && includeIllustration.value && hasImageQuotaOrUnlimited.value;
    customAiProgressText.value = '';
    isGenerating.value = true;
    susunStep.value = 'generating';
    startAiProgressRotation();

    try {
        const response = await fetch('/pembelajaran/perangkat/rpp/generate', {
            method: 'POST',
            credentials: 'same-origin',
            headers: getRequestHeaders(),
            body: JSON.stringify({
                unit: modulForm.unit,
                jenjang: modulForm.jenjang,
                kelas: modulForm.kelas,
                fase: modulForm.fase,
                mapel: modulForm.mapel,
                topik_materi: modulForm.topik_materi,
                subtopik: modulForm.subtopik,
                alokasi_waktu: modulForm.alokasi_waktu,
                model_pembelajaran: modulForm.model_pembelajaran,
                catatan_tambahan: modulForm.catatan_tambahan,
                include_illustration: wantIllustration,
            }),
        });
        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            generatorError.value = extractError(data, 'Gagal menyusun Modul Ajar dengan AI.');
            susunStep.value = 'ai-params';
            return;
        }

        applyDraftContent(data?.draft || {});
        modulForm.id = null;
        modulForm.generated_by_ai = true;
        modulForm.ai_provider = data?.ai_provider || aiState.provider;
        modulForm.ai_model = data?.ai_model || aiState.model;

        if (typeof data?.used_today === 'number') {
            aiState.used_today = data.used_today;
            aiState.remaining_today = data.remaining_today ?? Math.max(0, aiState.daily_limit_per_user - data.used_today);
        }

        let imageWarning = '';
        const illustrationMeta = data?.illustration;

        if (wantIllustration && (illustrationMeta?.prompt || illustrationMeta?.keywords)) {
            customAiProgressText.value = `Menyiapkan ilustrasi materi (${activeImageProviderShortLabel.value})...`;
            try {
                const imgResp = await fetch('/pembelajaran/perangkat/rpp/generate-image', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: getRequestHeaders(),
                    body: JSON.stringify({
                        prompt: illustrationMeta.prompt || illustrationMeta.keywords,
                        keywords: illustrationMeta.keywords || '',
                        image_type: illustrationMeta.image_type || 'illustration',
                        caption: illustrationMeta.caption || `Ilustrasi ${modulForm.topik_materi}`,
                    }),
                });
                const imgData = await imgResp.json().catch(() => ({}));
                if (imgResp.ok && imgData?.url) {
                    const targetField = ['kegiatan_inti', 'lkpd_ringkas', 'pemahaman_bermakna'].includes(illustrationMeta.target)
                        ? illustrationMeta.target
                        : 'lkpd_ringkas';
                    const caption = imgData.caption || illustrationMeta.caption || 'Ilustrasi Materi';
                    const markdownImg = `![${caption}](${imgData.url})`;
                    modulForm[targetField] = modulForm[targetField]
                        ? `${modulForm[targetField]}\n\n${markdownImg}`
                        : markdownImg;
                    handleImageUsageUpdated(imgData);
                } else {
                    imageWarning = extractError(imgData, 'Gambar ilustrasi belum dapat disiapkan.');
                }
            } catch {
                imageWarning = `Koneksi ke layanan gambar (${activeImageProviderShortLabel.value}) terputus.`;
            }
        }

        editorError.value = '';
        refineError.value = '';
        previewMode.value = true;
        susunStep.value = 'result';

        if (imageWarning) {
            showToast('error', `Draft Modul Ajar selesai, tetapi gambar gagal: ${imageWarning}`);
        } else if (wantIllustration && illustrationMeta?.prompt) {
            showToast('success', 'Draft Modul Ajar & gambar ilustrasi materi berhasil disusun AI.');
        } else {
            showToast('success', data?.message || 'Draft Modul Ajar berhasil disusun oleh AI.');
        }
    } catch {
        generatorError.value = 'Koneksi terputus saat menghubungi layanan AI. Coba lagi beberapa saat.';
        susunStep.value = 'ai-params';
    } finally {
        stopAiProgressRotation();
        customAiProgressText.value = '';
        isGenerating.value = false;
    }
}

const refineTargetOptions = [
    { value: 'all', label: 'Semua Bagian Modul Ajar' },
    { value: 'kegiatan_inti', label: 'Kegiatan Inti' },
    { value: 'asesmen', label: 'Asesmen & Rubrik' },
    { value: 'lkpd_ringkas', label: 'LKPD Ringkas' },
    { value: 'tujuan_pembelajaran', label: 'Tujuan Pembelajaran' },
    { value: 'kegiatan_pendahuluan', label: 'Kegiatan Pendahuluan' },
    { value: 'kegiatan_penutup', label: 'Kegiatan Penutup' },
];

const refinePresets = computed(() => {
    const list = [
        'Pertajam langkah Kegiatan Inti agar lebih interaktif untuk siswa',
        'Tambahkan rubrik penilaian detail pada bagian Asesmen',
        'Perkaya LKPD dengan 5 soal latihan HOTS beserta petunjuknya',
        'Tambahkan penguatan adab Islami dan kutipan ayat/hadits yang relevan',
        'Sederhanakan bahasa agar lebih ringkas dan mudah diikuti',
    ];
    if (canUseAiImage.value) {
        list.push('Buatkan gambar ilustrasi materi yang relevan');
    }
    return list;
});
const refineStatusText = ref('');
const refineChipsRef = ref(null);

function scrollRefineChips(direction) {
    const el = refineChipsRef.value;
    if (!el) return;
    el.scrollBy({ left: direction * 240, behavior: 'smooth' });
}

async function submitRefineInstruction() {
    refineError.value = '';
    const prompt = refineInstruction.value.trim();
    if (prompt.length < 3) {
        refineError.value = 'Tuliskan perintah lanjutan minimal 3 karakter.';
        return;
    }

    const wantIllustration = canUseAiImage.value && hasImageQuotaOrUnlimited.value;
    refineStatusText.value = 'AI sedang menyempurnakan draf Modul Ajar...';
    isRefining.value = true;
    try {
        const response = await fetch('/pembelajaran/perangkat/rpp/refine', {
            method: 'POST',
            credentials: 'same-origin',
            headers: getRequestHeaders(),
            body: JSON.stringify({
                instruction: prompt,
                target_section: refineTargetSection.value,
                include_illustration: wantIllustration,
                unit: modulForm.unit,
                kelas: modulForm.kelas,
                fase: modulForm.fase,
                mapel: modulForm.mapel,
                topik_materi: modulForm.topik_materi,
                subtopik: modulForm.subtopik,
                alokasi_waktu: modulForm.alokasi_waktu,
                model_pembelajaran: modulForm.model_pembelajaran,
                capaian_pembelajaran: modulForm.capaian_pembelajaran,
                tujuan_pembelajaran: modulForm.tujuan_pembelajaran,
                profil_pelajar: modulForm.profil_pelajar,
                sarana_prasarana: modulForm.sarana_prasarana,
                pemahaman_bermakna: modulForm.pemahaman_bermakna,
                pertanyaan_pemantik: modulForm.pertanyaan_pemantik,
                kegiatan_pendahuluan: modulForm.kegiatan_pendahuluan,
                kegiatan_inti: modulForm.kegiatan_inti,
                kegiatan_penutup: modulForm.kegiatan_penutup,
                asesmen: modulForm.asesmen,
                lkpd_ringkas: modulForm.lkpd_ringkas,
                refleksi_guru: modulForm.refleksi_guru,
            }),
        });
        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            refineError.value = extractError(data, 'Gagal menyempurnakan Modul Ajar via AI.');
            return;
        }

        applyDraftContent(data?.draft || {});
        modulForm.generated_by_ai = true;
        modulForm.ai_provider = data?.ai_provider || modulForm.ai_provider || aiState.provider;
        modulForm.ai_model = data?.ai_model || modulForm.ai_model || aiState.model;

        if (typeof data?.used_today === 'number') {
            aiState.used_today = data.used_today;
            aiState.remaining_today = data.remaining_today ?? Math.max(0, aiState.daily_limit_per_user - data.used_today);
        }

        let imageWarning = '';
        const illustrationMeta = data?.illustration;

        if (wantIllustration && (illustrationMeta?.prompt || illustrationMeta?.keywords)) {
            refineStatusText.value = `Menyiapkan ilustrasi materi (${activeImageProviderShortLabel.value})...`;
            try {
                const imgResp = await fetch('/pembelajaran/perangkat/rpp/generate-image', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: getRequestHeaders(),
                    body: JSON.stringify({
                        prompt: illustrationMeta.prompt || illustrationMeta.keywords,
                        keywords: illustrationMeta.keywords || '',
                        image_type: illustrationMeta.image_type || 'illustration',
                        caption: illustrationMeta.caption || `Ilustrasi ${modulForm.topik_materi}`,
                    }),
                });
                const imgData = await imgResp.json().catch(() => ({}));
                if (imgResp.ok && imgData?.url) {
                    const allowedFields = ['kegiatan_inti', 'lkpd_ringkas', 'pemahaman_bermakna', 'kegiatan_pendahuluan', 'asesmen'];
                    const imgTagPattern = /(?:!\[[^\]]*\]|!)\([^)]+\)/;
                    const isReplaceRequest = /\b(ganti|ubah|perbaiki|buat ulang)\b/i.test(prompt);
                    let preferred = refineTargetSection.value !== 'all' && allowedFields.includes(refineTargetSection.value)
                        ? refineTargetSection.value
                        : (allowedFields.includes(illustrationMeta.target) ? illustrationMeta.target : 'lkpd_ringkas');
                    if (isReplaceRequest && refineTargetSection.value === 'all' && !imgTagPattern.test(String(modulForm[preferred] || ''))) {
                        const fieldWithImg = allowedFields.find((f) => imgTagPattern.test(String(modulForm[f] || '')));
                        if (fieldWithImg) {
                            preferred = fieldWithImg;
                        }
                    }

                    const caption = imgData.caption || illustrationMeta.caption || 'Ilustrasi Materi';
                    const markdownImg = `![${caption}](${imgData.url})`;

                    // Bersihkan placeholder teks [Ilustrasi ...] bila AI sempat menuliskannya
                    let sectionText = String(modulForm[preferred] || '')
                        .replace(/\[(?:Ilustrasi|Gambar)[^\]]*\]/gi, '')
                        .trim();

                    if (isReplaceRequest && imgTagPattern.test(sectionText)) {
                        sectionText = sectionText.replace(/(?:!\[[^\]]*\]|!)\([^)]+\)(?![\s\S]*(?:!\[[^\]]*\]|!)\([^)]+\))/, markdownImg);
                    } else {
                        sectionText = sectionText ? `${sectionText}\n\n${markdownImg}` : markdownImg;
                    }

                    modulForm[preferred] = sectionText;
                    handleImageUsageUpdated(imgData);
                } else {
                    imageWarning = extractError(imgData, 'Gambar ilustrasi belum dapat disiapkan.');
                }
            } catch {
                imageWarning = `Koneksi ke layanan gambar (${activeImageProviderShortLabel.value}) terputus.`;
            }
        }

        refineInstruction.value = '';
        if (imageWarning) {
            showToast('error', `Teks diperbarui, tetapi gambar gagal: ${imageWarning}`);
        } else if (wantIllustration && (illustrationMeta?.prompt || illustrationMeta?.keywords)) {
            showToast('success', 'Modul Ajar & gambar ilustrasi berhasil diperbarui.');
        } else {
            showToast('success', data?.message || 'Modul Ajar berhasil disempurnakan sesuai perintah Anda.');
        }
    } catch {
        refineError.value = 'Koneksi terputus saat menghubungi layanan AI.';
    } finally {
        refineStatusText.value = '';
        isRefining.value = false;
    }
}

async function savePlan() {
    if (isSavingPlan.value) return;
    editorError.value = '';

    const isUpdate = Boolean(modulForm.id);
    const url = isUpdate ? `/pembelajaran/perangkat/rpp/${modulForm.id}` : '/pembelajaran/perangkat/rpp';
    const method = isUpdate ? 'PUT' : 'POST';

    isSavingPlan.value = true;
    try {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: getRequestHeaders(),
            body: JSON.stringify({
                classroom_id: modulForm.classroom_id ? Number(modulForm.classroom_id) : null,
                unit: modulForm.unit,
                jenjang: modulForm.jenjang,
                kelas: modulForm.kelas,
                fase: modulForm.fase,
                mapel: modulForm.mapel,
                topik_materi: modulForm.topik_materi,
                subtopik: modulForm.subtopik,
                alokasi_waktu: modulForm.alokasi_waktu,
                model_pembelajaran: modulForm.model_pembelajaran,
                guru_name: modulForm.guru_name,
                capaian_pembelajaran: modulForm.capaian_pembelajaran,
                tujuan_pembelajaran: modulForm.tujuan_pembelajaran,
                profil_pelajar: modulForm.profil_pelajar,
                sarana_prasarana: modulForm.sarana_prasarana,
                pemahaman_bermakna: modulForm.pemahaman_bermakna,
                pertanyaan_pemantik: modulForm.pertanyaan_pemantik,
                kegiatan_pendahuluan: modulForm.kegiatan_pendahuluan,
                kegiatan_inti: modulForm.kegiatan_inti,
                kegiatan_penutup: modulForm.kegiatan_penutup,
                asesmen: modulForm.asesmen,
                lkpd_ringkas: modulForm.lkpd_ringkas,
                refleksi_guru: modulForm.refleksi_guru,
                generated_by_ai: Boolean(modulForm.generated_by_ai),
                ai_provider: modulForm.ai_provider || null,
                ai_model: modulForm.ai_model || null,
            }),
        });
        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            editorError.value = extractError(data, 'Gagal menyimpan Modul Ajar.');
            return;
        }

        if (data?.plan) {
            modulForm.id = data.plan.id;
            const existingIdx = plans.value.findIndex((p) => Number(p.id) === Number(data.plan.id));
            if (existingIdx !== -1) {
                plans.value.splice(existingIdx, 1);
            }
            plans.value.unshift(data.plan);
        }

        showToast('success', data?.message || 'Modul Ajar berhasil disimpan ke arsip.');
    } catch {
        editorError.value = 'Koneksi terputus saat menyimpan Modul Ajar.';
    } finally {
        isSavingPlan.value = false;
    }
}

function loadPlanIntoEditor(plan, duplicate = false) {
    modulForm.id = duplicate ? null : plan.id;
    modulForm.classroom_id = plan.classroom_id || '';
    modulForm.unit = plan.unit || '';
    modulForm.jenjang = plan.jenjang || '';
    modulForm.kelas = plan.kelas || '';
    modulForm.fase = plan.fase || '';
    modulForm.mapel = plan.mapel || '';
    modulForm.topik_materi = duplicate ? `${plan.topik_materi} (Salinan)` : (plan.topik_materi || '');
    modulForm.alokasi_waktu = plan.alokasi_waktu || '';
    modulForm.model_pembelajaran = plan.model_pembelajaran || '';
    modulForm.guru_name = plan.guru_name || props.teacherDefaultName || '';
    applyDraftContent(plan);
    modulForm.generated_by_ai = Boolean(plan.generated_by_ai);
    modulForm.ai_provider = plan.ai_provider || '';
    modulForm.ai_model = plan.ai_model || '';

    editorError.value = '';
    refineError.value = '';
    previewMode.value = false;
    susunStep.value = 'result';
    activeTab.value = 'susun';
    showToast('success', duplicate ? 'Modul Ajar diduplikasi. Ubah detail lalu klik Simpan ke Arsip.' : 'Modul Ajar dibuka di editor.');
}

function handlePrintModulAjar(targetPlan = null) {
    showDownloadMenu.value = false;
    const ok = openRppPrintWindow(targetPlan || modulForm, props.activeAcademicYear);
    if (!ok) {
        showToast('error', 'Pop-up diblokir oleh browser. Izinkan pop-up untuk mencetak Modul Ajar.');
    }
}

const isDownloadingWord = ref(false);

async function handleExportWord(targetPlan = null) {
    showDownloadMenu.value = false;
    if (isDownloadingWord.value) return;
    isDownloadingWord.value = true;
    try {
        await downloadModulAjarAsDocx(targetPlan || modulForm, getRequestHeaders());
        showToast('success', 'File Word (.docx) Modul Ajar berhasil diunduh.');
    } catch {
        showToast('error', 'Gagal mengunduh Word (.docx) Modul Ajar.');
    } finally {
        isDownloadingWord.value = false;
    }
}

async function handleExportPdf(targetPlan = null) {
    showDownloadMenu.value = false;
    if (isDownloadingPdf.value) return;
    isDownloadingPdf.value = true;
    try {
        await downloadModulAjarAsPdf(targetPlan || modulForm, getRequestHeaders());
        showToast('success', 'File PDF Modul Ajar berhasil diunduh.');
    } catch {
        showToast('error', 'Gagal mengunduh PDF Modul Ajar.');
    } finally {
        isDownloadingPdf.value = false;
    }
}

// ============================================================
// Arsip Modul Ajar Filters & Delete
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
            if (Number(modulForm.id) === Number(targetId)) {
                modulForm.id = null;
            }
            showToast('success', data?.message || 'Modul Ajar berhasil dihapus.');
        } else {
            showToast('error', extractError(data, 'Gagal menghapus Modul Ajar.'));
        }
    } catch {
        showToast('error', 'Koneksi terputus saat menghapus Modul Ajar.');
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
    image_enabled: aiState.image_enabled,
    image_provider: aiState.image_provider,
    image_model: aiState.image_model,
    cf_account_id: aiState.cf_account_id,
    cf_api_token: '',
    clear_cf_token: false,
    pixabay_api_key: '',
    clear_pixabay_key: false,
    image_daily_limit_per_user: aiState.image_daily_limit_per_user,
});
const showPrimaryKey = ref(false);
const showFallbackKey = ref(false);
const showCfToken = ref(false);
const showPixabayKey = ref(false);
const isSavingSettings = ref(false);
const isTestingAi = ref(false);
const isTestingImageAi = ref(false);
const testResult = ref(null);
const imageTestResult = ref(null);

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
                image_enabled: Boolean(settingsForm.image_enabled),
                image_provider: settingsForm.image_provider || 'cloudflare',
                image_model: settingsForm.image_model || null,
                cf_account_id: settingsForm.cf_account_id || null,
                cf_api_token: settingsForm.cf_api_token || null,
                clear_cf_token: Boolean(settingsForm.clear_cf_token),
                pixabay_api_key: settingsForm.pixabay_api_key || null,
                clear_pixabay_key: Boolean(settingsForm.clear_pixabay_key),
                image_daily_limit_per_user: Number(settingsForm.image_daily_limit_per_user),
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
        aiState.image_enabled = Boolean(settingsForm.image_enabled);
        aiState.image_provider = data?.image_provider || settingsForm.image_provider || 'cloudflare';
        aiState.image_model = settingsForm.image_model;
        aiState.cf_account_id = settingsForm.cf_account_id;
        aiState.image_daily_limit_per_user = Number(settingsForm.image_daily_limit_per_user);
        aiState.remaining_images_today = Math.max(0, aiState.image_daily_limit_per_user - aiState.used_images_today);
        aiState.has_image_key = Boolean(data?.has_image_key);
        aiState.has_cf_key = Boolean(data?.has_cf_key);
        aiState.has_pixabay_key = Boolean(data?.has_pixabay_key);
        aiState.masked_cf_api_token = data?.masked_cf_api_token || '';
        aiState.masked_pixabay_api_key = data?.masked_pixabay_api_key || '';

        settingsForm.api_key = '';
        settingsForm.clear_api_key = false;
        settingsForm.fallback_api_key = '';
        settingsForm.clear_fallback_key = false;
        settingsForm.cf_api_token = '';
        settingsForm.clear_cf_token = false;
        settingsForm.pixabay_api_key = '';
        settingsForm.clear_pixabay_key = false;
        showToast('success', data?.message || 'Pengaturan AI Modul Ajar berhasil disimpan.');
    } catch {
        showToast('error', 'Koneksi terputus saat menyimpan pengaturan AI.');
    } finally {
        isSavingSettings.value = false;
    }
}

async function testImageAiConnection() {
    if (isTestingImageAi.value) return;
    isTestingImageAi.value = true;
    imageTestResult.value = null;

    try {
        const response = await fetch('/pembelajaran/perangkat/rpp/test-image-ai', {
            method: 'POST',
            credentials: 'same-origin',
            headers: getRequestHeaders(),
            body: JSON.stringify({
                image_provider: settingsForm.image_provider || 'cloudflare',
                pixabay_api_key: settingsForm.pixabay_api_key || null,
                cf_account_id: settingsForm.cf_account_id || null,
                cf_api_token: settingsForm.cf_api_token || null,
                image_model: settingsForm.image_model || null,
            }),
        });
        const data = await response.json().catch(() => ({}));
        imageTestResult.value = {
            ok: Boolean(response.ok && data?.ok),
            message: data?.message || 'Tes koneksi layanan gambar selesai.',
        };
    } catch {
        imageTestResult.value = { ok: false, message: 'Gagal menghubungi server untuk uji layanan gambar.' };
    } finally {
        isTestingImageAi.value = false;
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

// Close dropdown on click outside + sticky mobile header check
function handleGlobalClick(e) {
    if (showDownloadMenu.value && !e.target.closest('.modul-download-menu-wrap')) {
        showDownloadMenu.value = false;
    }
}

const mainTitleRef = ref(null);
const isScrolledPastTitle = ref(false);
function checkScroll() {
    if (mainTitleRef.value) {
        isScrolledPastTitle.value = mainTitleRef.value.getBoundingClientRect().bottom < 15;
    }
}
onMounted(() => {
    window.addEventListener('scroll', checkScroll, { passive: true });
    document.addEventListener('click', handleGlobalClick);
});
onUnmounted(() => {
    window.removeEventListener('scroll', checkScroll);
    document.removeEventListener('click', handleGlobalClick);
    stopAiProgressRotation();
});
</script>

<template>
    <div class="flex-1 overflow-y-auto p-4 md:p-margin-desktop bg-white min-h-screen">
        <Head title="Pembelajaran - Susun Modul Ajar" />

        <datalist id="modul-mapel-list">
            <option v-for="m in effectiveMapelSuggestions" :key="m" :value="m" />
        </datalist>

        <datalist id="modul-alokasi-list">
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
            <div class="pt-6 sm:pt-7 md:pt-0 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h1 ref="mainTitleRef" class="text-2xl md:text-[26px] font-extrabold md:font-bold text-slate-900 tracking-tight leading-tight">
                        Pembelajaran
                    </h1>
                    <p class="text-xs sm:text-[13.5px] text-slate-500 mt-1 font-medium">
                        Penyusunan Modul Ajar kurikulum guru, arsip perangkat ajar, dan ekspor dokumen
                        <template v-if="activeAcademicYear">
                            • <strong class="text-slate-700">{{ activeAcademicYear.name }} ({{ activeAcademicYear.semester }})</strong>
                        </template>
                    </p>
                </div>

                <Link
                    href="/pembelajaran/mapel"
                    class="inline-flex items-center justify-center gap-1.5 px-3.5 sm:px-4 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs sm:text-[13px] shadow-xs border border-emerald-950/30 transition-all cursor-pointer active:scale-95 shrink-0"
                >
                    <span class="material-symbols-outlined text-[18px]">library_books</span>
                    <span>Atur Mapel</span>
                </Link>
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
                        <span>Susun Modul Ajar</span>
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
                        <span>Arsip Modul Ajar</span>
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
                        type="button"
                        @click="activeTab = 'pembagian_jp'"
                        :class="[
                            'inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full text-xs sm:text-[13px] transition-all cursor-pointer shrink-0 whitespace-nowrap',
                            activeTab === 'pembagian_jp'
                                ? 'bg-emerald-100 text-emerald-950 font-bold border border-emerald-300 shadow-2xs'
                                : 'text-slate-600 hover:text-slate-900 font-medium border border-transparent',
                        ]"
                    >
                        <span class="material-symbols-outlined text-[16px]">assignment_ind</span>
                        <span>Pembagian JP</span>
                        <span
                            v-if="(pembagianJpData?.assignments || []).length > 0"
                            :class="[
                                'px-2 py-0.5 rounded-full text-[10.5px] leading-none font-bold',
                                activeTab === 'pembagian_jp' ? 'bg-emerald-900 text-yellow-200' : 'bg-slate-200 text-slate-600',
                            ]"
                        >
                            {{ pembagianJpData.assignments.length }}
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

            <!-- TAB PEMBAGIAN JP -->
            <PembagianJpTab
                v-if="activeTab === 'pembagian_jp'"
                :pembagian-jp-data="pembagianJpData"
                :subjects-by-unit="subjectsByUnit"
                @notify="showToast"
            />

            <!-- Warning jika migrasi belum dijalankan -->
            <div v-else-if="!tablesReady" class="p-5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-950 text-sm">
                <p class="font-bold">Tabel Modul Ajar belum tersedia di database.</p>
                <p class="text-xs mt-1 text-amber-800">Jalankan migrasi terlebih dahulu untuk mengaktifkan penyusunan dan arsip Modul Ajar.</p>
            </div>

            <template v-else>
                <!-- ============================================================ -->
                <!-- TAB 1: SUSUN MODUL AJAR (STEP-BY-STEP UX)                   -->
                <!-- ============================================================ -->
                <div v-if="activeTab === 'susun'" class="space-y-5">
                    <!-- Status & Kuota AI Banner -->
                    <div class="w-full rounded-2xl bg-emerald-50/80 border border-emerald-200 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs sm:text-[13px]">
                        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                            <span class="inline-flex items-center gap-1.5 font-extrabold text-emerald-950">
                                <span class="material-symbols-outlined text-[17px] text-emerald-700">psychology</span>
                                <span>Asisten AI Modul Ajar: {{ aiState.is_enabled && aiState.has_api_key ? 'Aktif' : 'Belum Aktif / Mode Manual' }}</span>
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

                    <!-- STEP 1: PILIH CARA PENYUSUNAN (BUAT DENGAN AI / BUAT MANUAL) -->
                    <div v-if="susunStep === 'choose'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <button
                            type="button"
                            @click="openCreateWithAi"
                            class="group text-left bg-white hover:bg-emerald-50/40 rounded-2xl border-2 border-emerald-800/80 hover:border-emerald-800 p-5 sm:p-6 shadow-[0_4px_25px_rgba(0,40,20,0.06)] transition-all cursor-pointer space-y-3"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="w-12 h-12 rounded-2xl bg-emerald-900 text-yellow-200 flex items-center justify-center shrink-0 shadow-xs group-hover:scale-105 transition-transform">
                                    <span class="material-symbols-outlined text-[26px]">auto_awesome</span>
                                </div>
                                <span class="px-2.5 py-1 rounded-full bg-emerald-100 border border-emerald-300 text-[10.5px] font-extrabold text-emerald-950">
                                    Direkomendasikan
                                </span>
                            </div>
                            <div>
                                <h2 class="text-lg font-extrabold text-slate-900">Buat dengan AI</h2>
                                <p class="text-xs sm:text-[13px] text-slate-600 mt-1 leading-relaxed">
                                    Isi parameter singkat (Unit, Kelas, Mapel, Topik, JP), lalu AI menyusun draft Modul Ajar lengkap beserta langkah kegiatan, asesmen, dan LKPD.
                                </p>
                            </div>
                            <div class="inline-flex items-center gap-1 text-xs font-extrabold text-emerald-800 pt-1">
                                <span>Mulai Susun dengan AI</span>
                                <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
                            </div>
                        </button>

                        <button
                            type="button"
                            @click="startManualDraft"
                            class="group text-left bg-white hover:bg-slate-50 rounded-2xl border border-slate-300 hover:border-emerald-700 p-5 sm:p-6 shadow-2xs transition-all cursor-pointer space-y-3"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-800 border border-slate-200 flex items-center justify-center shrink-0 group-hover:bg-emerald-100 group-hover:text-emerald-900 transition-colors">
                                    <span class="material-symbols-outlined text-[26px]">edit_note</span>
                                </div>
                                <span class="px-2.5 py-1 rounded-full bg-slate-100 border border-slate-200 text-[10.5px] font-bold text-slate-700">
                                    Tanpa Kuota AI
                                </span>
                            </div>
                            <div>
                                <h2 class="text-lg font-extrabold text-slate-900">Buat Manual</h2>
                                <p class="text-xs sm:text-[13px] text-slate-600 mt-1 leading-relaxed">
                                    Buka form penyusunan Modul Ajar dari draft kosong untuk ditulis, diedit, disimpan ke arsip, dan diekspor ke Word atau PDF.
                                </p>
                            </div>
                            <div class="inline-flex items-center gap-1 text-xs font-extrabold text-slate-700 group-hover:text-emerald-800 pt-1">
                                <span>Mulai Buat Manual</span>
                                <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
                            </div>
                        </button>
                    </div>

                    <!-- STEP 2A: FORM PARAMETER AI -->
                    <div v-else-if="susunStep === 'ai-params'" class="space-y-4">
                        <div class="bg-white rounded-xl border border-emerald-800 shadow-[0_4px_25px_rgba(0,40,20,0.08)] overflow-hidden">
                            <div class="bg-emerald-800 text-white px-4 sm:px-5 py-3.5 border-b border-emerald-900 flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="material-symbols-outlined text-[20px] text-yellow-200">edit_document</span>
                                    <h2 class="text-xs sm:text-sm font-bold uppercase tracking-wider">Parameter Penyusunan Modul Ajar</h2>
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
                                            v-model="modulForm.unit"
                                            class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                        >
                                            <option v-for="u in unitOptions" :key="u" :value="u">{{ u }}</option>
                                        </select>
                                        <input
                                            v-else
                                            v-model="modulForm.unit"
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
                                            :value="modulForm.classroom_id"
                                            @change="selectClassroom($event.target.value)"
                                            class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                        >
                                            <option v-for="c in classroomsInSelectedUnit" :key="c.id" :value="c.id">
                                                {{ c.name }} ({{ c.fase }})
                                            </option>
                                        </select>
                                        <input
                                            v-else
                                            v-model="modulForm.kelas"
                                            type="text"
                                            placeholder="Contoh: 7A"
                                            class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                        />
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                            Mata Pelajaran <span class="text-rose-500">*</span>
                                        </label>
                                        <select
                                            v-if="unitSubjects.length > 0"
                                            v-model="modulForm.mapel"
                                            class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                        >
                                            <option value="" disabled>-- Pilih Mata Pelajaran --</option>
                                            <option v-for="subj in unitSubjects" :key="subj.id" :value="subj.name">
                                                {{ subj.name }}
                                            </option>
                                        </select>
                                        <input
                                            v-else
                                            v-model="modulForm.mapel"
                                            type="text"
                                            list="modul-mapel-list"
                                            placeholder="Ketik nama mapel..."
                                            class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                        />
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                            Alokasi Waktu <span class="text-rose-500">*</span>
                                        </label>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <div class="inline-flex items-center rounded-xl border border-slate-300 bg-white overflow-hidden h-[42px] shrink-0">
                                                <button
                                                    type="button"
                                                    @click="updateAlokasiFromJp(alokasiJpCount - 1)"
                                                    :disabled="alokasiJpCount <= 1"
                                                    class="w-8 sm:w-9 h-full flex items-center justify-center text-slate-700 hover:bg-slate-100 disabled:opacity-40 disabled:hover:bg-transparent cursor-pointer border-r border-slate-200 transition-colors"
                                                    title="Kurangi JP"
                                                >
                                                    <span class="material-symbols-outlined text-[18px]">remove</span>
                                                </button>
                                                <div class="flex items-center px-2 gap-1">
                                                    <input
                                                        :value="alokasiJpCount"
                                                        @input="updateAlokasiFromJp($event.target.value)"
                                                        type="number"
                                                        min="1"
                                                        max="20"
                                                        class="w-9 text-center text-xs sm:text-sm font-extrabold text-slate-900 focus:outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                                    />
                                                    <span class="text-[11px] font-bold text-slate-500">JP</span>
                                                </div>
                                                <button
                                                    type="button"
                                                    @click="updateAlokasiFromJp(alokasiJpCount + 1)"
                                                    :disabled="alokasiJpCount >= 20"
                                                    class="w-8 sm:w-9 h-full flex items-center justify-center text-slate-700 hover:bg-slate-100 disabled:opacity-40 disabled:hover:bg-transparent cursor-pointer border-l border-slate-200 transition-colors"
                                                    title="Tambah JP"
                                                >
                                                    <span class="material-symbols-outlined text-[18px]">add</span>
                                                </button>
                                            </div>
                                            <span class="text-[11px] sm:text-xs font-bold text-emerald-800 whitespace-nowrap">
                                                ({{ alokasiJpCount }} x {{ effectiveMinutesPerJp }} menit)
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3.5">
                                    <div class="sm:col-span-6">
                                        <div class="flex items-center justify-between gap-2 mb-1.5">
                                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                                                Topik / Materi Pokok <span class="text-rose-500">*</span>
                                            </label>
                                            <button
                                                v-if="availableMaterialsForSelection.length > 0 && useManualTopic"
                                                type="button"
                                                @click="switchToMaterialSelect"
                                                class="text-[10.5px] font-bold text-emerald-700 hover:text-emerald-900 underline cursor-pointer"
                                            >
                                                Pilih dari Materi
                                            </button>
                                        </div>
                                        <select
                                            v-if="availableMaterialsForSelection.length > 0 && !useManualTopic"
                                            :value="selectedMaterialId"
                                            @change="onSelectMaterialOption($event.target.value)"
                                            class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                        >
                                            <option value="" disabled>-- Pilih Bab / Topik Materi --</option>
                                            <option
                                                v-for="mat in availableMaterialsForSelection"
                                                :key="mat.id"
                                                :value="String(mat.id)"
                                            >
                                                Bab {{ mat.chapter_number }}: {{ mat.topic }}
                                            </option>
                                            <option value="__manual__">+ Ketik Topik Manual...</option>
                                        </select>
                                        <input
                                            v-else
                                            v-model="modulForm.topik_materi"
                                            type="text"
                                            placeholder="Contoh: Operasi Hitung Bilangan Bulat / Adab Bertamu"
                                            class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                        />
                                        <p
                                            v-if="selectedSubjectObj && availableMaterialsForSelection.length === 0"
                                            class="mt-1 text-[10.5px] text-amber-700 font-medium"
                                        >
                                            Belum ada materi di popup Materi untuk {{ selectedSubjectObj.name }} Tingkat {{ selectedGradeLevel || '-' }} — isi topik manual atau tambahkan via Atur Mapel → Materi.
                                        </p>
                                    </div>

                                    <div class="sm:col-span-6">
                                        <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                                            <div class="flex items-center gap-2">
                                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                                                    Sub-topik
                                                </label>
                                                <span
                                                    v-if="availableSubtopicsForSelection.length > 0 && !useManualSubtopic"
                                                    class="px-2 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-[10px] font-bold text-emerald-800"
                                                >
                                                    {{ selectedSubtopics.length }}/{{ availableSubtopicsForSelection.length }} dipilih
                                                </span>
                                            </div>
                                            <div v-if="availableSubtopicsForSelection.length > 0" class="flex items-center gap-2.5">
                                                <button
                                                    v-if="!useManualSubtopic && selectedSubtopics.length < availableSubtopicsForSelection.length"
                                                    type="button"
                                                    @click="selectAllSubtopics"
                                                    class="text-[10.5px] font-bold text-emerald-700 hover:text-emerald-900 underline cursor-pointer"
                                                >
                                                    Pilih Semua
                                                </button>
                                                <button
                                                    v-if="!useManualSubtopic"
                                                    type="button"
                                                    @click="switchToManualSubtopic"
                                                    class="text-[10.5px] font-bold text-slate-600 hover:text-slate-900 underline cursor-pointer"
                                                >
                                                    Ketik Manual
                                                </button>
                                                <button
                                                    v-else
                                                    type="button"
                                                    @click="switchToSubtopicPicker"
                                                    class="text-[10.5px] font-bold text-emerald-700 hover:text-emerald-900 underline cursor-pointer"
                                                >
                                                    Pilih dari Daftar
                                                </button>
                                            </div>
                                        </div>
                                        <div
                                            v-if="availableSubtopicsForSelection.length > 0 && !useManualSubtopic"
                                            class="rounded-xl border border-slate-300 bg-white divide-y divide-slate-100 max-h-44 overflow-y-auto"
                                        >
                                            <label
                                                v-for="(sub, subIdx) in availableSubtopicsForSelection"
                                                :key="`subopt-${subIdx}`"
                                                :class="[
                                                    'flex items-start gap-2.5 px-3 py-2 text-xs cursor-pointer transition-colors',
                                                    selectedSubtopics.includes(sub)
                                                        ? 'bg-emerald-50/70 text-emerald-950 font-semibold'
                                                        : 'text-slate-700 hover:bg-slate-50',
                                                ]"
                                            >
                                                <input
                                                    type="checkbox"
                                                    :checked="selectedSubtopics.includes(sub)"
                                                    @change="toggleSubtopicChoice(sub)"
                                                    class="mt-0.5 w-4 h-4 accent-emerald-700 rounded cursor-pointer shrink-0"
                                                />
                                                <span class="font-bold text-emerald-700 shrink-0">{{ subIdx + 1 }}.</span>
                                                <span class="leading-snug">{{ sub }}</span>
                                            </label>
                                        </div>
                                        <textarea
                                            v-else
                                            v-model="modulForm.subtopik"
                                            rows="2"
                                            placeholder="Tulis sub-topik yang dibahas pada pertemuan ini..."
                                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600"
                                        ></textarea>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                            Model Pembelajaran
                                        </label>
                                        <select
                                            v-model="modulForm.model_pembelajaran"
                                            class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                        >
                                            <option v-for="mdl in modelPembelajaranOptions" :key="mdl" :value="mdl">
                                                {{ mdl }}
                                            </option>
                                        </select>
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                            Guru Penyusun
                                        </label>
                                        <input
                                            v-model="modulForm.guru_name"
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
                                        v-model="modulForm.catatan_tambahan"
                                        rows="2"
                                        placeholder="Misal: Integrasikan hadits adab menuntut ilmu, sertakan kegiatan diskusi kelompok berpasangan..."
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600"
                                    ></textarea>
                                </div>

                                <div
                                    v-if="canUseAiImage"
                                    class="flex flex-wrap items-center justify-between gap-3 p-3 rounded-xl bg-indigo-50/70 border border-indigo-200"
                                >
                                    <label class="flex items-start gap-2.5 cursor-pointer">
                                        <input
                                            v-model="includeIllustration"
                                            type="checkbox"
                                            class="mt-0.5 w-4 h-4 accent-indigo-700 rounded cursor-pointer"
                                        />
                                        <div>
                                            <p class="text-xs font-extrabold text-indigo-950">
                                                Sertakan gambar ilustrasi materi otomatis ({{ activeImageProviderShortLabel }})
                                            </p>
                                            <p class="text-[11px] text-indigo-800/80">
                                                Dalam 1 klik, AI merumuskan kata kunci &amp; mengambil/membuat 1 ilustrasi edukasi yang cocok untuk materi atau LKPD.
                                            </p>
                                        </div>
                                    </label>
                                    <span class="px-2.5 py-1 rounded-full bg-white border border-indigo-200 text-[10.5px] font-bold text-indigo-800 shrink-0">
                                        Sisa Gambar Hari Ini: {{ aiState.remaining_images_today }}/{{ aiState.image_daily_limit_per_user }}
                                    </span>
                                </div>

                                <p v-if="generatorError" class="px-3.5 py-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700">
                                    {{ generatorError }}
                                </p>

                                <div class="flex flex-wrap items-center justify-between gap-2.5 pt-1">
                                    <button
                                        type="button"
                                        @click="susunStep = 'choose'"
                                        class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-full bg-white hover:bg-slate-50 border border-slate-300 text-xs font-bold text-slate-700 cursor-pointer"
                                    >
                                        <span class="material-symbols-outlined text-[16px]">arrow_back</span>
                                        <span>Kembali</span>
                                    </button>

                                    <button
                                        type="button"
                                        :disabled="!aiState.is_enabled || !aiState.has_api_key"
                                        @click="generateWithAi"
                                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-emerald-900 hover:bg-emerald-800 disabled:opacity-55 text-xs sm:text-[13px] font-bold text-yellow-200 cursor-pointer transition-colors shadow-xs"
                                    >
                                        <span class="material-symbols-outlined text-[18px]">auto_awesome</span>
                                        <span>Buat dengan AI</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 2B: ANIMASI LOADING AI (FORM PARAMETER HILANG) -->
                    <div
                        v-else-if="susunStep === 'generating'"
                        class="bg-white rounded-2xl border border-emerald-800 shadow-[0_4px_25px_rgba(0,40,20,0.08)] p-8 sm:p-14 text-center space-y-5"
                    >
                        <div class="relative w-20 h-20 mx-auto flex items-center justify-center">
                            <div class="absolute inset-0 rounded-full border-4 border-emerald-100"></div>
                            <div class="absolute inset-0 rounded-full border-4 border-transparent border-t-emerald-800 border-r-emerald-600 animate-spin"></div>
                            <div class="w-12 h-12 rounded-full bg-emerald-900 text-yellow-200 flex items-center justify-center shadow-xs">
                                <span class="material-symbols-outlined text-[24px] animate-pulse">auto_awesome</span>
                            </div>
                        </div>

                        <div class="max-w-lg mx-auto space-y-2">
                            <h2 class="text-base sm:text-lg font-extrabold text-slate-900">AI Sedang Menyusun Modul Ajar</h2>
                            <p class="text-xs sm:text-sm font-bold text-emerald-800 min-h-[24px] transition-all">
                                {{ customAiProgressText || currentAiStageText }}
                            </p>
                            <p class="text-[11.5px] text-slate-500">
                                Mapel <strong>{{ modulForm.mapel }}</strong> • {{ modulForm.kelas }} • {{ modulForm.topik_materi }}
                            </p>
                        </div>
                    </div>

                    <!-- STEP 3: HASIL MODUL AJAR (EDIT MANUAL / PRATINJAU / DOWNLOAD / CETAK / AI LANJUTAN / ULANGI) -->
                    <div v-else-if="susunStep === 'result'" class="space-y-4">
                        <!-- Perintah AI Lanjutan Card (hanya tampil pada mode Buat dengan AI) -->
                        <div
                            v-if="modulForm.generated_by_ai && aiState.is_enabled && aiState.has_api_key"
                            class="bg-emerald-50/70 rounded-2xl border border-emerald-200 p-4 space-y-3"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="material-symbols-outlined text-[19px] text-emerald-800">auto_fix_high</span>
                                    <h3 class="text-xs sm:text-[13px] font-extrabold text-emerald-950 uppercase tracking-wider">
                                        Perintah AI Lanjutan (Tingkatkan / Sempurnakan Modul Ajar)
                                    </h3>
                                </div>
                                <span class="text-[11px] font-semibold text-emerald-800">
                                    {{ isRefining ? (refineStatusText || 'AI sedang memperbarui...') : 'Opsional jika masih ada bagian yang perlu ditingkatkan' }}
                                </span>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="scrollRefineChips(-1)"
                                    class="hidden sm:inline-flex items-center justify-center w-6 h-6 rounded-full bg-white hover:bg-emerald-100 border border-emerald-200 text-emerald-800 shrink-0 cursor-pointer transition-colors"
                                    title="Geser rekomendasi ke kiri"
                                >
                                    <span class="material-symbols-outlined text-[15px] leading-none">chevron_left</span>
                                </button>

                                <div
                                    ref="refineChipsRef"
                                    class="flex-1 flex items-center gap-1.5 overflow-x-auto refine-chips-scroll py-0.5"
                                >
                                    <button
                                        v-for="preset in refinePresets"
                                        :key="preset"
                                        type="button"
                                        @click="refineInstruction = preset"
                                        class="shrink-0 whitespace-nowrap px-2.5 py-1 rounded-full bg-white hover:bg-emerald-100 border border-emerald-200 text-[11px] font-semibold text-emerald-900 cursor-pointer transition-colors"
                                    >
                                        + {{ preset }}
                                    </button>
                                </div>

                                <button
                                    type="button"
                                    @click="scrollRefineChips(1)"
                                    class="hidden sm:inline-flex items-center justify-center w-6 h-6 rounded-full bg-white hover:bg-emerald-100 border border-emerald-200 text-emerald-800 shrink-0 cursor-pointer transition-colors"
                                    title="Geser rekomendasi ke kanan"
                                >
                                    <span class="material-symbols-outlined text-[15px] leading-none">chevron_right</span>
                                </button>
                            </div>

                            <div class="space-y-2">
                                <textarea
                                    v-model="refineInstruction"
                                    rows="3"
                                    :disabled="isRefining"
                                    @keydown.enter.exact.prevent="submitRefineInstruction"
                                    placeholder="Ketik perintah lanjutan ke AI dengan leluasa (misal: Tambahkan 5 soal HOTS di LKPD, perinci langkah diskusi kelompok, atau buatkan ilustrasi organ pernapasan manusia)..."
                                    class="w-full min-h-[82px] px-3.5 py-2.5 rounded-xl border border-emerald-300 bg-white text-xs sm:text-[13px] font-medium text-slate-800 leading-relaxed resize-y focus:outline-none focus:border-emerald-700"
                                ></textarea>

                                <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2">
                                    <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                                        <select
                                            v-model="refineTargetSection"
                                            class="sm:w-56 px-3 py-2 rounded-xl border border-emerald-300 bg-white text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-700"
                                        >
                                            <option v-for="opt in refineTargetOptions" :key="opt.value" :value="opt.value">
                                                {{ opt.label }}
                                            </option>
                                        </select>
                                        <span class="hidden md:inline text-[11px] text-emerald-800/75">
                                            Tekan <kbd class="px-1.5 py-0.5 rounded bg-white border border-emerald-200 font-semibold text-[10px]">Enter</kbd> untuk kirim, <kbd class="px-1.5 py-0.5 rounded bg-white border border-emerald-200 font-semibold text-[10px]">Shift+Enter</kbd> baris baru
                                        </span>
                                    </div>

                                    <button
                                        type="button"
                                        :disabled="isRefining"
                                        @click="submitRefineInstruction"
                                        class="inline-flex items-center justify-center gap-1.5 px-5 py-2.5 rounded-xl bg-emerald-900 hover:bg-emerald-800 disabled:opacity-60 text-xs font-bold text-yellow-200 cursor-pointer shrink-0 transition-colors"
                                    >
                                        <span class="material-symbols-outlined text-[16px]" :class="isRefining ? 'animate-spin' : ''">
                                            {{ isRefining ? 'sync' : 'send' }}
                                        </span>
                                        <span>{{ isRefining ? 'Memproses...' : 'Perbaiki dengan AI' }}</span>
                                    </button>
                                </div>
                            </div>

                            <p v-if="refineError" class="text-xs font-semibold text-rose-700">
                                {{ refineError }}
                            </p>
                        </div>

                        <!-- Result & Editor Container -->
                        <div class="bg-white rounded-xl border border-emerald-800 shadow-[0_4px_25px_rgba(0,40,20,0.08)] overflow-visible">
                            <div class="bg-emerald-800 text-white px-4 sm:px-5 py-3.5 border-b border-emerald-900 rounded-t-[10px] flex flex-wrap items-center justify-between gap-2.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="material-symbols-outlined text-[20px] text-yellow-200">description</span>
                                    <h2 class="text-xs sm:text-sm font-bold uppercase tracking-wider">
                                        {{ previewMode ? 'Hasil Modul Ajar (Pratinjau)' : 'Edit Manual Modul Ajar' }}
                                    </h2>
                                    <span
                                        v-if="modulForm.generated_by_ai"
                                        class="px-2 py-0.5 rounded-full bg-emerald-950 text-yellow-200 text-[10px] font-bold border border-emerald-700"
                                    >
                                        AI ({{ modulForm.ai_provider || 'AI' }})
                                    </span>
                                    <span
                                        v-if="modulForm.id"
                                        class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-950 text-[10px] font-extrabold"
                                    >
                                        Tersimpan di Arsip
                                    </span>
                                </div>

                                <!-- Action Toolbar: Edit Manual, Pratinjau, Simpan Ke Arsip, Download Word/PDF, Cetak, Ulangi -->
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="previewMode = !previewMode"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-emerald-950/70 hover:bg-emerald-950 border border-emerald-700 text-xs font-bold text-white cursor-pointer"
                                    >
                                        <span class="material-symbols-outlined text-[15px]">{{ previewMode ? 'edit' : 'visibility' }}</span>
                                        <span>{{ previewMode ? 'Edit Manual' : 'Pratinjau' }}</span>
                                    </button>

                                    <button
                                        type="button"
                                        :disabled="isSavingPlan"
                                        @click="savePlan"
                                        class="inline-flex items-center gap-1 px-3.5 py-1.5 rounded-lg bg-yellow-300 hover:bg-yellow-200 disabled:opacity-60 text-xs font-extrabold text-emerald-950 cursor-pointer"
                                    >
                                        <span class="material-symbols-outlined text-[15px]">save</span>
                                        <span>{{ isSavingPlan ? 'Menyimpan...' : modulForm.id ? 'Simpan Perubahan' : 'Simpan ke Arsip' }}</span>
                                    </button>

                                    <!-- Dropdown Download Word / PDF -->
                                    <div class="relative modul-download-menu-wrap">
                                        <button
                                            type="button"
                                            :disabled="isDownloadingPdf"
                                            @click.stop="showDownloadMenu = !showDownloadMenu"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-700 text-xs font-bold text-white cursor-pointer"
                                        >
                                            <span class="material-symbols-outlined text-[15px]">download</span>
                                            <span>{{ isDownloadingPdf ? 'Mengunduh PDF...' : 'Download' }}</span>
                                            <span class="material-symbols-outlined text-[15px]">expand_more</span>
                                        </button>

                                        <div
                                            v-if="showDownloadMenu"
                                            class="absolute right-0 mt-1.5 w-44 bg-white rounded-xl border border-slate-200 shadow-xl py-1 z-50 text-slate-800"
                                        >
                                            <button
                                                type="button"
                                                @click="handleExportWord()"
                                                class="w-full px-3.5 py-2 text-left text-xs font-bold hover:bg-sky-50 hover:text-sky-900 flex items-center gap-2 cursor-pointer"
                                            >
                                                <span class="material-symbols-outlined text-[16px] text-sky-600">article</span>
                                                <span>Download Word (.docx)</span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="handleExportPdf()"
                                                class="w-full px-3.5 py-2 text-left text-xs font-bold hover:bg-rose-50 hover:text-rose-900 flex items-center gap-2 cursor-pointer"
                                            >
                                                <span class="material-symbols-outlined text-[16px] text-rose-600">picture_as_pdf</span>
                                                <span>Download PDF (.pdf)</span>
                                            </button>
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        @click="handlePrintModulAjar()"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-xs font-bold text-slate-950 cursor-pointer"
                                    >
                                        <span class="material-symbols-outlined text-[15px]">print</span>
                                        <span>Cetak</span>
                                    </button>

                                    <button
                                        type="button"
                                        @click="showResetConfirmModal = true"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-xs font-bold text-white cursor-pointer"
                                    >
                                        <span class="material-symbols-outlined text-[15px]">restart_alt</span>
                                        <span>Ulangi</span>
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
                                    <p class="text-base font-extrabold mt-0.5">{{ modulForm.unit || 'Satuan Pendidikan' }}</p>
                                    <p class="text-sm font-bold underline mt-1">MODUL AJAR KURIKULUM MERDEKA</p>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs bg-slate-50 p-4 rounded-xl border border-slate-200">
                                    <div><span class="font-bold text-slate-600">Mata Pelajaran:</span> {{ modulForm.mapel || '-' }}</div>
                                    <div><span class="font-bold text-slate-600">Kelas / Fase:</span> {{ modulForm.kelas }} {{ modulForm.fase ? `(${modulForm.fase})` : '' }}</div>
                                    <div><span class="font-bold text-slate-600">Topik / Materi:</span> {{ modulForm.topik_materi || '-' }}</div>
                                    <div><span class="font-bold text-slate-600">Alokasi Waktu:</span> {{ modulForm.alokasi_waktu || '-' }}</div>
                                    <div><span class="font-bold text-slate-600">Model Belajar:</span> {{ modulForm.model_pembelajaran || '-' }}</div>
                                    <div><span class="font-bold text-slate-600">Penyusun:</span> {{ modulForm.guru_name || '-' }}</div>
                                </div>

                                <div
                                    v-for="sec in [
                                        ['Capaian Pembelajaran (CP)', modulForm.capaian_pembelajaran],
                                        ['Tujuan Pembelajaran (TP)', modulForm.tujuan_pembelajaran],
                                        ['Profil Pelajar & Nilai Keislaman', modulForm.profil_pelajar],
                                        ['Pemahaman Bermakna', modulForm.pemahaman_bermakna],
                                        ['Pertanyaan Pemantik', modulForm.pertanyaan_pemantik],
                                        ['Sarana & Prasarana', modulForm.sarana_prasarana],
                                        ['Kegiatan Pendahuluan', modulForm.kegiatan_pendahuluan],
                                        ['Kegiatan Inti', modulForm.kegiatan_inti],
                                        ['Kegiatan Penutup', modulForm.kegiatan_penutup],
                                        ['Asesmen & Penilaian', modulForm.asesmen],
                                        ['LKPD Ringkas', modulForm.lkpd_ringkas],
                                        ['Refleksi Guru', modulForm.refleksi_guru],
                                    ]"
                                    :key="sec[0]"
                                    class="space-y-1.5"
                                >
                                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-emerald-900 bg-emerald-50 border-l-4 border-emerald-700 px-3 py-1.5 rounded-r-lg">
                                        {{ sec[0] }}
                                    </h3>
                                    <div
                                        class="modul-rich-content text-xs sm:text-[13px] text-slate-800 leading-relaxed px-2"
                                        v-html="renderRichSectionHtml(sec[1], { mathMode: 'katex' })"
                                    ></div>
                                </div>
                            </div>

                            <!-- Mode Edit Manual -->
                            <div v-else class="p-4 sm:p-5 space-y-4">
                                <!-- Identitas Modul Ajar (bisa diedit manual juga) -->
                                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                    <div>
                                        <label class="block text-[10.5px] font-bold text-slate-500 uppercase mb-1">Unit</label>
                                        <select
                                            v-if="unitOptions.length > 0"
                                            v-model="modulForm.unit"
                                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                        >
                                            <option v-for="u in unitOptions" :key="`ed-${u}`" :value="u">{{ u }}</option>
                                        </select>
                                        <input
                                            v-else
                                            v-model="modulForm.unit"
                                            type="text"
                                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                        />
                                    </div>
                                    <div>
                                        <label class="block text-[10.5px] font-bold text-slate-500 uppercase mb-1">Kelas</label>
                                        <select
                                            v-if="classroomsInSelectedUnit.length > 0"
                                            :value="modulForm.classroom_id"
                                            @change="selectClassroom($event.target.value)"
                                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                        >
                                            <option v-for="c in classroomsInSelectedUnit" :key="`edc-${c.id}`" :value="c.id">
                                                {{ c.name }} ({{ c.fase }})
                                            </option>
                                        </select>
                                        <input
                                            v-else
                                            v-model="modulForm.kelas"
                                            type="text"
                                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                        />
                                    </div>
                                    <div>
                                        <label class="block text-[10.5px] font-bold text-slate-500 uppercase mb-1">Mata Pelajaran *</label>
                                        <input
                                            v-model="modulForm.mapel"
                                            type="text"
                                            list="modul-mapel-list"
                                            placeholder="Mapel..."
                                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                        />
                                    </div>
                                    <div>
                                        <label class="block text-[10.5px] font-bold text-slate-500 uppercase mb-1">Alokasi Waktu *</label>
                                        <input
                                            v-model="modulForm.alokasi_waktu"
                                            type="text"
                                            list="modul-alokasi-list"
                                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                        />
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="block text-[10.5px] font-bold text-slate-500 uppercase mb-1">Topik / Materi Pokok *</label>
                                        <input
                                            v-model="modulForm.topik_materi"
                                            type="text"
                                            placeholder="Topik pembelajaran..."
                                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                        />
                                    </div>
                                    <div>
                                        <label class="block text-[10.5px] font-bold text-slate-500 uppercase mb-1">Model Pembelajaran</label>
                                        <select
                                            v-model="modulForm.model_pembelajaran"
                                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                        >
                                            <option v-for="mdl in modelPembelajaranOptions" :key="`edm-${mdl}`" :value="mdl">{{ mdl }}</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-[10.5px] font-bold text-slate-500 uppercase mb-1">Penyusun</label>
                                        <input
                                            v-model="modulForm.guru_name"
                                            type="text"
                                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                        />
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div class="md:col-span-2">
                                        <ModulSectionEditor
                                            v-model="modulForm.capaian_pembelajaran"
                                            label="Capaian Pembelajaran (CP)"
                                            :rows="3"
                                            :has-pixabay-key="aiState.has_pixabay_key"
                                            :image-provider="aiState.image_provider"
                                            :default-query="modulForm.topik_materi || modulForm.mapel"
                                            :request-headers="getRequestHeaders()"
                                            @image-usage-updated="handleImageUsageUpdated"
                                        />
                                    </div>

                                    <div class="md:col-span-2">
                                        <ModulSectionEditor
                                            v-model="modulForm.tujuan_pembelajaran"
                                            label="Tujuan Pembelajaran (TP)"
                                            :required="true"
                                            :rows="3"
                                            :has-pixabay-key="aiState.has_pixabay_key"
                                            :image-provider="aiState.image_provider"
                                            :default-query="modulForm.topik_materi || modulForm.mapel"
                                            :request-headers="getRequestHeaders()"
                                            @image-usage-updated="handleImageUsageUpdated"
                                        />
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                            Profil Pelajar & Nilai Keislaman
                                        </label>
                                        <input
                                            v-model="modulForm.profil_pelajar"
                                            type="text"
                                            class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 focus:outline-none focus:border-emerald-600"
                                        />
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                            Sarana & Prasarana
                                        </label>
                                        <input
                                            v-model="modulForm.sarana_prasarana"
                                            type="text"
                                            class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-[13px] text-slate-800 focus:outline-none focus:border-emerald-600"
                                        />
                                    </div>

                                    <div>
                                        <ModulSectionEditor
                                            v-model="modulForm.pemahaman_bermakna"
                                            label="Pemahaman Bermakna"
                                            :rows="2"
                                            :can-ai-image="canUseAiImage"
                                            :has-pixabay-key="aiState.has_pixabay_key"
                                            :image-provider="aiState.image_provider"
                                            :default-query="modulForm.topik_materi || modulForm.mapel"
                                            :request-headers="getRequestHeaders()"
                                            @image-usage-updated="handleImageUsageUpdated"
                                        />
                                    </div>

                                    <div>
                                        <ModulSectionEditor
                                            v-model="modulForm.pertanyaan_pemantik"
                                            label="Pertanyaan Pemantik"
                                            :rows="2"
                                            :has-pixabay-key="aiState.has_pixabay_key"
                                            :image-provider="aiState.image_provider"
                                            :default-query="modulForm.topik_materi || modulForm.mapel"
                                            :request-headers="getRequestHeaders()"
                                            @image-usage-updated="handleImageUsageUpdated"
                                        />
                                    </div>
                                </div>

                                <div class="space-y-4 pt-2 border-t border-slate-100">
                                    <ModulSectionEditor
                                        v-model="modulForm.kegiatan_pendahuluan"
                                        label="Kegiatan Pendahuluan"
                                        :required="true"
                                        :rows="3"
                                        :can-ai-image="canUseAiImage"
                                        :has-pixabay-key="aiState.has_pixabay_key"
                                        :image-provider="aiState.image_provider"
                                        :default-query="modulForm.topik_materi || modulForm.mapel"
                                        :request-headers="getRequestHeaders()"
                                        @image-usage-updated="handleImageUsageUpdated"
                                    />

                                    <ModulSectionEditor
                                        v-model="modulForm.kegiatan_inti"
                                        label="Kegiatan Inti"
                                        :required="true"
                                        :rows="6"
                                        :can-ai-image="canUseAiImage"
                                        :has-pixabay-key="aiState.has_pixabay_key"
                                        :image-provider="aiState.image_provider"
                                        :default-query="modulForm.topik_materi || modulForm.mapel"
                                        :request-headers="getRequestHeaders()"
                                        @image-usage-updated="handleImageUsageUpdated"
                                    />

                                    <ModulSectionEditor
                                        v-model="modulForm.kegiatan_penutup"
                                        label="Kegiatan Penutup"
                                        :required="true"
                                        :rows="3"
                                        :can-ai-image="canUseAiImage"
                                        :has-pixabay-key="aiState.has_pixabay_key"
                                        :image-provider="aiState.image_provider"
                                        :default-query="modulForm.topik_materi || modulForm.mapel"
                                        :request-headers="getRequestHeaders()"
                                        @image-usage-updated="handleImageUsageUpdated"
                                    />
                                </div>

                                <div class="space-y-4 pt-2 border-t border-slate-100">
                                    <ModulSectionEditor
                                        v-model="modulForm.asesmen"
                                        label="Asesmen & Rubrik"
                                        :required="true"
                                        :rows="4"
                                        :can-ai-image="canUseAiImage"
                                        :has-pixabay-key="aiState.has_pixabay_key"
                                        :image-provider="aiState.image_provider"
                                        :default-query="modulForm.topik_materi || modulForm.mapel"
                                        :request-headers="getRequestHeaders()"
                                        @image-usage-updated="handleImageUsageUpdated"
                                    />

                                    <ModulSectionEditor
                                        v-model="modulForm.lkpd_ringkas"
                                        label="LKPD Ringkas (Siap Pakai)"
                                        :rows="4"
                                        :can-ai-image="canUseAiImage"
                                        :has-pixabay-key="aiState.has_pixabay_key"
                                        :image-provider="aiState.image_provider"
                                        :default-query="modulForm.topik_materi || modulForm.mapel"
                                        :request-headers="getRequestHeaders()"
                                        @image-usage-updated="handleImageUsageUpdated"
                                    />

                                    <ModulSectionEditor
                                        v-model="modulForm.refleksi_guru"
                                        label="Refleksi Guru"
                                        :rows="2"
                                        :has-pixabay-key="aiState.has_pixabay_key"
                                        :image-provider="aiState.image_provider"
                                        :default-query="modulForm.topik_materi || modulForm.mapel"
                                        :request-headers="getRequestHeaders()"
                                        @image-usage-updated="handleImageUsageUpdated"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ============================================================ -->
                <!-- TAB 2: ARSIP MODUL AJAR                                      -->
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
                        <p class="text-sm font-bold text-slate-700 mt-2">Belum ada arsip Modul Ajar tersimpan.</p>
                        <p class="text-xs text-slate-500 mt-1">Susun Modul Ajar di tab Susun Modul Ajar lalu klik Simpan ke Arsip.</p>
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
                                            <th class="py-3.5 px-3 w-56 text-center">Aksi</th>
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
                                                        class="px-2 py-1.5 rounded-lg bg-sky-50 hover:bg-sky-100 border border-sky-200 text-sky-800 text-[11px] font-bold cursor-pointer"
                                                        title="Unduh Word"
                                                    >
                                                        Word
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click="handleExportPdf(plan)"
                                                        class="px-2 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 border border-amber-200 text-amber-900 text-[11px] font-bold cursor-pointer"
                                                        title="Unduh PDF"
                                                    >
                                                        PDF
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click="loadPlanIntoEditor(plan, true)"
                                                        class="p-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 cursor-pointer"
                                                        title="Duplikat Modul Ajar"
                                                    >
                                                        <span class="material-symbols-outlined text-[16px]">content_copy</span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click="deleteTarget = plan"
                                                        class="p-1.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white border border-rose-200 cursor-pointer transition-colors"
                                                        title="Hapus Modul Ajar"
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
                                class="rounded-2xl border-[1.5px] border-slate-300/85 bg-white p-4 shadow-xs space-y-2.5"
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
                                        @click="handleExportPdf(plan)"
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
                                    <p class="text-xs sm:text-sm font-extrabold text-slate-900">Aktifkan Fitur AI Susun Modul Ajar</p>
                                    <p class="text-[11.5px] text-slate-500">Jika dimatikan, fitur AI dinonaktifkan namun mode Buat Manual &amp; Arsip tetap berjalan.</p>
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
                                    <p class="text-[11px] text-slate-500 mt-1">Jumlah maksimal generate &amp; perintah AI lanjutan per akun guru per hari.</p>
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

                            <!-- Pengaturan Ilustrasi & Pencarian Gambar Otomatis -->
                            <div class="pt-4 border-t border-slate-200 space-y-4">
                                <div class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-xl bg-indigo-50/70 border border-indigo-200">
                                    <div>
                                        <p class="text-xs sm:text-sm font-extrabold text-indigo-950">
                                            Aktifkan Ilustrasi Gambar Otomatis (1-Klik Modul Ajar)
                                        </p>
                                        <p class="text-[11.5px] text-indigo-800/80">
                                            Pilih sumber ilustrasi 1-klik: <strong>Pixabay</strong> (ilustrasi/foto bersih), <strong>Wikimedia Commons</strong> (100% gratis tanpa API key), atau <strong>Cloudflare Workers AI</strong>.
                                        </p>
                                    </div>
                                    <input
                                        v-model="settingsForm.image_enabled"
                                        type="checkbox"
                                        class="w-5 h-5 accent-indigo-700 cursor-pointer"
                                    />
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div class="md:col-span-2">
                                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                            Penyedia Gambar Otomatis (1-Klik)
                                        </label>
                                        <select
                                            v-model="settingsForm.image_provider"
                                            @change="imageTestResult = null"
                                            class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-800"
                                        >
                                            <option v-for="(info, key) in imageProvidersCatalog" :key="key" :value="key">
                                                {{ info.label }}
                                            </option>
                                        </select>
                                        <p class="text-[11px] text-slate-500 mt-1">
                                            {{ imageProvidersCatalog[settingsForm.image_provider]?.note }}
                                        </p>
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                            Batas Gambar / Guru / Hari
                                        </label>
                                        <input
                                            v-model="settingsForm.image_daily_limit_per_user"
                                            type="number"
                                            min="1"
                                            max="200"
                                            class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-800"
                                        />
                                        <p class="text-[11px] text-slate-500 mt-1">
                                            Terpakai hari ini (sekolah): <strong>{{ aiState.school_images_today }}</strong> gambar • Teks AI: <strong>{{ aiState.school_requests_today }}</strong>x.
                                        </p>
                                    </div>
                                </div>

                                <!-- Konfigurasi Pixabay -->
                                <div
                                    v-if="settingsForm.image_provider === 'pixabay'"
                                    class="p-4 rounded-xl bg-emerald-50/60 border border-emerald-200 space-y-3"
                                >
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider">
                                            Pixabay API Key
                                        </label>
                                        <span v-if="aiState.masked_pixabay_api_key" class="text-[11px] font-bold text-emerald-700">
                                            Tersimpan: {{ aiState.masked_pixabay_api_key }}
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <input
                                            v-model="settingsForm.pixabay_api_key"
                                            :type="showPixabayKey ? 'text' : 'password'"
                                            :placeholder="aiState.masked_pixabay_api_key ? 'Biarkan kosong jika tidak ingin mengganti Pixabay API Key' : 'Tempel Pixabay API Key dari pixabay.com/api/docs/...'"
                                            class="flex-1 px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-mono text-slate-800"
                                        />
                                        <button
                                            type="button"
                                            @click="showPixabayKey = !showPixabayKey"
                                            class="px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 cursor-pointer"
                                        >
                                            {{ showPixabayKey ? 'Sembunyikan' : 'Lihat' }}
                                        </button>
                                    </div>
                                    <p class="text-[11px] text-emerald-900/80 leading-relaxed">
                                        Daftar/login gratis di <a href="https://pixabay.com/api/docs/" target="_blank" rel="noopener noreferrer" class="underline font-bold">pixabay.com/api/docs/</a>, gulir ke bagian <strong>Parameters → key</strong>, salin API Key lalu tempel di atas. Otomatis fallback ke Wikimedia Commons jika tidak ditemukan.
                                    </p>
                                    <label v-if="aiState.masked_pixabay_api_key" class="inline-flex items-center gap-1.5 text-xs text-rose-700 font-semibold cursor-pointer">
                                        <input v-model="settingsForm.clear_pixabay_key" type="checkbox" class="accent-rose-600" />
                                        <span>Hapus Pixabay API Key tersimpan</span>
                                    </label>
                                </div>

                                <!-- Info Wikimedia Commons -->
                                <div
                                    v-else-if="settingsForm.image_provider === 'wikimedia'"
                                    class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-200 text-xs text-emerald-950 space-y-1"
                                >
                                    <p class="font-extrabold">Wikimedia Commons Siap Dipakai (Tanpa API Key)</p>
                                    <p class="text-[11.5px] leading-relaxed">
                                        Tidak memerlukan API Key maupun kuota berbayar. Sistem langsung mengambil diagram ilmiah, anatomi, peta, dan foto edukasi terbuka lalu menyimpannya lokal.
                                    </p>
                                </div>

                                <!-- Konfigurasi Cloudflare Workers AI -->
                                <div v-else class="space-y-4">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                                Model Gambar Cloudflare
                                            </label>
                                            <select
                                                v-model="settingsForm.image_model"
                                                class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                            >
                                                <option v-for="(info, key) in imageModelsCatalog" :key="key" :value="key">
                                                    {{ info.label }}
                                                </option>
                                            </select>
                                            <p class="text-[11px] text-slate-500 mt-1">{{ imageModelsCatalog[settingsForm.image_model]?.note }}</p>
                                        </div>

                                        <div>
                                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                                Cloudflare Account ID
                                            </label>
                                            <input
                                                v-model="settingsForm.cf_account_id"
                                                type="text"
                                                placeholder="Tempel 32 karakter Account ID..."
                                                class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs font-mono text-slate-800"
                                            />
                                        </div>
                                    </div>

                                    <div>
                                        <div class="flex items-center justify-between gap-2 mb-1.5">
                                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                                                Cloudflare API Token (Workers AI)
                                            </label>
                                            <span v-if="aiState.masked_cf_api_token" class="text-[11px] font-bold text-indigo-700">
                                                Tersimpan: {{ aiState.masked_cf_api_token }}
                                            </span>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <input
                                                v-model="settingsForm.cf_api_token"
                                                :type="showCfToken ? 'text' : 'password'"
                                                :placeholder="aiState.masked_cf_api_token ? 'Biarkan kosong jika tidak ingin mengganti token' : 'Tempel Cloudflare API Token di sini...'"
                                                class="flex-1 px-3 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-mono text-slate-800"
                                            />
                                            <button
                                                type="button"
                                                @click="showCfToken = !showCfToken"
                                                class="px-3 py-2.5 rounded-xl border border-slate-300 bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer"
                                            >
                                                {{ showCfToken ? 'Sembunyikan' : 'Lihat' }}
                                            </button>
                                        </div>
                                        <label v-if="aiState.masked_cf_api_token" class="inline-flex items-center gap-1.5 mt-2 text-xs text-rose-700 font-semibold cursor-pointer">
                                            <input v-model="settingsForm.clear_cf_token" type="checkbox" class="accent-rose-600" />
                                            <span>Hapus Cloudflare API Token tersimpan</span>
                                        </label>
                                    </div>
                                </div>

                                <div
                                    v-if="imageTestResult"
                                    :class="[
                                        'p-3 rounded-xl border text-xs font-semibold',
                                        imageTestResult.ok
                                            ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
                                            : 'bg-rose-50 border-rose-200 text-rose-800',
                                    ]"
                                >
                                    {{ imageTestResult.message }}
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
                                    <span>{{ isTestingAi ? 'Menguji Koneksi...' : 'Tes Koneksi AI Teks' }}</span>
                                </button>

                                <button
                                    type="button"
                                    :disabled="isTestingImageAi"
                                    @click="testImageAiConnection"
                                    class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-full bg-indigo-50 hover:bg-indigo-100 border border-indigo-300 text-xs font-bold text-indigo-900 cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[17px]">image</span>
                                    <span>{{ isTestingImageAi ? 'Menguji Koneksi...' : (settingsForm.image_provider === 'pixabay' ? 'Tes Koneksi Pixabay' : (settingsForm.image_provider === 'wikimedia' ? 'Tes Koneksi Wikimedia' : 'Tes Koneksi Gambar Cloudflare')) }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <!-- Confirm Reset (Ulangi) Modal -->
        <Teleport to="body">
            <div
                v-if="showResetConfirmModal"
                class="fixed inset-0 z-[105] flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
                @click.self="showResetConfirmModal = false"
            >
                <div class="w-full max-w-sm bg-white rounded-3xl p-5 shadow-2xl border border-slate-200 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[22px]">restart_alt</span>
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900">Ulangi Penyusunan Modul Ajar?</h3>
                            <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                                Perubahan yang belum disimpan ke arsip akan direset. Anda akan kembali ke halaman pilihan <strong>Buat dengan AI</strong> atau <strong>Buat Manual</strong>.
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="showResetConfirmModal = false"
                            class="px-4 py-2 rounded-full border border-slate-300 text-xs font-bold text-slate-700 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="executeResetToChooser"
                            class="px-4 py-2 rounded-full bg-amber-600 hover:bg-amber-700 text-xs font-bold text-white cursor-pointer"
                        >
                            Ya, Ulangi
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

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
                            <h3 class="text-sm font-extrabold text-slate-900">Hapus Arsip Modul Ajar?</h3>
                            <p class="text-xs text-slate-600 mt-1">
                                Modul Ajar <strong>{{ deleteTarget.mapel }}</strong> ({{ deleteTarget.topik_materi }}) akan dihapus permanen.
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

<style>
.modul-rich-content .modul-line {
    margin: 2px 0;
}
.modul-rich-content .modul-spacer {
    height: 6px;
}
.modul-rich-content .modul-subheading {
    font-weight: 700;
    color: #064e3b;
    margin: 8px 0 4px;
}
.modul-rich-content .modul-list {
    list-style: disc;
    padding-left: 1.25rem;
    margin: 4px 0 6px;
}
.modul-rich-content .modul-list li {
    margin: 2px 0;
}
.modul-rich-content .modul-inline-code {
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    background: #f1f5f9;
    padding: 1px 4px;
    border-radius: 4px;
    font-size: 0.9em;
}
.modul-rich-content .modul-math-block {
    overflow-x: auto;
    padding: 4px 0;
}
.modul-rich-content .modul-table-wrap {
    overflow-x: auto;
    margin: 8px 0;
}
.modul-rich-content table.modul-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    background: #ffffff;
}
.modul-rich-content table.modul-table th,
.modul-rich-content table.modul-table td {
    border: 1px solid #cbd5e1;
    padding: 6px 9px;
    vertical-align: top;
    line-height: 1.45;
}
.modul-rich-content table.modul-table thead th {
    background-color: #ecfdf5;
    color: #064e3b;
    font-weight: 700;
}
.modul-rich-content table.modul-table tbody tr:nth-child(even) {
    background-color: #f8fafc;
}
.modul-rich-content .modul-image-block {
    margin: 10px auto;
    text-align: center;
}
.modul-rich-content .modul-image {
    display: inline-block;
    max-width: min(100%, 460px);
    max-height: 290px;
    object-fit: contain;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    background: #ffffff;
}
.modul-rich-content .modul-image-caption {
    margin-top: 4px;
    font-size: 11px;
    font-style: italic;
    color: #475569;
}
.refine-chips-scroll {
    scrollbar-width: none;
    -ms-overflow-style: none;
}
.refine-chips-scroll::-webkit-scrollbar {
    display: none;
}
</style>

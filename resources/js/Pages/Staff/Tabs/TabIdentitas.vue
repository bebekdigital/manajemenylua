<script setup>
import { computed, inject, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import {
    EMPLOYEE_SKILL_GROUPS,
    hitungUsia,
    parseEmployeeSkills,
    serializeEmployeeSkills,
} from '../staffHelpers';

const props = defineProps({
    employee: {
        type: Object,
        required: true,
    },
    form: {
        type: Object,
        required: true,
    },
    isEditing: {
        type: Boolean,
        default: false,
    },
    canEdit: {
        type: Boolean,
        default: false,
    },
    canViewKepegawaian: {
        type: Boolean,
        default: false,
    },
    canUpdateKepegawaian: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['startEdit', 'cancelEdit', 'saveChanges']);

const showToast = inject('showToast', null);
const localErrors = ref({});

const requiredFields = [
    { key: 'nama', label: 'Nama Lengkap', id: 'field-nama' },
    { key: 'nik', label: 'NIK (Nomor Induk Kependudukan)', id: 'field-nik' },
    { key: 'jk', label: 'Jenis Kelamin', id: 'field-jk' },
    { key: 'no_wa', label: 'Nomor WhatsApp', id: 'field-no_wa' },
    { key: 'tempat_lahir', label: 'Tempat Lahir', id: 'field-tempat_lahir' },
    { key: 'tanggal_lahir', label: 'Tanggal Lahir', id: 'field-tanggal_lahir' },
    { key: 'email', label: 'Email', id: 'field-email' },
    { key: 'kepemilikan_bpjs', label: 'Kepemilikan BPJS', id: 'field-kepemilikan_bpjs' },
    { key: 'penanggung_bpjs', label: 'Penanggung BPJS', id: 'field-penanggung_bpjs' },
];

function hasError(key) {
    return Boolean(localErrors.value[key] || props.form.errors?.[key]);
}

function getError(key) {
    return localErrors.value[key] || props.form.errors?.[key];
}

function clearFieldError(key) {
    if (localErrors.value[key]) {
        delete localErrors.value[key];
    }
    if (props.form.errors?.[key]) {
        props.form.clearErrors(key);
    }
}

function scrollToField(id) {
    nextTick(() => {
        const el = document.getElementById(id);
        if (el) {
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            setTimeout(() => {
                try {
                    el.focus({ preventScroll: true });
                } catch {
                    el.focus();
                }
            }, 180);
        }
    });
}

function onKepemilikanBpjsChange() {
    clearFieldError('kepemilikan_bpjs');
    if (props.form.kepemilikan_bpjs === 'Tidak') {
        if (!props.form.penanggung_bpjs || props.form.penanggung_bpjs === '') {
            props.form.penanggung_bpjs = 'Tidak Ada';
            clearFieldError('penanggung_bpjs');
        }
    } else if (props.form.kepemilikan_bpjs === 'Ya') {
        if (props.form.penanggung_bpjs === 'Tidak Ada') {
            props.form.penanggung_bpjs = '';
        }
    }
}

function validateAndSave() {
    localErrors.value = {};
    const errors = {};
    let firstInvalidField = null;

    for (const item of requiredFields) {
        const val = props.form[item.key];
        const trimmed = typeof val === 'string' ? val.trim() : val;
        if (trimmed === null || trimmed === undefined || trimmed === '') {
            errors[item.key] = `${item.label} wajib diisi.`;
            if (!firstInvalidField) {
                firstInvalidField = item;
            }
        }
    }

    // Validasi format email jika terisi
    if (!errors.email && props.form.email) {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailRegex.test(String(props.form.email).trim())) {
            errors.email = 'Format email tidak valid.';
            if (!firstInvalidField) {
                firstInvalidField = requiredFields.find((f) => f.key === 'email');
            }
        }
    }

    if (Object.keys(errors).length > 0) {
        localErrors.value = errors;
        if (showToast) {
            showToast('error', `Terdapat ${Object.keys(errors).length} kolom wajib yang belum diisi atau belum valid.`, 'Data Belum Lengkap');
        }
        if (firstInvalidField) {
            scrollToField(firstInvalidField.id);
        }
        return;
    }

    emit('saveChanges');
}

function handleCancel() {
    localErrors.value = {};
    skillDropdownOpen.value = false;
    skillSearchQuery.value = '';
    emit('cancelEdit');
}

// ============================================================
// Multi-select Skill / Keahlian Operasional + Rincian Inline
// ============================================================
const selectedSkills = ref([]);
const skillDropdownOpen = ref(false);
const skillSearchQuery = ref('');
const skillDropdownRef = ref(null);
let skillUidCounter = 0;

const parsedViewSkills = computed(() => parseEmployeeSkills(props.employee?.skill));

const filteredSkillGroups = computed(() => {
    const q = skillSearchQuery.value.trim().toLowerCase();
    if (!q) return EMPLOYEE_SKILL_GROUPS;

    return EMPLOYEE_SKILL_GROUPS
        .map((grp) => {
            const groupMatches = grp.group.toLowerCase().includes(q);
            const items = groupMatches
                ? grp.items
                : grp.items.filter((item) => item.toLowerCase().includes(q));
            return { group: grp.group, items };
        })
        .filter((grp) => grp.items.length > 0);
});

function isSkillSelected(itemName) {
    return selectedSkills.value.some((s) => s.name === itemName);
}

function syncFormSkill() {
    props.form.skill = serializeEmployeeSkills(selectedSkills.value);
    clearFieldError('skill');
}

function togglePresetSkill(itemName, groupName) {
    if (itemName === 'Lainnya') {
        const existingIdx = selectedSkills.value.findIndex((s) => s.name === 'Lainnya');
        if (existingIdx !== -1) {
            selectedSkills.value.splice(existingIdx, 1);
        } else {
            addLainnyaSkill();
            return;
        }
        syncFormSkill();
        return;
    }

    const idx = selectedSkills.value.findIndex((s) => s.name === itemName);
    if (idx !== -1) {
        selectedSkills.value.splice(idx, 1);
    } else {
        skillUidCounter += 1;
        selectedSkills.value.push({
            uid: `sk-${skillUidCounter}`,
            name: itemName,
            group: groupName,
            detail: '',
        });
    }
    syncFormSkill();
}

function addLainnyaSkill() {
    skillUidCounter += 1;
    selectedSkills.value.push({
        uid: `sk-${skillUidCounter}`,
        name: 'Lainnya',
        group: 'Lainnya',
        detail: '',
    });
    syncFormSkill();
}

function removeSelectedSkill(index) {
    selectedSkills.value.splice(index, 1);
    syncFormSkill();
}

function handleSkillOutsideClick(event) {
    if (!skillDropdownOpen.value) return;
    if (event?.target?.closest?.('.mobile-skill-sheet')) return;
    if (skillDropdownRef.value && !skillDropdownRef.value.contains(event.target)) {
        skillDropdownOpen.value = false;
    }
}

onMounted(() => {
    document.addEventListener('click', handleSkillOutsideClick);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleSkillOutsideClick);
});

watch(
    () => props.isEditing,
    (val) => {
        if (val) {
            selectedSkills.value = parseEmployeeSkills(props.form.skill);
        } else {
            localErrors.value = {};
            skillDropdownOpen.value = false;
            skillSearchQuery.value = '';
        }
    },
    { immediate: true }
);

watch(
    () => props.form.skill,
    (nextSkill) => {
        if (!props.isEditing) return;
        if (serializeEmployeeSkills(selectedSkills.value) !== String(nextSkill ?? '').trim()) {
            selectedSkills.value = parseEmployeeSkills(nextSkill);
        }
    }
);

watch(
    () => props.form.errors,
    (newErrors) => {
        if (newErrors && Object.keys(newErrors).length > 0 && props.isEditing) {
            const firstErrorKey = Object.keys(newErrors)[0];
            const field = requiredFields.find((f) => f.key === firstErrorKey);
            if (field) {
                scrollToField(field.id);
            }
        }
    },
    { deep: true }
);
</script>

<template>
    <div class="space-y-4">
        <!-- Section Header Identitas Pegawai -->
        <div class="flex items-center justify-between pb-3 mb-2 border-b border-slate-100">
            <div class="flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-600 inline-block"></span>
                <h4 class="text-xs sm:text-sm font-bold text-slate-900 uppercase tracking-wider">
                    Data Identitas Pegawai
                </h4>
            </div>

            <!-- Tombol Edit di Pojok Kanan Atas Section -->
            <div v-if="canEdit" class="flex items-center gap-2">
                <!-- Saat View Mode: Tombol Edit Data -->
                <button
                    v-if="!isEditing"
                    type="button"
                    @click="$emit('startEdit')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 sm:px-3.5 sm:py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs sm:text-sm shadow-xs border border-emerald-950/30 transition-all cursor-pointer active:scale-95"
                    title="Edit data identitas pegawai"
                >
                    <span class="material-symbols-outlined text-[16px] sm:text-[18px]">edit_note</span>
                    <span>Edit Data</span>
                </button>

                <!-- Saat Edit Mode: Tombol Batal & Simpan di Header Section -->
                <template v-else>
                    <button
                        type="button"
                        @click="handleCancel"
                        class="px-3 py-1.5 sm:px-4 sm:py-2 rounded-xl text-xs sm:text-sm font-semibold text-slate-700 hover:text-slate-900 hover:bg-slate-100 border border-slate-300 transition-all cursor-pointer shadow-2xs"
                        :disabled="form.processing"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="validateAndSave"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 sm:px-4 sm:py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs sm:text-sm shadow-xs border border-emerald-950/30 active:scale-95 cursor-pointer disabled:opacity-60 transition-all"
                        :disabled="form.processing"
                    >
                        <span v-if="form.processing" class="material-symbols-outlined text-[16px] animate-spin">sync</span>
                        <span v-else class="material-symbols-outlined text-[16px]">save</span>
                        <span>Simpan</span>
                    </button>
                </template>
            </div>
        </div>

        <!-- VIEW MODE -->
        <div v-if="!isEditing" class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4">
            <div>
                <label class="text-[11px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">Nama Lengkap</label>
                <p class="text-sm sm:text-base font-semibold text-slate-900 mt-1">{{ employee.nama }}</p>
            </div>
            <div v-if="canViewKepegawaian">
                <label class="text-[11px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">NIPY</label>
                <p class="text-sm sm:text-base font-semibold text-slate-900 mt-1 font-mono">{{ employee.nipy || '-' }}</p>
            </div>
            <div>
                <label class="text-[11px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">Gelar Depan</label>
                <p class="text-sm sm:text-base font-semibold text-slate-900 mt-1">{{ employee.gelar_depan || '-' }}</p>
            </div>
            <div>
                <label class="text-[11px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">Gelar Belakang</label>
                <p class="text-sm sm:text-base font-semibold text-slate-900 mt-1">{{ employee.gelar_belakang || '-' }}</p>
            </div>
            <div>
                <label class="text-[11px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">Jenis Kelamin</label>
                <p class="text-sm sm:text-base font-semibold text-slate-900 mt-1">
                    {{ employee.jk === 'L' ? 'Laki-laki' : employee.jk === 'P' ? 'Perempuan' : '-' }}
                </p>
            </div>
            <div>
                <label class="text-[11px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">Tempat, Tanggal Lahir</label>
                <p class="text-sm sm:text-base font-semibold text-slate-900 mt-1">{{ employee.ttl || '-' }}</p>
            </div>
            <div>
                <label class="text-[11px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">Usia</label>
                <p class="text-sm sm:text-base font-semibold text-slate-900 mt-1">
                    <span v-if="hitungUsia(employee.tanggal_lahir, employee.ttl) !== '-'" class="inline-flex items-center gap-1.5 text-emerald-800 font-bold">
                        <span class="material-symbols-outlined text-[18px]">cake</span>
                        <span>{{ hitungUsia(employee.tanggal_lahir, employee.ttl) }}</span>
                    </span>
                    <span v-else class="text-slate-400">-</span>
                </p>
            </div>
            <div>
                <label class="text-[11px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">NIK</label>
                <p class="text-sm sm:text-base font-semibold text-slate-900 mt-1 font-mono">{{ employee.nik || '-' }}</p>
            </div>
            <div>
                <label class="text-[11px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">No. WhatsApp</label>
                <p class="text-sm sm:text-base font-semibold text-slate-900 mt-1">{{ employee.no_wa || '-' }}</p>
            </div>
            <div>
                <label class="text-[11px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">Email</label>
                <p class="text-sm sm:text-base font-semibold text-slate-900 mt-1">{{ employee.email || '-' }}</p>
            </div>
            <div>
                <label class="text-[11px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">Kepemilikan BPJS</label>
                <p class="text-sm sm:text-base font-semibold text-slate-900 mt-1">{{ employee.kepemilikan_bpjs || '-' }}</p>
            </div>
            <div>
                <label class="text-[11px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">Penanggung BPJS</label>
                <p class="text-sm sm:text-base font-semibold text-slate-900 mt-1">{{ employee.penanggung_bpjs || '-' }}</p>
            </div>
            <div class="md:col-span-2">
                <label class="text-[11px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">Skill / Keahlian</label>
                <div v-if="parsedViewSkills.length > 0" class="flex flex-wrap gap-2 mt-1.5">
                    <div
                        v-for="(item, idx) in parsedViewSkills"
                        :key="`vs-${idx}-${item.name}`"
                        class="inline-flex flex-wrap items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200/80 text-xs sm:text-[13px] text-emerald-950"
                    >
                        <span class="font-bold">{{ item.name }}</span>
                        <span v-if="item.detail" class="text-slate-400">•</span>
                        <span v-if="item.detail" class="font-medium text-slate-700">{{ item.detail }}</span>
                    </div>
                </div>
                <p v-else class="text-sm sm:text-base font-semibold text-slate-900 mt-1">-</p>
            </div>
        </div>

        <!-- EDIT MODE -->
        <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <!-- Gelar Depan -->
            <div>
                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1.5">
                    Gelar Depan
                </label>
                <input
                    v-model="form.gelar_depan"
                    type="text"
                    placeholder="Contoh: Dr., Ir., Ust."
                    class="w-full px-3.5 py-2 sm:py-2.5 bg-white border border-outline-variant/60 rounded-xl text-xs sm:text-sm text-on-surface placeholder:text-outline focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all"
                    :class="{ 'border-error': form.errors.gelar_depan }"
                />
                <div v-if="form.errors.gelar_depan" class="text-error text-xs mt-1">{{ form.errors.gelar_depan }}</div>
            </div>

            <!-- Gelar Belakang -->
            <div>
                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1.5">
                    Gelar Belakang
                </label>
                <input
                    v-model="form.gelar_belakang"
                    type="text"
                    placeholder="Contoh: S.Pd, M.Pd, Lc."
                    class="w-full px-3.5 py-2 sm:py-2.5 bg-white border border-outline-variant/60 rounded-xl text-xs sm:text-sm text-on-surface placeholder:text-outline focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all"
                    :class="{ 'border-error': form.errors.gelar_belakang }"
                />
                <div v-if="form.errors.gelar_belakang" class="text-error text-xs mt-1">{{ form.errors.gelar_belakang }}</div>
            </div>

            <!-- Nama Lengkap * -->
            <div class="md:col-span-2">
                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1.5">
                    Nama Lengkap <span class="text-error font-bold">*</span>
                </label>
                <input
                    id="field-nama"
                    v-model="form.nama"
                    type="text"
                    required
                    placeholder="Nama lengkap tanpa gelar"
                    @input="clearFieldError('nama')"
                    class="w-full px-3.5 py-2 sm:py-2.5 bg-white rounded-xl text-xs sm:text-sm text-on-surface placeholder:text-outline focus:outline-none transition-all border"
                    :class="hasError('nama')
                        ? 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/10 focus:border-rose-600 focus:ring-rose-500/30'
                        : 'border-outline-variant/60 focus:border-primary focus:ring-2 focus:ring-primary/20'"
                />
                <div v-if="hasError('nama')" class="text-rose-600 font-medium text-xs mt-1.5 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[14px]">error</span>
                    <span>{{ getError('nama') }}</span>
                </div>
            </div>

            <!-- NIPY -->
            <div v-if="canViewKepegawaian">
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider">
                        NIPY (Nomor Induk Pegawai Yayasan)
                    </label>
                    <span v-if="canUpdateKepegawaian" class="inline-flex items-center gap-1 text-[10px] font-semibold text-primary bg-primary/10 px-2 py-0.5 rounded-md border border-primary/20">
                        <span class="material-symbols-outlined text-[13px]">badge</span>
                        Data Kepegawaian
                    </span>
                    <span v-else class="inline-flex items-center gap-1 text-[10px] font-semibold text-on-surface-variant/80 bg-slate-100 px-2 py-0.5 rounded-md border border-outline-variant/40">
                        <span class="material-symbols-outlined text-[13px]">lock</span>
                        Terkunci
                    </span>
                </div>
                <input
                    v-if="canUpdateKepegawaian"
                    v-model="form.nipy"
                    type="text"
                    placeholder="Nomor Induk Pegawai Yayasan"
                    class="w-full px-3.5 py-2 sm:py-2.5 bg-white border border-outline-variant/60 rounded-xl text-xs sm:text-sm text-on-surface focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20 font-mono transition-all"
                    :class="{ 'border-error': form.errors.nipy }"
                />
                <input
                    v-else
                    :value="form.nipy"
                    type="text"
                    placeholder="Nomor Induk Pegawai Yayasan"
                    disabled
                    readonly
                    class="w-full px-3.5 py-2 sm:py-2.5 bg-slate-100/90 border border-outline-variant/50 rounded-xl text-xs sm:text-sm text-slate-500 placeholder:text-outline cursor-not-allowed font-mono select-none"
                />
                <p v-if="!canUpdateKepegawaian" class="text-[11px] text-on-surface-variant/75 mt-1 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[13px]">lock</span>
                    Terkunci — hanya role dengan hak akses ubah Data Kepegawaian yang dapat mengubah NIPY.
                </p>
                <div v-if="form.errors.nipy" class="text-error text-xs mt-1">{{ form.errors.nipy }}</div>
            </div>

            <!-- NIK (Nomor Induk Kependudukan) * -->
            <div>
                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1.5">
                    NIK (Nomor Induk Kependudukan) <span class="text-error font-bold">*</span>
                </label>
                <input
                    id="field-nik"
                    v-model="form.nik"
                    type="text"
                    placeholder="16 digit NIK"
                    @input="clearFieldError('nik')"
                    class="w-full px-3.5 py-2 sm:py-2.5 bg-white rounded-xl text-xs sm:text-sm text-on-surface placeholder:text-outline focus:outline-none transition-all font-mono border"
                    :class="hasError('nik')
                        ? 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/10 focus:border-rose-600 focus:ring-rose-500/30'
                        : 'border-outline-variant/60 focus:border-primary focus:ring-2 focus:ring-primary/20'"
                />
                <div v-if="hasError('nik')" class="text-rose-600 font-medium text-xs mt-1.5 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[14px]">error</span>
                    <span>{{ getError('nik') }}</span>
                </div>
            </div>

            <!-- Jenis Kelamin * -->
            <div>
                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1.5">
                    Jenis Kelamin <span class="text-error font-bold">*</span>
                </label>
                <select
                    id="field-jk"
                    v-model="form.jk"
                    @change="clearFieldError('jk')"
                    class="w-full px-3.5 py-2 sm:py-2.5 bg-white rounded-xl text-xs sm:text-sm text-on-surface focus:outline-none transition-all cursor-pointer border"
                    :class="hasError('jk')
                        ? 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/10 focus:border-rose-600 focus:ring-rose-500/30'
                        : 'border-outline-variant/60 focus:border-primary focus:ring-2 focus:ring-primary/20'"
                >
                    <option value="">-- Pilih Jenis Kelamin --</option>
                    <option value="L">Laki-laki (L)</option>
                    <option value="P">Perempuan (P)</option>
                </select>
                <div v-if="hasError('jk')" class="text-rose-600 font-medium text-xs mt-1.5 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[14px]">error</span>
                    <span>{{ getError('jk') }}</span>
                </div>
            </div>

            <!-- Nomor WhatsApp * -->
            <div>
                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1.5">
                    Nomor WhatsApp <span class="text-error font-bold">*</span>
                </label>
                <input
                    id="field-no_wa"
                    v-model="form.no_wa"
                    type="text"
                    placeholder="Contoh: 081234567890"
                    @input="clearFieldError('no_wa')"
                    class="w-full px-3.5 py-2 sm:py-2.5 bg-white rounded-xl text-xs sm:text-sm text-on-surface placeholder:text-outline focus:outline-none transition-all border"
                    :class="hasError('no_wa')
                        ? 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/10 focus:border-rose-600 focus:ring-rose-500/30'
                        : 'border-outline-variant/60 focus:border-primary focus:ring-2 focus:ring-primary/20'"
                />
                <div v-if="hasError('no_wa')" class="text-rose-600 font-medium text-xs mt-1.5 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[14px]">error</span>
                    <span>{{ getError('no_wa') }}</span>
                </div>
            </div>

            <!-- Tempat Lahir * -->
            <div>
                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1.5">
                    Tempat Lahir <span class="text-error font-bold">*</span>
                </label>
                <input
                    id="field-tempat_lahir"
                    v-model="form.tempat_lahir"
                    type="text"
                    placeholder="Kota / Kabupaten Kelahiran"
                    @input="clearFieldError('tempat_lahir')"
                    class="w-full px-3.5 py-2 sm:py-2.5 bg-white rounded-xl text-xs sm:text-sm text-on-surface placeholder:text-outline focus:outline-none transition-all border"
                    :class="hasError('tempat_lahir')
                        ? 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/10 focus:border-rose-600 focus:ring-rose-500/30'
                        : 'border-outline-variant/60 focus:border-primary focus:ring-2 focus:ring-primary/20'"
                />
                <div v-if="hasError('tempat_lahir')" class="text-rose-600 font-medium text-xs mt-1.5 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[14px]">error</span>
                    <span>{{ getError('tempat_lahir') }}</span>
                </div>
            </div>

            <!-- Tanggal Lahir * -->
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider">
                        Tanggal Lahir <span class="text-error font-bold">*</span>
                    </label>
                    <span v-if="hitungUsia(form.tanggal_lahir) !== '-'" class="inline-flex items-center gap-1 text-[11px] font-semibold text-primary bg-primary/10 px-2 py-0.5 rounded-md">
                        <span class="material-symbols-outlined text-[13px]">cake</span>
                        <span>Usia: {{ hitungUsia(form.tanggal_lahir) }}</span>
                    </span>
                </div>
                <input
                    id="field-tanggal_lahir"
                    v-model="form.tanggal_lahir"
                    type="date"
                    @input="clearFieldError('tanggal_lahir')"
                    @change="clearFieldError('tanggal_lahir')"
                    class="w-full px-3.5 py-2 sm:py-2.5 bg-white rounded-xl text-xs sm:text-sm text-on-surface focus:outline-none transition-all cursor-pointer border"
                    :class="hasError('tanggal_lahir')
                        ? 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/10 focus:border-rose-600 focus:ring-rose-500/30'
                        : 'border-outline-variant/60 focus:border-primary focus:ring-2 focus:ring-primary/20'"
                />
                <div v-if="hasError('tanggal_lahir')" class="text-rose-600 font-medium text-xs mt-1.5 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[14px]">error</span>
                    <span>{{ getError('tanggal_lahir') }}</span>
                </div>
            </div>

            <!-- Email * -->
            <div class="md:col-span-2">
                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1.5">
                    Email <span class="text-error font-bold">*</span>
                </label>
                <input
                    id="field-email"
                    v-model="form.email"
                    type="email"
                    placeholder="nama@email.com"
                    @input="clearFieldError('email')"
                    class="w-full px-3.5 py-2 sm:py-2.5 bg-white rounded-xl text-xs sm:text-sm text-on-surface placeholder:text-outline focus:outline-none transition-all border"
                    :class="hasError('email')
                        ? 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/10 focus:border-rose-600 focus:ring-rose-500/30'
                        : 'border-outline-variant/60 focus:border-primary focus:ring-2 focus:ring-primary/20'"
                />
                <div v-if="hasError('email')" class="text-rose-600 font-medium text-xs mt-1.5 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[14px]">error</span>
                    <span>{{ getError('email') }}</span>
                </div>
            </div>

            <!-- Kepemilikan BPJS * -->
            <div>
                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1.5">
                    Kepemilikan BPJS <span class="text-error font-bold">*</span>
                </label>
                <select
                    id="field-kepemilikan_bpjs"
                    v-model="form.kepemilikan_bpjs"
                    @change="onKepemilikanBpjsChange"
                    class="w-full px-3.5 py-2 sm:py-2.5 bg-white rounded-xl text-xs sm:text-sm text-on-surface focus:outline-none transition-all cursor-pointer border"
                    :class="hasError('kepemilikan_bpjs')
                        ? 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/10 focus:border-rose-600 focus:ring-rose-500/30'
                        : 'border-outline-variant/60 focus:border-primary focus:ring-2 focus:ring-primary/20'"
                >
                    <option value="">-- Pilih Kepemilikan BPJS --</option>
                    <option value="Ya">Ya</option>
                    <option value="Tidak">Tidak</option>
                </select>
                <div v-if="hasError('kepemilikan_bpjs')" class="text-rose-600 font-medium text-xs mt-1.5 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[14px]">error</span>
                    <span>{{ getError('kepemilikan_bpjs') }}</span>
                </div>
            </div>

            <!-- Penanggung BPJS * -->
            <div>
                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1.5">
                    Penanggung BPJS <span class="text-error font-bold">*</span>
                </label>
                <select
                    id="field-penanggung_bpjs"
                    v-model="form.penanggung_bpjs"
                    @change="clearFieldError('penanggung_bpjs')"
                    class="w-full px-3.5 py-2 sm:py-2.5 bg-white rounded-xl text-xs sm:text-sm text-on-surface focus:outline-none transition-all cursor-pointer border"
                    :class="hasError('penanggung_bpjs')
                        ? 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/10 focus:border-rose-600 focus:ring-rose-500/30'
                        : 'border-outline-variant/60 focus:border-primary focus:ring-2 focus:ring-primary/20'"
                >
                    <option value="">-- Pilih Penanggung BPJS --</option>
                    <option value="Yayasan">Yayasan</option>
                    <option value="Pemerintah">Pemerintah</option>
                    <option value="Suami/Istri">Suami/Istri</option>
                    <option value="Mandiri">Mandiri</option>
                    <option value="Tidak Ada">Tidak Ada</option>
                    <option
                        v-if="form.penanggung_bpjs && !['Yayasan', 'Pemerintah', 'Suami/Istri', 'Mandiri', 'Tidak Ada'].includes(form.penanggung_bpjs)"
                        :value="form.penanggung_bpjs"
                    >
                        {{ form.penanggung_bpjs }}
                    </option>
                </select>
                <div v-if="hasError('penanggung_bpjs')" class="text-rose-600 font-medium text-xs mt-1.5 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[14px]">error</span>
                    <span>{{ getError('penanggung_bpjs') }}</span>
                </div>
            </div>

            <!-- Skill / Keahlian (Multi-Pilih Terkelompok + Rincian Langsung) -->
            <div ref="skillDropdownRef" class="md:col-span-2 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider">
                        Skill / Keahlian
                    </label>
                    <span class="text-[11px] font-medium text-slate-500">
                        Bisa pilih lebih dari 1 &amp; beri rincian masing-masing
                    </span>
                </div>

                <!-- Dropdown Trigger -->
                <div class="relative">
                    <button
                        type="button"
                        @click="skillDropdownOpen = !skillDropdownOpen"
                        @keydown.esc="skillDropdownOpen = false"
                        class="w-full px-3.5 py-2.5 bg-white border border-outline-variant/60 hover:border-emerald-700 rounded-xl text-xs sm:text-sm text-left flex items-center justify-between gap-2 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all cursor-pointer"
                        :class="{ 'border-error': form.errors.skill }"
                    >
                        <span :class="selectedSkills.length > 0 ? 'font-semibold text-slate-900' : 'text-outline'">
                            {{ selectedSkills.length > 0 ? `${selectedSkills.length} keahlian dipilih — klik untuk tambah atau ubah` : 'Pilih keahlian operasional sekolah (bisa lebih dari 1)...' }}
                        </span>
                        <span class="material-symbols-outlined text-[19px] text-slate-500 transition-transform" :class="{ 'rotate-180': skillDropdownOpen }">
                            expand_more
                        </span>
                    </button>

                    <!-- Dropdown Menu Terkelompok (Desktop) -->
                    <div
                        v-if="skillDropdownOpen"
                        @keydown.esc="skillDropdownOpen = false"
                        class="hidden sm:block absolute left-0 right-0 mt-1.5 z-30 bg-white rounded-2xl border border-slate-200 shadow-xl overflow-hidden"
                    >
                        <div class="p-2.5 border-b border-slate-100 bg-slate-50/80">
                            <div class="relative">
                                <span class="material-symbols-outlined text-[17px] text-slate-400 absolute left-3 top-1/2 -translate-y-1/2">search</span>
                                <input
                                    v-model="skillSearchQuery"
                                    type="text"
                                    placeholder="Cari skill (mis. AI, Musik, Manajerial, Driver, Lainnya)..."
                                    class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 bg-white text-xs sm:text-[13px] text-slate-800 focus:outline-none focus:border-emerald-700"
                                />
                            </div>
                        </div>

                        <div class="max-h-64 overflow-y-auto p-2 space-y-2.5">
                            <div v-for="grp in filteredSkillGroups" :key="grp.group" class="space-y-1">
                                <div class="px-2.5 py-1 text-[10.5px] font-extrabold uppercase tracking-wider text-emerald-800 bg-emerald-50/80 rounded-lg">
                                    {{ grp.group }}
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-1">
                                    <button
                                        v-for="item in grp.items"
                                        :key="`${grp.group}-${item}`"
                                        type="button"
                                        @click="togglePresetSkill(item, grp.group)"
                                        class="w-full px-2.5 py-2 rounded-xl text-left text-xs font-semibold flex items-center justify-between gap-2 transition-colors cursor-pointer"
                                        :class="isSkillSelected(item)
                                            ? 'bg-emerald-900 text-yellow-200'
                                            : 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-100'"
                                    >
                                        <span class="truncate">{{ item }}</span>
                                        <span class="material-symbols-outlined text-[16px] shrink-0">
                                            {{ isSkillSelected(item) ? 'check_circle' : 'add_circle_outline' }}
                                        </span>
                                    </button>
                                </div>
                            </div>

                            <p v-if="filteredSkillGroups.length === 0" class="py-4 text-center text-xs text-slate-500">
                                Tidak ada pilihan skill yang cocok dengan "{{ skillSearchQuery }}". Pilih <strong>Lainnya</strong> lalu ketik rincian langsung.
                            </p>
                        </div>

                        <div class="px-3 py-2 border-t border-slate-100 bg-slate-50 flex items-center justify-between gap-2">
                            <button
                                type="button"
                                @click="addLainnyaSkill()"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white hover:bg-emerald-50 border border-emerald-200 text-[11px] font-bold text-emerald-900 cursor-pointer"
                            >
                                <span class="material-symbols-outlined text-[14px]">add</span>
                                <span>Tambah Lainnya</span>
                            </button>
                            <button
                                type="button"
                                @click="skillDropdownOpen = false"
                                class="px-3 py-1 rounded-lg bg-emerald-900 text-yellow-200 text-[11px] font-bold cursor-pointer"
                            >
                                Selesai
                            </button>
                        </div>
                    </div>

                    <!-- Bottom Sheet Pemilih Skill (Mobile) -->
                    <Teleport to="body">
                        <div
                            v-if="skillDropdownOpen"
                            class="mobile-skill-sheet fixed inset-0 z-[110] sm:hidden flex items-end justify-center bg-slate-900/50 backdrop-blur-xs"
                            @click.self="skillDropdownOpen = false"
                            @keydown.esc="skillDropdownOpen = false"
                        >
                            <div class="w-full bg-white rounded-t-3xl max-h-[85vh] flex flex-col shadow-2xl border-t border-slate-200 pb-[max(1rem,env(safe-area-inset-bottom))]">
                                <div class="w-12 h-1.5 bg-slate-200 rounded-full mx-auto my-3 shrink-0"></div>

                                <div class="px-5 pb-3 border-b border-slate-100 flex items-center justify-between gap-3 shrink-0">
                                    <div>
                                        <h3 class="text-base font-extrabold text-slate-900">Pilih Skill / Keahlian</h3>
                                        <p class="text-xs text-slate-500 mt-0.5">
                                            {{ selectedSkills.length > 0 ? `${selectedSkills.length} keahlian dipilih` : 'Bisa pilih lebih dari satu keahlian' }}
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        @click="skillDropdownOpen = false"
                                        class="w-8 h-8 rounded-full bg-slate-100 text-slate-500 hover:text-slate-800 flex items-center justify-center cursor-pointer"
                                        title="Tutup"
                                    >
                                        <span class="material-symbols-outlined text-[20px]">close</span>
                                    </button>
                                </div>

                                <div class="px-4 py-3 border-b border-slate-100 shrink-0">
                                    <div class="relative">
                                        <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-[18px] text-slate-400">search</span>
                                        <input
                                            v-model="skillSearchQuery"
                                            type="text"
                                            placeholder="Cari skill (AI, Musik, Manajerial, Driver)..."
                                            class="w-full pl-10 pr-9 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:bg-white focus:border-emerald-700"
                                        />
                                        <button
                                            v-if="skillSearchQuery"
                                            type="button"
                                            @click="skillSearchQuery = ''"
                                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 p-1"
                                        >
                                            <span class="material-symbols-outlined text-[16px]">close</span>
                                        </button>
                                    </div>
                                </div>

                                <div class="flex-1 overflow-y-auto px-4 py-3 space-y-3.5">
                                    <div v-for="grp in filteredSkillGroups" :key="`m-${grp.group}`" class="space-y-1.5">
                                        <div class="px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-wider text-emerald-800 bg-emerald-50 rounded-lg">
                                            {{ grp.group }}
                                        </div>
                                        <div class="space-y-1.5">
                                            <button
                                                v-for="item in grp.items"
                                                :key="`m-${grp.group}-${item}`"
                                                type="button"
                                                @click="togglePresetSkill(item, grp.group)"
                                                class="w-full px-3.5 py-2.5 rounded-xl text-left text-[13px] font-semibold flex items-center justify-between gap-2 transition-colors cursor-pointer"
                                                :class="isSkillSelected(item)
                                                    ? 'bg-emerald-900 text-yellow-200'
                                                    : 'bg-white hover:bg-slate-50 text-slate-800 border border-slate-200/80'"
                                            >
                                                <span>{{ item }}</span>
                                                <span class="material-symbols-outlined text-[18px] shrink-0">
                                                    {{ isSkillSelected(item) ? 'check_circle' : 'add_circle_outline' }}
                                                </span>
                                            </button>
                                        </div>
                                    </div>

                                    <p v-if="filteredSkillGroups.length === 0" class="py-6 text-center text-xs text-slate-500">
                                        Tidak ada pilihan skill cocok. Tap <strong>Tambah Lainnya</strong> di bawah untuk mengisi manual.
                                    </p>
                                </div>

                                <div class="px-4 pt-3 pb-1 border-t border-slate-100 bg-white flex items-center justify-between gap-2.5 shrink-0">
                                    <button
                                        type="button"
                                        @click="addLainnyaSkill()"
                                        class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-slate-100 hover:bg-emerald-50 border border-slate-200 text-xs font-bold text-emerald-900 cursor-pointer"
                                    >
                                        <span class="material-symbols-outlined text-[16px]">add</span>
                                        <span>Tambah Lainnya</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="skillDropdownOpen = false"
                                        class="flex-1 py-2.5 rounded-xl bg-emerald-900 text-yellow-200 text-xs font-bold cursor-pointer text-center"
                                    >
                                        Selesai ({{ selectedSkills.length }})
                                    </button>
                                </div>
                            </div>
                        </div>
                    </Teleport>
                </div>

                <!-- Daftar Skill Terpilih + Input Rincian Langsung -->
                <div v-if="selectedSkills.length > 0" class="space-y-2 pt-1">
                    <div
                        v-for="(entry, idx) in selectedSkills"
                        :key="entry.uid || `${entry.name}-${idx}`"
                        class="p-2.5 sm:p-3 rounded-xl border border-emerald-200 bg-emerald-50/40 flex flex-col sm:flex-row sm:items-center gap-2"
                    >
                        <div class="sm:w-56 shrink-0 flex items-center justify-between sm:justify-start gap-2">
                            <div class="min-w-0">
                                <span class="block text-[10px] font-bold uppercase tracking-wider text-emerald-700">
                                    {{ entry.group }}
                                </span>
                                <span class="block text-xs sm:text-[13px] font-extrabold text-slate-900 truncate">
                                    {{ entry.name }}
                                </span>
                            </div>
                        </div>

                        <div class="flex-1 flex items-center gap-2">
                            <input
                                v-model="entry.detail"
                                @input="syncFormSkill"
                                type="text"
                                :placeholder="entry.name === 'Lainnya' ? 'Tuliskan nama/rincian keahlian lainnya...' : 'Rincian langsung (opsional), mis. keahlian khusus atau pengalaman...'"
                                class="flex-1 px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs sm:text-[13px] text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-emerald-700"
                            />
                            <button
                                type="button"
                                @click="removeSelectedSkill(idx)"
                                class="p-2 rounded-xl bg-white hover:bg-rose-50 border border-slate-200 hover:border-rose-200 text-slate-400 hover:text-rose-600 transition-colors cursor-pointer shrink-0"
                                title="Hapus keahlian ini"
                            >
                                <span class="material-symbols-outlined text-[16px] leading-none">close</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div v-if="form.errors.skill" class="text-error text-xs mt-1">{{ form.errors.skill }}</div>
            </div>

            <!-- Tombol Batal & Simpan di Bagian Bawah Form -->
            <div class="md:col-span-2 pt-4 border-t border-slate-100 flex items-center justify-end gap-2">
                <button
                    type="button"
                    @click="handleCancel"
                    class="px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold text-slate-700 hover:text-slate-900 hover:bg-slate-100 border border-slate-300 transition-all cursor-pointer shadow-2xs"
                    :disabled="form.processing"
                >
                    Batal
                </button>
                <button
                    type="button"
                    @click="validateAndSave"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs sm:text-sm shadow-xs border border-emerald-950/30 active:scale-95 cursor-pointer disabled:opacity-60 transition-all"
                    :disabled="form.processing"
                >
                    <span v-if="form.processing" class="material-symbols-outlined text-[16px] animate-spin">sync</span>
                    <span v-else class="material-symbols-outlined text-[16px]">save</span>
                    <span>Simpan Perubahan</span>
                </button>
            </div>
        </div>
    </div>
</template>

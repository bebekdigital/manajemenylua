<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const showPassword = ref(false);

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    editing: {
        type: Object,
        default: null,
    },
    availableRoles: {
        type: Array,
        default: () => ['superadmin'],
    },
    schoolRoles: {
        type: Array,
        default: () => [],
    },
    deptRoles: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['close', 'success', 'reset-password']);

const form = useForm({
    name: '',
    username: '',
    password: '',
    role: 'superadmin',
    is_active: true,
});

const allRoleValues = computed(() => {
    return Array.from(new Set(['superadmin', ...(props.availableRoles || [])]));
});

// Watch for changes when modal opens/closes or when editing state changes
watch(
    () => props.show,
    (isOpen) => {
        if (isOpen) {
            if (props.editing) {
                // Edit mode
                form.name = props.editing.name;
                form.username = props.editing.username;
                form.role = props.editing.role;
                form.is_active = props.editing.is_active !== undefined ? !!props.editing.is_active : true;
                form.password = ''; // Don't show password
            } else {
                // Create mode
                form.reset();
                form.is_active = true;
                if (props.schoolRoles && props.schoolRoles.length > 0) {
                    form.role = props.schoolRoles[0];
                } else {
                    form.role = 'superadmin';
                }
            }
            form.clearErrors();
            showPassword.value = false;
        }
    }
);

function submit() {
    if (props.editing) {
        form.put(`/portal/users/${props.editing.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                emit('success');
            },
        });
    } else {
        form.post('/portal/users', {
            preserveScroll: true,
            onSuccess: () => {
                emit('success');
            },
        });
    }
}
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
        <div v-if="show" class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-0">
            <!-- Backdrop -->
            <div
                class="fixed inset-0 bg-black/40 backdrop-blur-sm transition-opacity"
                @click="emit('close')"
            ></div>

            <!-- Modal Panel -->
            <Transition
                enter-active-class="transition duration-300 ease-out"
                enter-from-class="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                enter-to-class="opacity-100 translate-y-0 sm:scale-100"
                leave-active-class="transition duration-200 ease-in"
                leave-from-class="opacity-100 translate-y-0 sm:scale-100"
                leave-to-class="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
            >
                <div class="bg-surface-container-lowest rounded-3xl shadow-xl border border-outline-variant/30 overflow-hidden w-full max-w-md relative z-10 transform transition-all">
                    <!-- Header -->
                    <div class="px-6 py-4 border-b border-outline-variant/30 flex items-center justify-between bg-surface-container-low/30">
                        <h3 class="text-lg font-bold text-on-surface">
                            {{ editing ? 'Edit Akun Pengguna' : 'Buat Akun Baru' }}
                        </h3>
                        <button
                            type="button"
                            @click="emit('close')"
                            class="text-on-surface-variant hover:text-on-surface p-1.5 rounded-full hover:bg-surface-variant transition-colors cursor-pointer"
                        >
                            <span class="material-symbols-outlined text-[20px]">close</span>
                        </button>
                    </div>

                    <!-- Form -->
                    <form @submit.prevent="submit" class="p-6 space-y-5" autocomplete="off">
                        <!-- Nama Lengkap -->
                        <div>
                            <label for="name" class="block text-xs font-semibold text-on-surface-variant uppercase tracking-wider mb-1.5">
                                Nama Lengkap
                            </label>
                            <input
                                id="name"
                                v-model="form.name"
                                type="text"
                                autocomplete="off"
                                class="w-full px-3.5 py-2.5 bg-white text-sm font-medium rounded-xl border border-outline-variant focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all text-on-surface placeholder:text-on-surface-variant/50"
                                placeholder="Contoh: Fathudin Mahmud"
                            >
                            <div v-if="form.errors.name" class="text-error text-xs mt-1.5 ml-1 font-medium">{{ form.errors.name }}</div>
                        </div>

                        <!-- Username -->
                        <div>
                            <label for="username" class="block text-xs font-semibold text-on-surface-variant uppercase tracking-wider mb-1.5">
                                Username / NIP
                            </label>
                            <input
                                id="username"
                                v-model="form.username"
                                type="text"
                                autocomplete="off"
                                class="w-full px-3.5 py-2.5 bg-white text-sm font-medium rounded-xl border border-outline-variant focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all text-on-surface placeholder:text-on-surface-variant/50"
                                placeholder="Contoh: 19850312001"
                            >
                            <div v-if="form.errors.username" class="text-error text-xs mt-1.5 ml-1 font-medium">{{ form.errors.username }}</div>
                        </div>

                        <!-- Role -->
                        <div>
                            <label for="role" class="block text-xs font-semibold text-on-surface-variant uppercase tracking-wider mb-1.5">
                                Role / Kewenangan <span class="text-error">*</span>
                            </label>
                            <div class="relative">
                                <select
                                    id="role"
                                    v-model="form.role"
                                    required
                                    class="w-full px-3.5 py-2.5 bg-white text-sm font-medium rounded-xl border border-outline-variant focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all text-on-surface cursor-pointer appearance-none pr-10"
                                    :class="{ 'border-error': form.errors.role }"
                                >
                                    <option value="" disabled>-- Pilih Role / Kewenangan --</option>
                                    <option v-for="role in allRoleValues" :key="'role_' + role" :value="role">
                                        {{ role === 'superadmin' ? 'Superadmin' : role }}
                                    </option>

                                    <!-- Fallback jika akun lama memiliki role yang belum ada di daftar di atas -->
                                    <option
                                        v-if="form.role && !allRoleValues.includes(form.role)"
                                        :value="form.role"
                                    >
                                        {{ form.role }}
                                    </option>
                                </select>
                                <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3 text-on-surface-variant">
                                    <span class="material-symbols-outlined text-lg">arrow_drop_down</span>
                                </div>
                            </div>
                            <div v-if="form.errors.role" class="text-error text-xs mt-1.5 ml-1 font-medium">{{ form.errors.role }}</div>
                        </div>

                        <!-- Password -->
                        <div>
                            <label for="password" class="block text-xs font-semibold text-on-surface-variant uppercase tracking-wider mb-1.5">
                                Kata Sandi {{ editing ? '(Opsional)' : '' }}
                            </label>
                            <div class="relative">
                                <input
                                    id="password"
                                    v-model="form.password"
                                    :type="showPassword ? 'text' : 'password'"
                                    autocomplete="new-password"
                                    class="w-full pl-3.5 pr-11 py-2.5 bg-white text-sm font-medium rounded-xl border border-outline-variant focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all text-on-surface placeholder:text-on-surface-variant/50"
                                    placeholder="••••••••••••"
                                >
                                <button type="button" @click="showPassword = !showPassword" class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-on-surface-variant hover:text-on-surface cursor-pointer">
                                    <span class="material-symbols-outlined text-[20px]">{{ showPassword ? 'visibility' : 'visibility_off' }}</span>
                                </button>
                            </div>
                            <p v-if="editing" class="text-[10px] text-on-surface-variant/70 mt-1 ml-1">
                                Kosongkan jika tidak ingin mengubah kata sandi secara manual.
                            </p>
                            <div
                                v-if="editing"
                                class="mt-2.5 flex items-center justify-between gap-2 p-2.5 rounded-xl bg-amber-50/80 border border-amber-200/90"
                            >
                                <div class="min-w-0">
                                    <span class="text-[11px] font-bold text-amber-900 block leading-tight">
                                        Lupa / Reset Kata Sandi?
                                    </span>
                                    <span class="text-[10.5px] text-amber-800/90 block mt-0.5 truncate">
                                        Default: <span class="font-mono font-bold">{{ editing.pass_default || '12345678' }}</span>
                                    </span>
                                </div>
                                <button
                                    type="button"
                                    @click="emit('reset-password', editing)"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition-colors cursor-pointer shrink-0 shadow-2xs"
                                >
                                    <span class="material-symbols-outlined text-[15px]">lock_reset</span>
                                    <span>Reset Default</span>
                                </button>
                            </div>
                            <div v-if="form.errors.password" class="text-error text-xs mt-1.5 ml-1 font-medium">{{ form.errors.password }}</div>
                        </div>

                        <!-- Status Akses Akun -->
                        <div>
                            <label class="block text-xs font-semibold text-on-surface-variant uppercase tracking-wider mb-1.5">
                                Status Akses Akun
                            </label>
                            <div class="flex items-center gap-3 bg-surface-container-low/60 p-3 rounded-xl border border-outline-variant/60">
                                <button
                                    type="button"
                                    role="switch"
                                    :aria-checked="form.is_active"
                                    @click="form.is_active = !form.is_active"
                                    :class="[
                                        'relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-primary/20',
                                        form.is_active ? 'bg-emerald-500' : 'bg-slate-300'
                                    ]"
                                >
                                    <span
                                        aria-hidden="true"
                                        :class="[
                                            'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out',
                                            form.is_active ? 'translate-x-5' : 'translate-x-0'
                                        ]"
                                    />
                                </button>
                                <span class="text-xs sm:text-sm font-semibold" :class="form.is_active ? 'text-emerald-700' : 'text-slate-500'">
                                    {{ form.is_active ? 'Aktif (Diberi Akses Login)' : 'Tidak Aktif (Akses Login Ditutup)' }}
                                </span>
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="pt-2 flex items-center justify-end gap-3 border-t border-outline-variant/30 mt-6 pt-5">
                            <button
                                type="button"
                                @click="emit('close')"
                                class="px-5 py-2.5 rounded-xl font-semibold text-sm text-on-surface-variant hover:bg-surface-variant hover:text-on-surface transition-colors cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl font-semibold text-sm bg-primary text-on-primary hover:bg-primary-container hover:text-primary transition-colors cursor-pointer shadow-xs shadow-primary/20 disabled:opacity-70 disabled:cursor-not-allowed"
                            >
                                <span v-if="form.processing" class="material-symbols-outlined text-[18px] animate-spin">sync</span>
                                <span v-else class="material-symbols-outlined text-[18px]">save</span>
                                <span>Simpan Data</span>
                            </button>
                        </div>
                    </form>
                </div>
            </Transition>
        </div>
    </Transition>
    </Teleport>
</template>

<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    announcements: {
        type: Array,
        default: () => [],
    },
});

const visibleAnnouncements = computed(() => (
    Array.isArray(props.announcements) ? props.announcements.slice(0, 3) : []
));
</script>

<template>
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-[0_12px_36px_rgba(15,23,42,0.03)] flex flex-col h-full overflow-hidden">
        <!-- Header -->
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-[18px]">campaign</span>
                </span>
                <h2 class="text-sm font-bold text-slate-900">Pengumuman</h2>
            </div>
            <Link
                href="/info"
                class="text-xs font-semibold text-emerald-700 hover:text-emerald-800 flex items-center gap-0.5 transition-colors"
            >
                Info
                <span class="material-symbols-outlined text-[14px]">chevron_right</span>
            </Link>
        </div>

        <!-- Content -->
        <div v-if="visibleAnnouncements.length > 0" class="flex-grow p-5 space-y-4">
            <Link
                v-for="item in visibleAnnouncements"
                :key="item.id"
                href="/info"
                class="block group"
            >
                <div class="flex items-center justify-between gap-2 mb-1">
                    <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-slate-100 text-slate-700">
                        {{ item.category || 'Informasi' }}
                    </span>
                    <span class="text-[11px] font-medium text-slate-400">
                        {{ item.date || 'Terbaru' }}
                    </span>
                </div>
                <h3 class="text-sm font-semibold text-slate-800 group-hover:text-emerald-700 transition-colors leading-snug">
                    {{ item.title }}
                </h3>
                <p v-if="item.excerpt" class="text-xs text-slate-500 mt-1 line-clamp-2 leading-relaxed">
                    {{ item.excerpt }}
                </p>
            </Link>
        </div>

        <!-- Empty State -->
        <div v-else class="flex-grow p-5 flex flex-col items-center justify-center text-center min-h-[180px]">
            <div class="w-11 h-11 rounded-2xl bg-slate-50 border border-slate-100 text-slate-400 flex items-center justify-center mb-3">
                <span class="material-symbols-outlined text-[22px]">notifications_off</span>
            </div>
            <p class="text-sm font-semibold text-slate-700">Pengumuman Masih Kosong</p>
            <p class="text-xs text-slate-500 mt-1 max-w-[230px] leading-relaxed">
                Belum ada informasi terbaru pada menu Info saat ini.
            </p>
        </div>
    </div>
</template>

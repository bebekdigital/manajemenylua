<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import SidebarNav from '@/Components/Sidebar/SidebarNav.vue';
import TopNav from '@/Components/TopNav/TopNav.vue';
import ForceChangePasswordModal from '@/Components/Shared/ForceChangePasswordModal.vue';
import PwaInstallModal from '@/Components/Shared/PwaInstallModal.vue';

// Auto-detect active route from URL
const page = usePage();
const activeRoute = computed(() => {
    const url = (page.url || '').split('?')[0];
    if (url === '/' || url === '' || url.startsWith('/beranda')) return 'overview';
    if (url.startsWith('/agenda')) return 'agenda';
    if (url.startsWith('/info')) return 'info';
    if (url.startsWith('/persetujuan')) return 'persetujuan';
    if (url.startsWith('/students/statistics') || url.startsWith('/statistics')) return 'student-statistics';
    if (url.startsWith('/students/verval')) return 'student-verval';
    if (url.startsWith('/students')) return 'students';
    if (url.startsWith('/psb')) return 'psb-summary';
    if (url.startsWith('/administration')) return 'administration';
    if (url.startsWith('/staff/statistics')) return 'staff-statistics';
    if (url.startsWith('/staff')) return 'staff';
    if (url.startsWith('/portal')) return 'portal';
    if (url.startsWith('/activity-logs')) return 'activity-logs';
    if (url.startsWith('/pembelajaran/perangkat') || url.startsWith('/pembelajaran/mapel')) return 'pembelajaran-perangkat';
    if (url.startsWith('/pembelajaran/jurnal-kbm')) return 'pembelajaran-jurnal-kbm';
    if (url.startsWith('/pembelajaran/jurnal-halaqah')) return 'pembelajaran-jurnal-halaqah';
    if (url.startsWith('/pembelajaran/halaqah')) return 'pembelajaran-halaqah';
    if (url.startsWith('/pembelajaran')) return 'pembelajaran-kelas';
    if (url.startsWith('/kesiswaan/prestasi-siswa') || url.startsWith('/kesiswaan')) return 'kesiswaan-prestasi';
    if (url.startsWith('/profile')) return 'profile';
    if (url.startsWith('/section')) return 'section';
    return 'overview';
});

const activeRouteLabel = computed(() => {
    const route = activeRoute.value;
    if (route === 'overview') return 'Beranda';
    if (route === 'agenda') return 'Agenda Kegiatan';
    if (route === 'info') return 'Pusat Informasi';
    if (route === 'persetujuan') return 'Persetujuan Perizinan';
    if (route === 'student-statistics') return 'Statistik Siswa';
    if (route === 'student-verval') return 'Verval Data';
    if (route === 'students') return 'Data Siswa';
    if (route === 'psb-summary') return 'Pemetaan Potensi PSB';
    if (route === 'administration') return 'Administrasi & Cetak Dokumen';
    if (route === 'staff-statistics') return 'Statistik Pegawai';
    if (route === 'staff') return 'Data Pegawai';
    if (route === 'portal') return 'Pengaturan';
    if (route === 'activity-logs') return 'Log Aktivitas User';
    if (route === 'pembelajaran-perangkat') return 'Pembelajaran';
    if (route === 'pembelajaran-jurnal-kbm') return 'Jurnal KBM';
    if (route === 'pembelajaran-jurnal-halaqah') return 'Jurnal Halaqah';
    if (route === 'pembelajaran-halaqah') return 'Daftar Halaqah';
    if (route === 'pembelajaran-kelas') return 'Daftar Kelas';
    if (route === 'kesiswaan-prestasi') return 'Prestasi Siswa';
    if (route === 'profile') return 'Profil Saya';
    if (route === 'section') return 'Kategori Menu';
    return 'Beranda';
});

const pushBanner = ref(null);
let pushBannerTimer = null;

const accessDeniedMessage = ref('');

watch(
    () => page.props.flash?.access_denied,
    (val) => {
        if (val) {
            accessDeniedMessage.value = String(val);
        }
    },
    { immediate: true }
);

function closeAccessDeniedModal() {
    accessDeniedMessage.value = '';
}

function dismissPushBanner() {
    if (pushBannerTimer) {
        clearTimeout(pushBannerTimer);
        pushBannerTimer = null;
    }
    pushBanner.value = null;
}

function openPushBannerTarget() {
    const target = pushBanner.value?.url || '/agenda';
    dismissPushBanner();
    router.visit(target);
}

function handleSwMessage(event) {
    if (event?.data?.type !== 'PUSH_RECEIVED' || !event?.data?.payload) return;
    pushBanner.value = event.data.payload;
    if (pushBannerTimer) clearTimeout(pushBannerTimer);
    pushBannerTimer = setTimeout(() => {
        pushBanner.value = null;
    }, 7000);
}

onMounted(() => {
    if (typeof navigator !== 'undefined' && 'serviceWorker' in navigator) {
        navigator.serviceWorker.addEventListener('message', handleSwMessage);
    }
});

onBeforeUnmount(() => {
    if (typeof navigator !== 'undefined' && 'serviceWorker' in navigator) {
        navigator.serviceWorker.removeEventListener('message', handleSwMessage);
    }
    if (pushBannerTimer) {
        clearTimeout(pushBannerTimer);
    }
});
</script>

<template>
    <div class="bg-[#fbfcfd] text-slate-900 font-body-md min-h-screen flex flex-col md:flex-row antialiased">
        <!-- Persistent Sidebar (Desktop Only) -->
        <SidebarNav :current-route="activeRoute" />

        <!-- Main Workspace Area (pb-36 di mobile untuk memastikan konten paling bawah tidak tertutup floating bottom nav) -->
        <div class="flex-grow md:ml-64 flex flex-col min-h-screen transition-all duration-300 min-w-0 overflow-x-hidden pb-36 md:pb-0 bg-[#fbfcfd]">
            <!-- Sticky Header -->
            <TopNav
                :page-title="activeRouteLabel"
                :is-home-overlay="activeRoute === 'overview'"
                :hide-mobile="activeRoute === 'staff' || activeRoute === 'staff-statistics' || activeRoute === 'students' || activeRoute === 'student-verval' || activeRoute === 'student-statistics' || activeRoute === 'psb-summary' || activeRoute === 'pembelajaran-kelas' || activeRoute === 'pembelajaran-perangkat' || activeRoute === 'pembelajaran-halaqah' || activeRoute === 'pembelajaran-jurnal-kbm' || activeRoute === 'pembelajaran-jurnal-halaqah' || activeRoute === 'kesiswaan-prestasi' || activeRoute === 'agenda'"
            />

            <!-- Page Slot -->
            <main class="flex-grow relative bg-[#fbfcfd]">
                <slot />
            </main>
        </div>

        <!-- Locked Modal: Force Change Password after Reset by SuperAdmin -->
        <ForceChangePasswordModal :show="Boolean(page.props.auth?.user?.must_change_password)" />

        <!-- PWA Install Guide Modal -->
        <PwaInstallModal />

        <!-- In-App Animated Top-Down Push Notification Banner -->
        <Transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="-translate-y-full opacity-0"
            enter-to-class="translate-y-0 opacity-100"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="translate-y-0 opacity-100"
            leave-to-class="-translate-y-full opacity-0"
        >
            <div
                v-if="pushBanner"
                class="fixed top-[max(0.75rem,env(safe-area-inset-top))] inset-x-3 sm:left-auto sm:right-5 sm:w-96 z-[200]"
            >
                <div
                    @click="openPushBannerTarget"
                    class="rounded-2xl bg-emerald-950/95 backdrop-blur-md text-white border border-emerald-700/80 shadow-2xl p-3.5 flex items-start gap-3 cursor-pointer"
                >
                    <div class="w-9 h-9 rounded-xl bg-amber-400 text-emerald-950 flex items-center justify-center shrink-0 mt-0.5">
                        <span class="material-symbols-outlined text-[20px]">notifications_active</span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-extrabold text-yellow-200 leading-snug">
                            {{ pushBanner.title }}
                        </p>
                        <p class="text-[11.5px] text-emerald-50/95 mt-0.5 leading-snug line-clamp-2">
                            {{ pushBanner.body }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click.stop="dismissPushBanner"
                        class="text-emerald-200/80 hover:text-white p-0.5 rounded-lg cursor-pointer shrink-0"
                        aria-label="Tutup notifikasi"
                    >
                        <span class="material-symbols-outlined text-[18px]">close</span>
                    </button>
                </div>
            </div>
        </Transition>

        <!-- Pop-up Fallback Akses Ditolak (saat mengakses route tanpa izin) -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition ease-out duration-200"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition ease-in duration-150"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="accessDeniedMessage"
                    class="fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs"
                    @click.self="closeAccessDeniedModal"
                >
                    <div class="w-full max-w-sm sm:max-w-md bg-white rounded-3xl p-6 sm:p-7 shadow-2xl border border-slate-100 space-y-4">
                        <div class="w-14 h-14 rounded-2xl bg-rose-50 text-rose-600 border border-rose-100 flex items-center justify-center mx-auto shadow-2xs">
                            <span class="material-symbols-outlined text-3xl">lock</span>
                        </div>
                        <div class="text-center space-y-1.5">
                            <h3 class="text-base sm:text-lg font-bold text-slate-900 leading-tight">
                                Akses Ditolak
                            </h3>
                            <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                                {{ accessDeniedMessage }}
                            </p>
                        </div>
                        <div class="pt-2">
                            <button
                                type="button"
                                @click="closeAccessDeniedModal"
                                class="w-full py-2.5 px-4 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs sm:text-sm shadow-xs transition-all cursor-pointer"
                            >
                                Mengerti
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>


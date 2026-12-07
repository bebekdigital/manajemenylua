<script setup>
import { ref, computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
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
</script>

<template>
    <div class="bg-white text-slate-900 font-body-md min-h-screen flex flex-col md:flex-row antialiased">
        <!-- Persistent Sidebar (Desktop Only) -->
        <SidebarNav :current-route="activeRoute" />

        <!-- Main Workspace Area (pb-36 di mobile untuk memastikan konten paling bawah tidak tertutup floating bottom nav) -->
        <div class="flex-grow md:ml-64 flex flex-col min-h-screen transition-all duration-300 min-w-0 overflow-x-hidden pb-36 md:pb-0 bg-white">
            <!-- Sticky Header -->
            <TopNav
                :page-title="activeRouteLabel"
                :is-home-overlay="activeRoute === 'overview'"
                :hide-mobile="activeRoute === 'staff' || activeRoute === 'staff-statistics' || activeRoute === 'students' || activeRoute === 'student-verval' || activeRoute === 'student-statistics' || activeRoute === 'psb-summary' || activeRoute === 'pembelajaran-kelas' || activeRoute === 'pembelajaran-perangkat' || activeRoute === 'pembelajaran-halaqah' || activeRoute === 'pembelajaran-jurnal-kbm' || activeRoute === 'pembelajaran-jurnal-halaqah' || activeRoute === 'kesiswaan-prestasi' || activeRoute === 'agenda'"
            />

            <!-- Page Slot -->
            <main class="flex-grow relative bg-white">
                <slot />
            </main>
        </div>

        <!-- Locked Modal: Force Change Password after Reset by SuperAdmin -->
        <ForceChangePasswordModal :show="Boolean(page.props.auth?.user?.must_change_password)" />

        <!-- PWA Install Guide Modal -->
        <PwaInstallModal />
    </div>
</template>


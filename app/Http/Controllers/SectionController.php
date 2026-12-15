<?php

namespace App\Http\Controllers;

use App\Models\RolePermission;
use Illuminate\Http\Request;

class SectionController extends Controller
{
    /**
     * Map of section categories with their metadata and submenus.
     */
    protected array $sections = [
        'database-siswa' => [
            'slug' => 'database-siswa',
            'title' => 'Database Siswa',
            'subtitle' => 'Pusat data induk siswa, mapping kelas, dan grafik statistik akademik.',
            'icon' => 'groups',
            'color' => 'emerald',
            'submenus' => [
                [
                    'title' => 'Statistik Siswa',
                    'subtitle' => 'Grafik dan rekapitulasi jumlah siswa aktif per jenjang dan rombel kelas.',
                    'icon' => 'bar_chart',
                    'href' => '/statistics',
                    'badge' => 'Statistik',
                    'external' => false,
                ],
                [
                    'title' => 'Data Siswa',
                    'subtitle' => 'Direktori lengkap data induk santri, profil siswa, dan mapping kelas.',
                    'icon' => 'groups',
                    'href' => '/students',
                    'badge' => 'Direktori',
                    'external' => false,
                ],
                [
                    'title' => 'Verval Data',
                    'subtitle' => 'Verifikasi dan validasi kelengkapan seluruh rincian data induk siswa.',
                    'icon' => 'fact_check',
                    'href' => '/students/verval',
                    'badge' => 'Verval',
                    'external' => false,
                ],
            ],
        ],
        'psb' => [
            'slug' => 'psb',
            'title' => 'PSB',
            'subtitle' => 'Pemetaan potensi sekolah asal SD/MI/PKBM dan ringkasan penerimaan siswa baru.',
            'icon' => 'analytics',
            'color' => 'emerald',
            'submenus' => [
                [
                    'title' => 'Pemetaan PSB',
                    'subtitle' => 'Sandingkan data SD/MI/PKBM se-Solo Raya & Kab. Grobogan dengan histori siswa baru.',
                    'icon' => 'analytics',
                    'href' => '/psb/ringkasan',
                    'badge' => 'Pemetaan',
                    'external' => false,
                ],
            ],
        ],
        'database-pegawai' => [
            'slug' => 'database-pegawai',
            'title' => 'Database Pegawai',
            'subtitle' => 'Manajemen data kepegawaian, arsip berkas, perizinan, dan statistik pegawai.',
            'icon' => 'badge',
            'color' => 'teal',
            'submenus' => [
                [
                    'title' => 'Statistik Pegawai',
                    'subtitle' => 'Rekapitulasi jumlah pendidik dan staf berdasarkan unit kerja dan status.',
                    'icon' => 'query_stats',
                    'href' => '/staff/statistics',
                    'badge' => 'Statistik',
                    'external' => false,
                ],
                [
                    'title' => 'Data Pegawai',
                    'subtitle' => 'Daftar data induk pegawai, riwayat jabatan, berkas SK, dan perizinan.',
                    'icon' => 'badge',
                    'href' => '/staff',
                    'badge' => 'Direktori',
                    'external' => false,
                ],
            ],
        ],
        'administrasi-aset' => [
            'slug' => 'administrasi-aset',
            'title' => 'Administrasi & Aset',
            'subtitle' => 'Layanan cetak berkas dokumen siswa serta portal inventaris aset yayasan.',
            'icon' => 'folder_shared',
            'color' => 'sky',
            'submenus' => [
                [
                    'title' => 'Administrasi',
                    'subtitle' => 'Cetak dokumen identitas siswa, pasfoto, dan kelengkapan arsip madrasah.',
                    'icon' => 'description',
                    'href' => '/administration',
                    'badge' => 'Cetak Berkas',
                    'external' => false,
                ],
                [
                    'title' => 'Aset Yayasan',
                    'subtitle' => 'Portal inventaris dan pengelolaan sarana prasarana aset yayasan.',
                    'icon' => 'inventory_2',
                    'href' => 'https://assetulil.com',
                    'badge' => 'Portal Eksternal',
                    'external' => true,
                ],
                [
                    'title' => 'Presensi',
                    'subtitle' => 'Portal presensi kehadiran siswa dan pegawai Yayasan Li Ulil Albab.',
                    'icon' => 'fact_check',
                    'href' => 'https://presensiulilalbab.com/',
                    'badge' => 'Portal Eksternal',
                    'external' => true,
                ],
            ],
        ],
        'akademik' => [
            'slug' => 'akademik',
            'title' => 'Akademik',
            'subtitle' => 'Pengelolaan rombongan belajar kelas, daftar halaqah, dan jurnal halaqah.',
            'icon' => 'menu_book',
            'color' => 'amber',
            'submenus' => [
                [
                    'title' => 'Pembelajaran',
                    'subtitle' => 'Penyusunan Modul Ajar kurikulum guru dengan bantuan AI dan arsip perangkat ajar.',
                    'icon' => 'menu_book',
                    'href' => '/pembelajaran/perangkat',
                    'badge' => 'Susun Modul Ajar',
                    'external' => false,
                ],
                [
                    'title' => 'Jurnal KBM',
                    'subtitle' => 'Catatan harian kegiatan belajar mengajar per unit dan kelas.',
                    'icon' => 'edit_note',
                    'href' => '/pembelajaran/jurnal-kbm',
                    'badge' => 'KBM Harian',
                    'external' => false,
                ],
                [
                    'title' => 'Jurnal Halaqah',
                    'subtitle' => 'Catatan capaian harian hafalan Al-Qur\'an santri PPTQ.',
                    'icon' => 'auto_stories',
                    'href' => '/pembelajaran/jurnal-halaqah',
                    'badge' => 'PPTQ Aktif',
                    'external' => false,
                ],
                [
                    'title' => 'Daftar Kelas',
                    'subtitle' => 'Manajemen rombongan belajar kelas dan pembagian santri/siswa aktif.',
                    'icon' => 'meeting_room',
                    'href' => '/pembelajaran/kelas',
                    'badge' => 'Rombel Aktif',
                    'external' => false,
                ],
                [
                    'title' => 'Daftar Halaqah',
                    'subtitle' => 'Pengelolaan kelompok halaqah Al-Qur\'an PPTQ dan pembagian santri asrama.',
                    'icon' => 'mosque',
                    'href' => '/pembelajaran/halaqah',
                    'badge' => 'PPTQ Aktif',
                    'external' => false,
                ],
            ],
        ],
        'kesiswaan' => [
            'slug' => 'kesiswaan',
            'title' => 'Kesiswaan',
            'subtitle' => 'Pengelolaan prestasi siswa, daftar lomba per unit, peserta, dan pemenang.',
            'icon' => 'diversity_3',
            'color' => 'rose',
            'submenus' => [
                [
                    'title' => 'Prestasi Siswa',
                    'subtitle' => 'Daftar lomba per unit (berjenjang/tidak), tingkat, kategori, rincian peserta, dan pemenang.',
                    'icon' => 'emoji_events',
                    'href' => '/kesiswaan/prestasi-siswa',
                    'badge' => 'Kesiswaan',
                    'external' => false,
                ],
            ],
        ],
    ];

    /**
     * Redirect the section request directly to its primary submenu.
     */
    public function show(Request $request, string $slug)
    {
        $primarySubmenuRoutes = [
            'database-siswa' => '/students',
            'psb' => '/psb/ringkasan',
            'database-pegawai' => '/staff',
            'administrasi-aset' => '/administration',
            'akademik' => '/pembelajaran/kelas',
            'kesiswaan' => '/kesiswaan/prestasi-siswa',
        ];

        if (! isset($primarySubmenuRoutes[$slug])) {
            abort(404, 'Kategori menu tidak ditemukan.');
        }

        // Validasi akses khusus Database Pegawai
        if ($slug === 'database-pegawai') {
            $user = $request->user();
            $canView = $user?->role === 'superadmin'
                || RolePermission::canAccess($user, 'employee_directory', 'view')
                || (bool) ($user?->can_view_employee ?? false);

            if (! $canView) {
                abort(403, 'Akses ditolak: Anda tidak memiliki izin untuk melihat database pegawai.');
            }
        }

        // Validasi akses khusus Menu Akademik
        if ($slug === 'akademik' && ! RolePermission::canAccess($request->user(), 'academic_menu', 'view')) {
            return redirect()
                ->route('dashboard')
                ->with('access_denied', 'Anda tidak memiliki hak akses untuk membuka Menu Akademik. Silakan hubungi Superadmin apabila memerlukan akses.');
        }

        return redirect($primarySubmenuRoutes[$slug]);
    }
}

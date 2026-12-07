<?php

namespace App\Services;

use App\Models\RppAiSetting;
use App\Models\Subject;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class SubjectMaterialGeneratorService
{
    public const REGULATION_LABEL_SMP = 'Permendikbudristek No. 12 Tahun 2024 & Keputusan Kepala BSKAP No. 032/H/KR/2024 (Kurikulum Merdeka Fase D)';

    public function __construct(private readonly RppAiService $aiService) {}

    /**
     * Hasilkan daftar materi (Bab ke-, Topik, Sub-topik) berdasarkan referensi peraturan pemerintah,
     * dan manfaatkan AI bila mapel khusus / tingkat lain membutuhkannya.
     *
     * @return array{
     *     items: array<int, array{chapter_number: int, topic: string, subtopics: string}>,
     *     source: string,
     *     regulation_label: string
     * }
     */
    public function generate(Subject $subject, string $gradeLevel, bool $preferAi = false): array
    {
        $grade = trim($gradeLevel);
        $builtIn = $preferAi ? [] : $this->resolveBuiltInChapters($subject->name, $grade);

        if (! empty($builtIn)) {
            return [
                'items' => $builtIn,
                'source' => 'government_ref',
                'regulation_label' => self::REGULATION_LABEL_SMP,
            ];
        }

        if (Schema::hasTable('rpp_ai_settings')) {
            $setting = RppAiSetting::query()->first();
            if ($setting && $setting->is_enabled && ! empty($setting->getDecryptedApiKey())) {
                $aiItems = $this->generateViaAi($setting, $subject, $grade);
                if (! empty($aiItems)) {
                    return [
                        'items' => $aiItems,
                        'source' => 'ai_government_ref',
                        'regulation_label' => 'Permendikbudristek No. 12 Tahun 2024 & BSKAP No. 032/H/KR/2024 (Disusun via AI)',
                    ];
                }
            }
        }

        // Fallback kedua jika preferAi diminta namun AI belum dikonfigurasi, pakai katalog bawaan bila tersedia
        if ($preferAi) {
            $fallbackBuiltIn = $this->resolveBuiltInChapters($subject->name, $grade);
            if (! empty($fallbackBuiltIn)) {
                return [
                    'items' => $fallbackBuiltIn,
                    'source' => 'government_ref',
                    'regulation_label' => self::REGULATION_LABEL_SMP,
                ];
            }
        }

        throw new RuntimeException(
            "Referensi otomatis standar tersedia langsung untuk mapel SMP (Kelas 7–9). Untuk mapel \"{$subject->name}\" (Tingkat {$grade}), silakan aktifkan AI di tab Pengaturan AI Pembelajaran atau tambahkan Bab secara manual."
        );
    }

    /**
     * @return array<int, array{chapter_number: int, topic: string, subtopics: string}>
     */
    private function generateViaAi(RppAiSetting $setting, Subject $subject, string $gradeLevel): array
    {
        $prompt = <<<PROMPT
Anda adalah pakar kurikulum nasional Indonesia (Kemendikbudristek).
Susunlah daftar Bab materi pembelajaran lengkap 1 tahun pelajaran (Semester Ganjil & Genap) sesuai peraturan pemerintah terbaru:
- Permendikbudristek No. 12 Tahun 2024 (Kurikulum Merdeka)
- Keputusan Kepala BSKAP No. 032/H/KR/2024 tentang Capaian Pembelajaran (dan KMA No. 450/2024 bila mapel keagamaan Islam)

Parameter:
- Unit Pendidikan: {$subject->unit}
- Mata Pelajaran: {$subject->name} ({$subject->category})
- Tingkat / Kelas: Kelas {$gradeLevel}
- Alokasi JP: {$subject->jp_per_week} JP per minggu

Kembalikan HANYA JSON valid berbentuk:
{
  "materials": [
    {
      "chapter_number": 1,
      "topic": "Judul Bab / Topik Utama",
      "subtopics": [
        "Sub-topik 1",
        "Sub-topik 2",
        "Sub-topik 3"
      ]
    }
  ]
}
Pastikan setiap poin sub-topik menjadi item/baris tersendiri agar mudah dipilih satu per satu. Berikan minimal 6 hingga 10 Bab yang runtut dan akurat sesuai buku teks resmi Kurikulum Merdeka.
PROMPT;

        $decoded = $this->aiService->generateCustomJson($setting, $prompt, 35);
        $rawList = $decoded['materials'] ?? $decoded['chapters'] ?? [];

        if (! is_array($rawList)) {
            return [];
        }

        $items = [];
        $counter = 1;
        foreach ($rawList as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $topic = trim((string) ($entry['topic'] ?? $entry['topik'] ?? ''));
            if ($topic === '') {
                continue;
            }

            $rawSub = $entry['subtopics'] ?? $entry['subtopik'] ?? '';
            if (is_array($rawSub)) {
                $subLines = array_values(array_filter(array_map(
                    fn ($v): string => trim(ltrim(trim((string) $v), "-•*\t ")),
                    $rawSub
                )));
                $subtopics = implode("\n", $subLines);
            } else {
                $split = preg_split('/\r\n|\r|\n|;/', trim((string) $rawSub)) ?: [];
                $subLines = array_values(array_filter(array_map(
                    fn (string $v): string => trim(ltrim(trim($v), "-•*\t ")),
                    $split
                )));
                $subtopics = implode("\n", $subLines);
            }

            $items[] = [
                'chapter_number' => max(1, (int) ($entry['chapter_number'] ?? $entry['bab'] ?? $counter)),
                'topic' => mb_substr($topic, 0, 250),
                'subtopics' => $subtopics,
            ];
            $counter++;
        }

        return $items;
    }

    /**
     * Katalog kurasi materi SMP (Kelas 7, 8, 9) berdasarkan Kurikulum Merdeka Kemendikbudristek & BSKAP.
     *
     * @return array<int, array{chapter_number: int, topic: string, subtopics: string}>
     */
    private function resolveBuiltInChapters(string $subjectName, string $grade): array
    {
        if (! in_array($grade, ['7', '8', '9'], true)) {
            return [];
        }

        $key = $this->normalizeSubjectKey($subjectName);
        if ($key === '') {
            return [];
        }

        $catalog = $this->smpCatalog();

        return $catalog[$key][$grade] ?? [];
    }

    private function normalizeSubjectKey(string $name): string
    {
        $n = mb_strtolower(trim($name));

        if (str_contains($n, 'agama') || str_contains($n, 'pai')) {
            return 'pai';
        }
        if (str_contains($n, 'pancasila') || str_contains($n, 'ppkn')) {
            return 'pancasila';
        }
        if (str_contains($n, 'bahasa indonesia')) {
            return 'bind';
        }
        if (str_contains($n, 'matematika')) {
            return 'mtk';
        }
        if (str_contains($n, 'pengetahuan alam') || preg_match('/\bipa\b/', $n)) {
            return 'ipa';
        }
        if (str_contains($n, 'pengetahuan sosial') || preg_match('/\bips\b/', $n)) {
            return 'ips';
        }
        if (str_contains($n, 'bahasa inggris')) {
            return 'bing';
        }
        if (str_contains($n, 'pjok') || str_contains($n, 'jasmani') || str_contains($n, 'olahraga')) {
            return 'pjok';
        }
        if (str_contains($n, 'informatika') || str_contains($n, 'tik')) {
            return 'inf';
        }
        if (str_contains($n, 'seni') || str_contains($n, 'prakarya')) {
            return 'seni';
        }
        if (str_contains($n, 'jawa')) {
            return 'bjawa';
        }
        if (str_contains($n, 'arab')) {
            return 'barab';
        }
        if (str_contains($n, 'qur\'an') || str_contains($n, 'quran') || str_contains($n, 'tahfidz') || str_contains($n, 'hadits')) {
            return 'qurdis';
        }

        return '';
    }

    /**
     * @return array<string, array<string, array<int, array{chapter_number: int, topic: string, subtopics: string}>>>
     */
    private function smpCatalog(): array
    {
        return [
            'pai' => [
                '7' => [
                    ['chapter_number' => 1, 'topic' => 'Al-Qur\'an dan Sunnah sebagai Pedoman Hidup', 'subtopics' => "- Membaca Q.S. an-Nisa/4:59 dan Q.S. an-Nahl/16:64\n- Hukum bacaan Alif Lam Syamsiyah dan Qamariyah\n- Kedudukan Al-Qur'an dan Hadis dalam Islam"],
                    ['chapter_number' => 2, 'topic' => 'Meneladan Nama dan Sifat Allah untuk Kebaikan Hidup', 'subtopics' => "- Mengenal Asmaul Husna (al-'Alim, al-Khabir, as-Sami', al-Basir)\n- Perilaku teliti, waspada, tekun belajar, dan intropeksi"],
                    ['chapter_number' => 3, 'topic' => 'Menghadirkan Salat dan Zikir dalam Kehidupan', 'subtopics' => "- Makna hakikat salat lima waktu dan zikir\n- Salat sebagai pencegah perbuatan keji dan mungkar"],
                    ['chapter_number' => 4, 'topic' => 'Mengagungkan Allah SWT dengan Tunduk pada Perintah-Nya', 'subtopics' => "- Sujud syukur, sujud sahwi, dan sujud tilawah\n- Tata cara, bacaan, dan hikmah pelaksanaan sujud"],
                    ['chapter_number' => 5, 'topic' => 'Damaskus: Pusat Peradaban Timur Islam (661–750 M)', 'subtopics' => "- Sejarah berdirinya Daulah Umayyah di Damaskus\n- Kemajuan ilmu pengetahuan dan tokoh cendekiawan"],
                    ['chapter_number' => 6, 'topic' => 'Alam Semesta sebagai Tanda Kekuasaan Allah SWT', 'subtopics' => "- Q.S. al-Anbiya/21:30 dan Q.S. al-A'raf/7:54\n- Hukum bacaan Gunnah dan mencintai kelestarian alam"],
                    ['chapter_number' => 7, 'topic' => 'Mawas Diri dan Intropeksi dalam Menjalani Kehidupan', 'subtopics' => "- Iman kepada Malaikat Allah SWT\n- Hikmah beriman kepada malaikat dalam perilaku sehari-hari"],
                    ['chapter_number' => 8, 'topic' => 'Menghindari Gibah dan Melaksanakan Tabayun', 'subtopics' => "- Larangan gibah dan fitnah dalam Islam\n- Pentingnya tabayun dalam bermedia sosial"],
                    ['chapter_number' => 9, 'topic' => 'Rukhsah: Kemudahan dari Allah SWT dalam Beribadah', 'subtopics' => "- Kemudahan dalam salat (jamak, qasar, saat sakit)\n- Kemudahan dalam puasa, zakat, dan haji"],
                    ['chapter_number' => 10, 'topic' => 'Andalusia: Kota Peradaban Islam di Barat (756–1031 M)', 'subtopics' => "- Bani Umayyah di Andalusia dan pusat ilmu Cordova\n- Nilai keteladanan toleransi dan kemajuan sains"],
                ],
                '8' => [
                    ['chapter_number' => 1, 'topic' => 'Inspirasi Al-Qur\'an: Melestarikan Alam, Menjaga Kehidupan', 'subtopics' => "- Q.S. ar-Rum/30:41, Ibrahim/14:32, az-Zukhruf/43:13\n- Hukum bacaan Ra' Tafkhim dan Tarqiq"],
                    ['chapter_number' => 2, 'topic' => 'Meyakini Kitab-Kitab Allah: Menjadi Generasi Pecinta Al-Qur\'an', 'subtopics' => "- Kitab Taurat, Zabur, Injil, dan Al-Qur'an\n- Perbedaan kitab dan suhuf serta adab terhadap Al-Qur'an"],
                    ['chapter_number' => 3, 'topic' => 'Menjadi Pribadi Berintegritas dengan Sifat Amanah dan Jujur', 'subtopics' => "- Hakikat amanah kepada Allah, sesama, dan diri sendiri\n- Praktik jujur di sekolah dan pergaulan"],
                    ['chapter_number' => 4, 'topic' => 'Ibadah dengan Disiplin dan Penuh Harap (Salat Gerhana, Istisqa, Jenazah)', 'subtopics' => "- Tata cara salat gerhana (Kusuf & Khusuf)\n- Salat Istisqa dan penyelenggaraan salat jenazah"],
                    ['chapter_number' => 5, 'topic' => 'Meneladani Produktivitas Karya Ilmiah Masa Keemasan Abbasiyah', 'subtopics' => "- Sejarah Baitul Hikmah di Baghdad\n- Kontribusi ulama dan ilmuwan muslim masa Abbasiyah"],
                    ['chapter_number' => 6, 'topic' => 'Inspirasi Al-Qur\'an: Indahnya Beragama secara Moderat', 'subtopics' => "- Q.S. al-Baqarah/2:143 (Ummatan Wasathan)\n- Hukum bacaan Nun Mati/Tanwin dan Mim Mati\n- Sikap tasamuh dan toleransi beragama"],
                    ['chapter_number' => 7, 'topic' => 'Meyakini Nabi dan Rasul Allah: Menjadi Generasi Digital Berkarakter', 'subtopics' => "- Sifat wajib, mustahil, dan jaiz bagi Rasul\n- Keteladanan Rasul Ulul Azmi"],
                    ['chapter_number' => 8, 'topic' => 'Menjadi Generasi Toleran Membangun Harmoni Intern & Antar Umat', 'subtopics' => "- Prinsip toleransi dan kebebasan beragama dalam Islam\n- Menjaga persaudaraan sesama bangsa"],
                    ['chapter_number' => 9, 'topic' => 'Menjadi Pribadi Tepercaya serta Terhindar dari Riba dalam Jual Beli', 'subtopics' => "- Syarat dan rukun jual beli serta hutang piutang\n- Bahaya riba dan praktik transaksi syariah"],
                    ['chapter_number' => 10, 'topic' => 'Meneladani Inspirasi Karya Ilmuwan Muslim Masa Abbasiyah', 'subtopics' => "- Karya ilmuwan bidang kedokteran, matematika, astronomi\n- Semangat literasi dan inovasi pelajar muslim"],
                ],
                '9' => [
                    ['chapter_number' => 1, 'topic' => 'Al-Qur\'an Menginspirasi: Meraih Kesuksesan dengan Semangat Ilmu', 'subtopics' => "- Q.S. al-Mujadilah/58:11 dan Q.S. az-Zumar/39:9\n- Hukum bacaan Waqaf dan keutamaan penuntut ilmu"],
                    ['chapter_number' => 2, 'topic' => 'Meyakini Hari Akhir dengan Mawas Diri', 'subtopics' => "- Kiamat Sugra dan Kiamat Kubra\n- Tahapan kehidupan akhirat (Barzakh, Mahsyar, Mizan, Sirat)"],
                    ['chapter_number' => 3, 'topic' => 'Indahnya Etika Pergaulan dan Komunikasi Islami', 'subtopics' => "- Adab berinteraksi dengan orang tua, guru, teman sebaya\n- Komunikasi santun dan anti-perundungan di dunia digital"],
                    ['chapter_number' => 4, 'topic' => 'Bersyukur dengan Akikah, Peduli Sesama dengan Berkurban', 'subtopics' => "- Ketentuan penyembelihan hewan secara syar'i\n- Syarat, waktu, dan hikmah ibadah kurban dan akikah"],
                    ['chapter_number' => 5, 'topic' => 'Mengapresiasi Peradaban Daulah Usmani', 'subtopics' => "- Sejarah pertumbuhan dan puncak kejayaan Daulah Usmani\n- Peninggalan seni, arsitektur, dan administrasi"],
                    ['chapter_number' => 6, 'topic' => 'Al-Qur\'an Menginspirasi: Menjadi Khalifatullah Fil Ard Penebar Kasih Sayang', 'subtopics' => "- Q.S. al-Baqarah/2:30 dan Q.S. al-Qasas/28:77\n- Hukum bacaan Mad Tabi'i dan Mad Far'i"],
                    ['chapter_number' => 7, 'topic' => 'Meraih Ketenangan Jiwa dengan Meyakini Qada dan Qadar', 'subtopics' => "- Perbedaan Qada, Qadar, Takdir Mubram, dan Muallaq\n- Ikhtiar, doa, dan tawakal dalam meraih cita-cita"],
                    ['chapter_number' => 8, 'topic' => 'Dengan Seni Islami, Kehidupan Semakin Harmoni', 'subtopics' => "- Pandangan Islam terhadap seni dan keindahan\n- Menjaga kesopanan dalam berekspresi seni"],
                    ['chapter_number' => 9, 'topic' => 'Mengenal Imam Mazhab Ibadah dengan Matang', 'subtopics' => "- Biografi ringkas Imam Abu Hanifah, Malik, Syafi'i, Ahmad\n- Sikap bijak menyikapi perbedaan pendapat fikih"],
                    ['chapter_number' => 10, 'topic' => 'Mengapresiasi Peradaban Pada Masa Syafawi dan Mughal', 'subtopics' => "- Kemajuan kebudayaan dan arsitektur Syafawi & Mughal\n- Ibrah sejarah bagi peradaban Islam masa kini"],
                ],
            ],
            'pancasila' => [
                '7' => [
                    ['chapter_number' => 1, 'topic' => 'Sejarah Kelahiran Pancasila', 'subtopics' => "- Latar sejarah perumusan Pancasila (BPUPK & PPKI)\n- Kelahiran Pancasila 1 Juni dan Piagam Jakarta 22 Juni\n- Penetapan Pancasila 18 Agustus 1945"],
                    ['chapter_number' => 2, 'topic' => 'Norma dan UUD NRI Tahun 1945', 'subtopics' => "- Norma agama, kesusilaan, kesopanan, dan hukum\n- Hak dan kewajiban warga negara\n- Sejarah perumusan UUD NRI Tahun 1945"],
                    ['chapter_number' => 3, 'topic' => 'Kesatuan Indonesia dan Karakteristik Daerah', 'subtopics' => "- Wilayah NKRI sebagai satu kesatuan\n- Indonesia sebagai negara kesatuan\n- Mempertahankan persatuan dan kesatuan di lingkungan sekitar"],
                    ['chapter_number' => 4, 'topic' => 'Kebinekaan Indonesia', 'subtopics' => "- Keragaman gender, suku, budaya, agama, dan ras\n- Menjaga nilai penting kebinekaan dalam Bhinneka Tunggal Ika"],
                    ['chapter_number' => 5, 'topic' => 'Menghargai Lingkungan dan Budaya Lokal', 'subtopics' => "- Mengenal lingkungan sekitar dan situs budaya lokal\n- Produk pangan, kesenian lokal, serta gotong royong"],
                ],
                '8' => [
                    ['chapter_number' => 1, 'topic' => 'Pancasila dalam Kehidupan Bangsaku', 'subtopics' => "- Pancasila sebagai dasar negara, pandangan hidup, dan ideologi\n- Pengamalan nilai sila Pancasila di sekolah dan masyarakat"],
                    ['chapter_number' => 2, 'topic' => 'Peduli Lingkungan dan Budaya Daerah dalam Bingkai NKRI', 'subtopics' => "- Hubungan Pancasila dengan UUD NRI Tahun 1945\n- Wujud cinta tanah air melalui pelestarian budaya daerah"],
                    ['chapter_number' => 3, 'topic' => 'Tata Urutan Peraturan Perundang-undangan di Indonesia', 'subtopics' => "- Makna peraturan perundang-undangan nasional\n- Hierarki UU No. 12 Tahun 2011 dan kepatuhan hukum"],
                    ['chapter_number' => 4, 'topic' => 'Kebangkitan Nasional dan Sumpah Pemuda', 'subtopics' => "- Sejarah Kebangkitan Nasional 1908 dan Budi Utomo\n- Nilai luhur Sumpah Pemuda 1928 bagi generasi muda"],
                    ['chapter_number' => 5, 'topic' => 'Merawat Keutuhan Bangsa dan Budaya Nasional', 'subtopics' => "- Jati diri bangsa Indonesia di era global\n- Kolaborasi dan solidaritas antargenerasi"],
                    ['chapter_number' => 6, 'topic' => 'Literasi Digital dalam Etika Berpancasila', 'subtopics' => "- Etika bermedia sosial sesuai nilai Pancasila\n- Mencegah hoaks, ujaran kebencian, dan perundungan siber"],
                ],
                '9' => [
                    ['chapter_number' => 1, 'topic' => 'Hubungan Pancasila dengan UUD 1945, Bhinneka Tunggal Ika, dan NKRI', 'subtopics' => "- Keterkaitan empat konsensus kebangsaan\n- Dinamika penerapan Pancasila dalam praktik kenegaraan"],
                    ['chapter_number' => 2, 'topic' => 'Hak dan Kewajiban Warga Negara', 'subtopics' => "- Makna hak dan kewajiban dalam UUD NRI Tahun 1945\n- Keseimbangan hak dan tanggung jawab di masyarakat"],
                    ['chapter_number' => 3, 'topic' => 'Kemerdekaan Berpendapat Warga Negara pada Era Keterbukaan Informasi', 'subtopics' => "- Jaminan kebebasan berpendapat yang bertanggung jawab\n- Tata cara penyampaian aspirasi secara demokratis"],
                    ['chapter_number' => 4, 'topic' => 'Menjaga dan Melestarikan Tradisi, Kearifan Lokal, serta Budaya', 'subtopics' => "- Pelestarian tradisi dan budaya lokal di tengah globalisasi\n- Diplomasi budaya Indonesia di kancah global"],
                    ['chapter_number' => 5, 'topic' => 'Menjaga Keutuhan Wilayah Negara Kesatuan Republik Indonesia', 'subtopics' => "- Komitmen bela negara dan wawasan nusantara\n- Peran pelajar dalam menjaga kedaulatan NKRI"],
                ],
            ],
            'bind' => [
                '7' => [
                    ['chapter_number' => 1, 'topic' => 'Jelajah Nusantara (Teks Deskripsi)', 'subtopics' => "- Memahami isi dan unsur kebahasaan teks deskripsi\n- Menelaah majas dan kata konkret dalam deskripsi\n- Menyajikan teks deskripsi secara lisan dan tulis"],
                    ['chapter_number' => 2, 'topic' => 'Berkelana di Dunia Imajinasi (Puisi Rakyat & Cerita Fantasi)', 'subtopics' => "- Mengenal pantun, gurindam, dan syair\n- Unsur intrinsik cerita fantasi\n- Menulis puisi rakyat dan cerita fantasi sederhana"],
                    ['chapter_number' => 3, 'topic' => 'Hal yang Baik bagi Tubuh (Teks Prosedur)', 'subtopics' => "- Ciri, tujuan, dan struktur teks prosedur\n- Kalimat perintah, larangan, dan keterangan cara\n- Menyusun teks prosedur pola hidup sehat"],
                    ['chapter_number' => 4, 'topic' => 'Aksi Nyata Para Pelindung Bumi (Teks Berita)', 'subtopics' => "- Unsur ADiKSiMBa dalam teks berita\n- Membedakan berita faktual dan hoaks\n- Menulis teks berita eksplanatif"],
                    ['chapter_number' => 5, 'topic' => 'Membuka Gerbang Dunia (Teks Tanggapan Buku)', 'subtopics' => "- Membedakan buku fiksi dan nonfiksi\n- Mengidentifikasi bagian buku dan peta pikiran\n- Menulis teks tanggapan terhadap buku bergambar"],
                    ['chapter_number' => 6, 'topic' => 'Sampaikan Melalui Surat (Surat Pribadi & Surat Resmi)', 'subtopics' => "- Struktur surat pribadi dan surat resmi\n- Bahasa baku dan sapaan santun dalam surat\n- Menulis surat pribadi dan surat dinas"],
                ],
                '8' => [
                    ['chapter_number' => 1, 'topic' => 'Menulis Teks Laporan Hasil Observasi', 'subtopics' => "- Memahami teks laporan hasil observasi (LHO)\n- Kalimat definisi, deskripsi, dan data objektif\n- Menyusun laporan hasil observasi lapangan"],
                    ['chapter_number' => 2, 'topic' => 'Membuat Iklan, Slogan, dan Poster', 'subtopics' => "- Perbedaan pesan iklan komersial dan nonkomersial\n- Kalimat persuasif dan imperatif dalam slogan/poster\n- Merancang iklan dan poster kreatif"],
                    ['chapter_number' => 3, 'topic' => 'Menulis Artikel Ilmiah Populer', 'subtopics' => "- Ciri artikel ilmiah populer (fakta dan opini)\n- Cara mengumpulkan data wawancara dan kuesioner\n- Menyusun artikel ilmiah populer tentang isu sekolah"],
                    ['chapter_number' => 4, 'topic' => 'Mengulas Karya Fiksi', 'subtopics' => "- Mengenal karya fiksi cerpen dan novel remaja\n- Unsur intrinsik, konotasi, dan denotasi\n- Menulis resensi / ulasan karya fiksi"],
                    ['chapter_number' => 5, 'topic' => 'Menciptakan Puisi dan Teks Pidato', 'subtopics' => "- Mengenal puisi diafan dan puisi prismatis serta majas\n- Struktur teks pidato persuasif\n- Berpidato dengan artikulasi dan intonasi tepat"],
                ],
                '9' => [
                    ['chapter_number' => 1, 'topic' => 'Demi Keluarga (Teks Deskripsi Kehidupan Keluarga)', 'subtopics' => "- Memahami ide pokok dan ide pendukung teks deskripsi\n- Kosakata serapan dan konjungsi\n- Menulis teks deskripsi bertema keluarga"],
                    ['chapter_number' => 2, 'topic' => 'Buku-Buku Berbicara (Teks Prosedur)', 'subtopics' => "- Mengubah kutipan cerpen menjadi teks prosedur\n- Kalimat efektif dalam infografik prosedur\n- Praktik membuat panduan berbasis literasi"],
                    ['chapter_number' => 3, 'topic' => 'Komunikasi Ujung Jari (Teks Rekon)', 'subtopics' => "- Memahami teks rekon faktual dan imajinatif\n- Membedakan fakta, opini, dan asumsi\n- Menulis pengalaman komunikasi digital"],
                    ['chapter_number' => 4, 'topic' => 'Dari Hobi Menjadi Pundi-Pundi (Teks Eksplanasi)', 'subtopics' => "- Struktur sebab-akibat dalam teks eksplanasi\n- Menelaah teks eksplanasi kewirausahaan\n- Merancang poster dan presentasi produk"],
                    ['chapter_number' => 5, 'topic' => 'Menuju Laut & Merencanakan Masa Depan (Teks Laporan & Diskusi)', 'subtopics' => "- Menyampaikan argumentasi dalam teks diskusi\n- Menulis esai argumentatif dan laporan proyek"],
                ],
            ],
            'mtk' => [
                '7' => [
                    ['chapter_number' => 1, 'topic' => 'Bilangan Bulat dan Bilangan Rasional', 'subtopics' => "- Membandingkan dan mengurutkan bilangan bulat serta pecahan\n- Operasi hitung campuran bilangan bulat dan rasional\n- Faktor, FPB, dan KPK dalam pemecahan masalah"],
                    ['chapter_number' => 2, 'topic' => 'Aljabar', 'subtopics' => "- Bentuk aljabar, koefisien, variabel, dan konstanta\n- Sifat distributif dan penyederhanaan suku sejenis\n- Pemodelan masalah sehari-hari ke bentuk aljabar"],
                    ['chapter_number' => 3, 'topic' => 'Rasio dan Perbandingan', 'subtopics' => "- Konsep rasio senilai dan perbandingan berbalik nilai\n- Skala peta dan laju perubahan satuan"],
                    ['chapter_number' => 4, 'topic' => 'Kesebangunan dan Hubungan Antarsudut', 'subtopics' => "- Hubungan antar sudut pada garis berpotongan dan sejajar\n- Konsep kesebangunan pada segitiga dan segi empat"],
                    ['chapter_number' => 5, 'topic' => 'Bangun Ruang', 'subtopics' => "- Sifat, jaring-jaring, luas permukaan, dan volume prisma & limas\n- Tabung, kerucut, dan bola dasar"],
                    ['chapter_number' => 6, 'topic' => 'Data dan Diagram (Statistika)', 'subtopics' => "- Mengumpulkan dan mengelompokkan data\n- Penyajian diagram batang, garis, dan lingkaran"],
                ],
                '8' => [
                    ['chapter_number' => 1, 'topic' => 'Bilangan Berpangkat', 'subtopics' => "- Sifat-sifat bilangan berpangkat bulat positif, nol, negatif\n- Bentuk akar dan penyederhanaannya\n- Penulisan bentuk baku (notasi ilmiah)"],
                    ['chapter_number' => 2, 'topic' => 'Teorema Pythagoras', 'subtopics' => "- Pembuktian Teorema Pythagoras dan Tripel Pythagoras\n- Menentukan jenis segitiga dan jarak dua titik\n- Penerapan segitiga siku-siku khusus"],
                    ['chapter_number' => 3, 'topic' => 'Persamaan Linier dan Pertidaksamaan Linier Satu Variabel', 'subtopics' => "- Penyelesaian PLSV dan penerapannya\n- Himpunan penyelesaian PtLSV pada garis bilangan"],
                    ['chapter_number' => 4, 'topic' => 'Relasi dan Fungsi', 'subtopics' => "- Himpunan, penyajian relasi (diagram panah, kartesius, himpunan pasangan)\n- Pengertian fungsi, nilai fungsi, dan korespondensi satu-satu"],
                    ['chapter_number' => 5, 'topic' => 'Persamaan Garis Lurus', 'subtopics' => "- Gradien (kemiringan) garis lurus\n- Menyusun persamaan garis sejajar dan tegak lurus"],
                    ['chapter_number' => 6, 'topic' => 'Statistika', 'subtopics' => "- Pemusatan data (mean, median, modus)\n- Ukuran penyebaran data (jangkauan, kuartil, simpangan kuartil)"],
                ],
                '9' => [
                    ['chapter_number' => 1, 'topic' => 'Sistem Persamaan Linear Dua Variabel (SPLDV)', 'subtopics' => "- Konsep persamaan linear dua variabel\n- Metode grafik, substitusi, eliminasi, dan campuran\n- Pemecahan masalah kontekstual SPLDV"],
                    ['chapter_number' => 2, 'topic' => 'Bangun Ruang', 'subtopics' => "- Klasifikasi dan jaring-jaring bangun ruang\n- Luas permukaan serta volume prisma, limas, tabung, kerucut, dan bola"],
                    ['chapter_number' => 3, 'topic' => 'Transformasi Geometri', 'subtopics' => "- Translasi (pergeseran) dan Refleksi (pencerminan)\n- Rotasi (perputaran) dan Dilatasi (perbesaran)\n- Kekongruenan bidang datar"],
                    ['chapter_number' => 4, 'topic' => 'Peluang dan Pemilihan Sampel', 'subtopics' => "- Ruang sampel, titik sampel, dan frekuensi relatif\n- Peluang empirik, peluang teoretik, serta frekuensi harapan\n- Teknik pengambilan sampel acak yang representatif"],
                ],
            ],
            'ipa' => [
                '7' => [
                    ['chapter_number' => 1, 'topic' => 'Hakikat Ilmu Sains dan Metode Ilmiah', 'subtopics' => "- Cabang ilmu sains dan laboratorium IPA\n- Besaran pokok, besaran turunan, pengukuran, dan satuan SI\n- Merancang percobaan dengan metode ilmiah"],
                    ['chapter_number' => 2, 'topic' => 'Zat dan Perubahannya', 'subtopics' => "- Wujud zat (padat, cair, gas) dan model partikel\n- Perubahan wujud, perubahan fisika vs kimia, dan massa jenis"],
                    ['chapter_number' => 3, 'topic' => 'Suhu, Kalor, dan Pemuaian', 'subtopics' => "- Termometer dan konversi skala suhu (C, R, F, K)\n- Perpindahan kalor (konduksi, konveksi, radiasi) dan pemuaian"],
                    ['chapter_number' => 4, 'topic' => 'Gerak dan Gaya', 'subtopics' => "- Kecepatan, percepatan, dan gerak lurus beraturan\n- Hukum I, II, dan III Newton serta gaya gesek"],
                    ['chapter_number' => 5, 'topic' => 'Klasifikasi Makhluk Hidup', 'subtopics' => "- Ciri makhluk hidup dan kunci dikotomi\n- Klasifikasi lima kingdom makhluk hidup"],
                    ['chapter_number' => 6, 'topic' => 'Ekologi dan Keanekaragaman Hayati Indonesia', 'subtopics' => "- Ekosistem, rantai makanan, dan interaksi antar komponen\n- Keanekaragaman hayati Indonesia serta upaya konservasi"],
                    ['chapter_number' => 7, 'topic' => 'Bumi dan Tata Surya', 'subtopics' => "- Anggota tata surya dan karakteristik planet\n- Gerak rotasi, revolusi bumi-bulan, gerhana, dan pasang surut"],
                ],
                '8' => [
                    ['chapter_number' => 1, 'topic' => 'Pengenalan Sel', 'subtopics' => "- Teori sel dan cara menggunakan mikroskop\n- Perbedaan sel hewan dan sel tumbuhan\n- Spesialisasi sel menuju organ dan sistem organ"],
                    ['chapter_number' => 2, 'topic' => 'Struktur dan Fungsi Tubuh Makhluk Hidup', 'subtopics' => "- Zat makanan dan sistem pencernaan manusia\n- Sistem peredaran darah dan sistem pernapasan\n- Sistem ekskresi dan pemeliharaan kesehatan organ"],
                    ['chapter_number' => 3, 'topic' => 'Usaha, Energi, dan Pesawat Sederhana', 'subtopics' => "- Konsep usaha dan daya\n- Energi kinetik, potensial, dan kekekalan energi mekanik\n- Tuas, katrol, roda berporos, dan bidang miring"],
                    ['chapter_number' => 4, 'topic' => 'Getaran, Gelombang, dan Cahaya', 'subtopics' => "- Frekuensi, periode getaran, gelombang transversal & longitudinal\n- Bunyi, pemantulan, pembiasan cahaya, serta alat optik"],
                    ['chapter_number' => 5, 'topic' => 'Unsur, Senyawa, dan Campuran', 'subtopics' => "- Sifat unsur logam/nonlogam dan tabel periodik sederhana\n- Pembentukan senyawa dan pemisahan campuran"],
                    ['chapter_number' => 6, 'topic' => 'Struktur Bumi dan Perkembangannya', 'subtopics' => "- Lapisan struktur bumi dan lempeng tektonik\n- Gempa bumi, gunung berapi, dan mitigasi bencana"],
                ],
                '9' => [
                    ['chapter_number' => 1, 'topic' => 'Pertumbuhan dan Perkembangan', 'subtopics' => "- Pertumbuhan dan perkembangan manusia (siklus hidup)\n- Pertumbuhan dan perkembangan hewan serta tumbuhan"],
                    ['chapter_number' => 2, 'topic' => 'Sistem Koordinasi, Reproduksi, dan Homeostasis Manusia', 'subtopics' => "- Sistem saraf, indra, dan hormon\n- Sistem reproduksi pria & wanita serta pencegahannya\n- Homeostasis suhu dan kadar gula darah"],
                    ['chapter_number' => 3, 'topic' => 'Tekanan', 'subtopics' => "- Tekanan zat padat, tekanan hidrostatis, dan Hukum Pascal\n- Hukum Archimedes dan tekanan gas pada paru-paru"],
                    ['chapter_number' => 4, 'topic' => 'Listrik, Magnet, dan Sumber Energi Alternatif', 'subtopics' => "- Listrik statis, rangkaian listrik dinamis, dan Hukum Ohm\n- Sifat kemagnetan, induksi elektromagnetik, dan energi terbarukan"],
                    ['chapter_number' => 5, 'topic' => 'Reaksi-Reaksi Kimia dan Dinamikanya', 'subtopics' => "- Persamaan reaksi kimia dasar\n- Sifat larutan asam, basa, netral (indikator pH) serta laju reaksi"],
                    ['chapter_number' => 6, 'topic' => 'Pewarisan Sifat dan Bioteknologi', 'subtopics' => "- DNA, kromosom, dan persilangan Monohibrid & Dihibrid Mendel\n- Bioteknologi konvensional & modern untuk pangan"],
                    ['chapter_number' => 7, 'topic' => 'Isu-Isu Lingkungan', 'subtopics' => "- Kesehatan lingkungan, pemanasan global, dan krisis energi\n- Ketersediaan pangan serta langkah aksi nyata pelajar"],
                ],
            ],
            'ips' => [
                '7' => [
                    ['chapter_number' => 1, 'topic' => 'Tema 1: Kehidupan Sosial dan Kondisi Lingkungan Sekitar', 'subtopics' => "- Keberadaan diri dan silsilah keluarga\n- Lokasi, peta dasar, dan interaksi sosial\n- Nilai, norma, serta sosialisasi dalam keluarga dan masyarakat"],
                    ['chapter_number' => 2, 'topic' => 'Tema 2: Keberagaman Lingkungan Sekitar', 'subtopics' => "- Berkenalan dengan lingkungan alam dan masyarakat praaksara\n- Pembiasaan melestarikan udara, air, dan tanah\n- Pembangunan berkelanjutan dan kelangkaan"],
                    ['chapter_number' => 3, 'topic' => 'Tema 3: Potensi Ekonomi Lingkungan', 'subtopics' => "- Pemanfaatan sumber daya alam hutan, tambang, dan maritim\n- Penyebab perubahan potensi SDA dan kegiatan ekonomi\n- Status dan peran sosial serta diferensiasi ekonomi"],
                    ['chapter_number' => 4, 'topic' => 'Tema 4: Pemberdayaan Masyarakat', 'subtopics' => "- Keragaman sosial budaya di Indonesia\n- Pengaruh kerajaan Hindu-Buddha dan Islam di Nusantara\n- Literasi keuangan dan pemberdayaan komunitas lokal"],
                ],
                '8' => [
                    ['chapter_number' => 1, 'topic' => 'Tema 1: Kondisi Geografis dan Pelestarian Sumber Daya Alam', 'subtopics' => "- Keragaman alam Indonesia dan letak geografis-geologis\n- Pemanfaatan SDA serta kualitas SDM Indonesia\n- Peran lembaga sosial dalam pemanfaatan sumber daya"],
                    ['chapter_number' => 2, 'topic' => 'Tema 2: Kemajemukan Masyarakat Indonesia', 'subtopics' => "- Keragaman aktivitas ekonomi masyarakat\n- Mobilitas sosial masyarakat (vertikal, horizontal)\n- Interaksi budaya masa kerajaan Islam di Indonesia"],
                    ['chapter_number' => 3, 'topic' => 'Tema 3: Nasionalisme dan Jati Diri Bangsa', 'subtopics' => "- Penjelajahan samudra, kolonialisme, dan perlawanan daerah\n- Pergerakan kebangsaan Indonesia menuju kemerdekaan\n- Pemerataan pembangunan ekonomi dan konflik sosial"],
                    ['chapter_number' => 4, 'topic' => 'Tema 4: Pembangunan Perekonomian Indonesia', 'subtopics' => "- Kondisi ekonomi awal kemerdekaan hingga masa kini\n- Perdagangan internasional dan peran ekspor-impor\n- Dinamika kependudukan Indonesia"],
                ],
                '9' => [
                    ['chapter_number' => 1, 'topic' => 'Tema 1: Manusia dan Perubahan', 'subtopics' => "- Pengertian, bentuk, faktor penyebab, dan dampak perubahan sosial\n- Perubahan sosial masyarakat Indonesia di era modernisasi\n- Kearifan lokal sebagai filter budaya asing"],
                    ['chapter_number' => 2, 'topic' => 'Tema 2: Perkembangan Ekonomi Digital', 'subtopics' => "- Uang, lembaga keuangan, dan sistem pembayaran digital\n- Interaksi masyarakat abad 21 & transaksi e-commerce\n- Literasi finansial dan manajemen keuangan pribadi"],
                    ['chapter_number' => 3, 'topic' => 'Tema 3: Tantangan Pembangunan Indonesia', 'subtopics' => "- Pembangunan nasional dari masa ke masa\n- Indikator pertumbuhan ekonomi, ketimpangan, dan SDM\n- Potensi dan tantangan Indonesia menjadi negara maju"],
                    ['chapter_number' => 4, 'topic' => 'Tema 4: Kerja Sama Dunia', 'subtopics' => "- Keragaman lingkungan alam dan masyarakat dunia (benua)\n- Penyebab terjadinya kerja sama internasional\n- Peran Indonesia di organisasi regional & global (ASEAN, PBB) serta SDGs"],
                ],
            ],
            'bing' => [
                '7' => [
                    ['chapter_number' => 1, 'topic' => 'Chapter 1: About Me', 'subtopics' => "- Greetings, leave-takings, and introducing oneself & others\n- Describing hobbies, personal traits, and daily habits\n- Pronouns and Simple Present Tense (be/have)"],
                    ['chapter_number' => 2, 'topic' => 'Chapter 2: Culinary and Me', 'subtopics' => "- Describing favorite food, drinks, taste, and texture\n- Reading recipes and sequence steps (Procedure text)\n- Imperative sentences and utensils vocabulary"],
                    ['chapter_number' => 3, 'topic' => 'Chapter 3: Home Sweet Home', 'subtopics' => "- Rooms in a house and household objects\n- Prepositions of place and describing rooms\n- Talking about household chores and cleaning habits"],
                    ['chapter_number' => 4, 'topic' => 'Chapter 4: My School Activities', 'subtopics' => "- Class schedules, school subjects, and telling time\n- Extracurricular activities and online learning tips\n- Adverbs of frequency in daily school routines"],
                    ['chapter_number' => 5, 'topic' => 'Chapter 5: This is My School', 'subtopics' => "- School buildings, facilities, and giving directions\n- Describing school festivals and extracurricular clubs"],
                ],
                '8' => [
                    ['chapter_number' => 1, 'topic' => 'Chapter 1: Celebrating Independence Day', 'subtopics' => "- Talking about personal experiences (Simple Past Tense)\n- Regular and irregular verbs in recount text\n- Reading stories of school Independence Day games"],
                    ['chapter_number' => 2, 'topic' => 'Chapter 2: Kindness Begins with Me', 'subtopics' => "- Elements of narrative texts (fables and folk tales)\n- Past continuous and past simple in storytelling\n- Extracting moral values from stories"],
                    ['chapter_number' => 3, 'topic' => 'Chapter 3: Love Our World', 'subtopics' => "- Giving instructions and asking/giving opinions on environment\n- Creating environmental posters (Procedure & imperative)\n- Saving water, plastic reduction, and waste sorting"],
                    ['chapter_number' => 4, 'topic' => 'Chapter 4: No Littering', 'subtopics' => "- Recounting community clean-up events\n- Time connectives (First, Then, Finally) and past events"],
                    ['chapter_number' => 5, 'topic' => 'Chapter 5: Embrace Yourself', 'subtopics' => "- Positive self-talk and mental wellness\n- Giving advice and encouragement sentences"],
                ],
                '9' => [
                    ['chapter_number' => 1, 'topic' => 'Chapter 1: Exploring Fauna of Indonesia', 'subtopics' => "- Report text structure (general classification & description)\n- Passive voice in factual animal descriptions\n- Describing Indonesian endemic animals (Bekantan, Orangutan, Cendrawasih)"],
                    ['chapter_number' => 2, 'topic' => 'Chapter 2: Taking Trips', 'subtopics' => "- Recount text about holiday trips and tourist destinations\n- Past tense and descriptive adjectives for places"],
                    ['chapter_number' => 3, 'topic' => 'Chapter 3: Journeys to the Fantasy Worlds', 'subtopics' => "- Reading and analyzing narrative fantasy stories\n- Indirect speech and character development"],
                    ['chapter_number' => 4, 'topic' => 'Chapter 4: Upcycling Used Materials', 'subtopics' => "- Procedure text on creative recycling projects\n- Explaining materials, tools, and step-by-step instructions"],
                    ['chapter_number' => 5, 'topic' => 'Chapter 5: Digital Life', 'subtopics' => "- Procedure & persuasive texts on safe digital habits\n- Evaluating online information and digital etiquette"],
                ],
            ],
            'pjok' => [
                '7' => [
                    ['chapter_number' => 1, 'topic' => 'Permainan Invasi (Sepak Bola & Bola Basket)', 'subtopics' => "- Variasi gerak spesifik mengumpan, menghentikan, menggiring bola\n- Penerapan permainan sederhana dan sportivitas"],
                    ['chapter_number' => 2, 'topic' => 'Permainan Net (Bola Voli & Bulu Tangkis)', 'subtopics' => "- Passing bawah, passing atas, dan servis dasar\n- Gerak pegangan raket dan pukulan lob dasar"],
                    ['chapter_number' => 3, 'topic' => 'Permainan Lapangan (Kasti / Rounders)', 'subtopics' => "- Teknik melempar, menangkap, dan memukul bola\n- Kerja sama tim dan aturan permainan dasar"],
                    ['chapter_number' => 4, 'topic' => 'Aktivitas Bela Diri (Pencak Silat)', 'subtopics' => "- Kuda-kuda, pola langkah, pukulan, tendangan, dan elakan\n- Etika sportivitas bela diri"],
                    ['chapter_number' => 5, 'topic' => 'Aktivitas Atletik (Jalan Cepat, Lari Jarak Pendek, Lompat Jauh)', 'subtopics' => '- Teknik start jongkok, langkah lari, dan tolakan lompat jauh'],
                    ['chapter_number' => 6, 'topic' => 'Aktivitas Senam Lantai & Gerak Berirama', 'subtopics' => "- Guling depan dan guling belakang\n- Variasi langkah kaki dan ayunan lengan berirama"],
                    ['chapter_number' => 7, 'topic' => 'Kebugaran Jasmani & Pola Makan Sehat', 'subtopics' => "- Latihan daya tahan, kekuatan otot, dan kelentukan\n- Gizi seimbang untuk pertumbuhan remaja"],
                ],
                '8' => [
                    ['chapter_number' => 1, 'topic' => 'Variasi & Kombinasi Permainan Bola Besar (Invasi)', 'subtopics' => "- Kombinasi passing, dribbling, dan shooting sepak bola/basket\n- Strategi menyerang dan bertahan sederhana"],
                    ['chapter_number' => 2, 'topic' => 'Variasi & Kombinasi Permainan Net (Bola Voli & Tenis Meja)', 'subtopics' => "- Kombinasi passing bawah-atas dan smash dasar\n- Pukulan forehand dan backhand tenis meja"],
                    ['chapter_number' => 3, 'topic' => 'Aktivitas Atletik Lari, Lompat, dan Tolak Peluru', 'subtopics' => "- Lari jarak menengah, lompat jauh gaya berjalan di udara\n- Teknik dasar memegang dan menolak peluru"],
                    ['chapter_number' => 4, 'topic' => 'Aktivitas Bela Diri Pencak Silat Lanjutan', 'subtopics' => '- Rangkaian serangan dan pertahanan (tangkisan & kuncian dasar)'],
                    ['chapter_number' => 5, 'topic' => 'Senam Lantai & Gerak Berirama', 'subtopics' => "- Meroda (cartwheel) dan keseimbangan\n- Kreasi senam irama beregu"],
                    ['chapter_number' => 6, 'topic' => 'Aktivitas Air (Renang Gaya Dada)', 'subtopics' => '- Gerakan kaki, lengan, pernapasan, dan keselamatan di air'],
                    ['chapter_number' => 7, 'topic' => 'Kebugaran Jasmani & Pencegahan Bahaya Pergaulan Bebas/NAPZA', 'subtopics' => "- Pengukuran kebugaran jasmani remaja\n- Edukasi bahaya merokok, miras, dan NAPZA"],
                ],
                '9' => [
                    ['chapter_number' => 1, 'topic' => 'Strategi Permainan Bola Besar (Sepak Bola & Basket)', 'subtopics' => "- Formasi dasar penyerangan dan pertahanan tim\n- Evaluasi keterampilan bermain dan wasit"],
                    ['chapter_number' => 2, 'topic' => 'Strategi Permainan Net (Bola Voli & Bulu Tangkis)', 'subtopics' => '- Variasi servis, smes, blok, dan permainan ganda bulu tangkis'],
                    ['chapter_number' => 3, 'topic' => 'Atletik (Lari Estafet, Lompat Tinggi, Lempar Cakram)', 'subtopics' => "- Teknik serah terima tongkat estafet\n- Teknik dasar tolakan dan lemparan"],
                    ['chapter_number' => 4, 'topic' => 'Bela Diri, Senam Lantai, & Senam Kreasi', 'subtopics' => "- Rangkaian jurus silat berpasangan\n- Rangkaian senam lantai dan koreografi senam irama"],
                    ['chapter_number' => 5, 'topic' => 'Aktivitas Renang Gaya Bebas & Penyelamatan di Air', 'subtopics' => '- Koordinasi gaya bebas dan pertolongan pertama korban tenggelam'],
                    ['chapter_number' => 6, 'topic' => 'Program Kebugaran Jasmani & Pertolongan Pertama (P3K)', 'subtopics' => "- Menyusun program latihan kebugaran mandiri\n- Prinsip P3K cedera olahraga dan kesehatan fisik"],
                ],
            ],
            'inf' => [
                '7' => [
                    ['chapter_number' => 1, 'topic' => 'Informatika dan Keterampilan Generik', 'subtopics' => "- Pengertian informatika dan profil pelajar di era digital\n- Kolaborasi dan presentasi hasil kerja kelompok"],
                    ['chapter_number' => 2, 'topic' => 'Berpikir Komputasional (Computational Thinking)', 'subtopics' => "- Algoritma dasar, optimasi penjadwalan, struktur data daftar/antrean\n- Representasi data biner sederhana"],
                    ['chapter_number' => 3, 'topic' => 'Teknologi Informasi dan Komunikasi (TIK)', 'subtopics' => "- Antarmuka grafis, folder & pengelolaan file, peramban web\n- Surel dan aplikasi pengolah kata & presentasi"],
                    ['chapter_number' => 4, 'topic' => 'Sistem Komputer', 'subtopics' => "- Perangkat keras (input, proses, output, memori)\n- Sistem operasi dan pengalamatan memori biner"],
                    ['chapter_number' => 5, 'topic' => 'Jaringan Komputer dan Internet', 'subtopics' => "- Koneksi internet kabel/nirkabel, hotspot, dan tethering\n- Proteksi data dengan enkripsi sederhana"],
                    ['chapter_number' => 6, 'topic' => 'Analisis Data', 'subtopics' => "- Dasar aplikasi pengolah lembar kerja (spreadsheet)\n- Pengolahan data formula dasar, sorting, dan filter"],
                    ['chapter_number' => 7, 'topic' => 'Algoritma dan Pemrograman Visual', 'subtopics' => "- Pemrograman visual blok (Scratch)\n- Urutan instruksi, pengulangan (loop), dan kondisi"],
                    ['chapter_number' => 8, 'topic' => 'Dampak Sosial Informatika & Praktika Lintas Bidang', 'subtopics' => "- Dampak positif/negatif media sosial dan privasi data\n- Proyek makey-makey / pemrograman mini"],
                ],
                '8' => [
                    ['chapter_number' => 1, 'topic' => 'Informatika dan Pembelajarannya', 'subtopics' => "- Refleksi keterampilan informatika kelas 7\n- Perencanaan kerja proyek kolaboratif"],
                    ['chapter_number' => 2, 'topic' => 'Berpikir Komputasional', 'subtopics' => "- Fungsi matematis, himpunan dan sistem bilangan (desimal, biner, oktal)\n- Struktur data tumpukan (stack) dan antrean"],
                    ['chapter_number' => 3, 'topic' => 'Teknologi Informasi dan Komunikasi (Integrasi Aplikasi Perkantoran)', 'subtopics' => "- Integrasi konten pengolah kata, lembar kerja, dan presentasi\n- Pembuatan laporan dinamis dan blog sederhana"],
                    ['chapter_number' => 4, 'topic' => 'Sistem Komputer', 'subtopics' => "- Komponen arsitektur komputer (CPU, ALU, CU, Register)\n- Gerbang logika dasar (AND, OR, NOT) & sistem heksadesimal"],
                    ['chapter_number' => 5, 'topic' => 'Jaringan Komputer dan Internet', 'subtopics' => "- Jaringan lokal (LAN), internet, IP address, dan routing\n- Keamanan komunikasi data digital"],
                    ['chapter_number' => 6, 'topic' => 'Analisis Data', 'subtopics' => "- Pencarian data (VLOOKUP/INDEX-MATCH), visualisasi grafik\n- Peringkasan data dengan PivotTable dasar"],
                    ['chapter_number' => 7, 'topic' => 'Algoritma dan Pemrograman', 'subtopics' => "- Pemrograman blok tingkat lanjut (Scratch & Blockly)\n- Variabel, prosedur/modul, dan interaksi objek"],
                    ['chapter_number' => 8, 'topic' => 'Dampak Sosial Informatika & Praktika Lintas Bidang', 'subtopics' => "- Cyberbullying, etika digital, dan media sosial bertanggung jawab\n- Proyek pengembangan media interaktif"],
                ],
                '9' => [
                    ['chapter_number' => 1, 'topic' => 'Berpikir Komputasional Lanjutan', 'subtopics' => "- Struktur data graf (graph) dan pohon (tree)\n- Ekspresi logika boolean dan penyelesaian masalah kompleks"],
                    ['chapter_number' => 2, 'topic' => 'Teknologi Informasi dan Komunikasi (Publikasi Konten Digital)', 'subtopics' => "- Integrasi dokumen multimedia, blog/vlog edukatif\n- Kolaborasi cloud document secara aman"],
                    ['chapter_number' => 3, 'topic' => 'Analisis Data', 'subtopics' => "- Validasi, pembersihan, dan pemodelan kumpulan data besar\n- Penarikan kesimpulan berbasis grafik & tren"],
                    ['chapter_number' => 4, 'topic' => 'Algoritma dan Pemrograman (Teks & Modular)', 'subtopics' => "- Transisi pemrograman blok ke pemrograman berbasis teks (Python/Arduino)\n- Fungsi modular dan debugging program"],
                    ['chapter_number' => 5, 'topic' => 'Keamanan Informasi & Dampak Sosial Informatika', 'subtopics' => "- Keamanan data pribadi, enkripsi simetris/asimetris, 2FA\n- Hukum hak kekayaan intelektual (HAKI) dan literasi etis AI"],
                    ['chapter_number' => 6, 'topic' => 'Praktika Lintas Bidang (Proyek Komputasi / IoT Dasar)', 'subtopics' => "- Perancangan purwarupa sistem sensor/otomasi sederhana\n- Dokumentasi dan presentasi karya"],
                ],
            ],
            'seni' => [
                '7' => [
                    ['chapter_number' => 1, 'topic' => 'Menggambar Ragam Hias & Unsur Seni Rupa', 'subtopics' => "- Titik, garis, bidang, warna, tekstur, dan gelap terang\n- Menggambar flora, fauna, serta ragam hias Nusantara"],
                    ['chapter_number' => 2, 'topic' => 'Tipografi, Logo, dan Desain Grafis Dasar', 'subtopics' => "- Pengenalan huruf (tipografi) dan komposisi tata letak\n- Merancang logo sederhana bertema sekolah"],
                    ['chapter_number' => 3, 'topic' => 'Seni Musik: Bernyanyi Unisono dan Ansambel Sederhana', 'subtopics' => "- Teknik pernapasan diafragma, intonasi, dan artikulasi vokal\n- Memainkan alat musik ritmis dan melodis dasar"],
                    ['chapter_number' => 4, 'topic' => 'Seni Tari & Teater Dasar', 'subtopics' => "- Unsur ruang, waktu, dan tenaga dalam gerak tari\n- Olah tubuh, olah suara, dan teknik pantomim dasar"],
                    ['chapter_number' => 5, 'topic' => 'Prakarya: Kerajinan Bahan Alam & Pengolahan Pangan', 'subtopics' => "- Kerajinan serat alam / kayu / bambu\n- Pengolahan pangan sehat dari buah dan sayuran lokal"],
                ],
                '8' => [
                    ['chapter_number' => 1, 'topic' => 'Menggambar Perspektif dan Ilustrasi', 'subtopics' => "- Gambar perspektif 1 dan 2 titik hilang\n- Ilustrasi komik, poster, dan karya dekoratif"],
                    ['chapter_number' => 2, 'topic' => 'Apresiasi & Kreasi Musik Daerah dan Ansambel', 'subtopics' => "- Tangga nada diatonis dan pentatonis\n- Memainkan lagu daerah dalam format ansambel campuran"],
                    ['chapter_number' => 3, 'topic' => 'Gerak Tari Tradisional & Teknik Pemeranan Teater', 'subtopics' => "- Pola lantai dan iringan tari daerah Indonesia\n- Dialog, penokohan, dan naskah drama pendek"],
                    ['chapter_number' => 4, 'topic' => 'Prakarya: Kerajinan Limbah Lunak/Keras & Pengolahan Serealia', 'subtopics' => "- Daur ulang limbah plastik/kertas bernilai guna\n- Pengolahan hasil pangan serealia dan umbi"],
                ],
                '9' => [
                    ['chapter_number' => 1, 'topic' => 'Seni Lukis, Seni Patung, dan Seni Grafis', 'subtopics' => "- Aliran seni rupa dan teknik melukis berbagai media\n- Teknik cetak tinggi/stempel dan pameran karya siswa"],
                    ['chapter_number' => 2, 'topic' => 'Aransemen Vokal Grup & Musik Ansambel Kreasi', 'subtopics' => "- Bernyanyi dalam paduan suara / vokal grup harmoni\n- Mengaransemen ulang lagu Nusantara"],
                    ['chapter_number' => 3, 'topic' => 'Tari Kreasi Kontemporer & Pementasan Teater Modern', 'subtopics' => "- Merancang koreografi tari kreasi kelompok\n- Manajemen produksi pementasan drama mini"],
                    ['chapter_number' => 4, 'topic' => 'Prakarya: Rekayasa Elektronika Sederhana & Kewirausahaan Produk', 'subtopics' => "- Rangkaian instalasi listrik/elektronika dasar rumah tangga\n- Pengemasan dan pemasaran produk karya siswa"],
                ],
            ],
            'bjawa' => [
                '7' => [
                    ['chapter_number' => 1, 'topic' => 'Teks Narasi Peristiwa Budaya & Basa Rinengga', 'subtopics' => "- Memahami teks narasi peristiwa daerah\n- Tembung saroja, garba, entar dalam komunikasi sopan"],
                    ['chapter_number' => 2, 'topic' => 'Serat Piwulang: Tembang Macapat Pangkur', 'subtopics' => "- Paugeran (guru gatra, wilangan, lagu) tembang Pangkur\n- Nilai budi pekerti luhur dalam tembang"],
                    ['chapter_number' => 3, 'topic' => 'Cerita Rakyat & Unggah-ungguh Basa', 'subtopics' => "- Memahami legenda daerah Jawa Tengah\n- Penerapan Ngoko Lugu, Ngoko Alus, Krama Lugu, dan Krama Alus"],
                    ['chapter_number' => 4, 'topic' => 'Maca lan Nulis Aksara Jawa (Legena & Sandhangan)', 'subtopics' => "- Mengenal 20 aksara nglegena dan sandhangan swara/panyigeg\n- Menyalin kalimat pendek berhuruf Jawa"],
                ],
                '8' => [
                    ['chapter_number' => 1, 'topic' => 'Cerita Cekak (Cerkak) & Geguritan', 'subtopics' => "- Unsur intrinsik cerkak dan amanat cerita\n- Membaca indah geguritan dengan penghayatan"],
                    ['chapter_number' => 2, 'topic' => 'Tembang Macapat Kinanthi & Gambuh', 'subtopics' => "- Memaknai pitutur luhur Serat Wulangreh\n- Praktik nembang macapat"],
                    ['chapter_number' => 3, 'topic' => 'Wawancara & Teks Eksposisi Adat Jawa', 'subtopics' => "- Tata krama wawancara menggunakan basa krama\n- Mengenal adat istiadat dan busana tradisional Jawa"],
                    ['chapter_number' => 4, 'topic' => 'Aksara Jawa (Pasangan & Aksara Rekan)', 'subtopics' => "- Penggunaan pasangan aksara Jawa dalam kata bersuku mati\n- Aksara murda dan aksara swara dasar"],
                ],
                '9' => [
                    ['chapter_number' => 1, 'topic' => 'Crita Wayang (Ramayana / Mahabharata)', 'subtopics' => "- Mengenal tokoh pewayangan dan keteladanan watak satria\n- Menceritakan kembali lakon singkat"],
                    ['chapter_number' => 2, 'topic' => 'Tembang Macapat Dhandhanggula', 'subtopics' => "- Struktur guru gatra dan kandungan nilai moral\n- Parafrase tembang menjadi prosa modern"],
                    ['chapter_number' => 3, 'topic' => 'Sesorah (Pidato Basa Jawa) & Pranatacara', 'subtopics' => "- Struktur atur pambuka, isi, dan panutup sesorah\n- Praktik membawakan acara resmi berbahasa krama alus"],
                    ['chapter_number' => 4, 'topic' => 'Sandiwara Basa Jawa & Aksara Jawa Lanjutan', 'subtopics' => "- Menulis naskah drama pendek dan pementasan\n- Menulis paragraf beraksara Jawa lengkap dengan angka Jawa"],
                ],
            ],
            'barab' => [
                '7' => [
                    ['chapter_number' => 1, 'topic' => 'At-Ta\'aruf (Perkenalan)', 'subtopics' => "- Kosakata salam dan identitas diri (Asma', Jinsiyyah)\n- Struktur Mubtada' + Khabar (Dhamir Mufrad & Isim Isyarah)"],
                    ['chapter_number' => 2, 'topic' => 'Al-Marafiq Al-Madrasiyyah (Fasilitas Sekolah)', 'subtopics' => "- Kosakata ruangan & fasilitas di madrasah/sekolah\n- Mubtada' & Khabar berupa Na'at / Zharaf Makan"],
                    ['chapter_number' => 3, 'topic' => 'Al-Adawat Al-Madrasiyyah (Peralatan Sekolah)', 'subtopics' => "- Kosakata alat tulis dan warna-warna (Al-Alwan)\n- Dhamir Muttashil milik dan huruf jar dasar"],
                    ['chapter_number' => 4, 'topic' => 'Al-\'Unwan & Al-Usrah (Alamat dan Keluarga)', 'subtopics' => "- Angka Arab 1–100 dan menyebutkan alamat/nomor\n- Kosakata anggota keluarga dan profesi sederhana"],
                ],
                '8' => [
                    ['chapter_number' => 1, 'topic' => 'As-Sa\'ah (Waktu / Jam)', 'subtopics' => "- Mengenal penyebutan waktu (Sa'atul Wahidah dst.)\n- Kalimat tanya Kam As-Sa'ah? dan 'Adad Tartibi"],
                    ['chapter_number' => 2, 'topic' => 'Yaumiyyatuna fil Madrasah wal Bait (Aktivitas Harian)', 'subtopics' => "- Penggunaan Jumlah Ismiyyah dan Jumlah Fi'liyyah\n- Fi'il Mudhari' untuk menceritakan kegiatan harian"],
                    ['chapter_number' => 3, 'topic' => 'Al-Hiwayah & Ar-Riyadhah (Hobi dan Olahraga)', 'subtopics' => "- Kosakata jenis hobi dan olahraga\n- Pola Fi'il Mudhari' + Mashdar Muawwal (An + Fi'il)"],
                    ['chapter_number' => 4, 'topic' => 'Al-Mihan & \'Iyadatul Maridh (Profesi & Menjenguk Orang Sakit)', 'subtopics' => "- Kosakata ragam profesi dan doa kesembuhan\n- Fi'il Madhi dasar dalam cerita pengalaman"],
                ],
                '9' => [
                    ['chapter_number' => 1, 'topic' => 'Ra\'sul Sanah Al-Hijriyyah & Maulidur Rasul', 'subtopics' => "- Teks qira'ah tentang tahun baru Hijriah dan sirah Nabi\n- Tashrif Fi'il Madhi dan Kaana wa Akhwatuha dasar"],
                    ['chapter_number' => 2, 'topic' => 'Nuzulul Qur\'an & \'Idul Fitri / Adha', 'subtopics' => "- Kosakata bulan Hijriah dan hari besar Islam\n- Pola Laa an-Nahiyah, Lam al-Amr, dan Fi'il Amar"],
                    ['chapter_number' => 3, 'topic' => 'Jamalul Thabi\'ah (Keindahan Alam Ciptaan Allah)', 'subtopics' => "- Isim Tafdhil dan ungkapan kekaguman terhadap alam\n- Mengarang paragraf pendek (Insya' Muwajjah)"],
                    ['chapter_number' => 4, 'topic' => 'Khaliqul \'Alam & Al-Hifazh \'alal Bi\'ah (Menjaga Lingkungan)', 'subtopics' => "- Struktur Isim Maushul (Alladzi, Allati) dalam wacana Islami\n- Percakapan aktif dan presentasi berbahasa Arab sederhana"],
                ],
            ],
            'qurdis' => [
                '7' => [
                    ['chapter_number' => 1, 'topic' => 'Al-Qur\'an dan Hadis Pedoman Hidupku', 'subtopics' => "- Pengertian, fungsi, serta keistimewaan Al-Qur'an dan Hadis\n- Q.S. al-Fatihah dan Q.S. an-Nas–al-Ikhlas"],
                    ['chapter_number' => 2, 'topic' => 'Kekuasaan dan Rahmat Allah SWT', 'subtopics' => "- Pemahaman Q.S. asy-Syams/91:1–10 dan Q.S. Ali 'Imran/3:190\n- Hadis riwayat Bukhari tentang Rahmat Allah mengalahkan murka-Nya"],
                    ['chapter_number' => 3, 'topic' => 'Hukum Bacaan Tajwid Dasar & Mad Tabi\'i', 'subtopics' => "- Makharijul Huruf dan sifat huruf dasar\n- Praktik bacaan Mad Tabi'i, Mad Wajib Muttashil, Mad Jaiz Munfashil"],
                    ['chapter_number' => 4, 'topic' => 'Tahfidz & Murajaah Surat Pilihan (Juz 30)', 'subtopics' => "- Target hafalan an-Naba' s.d. al-A'la beserta arti per ayat\n- Adab menghafal dan menjaga hafalan"],
                ],
                '8' => [
                    ['chapter_number' => 1, 'topic' => 'Kuperindah Bacaan dengan Tajwid (Mad \'Iwad, Mad Layyin, Mad \'Aridh)', 'subtopics' => "- Pengenalan kaidah waqaf dan panjang harakat bacaan Mad\n- Praktik tilawah tartil dalam ayat-ayat pilihan"],
                    ['chapter_number' => 2, 'topic' => 'Berbagi Infak dan Sedekah dengan Ikhlas', 'subtopics' => "- Tadabbur Q.S. al-Fajr/89:15–18 dan Q.S. al-Baqarah/2:254\n- Hadis tentang keutamaan tangan di atas dan harta yang berkah"],
                    ['chapter_number' => 3, 'topic' => 'Menguatkan Iman dengan Menghindari Hubbud Dunia', 'subtopics' => "- Tadabbur Q.S. al-A'la/87:14–19 dan Q.S. al-Qasas/28:77\n- Hadis keseimbangan urusan dunia dan akhirat"],
                    ['chapter_number' => 4, 'topic' => 'Tahfidz & Murajaah Surat Pilihan (Juz 29–30)', 'subtopics' => '- Setoran hafalan terstruktur dan penguatan mutasyabihat'],
                ],
                '9' => [
                    ['chapter_number' => 1, 'topic' => 'Hukum Bacaan Mad Lazim & Gharib dalam Al-Qur\'an', 'subtopics' => "- Mad Lazim Mutsaqqal/Mukhaffaf Kilmi & Harfi\n- Bacaan gharib (Imalah, Isymam, Tashil, Naql, Saktah)"],
                    ['chapter_number' => 2, 'topic' => 'Jujur dalam Muamalah & Menjaga Amanah', 'subtopics' => "- Tadabbur Q.S. al-Muthaffifin/83:1–17 dan Q.S. al-An'am/6:152\n- Hadis larangan curang dalam timbangan dan transaksi"],
                    ['chapter_number' => 3, 'topic' => 'Menghargai Waktu & Menuntut Ilmu', 'subtopics' => "- Tadabbur Q.S. al-'Asr/103 dan Q.S. al-'Alaq/96:1–5\n- Hadis kewajiban menuntut ilmu dan keutamaan majelis ilmu"],
                    ['chapter_number' => 4, 'topic' => 'Tahfidz, Tasmi\', & Uji Publik Hafalan', 'subtopics' => "- Murajaah menyeluruh Juz 30 & Juz 29 serta persiapan tasmi'"],
                ],
            ],
        ];
    }
}

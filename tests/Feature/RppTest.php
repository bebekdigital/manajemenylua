<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\RppAiSetting;
use App\Models\RppLessonPlan;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RppTest extends TestCase
{
    protected User $superadmin;

    protected User $teacher;

    protected AcademicYear $academicYear;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username')->unique()->nullable();
            $table->string('role')->default('guru');
            $table->boolean('is_active')->default(true);
            $table->string('email')->unique()->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('must_change_password')->default(false);
            $table->string('nipy')->nullable();
            $table->string('status_kepegawaian')->nullable();
            $table->string('jk')->nullable();
            $table->string('ttl')->nullable();
            $table->string('unit')->nullable();
            $table->string('jabatan')->nullable();
            $table->string('no_wa')->nullable();
            $table->string('foto')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('academic_years', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('semester')->default('Ganjil');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::create('classrooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_id');
            $table->string('unit');
            $table->string('jenjang', 10);
            $table->unsignedTinyInteger('grade');
            $table->string('name');
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->foreignId('homeroom_teacher_id')->nullable();
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->string('nipy')->nullable();
            $table->string('nama')->nullable();
            $table->string('gelar_depan')->nullable();
            $table->string('gelar_belakang')->nullable();
            $table->string('email')->nullable();
            $table->timestamps();
        });

        Schema::create('kbm_journals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_id')->nullable();
            $table->foreignId('classroom_id')->nullable();
            $table->foreignId('employee_id')->nullable();
            $table->string('guru_name', 150)->nullable();
            $table->date('tanggal');
            $table->string('jam_ke', 40)->nullable();
            $table->unsignedTinyInteger('jam_mulai')->nullable();
            $table->unsignedTinyInteger('jam_selesai')->nullable();
            $table->unsignedTinyInteger('durasi_jp')->nullable();
            $table->string('mapel', 150);
            $table->text('materi');
            $table->unsignedSmallInteger('jumlah_hadir')->default(0);
            $table->unsignedSmallInteger('jumlah_total')->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('recorded_by')->nullable();
            $table->timestamps();
        });

        Schema::create('rpp_ai_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('is_enabled')->default(true);
            $table->string('provider', 40)->default('gemini');
            $table->string('model', 120)->nullable();
            $table->text('api_key_encrypted')->nullable();
            $table->string('fallback_provider', 40)->nullable();
            $table->string('fallback_model', 120)->nullable();
            $table->text('fallback_api_key_encrypted')->nullable();
            $table->unsignedSmallInteger('daily_limit_per_user')->default(10);
            $table->boolean('image_enabled')->default(false);
            $table->string('image_provider', 40)->default('cloudflare');
            $table->string('image_model', 120)->default('@cf/black-forest-labs/flux-1-schnell');
            $table->string('cf_account_id', 120)->nullable();
            $table->text('cf_api_token_encrypted')->nullable();
            $table->text('pixabay_api_key_encrypted')->nullable();
            $table->unsignedSmallInteger('image_daily_limit_per_user')->default(5);
            $table->foreignId('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('rpp_lesson_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_id')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->foreignId('classroom_id')->nullable();
            $table->string('unit', 120);
            $table->string('jenjang', 40)->nullable();
            $table->string('kelas', 80);
            $table->string('fase', 20)->nullable();
            $table->string('mapel', 150);
            $table->string('topik_materi', 255);
            $table->string('alokasi_waktu', 80)->default('2 JP (2 x 35 menit)');
            $table->string('model_pembelajaran', 120)->nullable();
            $table->string('guru_name', 150)->nullable();
            $table->text('capaian_pembelajaran')->nullable();
            $table->text('tujuan_pembelajaran');
            $table->string('profil_pelajar', 255)->nullable();
            $table->text('sarana_prasarana')->nullable();
            $table->text('pemahaman_bermakna')->nullable();
            $table->text('pertanyaan_pemantik')->nullable();
            $table->text('kegiatan_pendahuluan');
            $table->text('kegiatan_inti');
            $table->text('kegiatan_penutup');
            $table->text('asesmen');
            $table->text('lkpd_ringkas')->nullable();
            $table->text('refleksi_guru')->nullable();
            $table->boolean('generated_by_ai')->default(false);
            $table->string('ai_provider', 40)->nullable();
            $table->string('ai_model', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('rpp_ai_usage_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->date('usage_date');
            $table->unsignedSmallInteger('count')->default(0);
            $table->unsignedSmallInteger('image_count')->default(0);
            $table->string('last_provider', 40)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'usage_date']);
        });

        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('role');
            $table->string('feature_group');
            $table->string('feature_name')->nullable();
            $table->boolean('can_view')->default(false);
            $table->boolean('can_create')->default(false);
            $table->boolean('can_update')->default(false);
            $table->boolean('can_delete')->default(false);
            $table->boolean('can_export')->default(false);
            $table->boolean('can_import')->default(false);
            $table->timestamps();
        });

        Schema::create('employee_permits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        $this->superadmin = User::create([
            'name' => 'Admin Kurikulum',
            'username' => 'adminrpp',
            'email' => 'adminrpp@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'superadmin',
            'is_active' => true,
        ]);

        $this->teacher = User::create([
            'name' => 'Ustadzah Fatimah',
            'username' => 'fatimah',
            'email' => 'fatimah@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'guru',
            'is_active' => true,
        ]);

        $this->academicYear = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);
    }

    public function test_pembelajaran_perangkat_loads_for_authenticated_users_only(): void
    {
        $this->get('/pembelajaran/perangkat')->assertRedirect('/');

        $classroom = Classroom::create([
            'academic_year_id' => $this->academicYear->id,
            'unit' => 'SMPIT',
            'jenjang' => 'SMP',
            'grade' => 7,
            'name' => '7A',
        ]);

        Classroom::create([
            'academic_year_id' => $this->academicYear->id,
            'unit' => 'PPTQ Ulil Albab',
            'jenjang' => 'SMP',
            'grade' => 7,
            'name' => 'Halaqah 1',
        ]);

        $this->actingAs($this->teacher)
            ->get('/pembelajaran/perangkat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pembelajaran/Index')
                ->where('tablesReady', true)
                ->where('isSuperadmin', false)
                ->has('classrooms', 1)
                ->where('classrooms.0.id', $classroom->id)
                ->where('classrooms.0.fase', 'Fase D')
            );
    }

    public function test_superadmin_can_configure_and_test_ai_settings_while_teachers_cannot(): void
    {
        $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/settings', [
                'is_enabled' => true,
                'provider' => 'gemini',
                'daily_limit_per_user' => 5,
            ])
            ->assertForbidden();

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode(['status' => 'ok', 'pesan' => 'Koneksi RPP AI berhasil']),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $this->actingAs($this->superadmin)
            ->postJson('/pembelajaran/perangkat/rpp/settings', [
                'is_enabled' => true,
                'provider' => 'gemini',
                'model' => 'gemini-3.5-flash-lite',
                'api_key' => 'AIzaFakeSecretKey123456',
                'fallback_provider' => 'groq',
                'fallback_model' => 'llama-3.3-70b-versatile',
                'fallback_api_key' => 'gsk_FakeFallback123',
                'daily_limit_per_user' => 3,
            ])
            ->assertOk()
            ->assertJsonPath('has_api_key', true)
            ->assertJsonPath('has_fallback_key', true);

        $setting = RppAiSetting::firstOrFail();
        $this->assertSame('AIzaFakeSecretKey123456', $setting->getDecryptedApiKey());
        $this->assertSame('gsk_FakeFallback123', $setting->getDecryptedFallbackApiKey());

        $this->actingAs($this->superadmin)
            ->postJson('/pembelajaran/perangkat/rpp/test-ai', [
                'provider' => 'gemini',
                'model' => 'gemini-3.5-flash-lite',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_ai_generation_supports_fallback_enforces_quota_and_crud_plans(): void
    {
        $setting = new RppAiSetting([
            'is_enabled' => true,
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
            'fallback_provider' => 'groq',
            'fallback_model' => 'llama-3.3-70b-versatile',
            'daily_limit_per_user' => 1,
        ]);
        $setting->setPlainApiKey('AIzaPrimaryKey');
        $setting->setPlainFallbackApiKey('gsk_FallbackKey');
        $setting->save();

        $rppPayload = [
            'capaian_pembelajaran' => 'Peserta didik memahami bilangan bulat.',
            'tujuan_pembelajaran' => ['Menjelaskan konsep bilangan bulat', 'Menyelesaikan operasi penjumlahan'],
            'profil_pelajar' => 'Bernalar Kritis, Mandiri',
            'sarana_prasarana' => 'Papan tulis, kartu bilangan',
            'pemahaman_bermakna' => 'Bilangan bulat membantu menyatakan suhu dan kedalaman.',
            'pertanyaan_pemantik' => 'Mengapa suhu kulkas bertanda minus?',
            'kegiatan_pendahuluan' => 'Salam, doa, apersepsi.',
            'kegiatan_inti' => 'Diskusi kelompok menggunakan kartu bilangan.',
            'kegiatan_penutup' => 'Kesimpulan dan doa penutup.',
            'asesmen' => 'Tes formatif 5 soal uraian singkat.',
            'lkpd_ringkas' => 'Hitunglah -5 + 8 = ...',
            'refleksi_guru' => 'Evaluasi keterlibatan siswa.',
        ];

        // Primary Gemini hits 429 -> automatically falls back to Groq!
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Quota exceeded']], 429),
            'api.groq.com/*' => Http::response([
                'choices' => [[
                    'message' => ['content' => json_encode($rppPayload)],
                ]],
            ], 200),
        ]);

        $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/generate', [
                'unit' => 'SMPIT',
                'jenjang' => 'SMP',
                'kelas' => '7A',
                'fase' => 'Fase D',
                'mapel' => 'Matematika',
                'topik_materi' => 'Bilangan Bulat',
                'subtopik' => 'Membandingkan dan mengurutkan bilangan bulat negatif',
                'alokasi_waktu' => '2 JP (2 x 40 menit)',
                'model_pembelajaran' => 'Problem Based Learning (PBL)',
            ])
            ->assertOk()
            ->assertJsonPath('ai_provider', 'groq')
            ->assertJsonPath('remaining_today', 0)
            ->assertJsonPath('draft.tujuan_pembelajaran', "1. Menjelaskan konsep bilangan bulat\n2. Menyelesaikan operasi penjumlahan");

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.groq.com')
                && str_contains($request->body(), 'Membandingkan dan mengurutkan bilangan bulat negatif');
        });

        // Second AI attempt by teacher hits daily quota (limit = 1)
        $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/generate', [
                'unit' => 'SMPIT',
                'kelas' => '7A',
                'mapel' => 'Matematika',
                'topik_materi' => 'Pecahan',
                'alokasi_waktu' => '2 JP',
            ])
            ->assertStatus(429);

        // Save, update, and delete RPP
        $createResp = $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp', [
                'unit' => 'SMPIT',
                'jenjang' => 'SMP',
                'kelas' => '7A',
                'fase' => 'Fase D',
                'mapel' => 'Matematika',
                'topik_materi' => 'Bilangan Bulat',
                'alokasi_waktu' => '2 JP (2 x 40 menit)',
                'guru_name' => 'Ustadzah Fatimah',
                'tujuan_pembelajaran' => '1. Menjelaskan bilangan bulat',
                'kegiatan_pendahuluan' => 'Salam dan doa',
                'kegiatan_inti' => 'Diskusi kartu bilangan',
                'kegiatan_penutup' => 'Refleksi',
                'asesmen' => 'Tes tulis',
                'generated_by_ai' => true,
                'ai_provider' => 'groq',
            ])
            ->assertCreated();

        $planId = $createResp->json('plan.id');

        $otherTeacher = User::create([
            'name' => 'Guru Lain',
            'username' => 'gurulain',
            'email' => 'gurulain@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'guru',
            'is_active' => true,
        ]);

        // Another teacher cannot update this RPP
        $this->actingAs($otherTeacher)
            ->putJson("/pembelajaran/perangkat/rpp/{$planId}", [
                'unit' => 'SMPIT',
                'kelas' => '7A',
                'mapel' => 'Matematika',
                'topik_materi' => 'Ubah Paksa',
                'alokasi_waktu' => '2 JP',
                'tujuan_pembelajaran' => 'TP',
                'kegiatan_pendahuluan' => 'Awal',
                'kegiatan_inti' => 'Inti',
                'kegiatan_penutup' => 'Penutup',
                'asesmen' => 'Asesmen',
            ])
            ->assertForbidden();

        // Owner updates RPP
        $this->actingAs($this->teacher)
            ->putJson("/pembelajaran/perangkat/rpp/{$planId}", [
                'unit' => 'SMPIT',
                'kelas' => '7A',
                'mapel' => 'Matematika',
                'topik_materi' => 'Bilangan Bulat Revisi',
                'alokasi_waktu' => '2 JP (2 x 40 menit)',
                'tujuan_pembelajaran' => 'TP Revisi',
                'kegiatan_pendahuluan' => 'Awal',
                'kegiatan_inti' => 'Inti',
                'kegiatan_penutup' => 'Penutup',
                'asesmen' => 'Asesmen',
            ])
            ->assertOk()
            ->assertJsonPath('plan.topik_materi', 'Bilangan Bulat Revisi');

        // Delete
        $this->actingAs($this->teacher)
            ->deleteJson("/pembelajaran/perangkat/rpp/{$planId}")
            ->assertOk()
            ->assertJsonPath('deleted_id', $planId);

        $this->assertNull(RppLessonPlan::find($planId));
    }

    public function test_ai_refinement_and_modul_ajar_pdf_download(): void
    {
        $setting = new RppAiSetting([
            'is_enabled' => true,
            'provider' => 'gemini',
            'model' => 'gemini-3.5-flash-lite',
            'fallback_provider' => 'groq',
            'fallback_model' => 'llama-3.3-70b-versatile',
            'daily_limit_per_user' => 1,
        ]);
        $setting->setPlainApiKey('AIzaPrimaryKey');
        $setting->save();

        $refinedPayload = [
            'capaian_pembelajaran' => 'Peserta didik memahami bilangan bulat secara mendalam.',
            'tujuan_pembelajaran' => "1. Menjelaskan bilangan bulat\n2. Menyelesaikan soal cerita kontekstual",
            'profil_pelajar' => 'Bernalar Kritis, Mandiri, Gotong Royong',
            'sarana_prasarana' => 'Kartu bilangan, LKPD, papan tulis',
            'pemahaman_bermakna' => 'Bilangan bulat membantu menyatakan suhu dan ketinggian.',
            'pertanyaan_pemantik' => 'Bagaimana membandingkan suhu -4 C dan 3 C?',
            'kegiatan_pendahuluan' => 'Salam, doa, apersepsi.',
            'kegiatan_inti' => 'Eksplorasi kartu bilangan positif dan negatif secara berkelompok.',
            'kegiatan_penutup' => 'Refleksi bersama dan doa.',
            'asesmen' => 'Kuis formatif beserta rubrik penilaian.',
            'lkpd_ringkas' => "Soal 1: Hitung -7 + 12\nSoal 2: Selisih suhu -3 C dan 10 C\nSoal 3: Urutkan bilangan",
            'refleksi_guru' => 'Catat pemahaman siswa terhadap garis bilangan.',
        ];

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode($refinedPayload),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/refine', [
                'instruction' => 'Tambahkan contoh soal kontekstual pada bagian LKPD ringkas.',
                'target_section' => 'lkpd_ringkas',
                'unit' => 'SMPIT',
                'kelas' => '7A',
                'fase' => 'Fase D',
                'mapel' => 'Matematika',
                'topik_materi' => 'Bilangan Bulat',
                'alokasi_waktu' => '2 JP (2 x 40 menit)',
                'lkpd_ringkas' => 'Hitung -5 + 8',
            ])
            ->assertOk()
            ->assertJsonPath('ai_provider', 'gemini')
            ->assertJsonPath('remaining_today', 0)
            ->assertJsonPath('draft.lkpd_ringkas', $refinedPayload['lkpd_ringkas']);

        // Second AI refinement attempt hits daily quota (limit = 1)
        $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/refine', [
                'instruction' => 'Perjelas rubrik asesmen.',
                'target_section' => 'asesmen',
            ])
            ->assertStatus(429);

        // Download Modul Ajar PDF without external dependencies
        $pdfResponse = $this->actingAs($this->teacher)
            ->post('/pembelajaran/perangkat/rpp/pdf', [
                'unit' => 'SMPIT',
                'kelas' => '7A',
                'fase' => 'Fase D',
                'mapel' => 'Matematika',
                'topik_materi' => 'Bilangan Bulat',
                'alokasi_waktu' => '2 JP (2 x 40 menit)',
                'guru_name' => 'Ustadzah Fatimah',
                'tujuan_pembelajaran' => $refinedPayload['tujuan_pembelajaran'],
                'kegiatan_pendahuluan' => $refinedPayload['kegiatan_pendahuluan'],
                'kegiatan_inti' => $refinedPayload['kegiatan_inti'],
                'kegiatan_penutup' => $refinedPayload['kegiatan_penutup'],
                'asesmen' => $refinedPayload['asesmen']."\n\n| Aspek Penilaian | Skor 4 | Skor 3 |\n| --- | --- | --- |\n| Pemahaman | Lengkap dengan rumus \$\\frac{a}{b} \\times \\sqrt{x^2 + 1}\$ | Cukup tepat |",
                'lkpd_ringkas' => $refinedPayload['lkpd_ringkas']."\n\n1. Hitunglah \\int ax^n dx = \\frac{a}{n+1}x^(n+1) + C\n2. \$\$\\frac{-b \\pm \\sqrt{b^2 - 4ac}}{2a}\$\$",
            ]);

        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('Content-Type'));
        $pdfBytes = (string) $pdfResponse->getContent();
        $this->assertTrue(str_starts_with($pdfBytes, '%PDF-1.'));
        $this->assertStringContainsString('/BaseFont /Symbol', $pdfBytes);
        // Compressed or uncompressed stream check via direct service output: ensure no raw "(a)/(n+1)" or "^n" remains in parsed stream
        $decompressedStreams = '';
        if (preg_match_all('/stream\n(.*?)\nendstream/s', $pdfBytes, $streamMatches)) {
            foreach ($streamMatches[1] as $rawStream) {
                $decoded = @gzuncompress($rawStream);
                $decompressedStreams .= is_string($decoded) ? $decoded : $rawStream;
            }
        }
        $this->assertStringNotContainsString('^n', $decompressedStreams);
        $this->assertStringContainsString('(n+1) Tj', $decompressedStreams);
        $this->assertStringContainsString('q 0.45 w', $decompressedStreams);

        // Download Modul Ajar DOCX with valid OOXML & native Word OMML equations
        $docxResponse = $this->actingAs($this->teacher)
            ->post('/pembelajaran/perangkat/rpp/docx', [
                'unit' => 'SMKIT',
                'kelas' => '11',
                'fase' => 'Fase F',
                'mapel' => 'Matematika',
                'topik_materi' => 'Integral Tak Tentu',
                'alokasi_waktu' => '2 JP',
                'guru_name' => 'Ustadz Ahmad',
                'tujuan_pembelajaran' => 'Memahami integral dasar',
                'kegiatan_pendahuluan' => 'Salam & doa',
                'kegiatan_inti' => 'Bentuk: \int ax^n dx = \frac{a}{n+1}x^(n+1) + C',
                'kegiatan_penutup' => 'Refleksi',
                'asesmen' => "| Aspek | Skor 4 |\n| --- | --- |\n| Rumus | \$\\frac{1}{2} x^2 + C\$ |",
                'lkpd_ringkas' => '$$\frac{-b \pm \sqrt{b^2 - 4ac}}{2a}$$',
            ]);

        $docxResponse->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            (string) $docxResponse->headers->get('Content-Type')
        );

        $docxBytes = (string) $docxResponse->getContent();
        $this->assertTrue(str_starts_with($docxBytes, 'PK'));

        $tmpDocx = tempnam(sys_get_temp_dir(), 'test_docx_');
        $this->assertNotFalse($tmpDocx);
        file_put_contents($tmpDocx, $docxBytes);

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmpDocx) === true);
        $docXml = $zip->getFromName('word/document.xml');
        $stylesXml = $zip->getFromName('word/styles.xml');
        $zip->close();
        @unlink($tmpDocx);

        $this->assertIsString($docXml);
        $this->assertIsString($stylesXml);

        $dom = new \DOMDocument;
        $this->assertTrue($dom->loadXML($docXml));
        $this->assertStringContainsString('<m:oMath>', $docXml);
        $this->assertStringContainsString('<m:f><m:fPr><m:type m:val="bar"/></m:fPr><m:num>', $docXml);
        $this->assertStringContainsString('<m:sSup>', $docXml);
        $this->assertStringContainsString('<m:rad>', $docXml);
        $this->assertStringContainsString('<w:tbl>', $docXml);
        $this->assertStringContainsString('∫', $docXml);
        $this->assertStringContainsString('n+1', $docXml);
    }

    public function test_cloudflare_ai_image_generation_upload_quota_and_exports(): void
    {
        Storage::fake('local');

        $gd = imagecreatetruecolor(320, 200);
        $bg = imagecolorallocate($gd, 236, 253, 245);
        $fg = imagecolorallocate($gd, 6, 95, 70);
        imagefill($gd, 0, 0, $bg);
        imagefilledrectangle($gd, 40, 40, 280, 160, $fg);
        ob_start();
        imagejpeg($gd, null, 85);
        $fakeJpgBytes = (string) ob_get_clean();
        imagedestroy($gd);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'capaian_pembelajaran' => 'CP Siklus Air',
                                'tujuan_pembelajaran' => '1. Menjelaskan tahapan siklus air',
                                'profil_pelajar' => 'Bernalar Kritis',
                                'sarana_prasarana' => 'Gambar siklus air',
                                'pemahaman_bermakna' => 'Air berputar di alam.',
                                'pertanyaan_pemantik' => 'Dari mana asal hujan?',
                                'kegiatan_pendahuluan' => 'Salam dan doa.',
                                'kegiatan_inti' => 'Mengamati gambar siklus air.',
                                'kegiatan_penutup' => 'Kesimpulan.',
                                'asesmen' => 'Tes tulis.',
                                'lkpd_ringkas' => 'Amati gambar berikut.',
                                'refleksi_guru' => 'Evaluasi diskusi.',
                                'illustration_prompt' => 'Clean flat vector educational illustration of solar water cycle, no text labels',
                                'illustration_caption' => 'Ilustrasi Siklus Air di Alam',
                                'illustration_target' => 'lkpd_ringkas',
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
            'api.cloudflare.com/*' => Http::response([
                'success' => true,
                'result' => [
                    'image' => base64_encode($fakeJpgBytes),
                ],
            ], 200),
        ]);

        // Superadmin configures primary Gemini + Cloudflare image settings
        $this->actingAs($this->superadmin)
            ->postJson('/pembelajaran/perangkat/rpp/settings', [
                'is_enabled' => true,
                'provider' => 'gemini',
                'model' => 'gemini-3.5-flash-lite',
                'api_key' => 'AIzaTestPrimaryKey',
                'daily_limit_per_user' => 5,
                'image_enabled' => true,
                'image_model' => '@cf/black-forest-labs/flux-1-schnell',
                'cf_account_id' => 'cfacc1234567890abcdef1234567890',
                'cf_api_token' => 'cf_token_secret_12345',
                'image_daily_limit_per_user' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('has_image_key', true);

        $setting = RppAiSetting::firstOrFail();
        $this->assertSame('cf_token_secret_12345', $setting->getDecryptedCfApiToken());

        // Teacher cannot run test-image-ai
        $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/test-image-ai', [])
            ->assertForbidden();

        // Superadmin tests Cloudflare connection
        $this->actingAs($this->superadmin)
            ->postJson('/pembelajaran/perangkat/rpp/test-image-ai', [])
            ->assertOk()
            ->assertJsonPath('ok', true);

        // 1-click flow step 1: generate text + illustration prompt
        $genText = $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/generate', [
                'unit' => 'SMPIT',
                'kelas' => '7A',
                'mapel' => 'IPA',
                'topik_materi' => 'Siklus Air',
                'alokasi_waktu' => '2 JP',
                'include_illustration' => true,
            ])
            ->assertOk()
            ->assertJsonPath('illustration.target', 'lkpd_ringkas')
            ->assertJsonPath('illustration.caption', 'Ilustrasi Siklus Air di Alam');

        // 1-click flow step 2: generate Cloudflare image from Gemini prompt
        $genImg = $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/generate-image', [
                'prompt' => $genText->json('illustration.prompt'),
                'caption' => $genText->json('illustration.caption'),
            ])
            ->assertOk()
            ->assertJsonPath('remaining_images_today', 0);

        $aiImageUrl = (string) $genImg->json('url');
        $this->assertStringStartsWith('/pembelajaran/perangkat/rpp/images/img_', $aiImageUrl);

        // Second AI image attempt hits teacher daily image quota (limit = 1)
        $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/generate-image', [
                'prompt' => 'Second illustration attempt',
            ])
            ->assertStatus(429);

        // Authenticated image route serves stored file
        $this->actingAs($this->teacher)
            ->get($aiImageUrl)
            ->assertOk();

        // Manual image upload works without consuming AI quota
        $uploadResp = $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/upload-image', [
                'image' => UploadedFile::fake()->image('diagram.jpg', 400, 300),
                'caption' => 'Diagram Tambahan',
            ])
            ->assertCreated();
        $uploadedUrl = (string) $uploadResp->json('url');

        // Export PDF and DOCX with embedded images
        $sectionWithImages = "Amati gambar berikut:\n\n![Ilustrasi Siklus Air]({$aiImageUrl})\n\n![Diagram Tambahan]({$uploadedUrl})";

        $pdfResp = $this->actingAs($this->teacher)
            ->post('/pembelajaran/perangkat/rpp/pdf', [
                'unit' => 'SMPIT',
                'kelas' => '7A',
                'mapel' => 'IPA',
                'topik_materi' => 'Siklus Air',
                'alokasi_waktu' => '2 JP',
                'lkpd_ringkas' => $sectionWithImages,
            ]);
        $pdfResp->assertOk();
        $this->assertStringContainsString('/Subtype /Image', (string) $pdfResp->getContent());

        $docxResp = $this->actingAs($this->teacher)
            ->post('/pembelajaran/perangkat/rpp/docx', [
                'unit' => 'SMPIT',
                'kelas' => '7A',
                'mapel' => 'IPA',
                'topik_materi' => 'Siklus Air',
                'alokasi_waktu' => '2 JP',
                'lkpd_ringkas' => $sectionWithImages,
            ]);
        $docxResp->assertOk();

        $tmpDocx = tempnam(sys_get_temp_dir(), 'test_img_docx_');
        file_put_contents($tmpDocx, (string) $docxResp->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmpDocx) === true);
        $this->assertNotFalse($zip->getFromName('word/media/image1.jpg'));
        $this->assertNotFalse($zip->getFromName('word/media/image2.jpg'));
        $docXml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($tmpDocx);

        $dom = new \DOMDocument;
        $this->assertTrue($dom->loadXML($docXml));
        $this->assertStringContainsString('<w:drawing>', $docXml);
        $this->assertStringContainsString('Ilustrasi Siklus Air', $docXml);

        // Follow-up refine command asking for an image returns illustration metadata instead of fake placeholder
        $refineImgResp = $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/refine', [
                'instruction' => 'Tambahkan gambar anatomi alveolus manusia pada LKPD.',
                'target_section' => 'lkpd_ringkas',
                'include_illustration' => true,
                'mapel' => 'IPA',
                'topik_materi' => 'Sistem Pernapasan',
                'lkpd_ringkas' => 'Amati bagian alveolus.',
            ])
            ->assertOk()
            ->assertJsonPath('illustration.target', 'lkpd_ringkas');
        $this->assertNotEmpty($refineImgResp->json('illustration.prompt'));
    }

    public function test_pixabay_wikimedia_one_click_search_and_ssrf_import_protection(): void
    {
        Storage::fake('local');

        $gd = imagecreatetruecolor(300, 200);
        $bg = imagecolorallocate($gd, 240, 249, 255);
        $fg = imagecolorallocate($gd, 3, 105, 161);
        imagefill($gd, 0, 0, $bg);
        imagefilledrectangle($gd, 30, 30, 270, 170, $fg);
        ob_start();
        imagejpeg($gd, null, 85);
        $fakeJpgBytes = (string) ob_get_clean();
        imagedestroy($gd);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'capaian_pembelajaran' => 'CP Fotosintesis',
                                'tujuan_pembelajaran' => '1. Menjelaskan proses fotosintesis',
                                'profil_pelajar' => 'Bernalar Kritis',
                                'sarana_prasarana' => 'Daun segar & bagan',
                                'pemahaman_bermakna' => 'Tumbuhan menghasilkan makanan sendiri.',
                                'pertanyaan_pemantik' => 'Bagaimana tumbuhan makan?',
                                'kegiatan_pendahuluan' => 'Salam dan apersepsi.',
                                'kegiatan_inti' => 'Mengamati skema fotosintesis.',
                                'kegiatan_penutup' => 'Kesimpulan.',
                                'asesmen' => 'Kuis formatif.',
                                'lkpd_ringkas' => 'Lengkapi bagian daun berikut.',
                                'refleksi_guru' => 'Refleksi berjalan baik.',
                                'illustration_prompt' => 'Clean educational illustration of plant photosynthesis leaf sunlight water',
                                'illustration_keywords' => 'photosynthesis plant leaf',
                                'illustration_type' => 'illustration',
                                'illustration_caption' => 'Skema Fotosintesis Tumbuhan',
                                'illustration_target' => 'kegiatan_inti',
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
            'pixabay.com/api/*' => function ($request) {
                $q = (string) ($request->data()['q'] ?? '');
                if (str_contains($q, 'empty_topic_fallback')) {
                    return Http::response(['totalHits' => 0, 'hits' => []], 200);
                }

                return Http::response([
                    'totalHits' => 1,
                    'hits' => [[
                        'id' => 99123,
                        'tags' => 'plant, leaf, photosynthesis',
                        'user' => 'EduArtist',
                        'previewURL' => 'https://cdn.pixabay.com/photo/2020/01/01/leaf_150.jpg',
                        'webformatURL' => 'https://pixabay.com/get/sample_leaf_640.jpg',
                        'webformatWidth' => 640,
                        'webformatHeight' => 420,
                    ]],
                ], 200);
            },
            'commons.wikimedia.org/w/api.php*' => Http::response([
                'query' => [
                    'pages' => [
                        '4455' => [
                            'pageid' => 4455,
                            'index' => 1,
                            'title' => 'File:Lung_alveoli_diagram.png',
                            'imageinfo' => [[
                                'thumburl' => 'https://thumb.wikimedia.org/wikipedia/commons/thumb/a/ab/Lung_alveoli_diagram.png/800px-Lung_alveoli_diagram.png?utm_source=commons.wikimedia.org',
                                'url' => 'https://upload.wikimedia.org/wikipedia/commons/a/ab/Lung_alveoli_diagram.png',
                                'mime' => 'image/png',
                                'thumbwidth' => 800,
                                'thumbheight' => 540,
                                'extmetadata' => [
                                    'Artist' => ['value' => 'Wikimedia Author'],
                                    'LicenseShortName' => ['value' => 'CC BY-SA 4.0'],
                                ],
                            ]],
                        ],
                    ],
                ],
            ], 200),
            'pixabay.com/get/*' => Http::response($fakeJpgBytes, 200, ['Content-Type' => 'image/jpeg']),
            'upload.wikimedia.org/*' => Http::response($fakeJpgBytes, 200, ['Content-Type' => 'image/png']),
            'thumb.wikimedia.org/*' => Http::response($fakeJpgBytes, 200, ['Content-Type' => 'image/png']),
        ]);

        // Superadmin switches 1-click image provider to Pixabay and saves encrypted API key
        $this->actingAs($this->superadmin)
            ->postJson('/pembelajaran/perangkat/rpp/settings', [
                'is_enabled' => true,
                'provider' => 'gemini',
                'model' => 'gemini-3.5-flash-lite',
                'api_key' => 'AIzaTestPrimaryKey',
                'daily_limit_per_user' => 10,
                'image_enabled' => true,
                'image_provider' => 'pixabay',
                'pixabay_api_key' => 'px_secret_test_key_999',
                'image_daily_limit_per_user' => 5,
            ])
            ->assertOk()
            ->assertJsonPath('image_provider', 'pixabay')
            ->assertJsonPath('has_pixabay_key', true)
            ->assertJsonPath('has_image_key', true);

        $setting = RppAiSetting::firstOrFail();
        $this->assertSame('pixabay', $setting->image_provider);
        $this->assertSame('px_secret_test_key_999', $setting->getDecryptedPixabayApiKey());

        // Superadmin can test both Pixabay and Wikimedia connections
        $this->actingAs($this->superadmin)
            ->postJson('/pembelajaran/perangkat/rpp/test-image-ai', [
                'image_provider' => 'pixabay',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->actingAs($this->superadmin)
            ->postJson('/pembelajaran/perangkat/rpp/test-image-ai', [
                'image_provider' => 'wikimedia',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        // 1-click generate returns keywords + image_type, and generate-image pulls from Pixabay
        $genText = $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/generate', [
                'unit' => 'SMPIT',
                'kelas' => '7A',
                'mapel' => 'IPA',
                'topik_materi' => 'Fotosintesis',
                'alokasi_waktu' => '2 JP',
                'include_illustration' => true,
            ])
            ->assertOk()
            ->assertJsonPath('illustration.keywords', 'photosynthesis plant leaf')
            ->assertJsonPath('illustration.image_type', 'illustration');

        $genImg = $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/generate-image', [
                'prompt' => $genText->json('illustration.prompt'),
                'keywords' => $genText->json('illustration.keywords'),
                'image_type' => $genText->json('illustration.image_type'),
                'caption' => $genText->json('illustration.caption'),
            ])
            ->assertOk()
            ->assertJsonPath('source', 'pixabay');

        $pixImgUrl = (string) $genImg->json('url');
        $this->assertStringStartsWith('/pembelajaran/perangkat/rpp/images/img_', $pixImgUrl);
        $this->actingAs($this->teacher)->get($pixImgUrl)->assertOk();

        // Automatic fallback to Wikimedia Commons when Pixabay returns 0 hits
        $fallbackImg = $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/generate-image', [
                'prompt' => 'empty_topic_fallback',
                'keywords' => 'empty_topic_fallback',
                'caption' => 'Diagram Alveolus',
            ])
            ->assertOk()
            ->assertJsonPath('source', 'wikimedia');
        $this->assertStringStartsWith('/pembelajaran/perangkat/rpp/images/img_', (string) $fallbackImg->json('url'));

        // Interactive search works for both Wikimedia Commons & Pixabay
        $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/search-images', [
                'source' => 'wikimedia',
                'query' => 'lung alveoli diagram',
            ])
            ->assertOk()
            ->assertJsonPath('source', 'wikimedia')
            ->assertJsonPath('items.0.id', '4455');

        $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/search-images', [
                'source' => 'pixabay',
                'query' => 'photosynthesis leaf',
                'image_type' => 'illustration',
            ])
            ->assertOk()
            ->assertJsonPath('source', 'pixabay')
            ->assertJsonPath('items.0.id', '99123');

        // SSRF protection blocks untrusted HTTPS domains
        $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/import-image', [
                'url' => 'https://169.254.169.254/latest/meta-data/',
                'caption' => 'Malicious SSRF',
            ])
            ->assertStatus(422);

        $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/import-image', [
                'url' => 'https://evil.example.com/payload.jpg',
                'caption' => 'Untrusted Host',
            ])
            ->assertStatus(422);

        // Trusted Wikimedia Commons URLs (both thumb.wikimedia.org and upload.wikimedia.org) import cleanly
        $importOk = $this->actingAs($this->teacher)
            ->postJson('/pembelajaran/perangkat/rpp/import-image', [
                'url' => 'https://thumb.wikimedia.org/wikipedia/commons/thumb/a/ab/Lung_alveoli_diagram.png/800px-Lung_alveoli_diagram.png?utm_source=commons.wikimedia.org',
                'caption' => 'Diagram Alveolus Paru',
            ])
            ->assertCreated()
            ->assertJsonPath('source', 'wikimedia');

        $importedUrl = (string) $importOk->json('url');
        $this->assertStringStartsWith('/pembelajaran/perangkat/rpp/images/img_', $importedUrl);
        $this->actingAs($this->teacher)->get($importedUrl)->assertOk();
    }
}

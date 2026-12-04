<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\PptqHafalanJournal;
use App\Models\Student;
use App\Models\StudentAcademicRecord;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class JurnalKbmTest extends TestCase
{
    protected User $user;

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
            $table->string('role')->default('superadmin');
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

        Schema::create('students', function (Blueprint $table): void {
            $table->id();
            $table->string('nisn')->nullable();
            $table->string('nama');
            $table->string('jk')->nullable();
            $table->string('unit')->nullable();
            $table->string('unit_pesantren')->nullable();
            $table->string('jenjang')->nullable();
            $table->string('program')->nullable();
            $table->string('angkatan')->nullable();
            $table->string('status_keaktifan')->nullable();
            $table->string('foto')->nullable();
            $table->timestamps();
        });

        Schema::create('student_academic_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id');
            $table->foreignId('academic_year_id');
            $table->foreignId('classroom_id')->nullable();
            $table->string('unit')->nullable();
            $table->string('jenjang')->nullable();
            $table->string('program')->nullable();
            $table->integer('tingkat')->nullable();
            $table->string('unit_pesantren')->nullable();
            $table->string('student_status')->default('aktif');
            $table->timestamps();
        });

        Schema::create('classroom_student', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_id');
            $table->foreignId('student_id');
            $table->foreignId('academic_year_id');
            $table->timestamps();
            $table->unique(['classroom_id', 'student_id']);
        });

        Schema::create('pptq_hafalan_journals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_id')->nullable();
            $table->foreignId('student_id');
            $table->foreignId('classroom_id')->nullable();
            $table->date('tanggal');
            $table->string('sesi', 30)->default('Pagi');
            $table->string('jenis', 30)->default('Ziyadah');
            $table->string('surah_mulai', 80)->nullable();
            $table->unsignedSmallInteger('ayat_mulai')->nullable();
            $table->string('surah_selesai', 80)->nullable();
            $table->unsignedSmallInteger('ayat_selesai')->nullable();
            $table->unsignedTinyInteger('juz')->nullable();
            $table->unsignedSmallInteger('jumlah_baris')->nullable();
            $table->decimal('jumlah_halaman', 5, 1)->nullable();
            $table->string('predikat', 30)->default('Lancar');
            $table->boolean('hadir')->default(true);
            $table->string('musyrif_name', 120)->nullable();
            $table->string('catatan', 255)->nullable();
            $table->foreignId('recorded_by')->nullable();
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->string('nipy')->nullable();
            $table->string('nama')->nullable();
            $table->string('gelar_depan')->nullable();
            $table->string('gelar_belakang')->nullable();
            $table->string('email')->nullable();
            $table->string('jk')->nullable();
            $table->string('status_keaktifan')->nullable();
            $table->string('unit_keaktifan_dapodik')->nullable();
            $table->timestamps();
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

        $this->user = User::create([
            'name' => 'Ustadz Muhafidz',
            'username' => 'muhafidz1',
            'email' => 'muhafidz@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'superadmin',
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

    public function test_jurnal_kbm_loads_only_active_pptq_students_and_supports_crud(): void
    {
        $this->get('/pembelajaran/jurnal-halaqah')->assertRedirect('/');

        $classroom = Classroom::create([
            'academic_year_id' => $this->academicYear->id,
            'unit' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
            'jenjang' => 'SMP',
            'grade' => 7,
            'name' => '7A',
        ]);

        $pembimbing = Employee::create([
            'nipy' => 'EMP-001',
            'nama' => 'Ahmad',
            'gelar_depan' => 'Ustadz',
            'gelar_belakang' => 'Lc.',
            'status_keaktifan' => 'Aktif',
        ]);

        $pptqClassroom = Classroom::create([
            'academic_year_id' => $this->academicYear->id,
            'unit' => 'PPTQ Ulil Albab',
            'jenjang' => 'SMP',
            'grade' => 7,
            'name' => 'Halaqah Abiyu',
            'homeroom_teacher_id' => $pembimbing->id,
        ]);

        $activePptq = Student::create([
            'nisn' => '0011223344',
            'nama' => 'Abdullah Santri PPTQ',
            'jk' => 'L',
            'unit' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
            'unit_pesantren' => 'PPTQ Ulil Albab',
            'program' => 'Boarding SMP',
            'status_keaktifan' => 'Aktif',
        ]);

        StudentAcademicRecord::create([
            'student_id' => $activePptq->id,
            'academic_year_id' => $this->academicYear->id,
            'classroom_id' => $classroom->id,
            'student_status' => 'aktif',
        ]);

        DB::table('classroom_student')->insert([
            [
                'classroom_id' => $classroom->id,
                'student_id' => $activePptq->id,
                'academic_year_id' => $this->academicYear->id,
            ],
            [
                'classroom_id' => $pptqClassroom->id,
                'student_id' => $activePptq->id,
                'academic_year_id' => $this->academicYear->id,
            ],
        ]);

        // Siswa boarding aktif yang hanya masuk kelas formal (belum dipetakan ke halaqah)
        $unmappedPptq = Student::create([
            'nisn' => '0011223355',
            'nama' => 'Budi Santri Belum Dipetakan',
            'jk' => 'L',
            'unit' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
            'unit_pesantren' => 'PPTQ Ulil Albab',
            'program' => 'Boarding SMP',
            'status_keaktifan' => 'Aktif',
        ]);

        StudentAcademicRecord::create([
            'student_id' => $unmappedPptq->id,
            'academic_year_id' => $this->academicYear->id,
            'classroom_id' => $classroom->id,
            'student_status' => 'aktif',
        ]);

        // Siswa tidak aktif & non-PPTQ tidak boleh muncul
        Student::create([
            'nisn' => '0011223399',
            'nama' => 'Santri Keluar PPTQ',
            'unit_pesantren' => 'PPTQ Ulil Albab',
            'status_keaktifan' => 'Tidak Aktif',
        ]);

        Student::create([
            'nisn' => '0011223388',
            'nama' => 'Siswa Full Day SDIT',
            'unit' => 'SDIT Ulil Albab',
            'program' => 'Reguler',
            'status_keaktifan' => 'Aktif',
        ]);

        $today = now()->toDateString();

        $this->actingAs($this->user)
            ->get("/pembelajaran/jurnal-halaqah?tanggal={$today}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pembelajaran/JurnalHalaqah')
                ->where('tableReady', true)
                ->has('students', 2)
                ->where('students.0.nama', 'Abdullah Santri PPTQ')
                ->where('students.0.kelas', 'Halaqah Abiyu')
                ->where('students.0.classroom_id', $pptqClassroom->id)
                ->where('students.0.classroom_ids', [$pptqClassroom->id])
                ->where('students.0.classroom_unit', 'PPTQ Ulil Albab')
                ->where('students.0.pembimbing_name', 'Ustadz Ahmad, Lc.')
                ->where('students.1.nama', 'Budi Santri Belum Dipetakan')
                ->where('students.1.kelas', null)
                ->where('students.1.classroom_id', null)
                ->where('students.1.classroom_ids', [])
                ->where('students.1.classroom_unit', null)
                ->where('students.1.pembimbing_name', null)
                ->has('classrooms', 1)
                ->where('classrooms.0.unit', 'PPTQ Ulil Albab')
                ->where('classrooms.0.name', 'Halaqah Abiyu')
                ->where('classrooms.0.homeroom_teacher_name', 'Ustadz Ahmad, Lc.')
            );

        // Pastikan jurnal santri yang belum dipetakan menyimpan classroom_id & musyrif_name null saat kosong
        $this->actingAs($this->user)
            ->post('/pembelajaran/jurnal-halaqah', [
                'student_id' => $unmappedPptq->id,
                'tanggal' => $today,
                'sesi' => 'Pagi',
                'jenis' => 'Ziyadah',
                'hadir' => true,
                'surah_mulai' => 'Al-Mulk',
                'ayat_mulai' => 1,
                'surah_selesai' => 'Al-Mulk',
                'ayat_selesai' => 10,
                'juz' => 29,
                'predikat' => 'Lancar',
                'musyrif_name' => '',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('pptq_hafalan_journals', [
            'student_id' => $unmappedPptq->id,
            'classroom_id' => null,
            'musyrif_name' => null,
            'surah_mulai' => 'Al-Mulk',
        ]);
        PptqHafalanJournal::where('student_id', $unmappedPptq->id)->delete();

        // Tahsin tanpa rincian surah & halaman, pembimbing otomatis mengikuti Daftar Halaqah
        $this->actingAs($this->user)
            ->post('/pembelajaran/jurnal-halaqah', [
                'student_id' => $activePptq->id,
                'tanggal' => $today,
                'sesi' => 'Pagi',
                'jenis' => 'Tahsin',
                'hadir' => true,
                'predikat' => 'Lancar',
                'catatan' => 'Latihan makhraj huruf',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('pptq_hafalan_journals', [
            'student_id' => $activePptq->id,
            'classroom_id' => $pptqClassroom->id,
            'jenis' => 'Tahsin',
            'surah_mulai' => null,
            'jumlah_halaman' => null,
            'musyrif_name' => 'Ustadz Ahmad, Lc.',
        ]);
        PptqHafalanJournal::where('student_id', $activePptq->id)->where('jenis', 'Tahsin')->delete();

        // Create
        $this->actingAs($this->user)
            ->post('/pembelajaran/jurnal-halaqah', [
                'student_id' => $activePptq->id,
                'tanggal' => $today,
                'sesi' => 'Pagi',
                'jenis' => 'Ziyadah',
                'hadir' => true,
                'surah_mulai' => 'An-Naba',
                'ayat_mulai' => 1,
                'surah_selesai' => 'An-Naba',
                'ayat_selesai' => 20,
                'juz' => 30,
                'jumlah_halaman' => 1,
                'jumlah_baris' => 15,
                'predikat' => 'Mumtaz',
                'catatan' => 'Lancar sekali',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $journal = PptqHafalanJournal::firstOrFail();
        $this->assertSame('An-Naba', $journal->surah_mulai);
        $this->assertSame(30, $journal->juz);
        $this->assertSame('Mumtaz', $journal->predikat);

        // Update
        $this->actingAs($this->user)
            ->put("/pembelajaran/jurnal-halaqah/{$journal->id}", [
                'tanggal' => $today,
                'sesi' => 'Sore',
                'jenis' => 'Murojaah',
                'hadir' => true,
                'surah_mulai' => 'An-Naba',
                'ayat_mulai' => 1,
                'surah_selesai' => 'An-Naba',
                'ayat_selesai' => 40,
                'juz' => 30,
                'jumlah_halaman' => 1.5,
                'predikat' => 'Lancar',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('pptq_hafalan_journals', [
            'id' => $journal->id,
            'sesi' => 'Sore',
            'jenis' => 'Murojaah',
            'ayat_selesai' => 40,
        ]);

        // Student history JSON endpoint
        $this->actingAs($this->user)
            ->getJson("/pembelajaran/jurnal-halaqah/student/{$activePptq->id}")
            ->assertOk()
            ->assertJsonCount(1, 'entries')
            ->assertJsonCount(1, 'progress_entries')
            ->assertJsonPath('progress_entries.0.surah_mulai', 'An-Naba')
            ->assertJsonPath('progress_entries.0.ayat_selesai', 40);

        // Monthly Rekap endpoint: checks combined hafalan range, tahsin count, & total halaman for selected month
        $monthStr = now()->format('Y-m');
        $firstDay = now()->startOfMonth()->toDateString();
        $lastDay = now()->endOfMonth()->toDateString();
        $prevMonthDay = now()->subMonth()->toDateString();

        PptqHafalanJournal::create([
            'academic_year_id' => $this->academicYear->id,
            'student_id' => $activePptq->id,
            'classroom_id' => $pptqClassroom->id,
            'tanggal' => $prevMonthDay,
            'sesi' => 'Pagi',
            'jenis' => 'Ziyadah',
            'surah_mulai' => 'Al-Mursalat',
            'ayat_mulai' => 1,
            'surah_selesai' => 'Al-Mursalat',
            'ayat_selesai' => 50,
            'juz' => 29,
            'jumlah_halaman' => 3.0,
            'predikat' => 'Lancar',
            'hadir' => true,
        ]);

        PptqHafalanJournal::create([
            'academic_year_id' => $this->academicYear->id,
            'student_id' => $activePptq->id,
            'classroom_id' => $pptqClassroom->id,
            'tanggal' => $firstDay,
            'sesi' => 'Pagi',
            'jenis' => 'Tahsin',
            'predikat' => 'Lancar',
            'hadir' => true,
        ]);

        PptqHafalanJournal::create([
            'academic_year_id' => $this->academicYear->id,
            'student_id' => $activePptq->id,
            'classroom_id' => $pptqClassroom->id,
            'tanggal' => $lastDay,
            'sesi' => 'Sore',
            'jenis' => 'Ziyadah',
            'surah_mulai' => 'An-Nazi\'at',
            'ayat_mulai' => 1,
            'surah_selesai' => 'An-Nazi\'at',
            'ayat_selesai' => 20,
            'juz' => 30,
            'jumlah_halaman' => 2.5,
            'predikat' => 'Lancar',
            'hadir' => true,
        ]);

        $this->actingAs($this->user)
            ->get("/pembelajaran/jurnal-halaqah?tanggal={$today}&bulan={$monthStr}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedMonth', $monthStr)
                ->where("monthlyRekapByStudent.{$activePptq->id}.tahsin_count", 1)
                ->where("monthlyRekapByStudent.{$activePptq->id}.hafalan_count", 2)
                ->where("monthlyRekapByStudent.{$activePptq->id}.jumlah_halaman", 4)
                ->where("monthlyRekapByStudent.{$activePptq->id}.hafalan_summary.surah_mulai", 'An-Naba')
                ->where("monthlyRekapByStudent.{$activePptq->id}.hafalan_summary.surah_selesai", 'An-Nazi\'at')
                ->where("monthlyRekapByStudent.{$activePptq->id}.hafalan_summary.ayat_selesai", 20)
            );

        PptqHafalanJournal::where('student_id', $activePptq->id)->where('id', '!=', $journal->id)->delete();

        // Delete
        $this->actingAs($this->user)
            ->delete("/pembelajaran/jurnal-halaqah/{$journal->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('pptq_hafalan_journals', ['id' => $journal->id]);
    }
}

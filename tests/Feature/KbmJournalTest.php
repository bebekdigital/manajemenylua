<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\KbmJournal;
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

class KbmJournalTest extends TestCase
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

        Schema::create('kbm_journals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_id')->nullable();
            $table->foreignId('classroom_id')->nullable();
            $table->foreignId('employee_id')->nullable();
            $table->string('guru_name', 150)->nullable();
            $table->date('tanggal');
            $table->string('jam_ke', 40)->nullable();
            $table->string('mapel', 150);
            $table->text('materi');
            $table->unsignedSmallInteger('jumlah_hadir')->default(0);
            $table->unsignedSmallInteger('jumlah_total')->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('recorded_by')->nullable();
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
            'name' => 'Admin Akademik',
            'username' => 'adminkbm',
            'email' => 'adminkbm@example.com',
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

    public function test_jurnal_kbm_loads_formal_classrooms_only_and_supports_crud(): void
    {
        $this->get('/pembelajaran/jurnal-kbm')->assertRedirect('/');

        $guru = Employee::create([
            'nipy' => 'EMP-101',
            'nama' => 'Budi Santoso',
            'gelar_belakang' => 'S.Pd.',
            'status_keaktifan' => 'Aktif',
        ]);

        $sditClass = Classroom::create([
            'academic_year_id' => $this->academicYear->id,
            'unit' => 'SDIT',
            'jenjang' => 'SD',
            'grade' => 1,
            'name' => '1A Abu Bakar',
            'homeroom_teacher_id' => $guru->id,
        ]);

        // Kelas halaqah PPTQ tidak boleh muncul di Jurnal KBM
        Classroom::create([
            'academic_year_id' => $this->academicYear->id,
            'unit' => 'PPTQ Ulil Albab',
            'jenjang' => 'SMP',
            'grade' => 7,
            'name' => 'Halaqah Omar',
        ]);

        $activeStudent = Student::create([
            'nisn' => '1000001',
            'nama' => 'Siswa Aktif SDIT',
            'unit' => 'SDIT',
            'status_keaktifan' => 'Aktif',
        ]);

        $inactiveStudent = Student::create([
            'nisn' => '1000002',
            'nama' => 'Siswa Nonaktif SDIT',
            'unit' => 'SDIT',
            'status_keaktifan' => 'Tidak Aktif',
        ]);

        StudentAcademicRecord::create([
            'student_id' => $activeStudent->id,
            'academic_year_id' => $this->academicYear->id,
            'classroom_id' => $sditClass->id,
            'student_status' => 'aktif',
        ]);

        DB::table('classroom_student')->insert([
            'classroom_id' => $sditClass->id,
            'student_id' => $inactiveStudent->id,
            'academic_year_id' => $this->academicYear->id,
        ]);

        $today = now()->toDateString();

        $this->actingAs($this->user)
            ->get("/pembelajaran/jurnal-kbm?tanggal={$today}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pembelajaran/JurnalKbm')
                ->where('tableReady', true)
                ->has('classrooms', 1)
                ->where('classrooms.0.id', $sditClass->id)
                ->where('classrooms.0.unit', 'SDIT')
                ->where('classrooms.0.name', '1A Abu Bakar')
                ->where('classrooms.0.homeroom_teacher_name', 'Budi Santoso, S.Pd.')
                ->where('classrooms.0.total_siswa', 1)
                ->has('employees', 1)
            );

        // Create via selected employee_id
        $this->actingAs($this->user)
            ->post('/pembelajaran/jurnal-kbm', [
                'classroom_id' => $sditClass->id,
                'tanggal' => $today,
                'jam_ke' => '1-2',
                'employee_id' => $guru->id,
                'mapel' => 'Matematika',
                'materi' => 'Penjumlahan dan Pengurangan 1-20',
                'jumlah_hadir' => 1,
                'catatan' => 'Semua siswa fokus',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $journal = KbmJournal::firstOrFail();
        $this->assertSame('Budi Santoso, S.Pd.', $journal->guru_name);
        $this->assertSame(1, (int) $journal->jumlah_total);
        $this->assertSame('Matematika', $journal->mapel);

        // Update with manual guru name
        $this->actingAs($this->user)
            ->put("/pembelajaran/jurnal-kbm/{$journal->id}", [
                'classroom_id' => $sditClass->id,
                'tanggal' => $today,
                'jam_ke' => '3-4',
                'employee_id' => null,
                'guru_name' => 'Ustadz Pengganti',
                'mapel' => 'Bahasa Indonesia',
                'materi' => 'Membaca Nyaring',
                'jumlah_hadir' => 1,
                'jumlah_total' => 2,
                'catatan' => 'Tugas membaca rumah',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('kbm_journals', [
            'id' => $journal->id,
            'guru_name' => 'Ustadz Pengganti',
            'mapel' => 'Bahasa Indonesia',
            'jumlah_total' => 2,
        ]);

        // Verify daily journals prop returned on index
        $this->actingAs($this->user)
            ->get("/pembelajaran/jurnal-kbm?tanggal={$today}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('dailyJournals', 1)
                ->where('dailyJournals.0.mapel', 'Bahasa Indonesia')
                ->where('dailyJournals.0.guru_name', 'Ustadz Pengganti')
                ->where('dailyJournals.0.jumlah_hadir', 1)
                ->where('dailyJournals.0.jumlah_total', 2)
            );

        // Delete
        $this->actingAs($this->user)
            ->delete("/pembelajaran/jurnal-kbm/{$journal->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('kbm_journals', ['id' => $journal->id]);
    }

    public function test_section_akademik_and_jurnal_routes_are_configured(): void
    {
        $this->actingAs($this->user)
            ->get('/section/akademik')
            ->assertRedirect('/pembelajaran/kelas');

        $this->actingAs($this->user)
            ->get('/pembelajaran/jurnal-halaqah')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Pembelajaran/JurnalHalaqah'));
    }
}

<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PembelajaranClassroomTest extends TestCase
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
            $table->string('nipd')->nullable();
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
            $table->string('ket_tidak_aktif')->nullable();
            $table->date('tanggal_tidak_aktif')->nullable();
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

        Schema::create('school_levels', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->integer('order')->default(0);
            $table->timestamps();
        });

        Schema::create('school_units', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('school_level_unit', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_level_id');
            $table->foreignId('school_unit_id');
        });

        Schema::create('school_programs', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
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

        Schema::create('employee_positions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id');
            $table->string('unit_kerja')->nullable();
            $table->string('jabatan')->nullable();
            $table->string('jenis_kepegawaian')->nullable();
            $table->string('no_sk')->nullable();
            $table->date('tmt_jabatan')->nullable();
            $table->date('tst_jabatan')->nullable();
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
            'name' => 'Admin Pembelajaran',
            'username' => 'adminpembelajaran',
            'email' => 'pembelajaran@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'superadmin',
            'is_active' => true,
        ]);

        $this->academicYear = AcademicYear::create([
            'name' => '2025/2026',
            'semester' => 'Ganjil',
            'start_date' => '2025-07-01',
            'end_date' => '2025-12-31',
            'is_active' => true,
        ]);
    }

    public function test_classrooms_page_loads_with_expected_props(): void
    {
        Classroom::create([
            'academic_year_id' => $this->academicYear->id,
            'unit' => 'SMPIT',
            'jenjang' => 'SMP',
            'grade' => 7,
            'name' => '7A',
            'capacity' => 30,
        ]);

        $this->actingAs($this->user)
            ->get('/pembelajaran/kelas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pembelajaran/Classrooms')
                ->has('classrooms', 1)
                ->where('classrooms.0.name', '7A')
                ->where('classrooms.0.capacity', 30)
                ->has('academicYears', 1)
                ->has('unitConfigs')
            );
    }

    public function test_classroom_full_crud_and_member_assignment(): void
    {
        // Create
        $this->actingAs($this->user)
            ->post('/pembelajaran/kelas', [
                'academic_year_id' => $this->academicYear->id,
                'unit' => 'SMPIT',
                'jenjang' => 'SMP',
                'grade' => 7,
                'name' => '7B',
                'capacity' => 28,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $classroom = Classroom::where('name', '7B')->firstOrFail();

        // Reject duplicate name in same unit + TA
        $this->actingAs($this->user)
            ->post('/pembelajaran/kelas', [
                'academic_year_id' => $this->academicYear->id,
                'unit' => 'SMPIT',
                'jenjang' => 'SMP',
                'grade' => 7,
                'name' => '7B',
            ])
            ->assertSessionHasErrors('name');

        // Add student member
        $student = Student::create([
            'nisn' => '0099887766',
            'nama' => 'Zaid Al-Fatih',
            'jk' => 'L',
            'unit' => 'SMPIT',
            'jenjang' => 'SMP',
            'program' => 'Boarding SMP',
            'angkatan' => '7',
            'status_keaktifan' => 'Aktif',
        ]);

        $inactiveStudent = Student::create([
            'nisn' => '0099887700',
            'nama' => 'Siswa Keluar',
            'jk' => 'L',
            'unit' => 'SMPIT',
            'jenjang' => 'SMP',
            'program' => 'Boarding SMP',
            'angkatan' => '7',
            'status_keaktifan' => 'Tidak Aktif',
        ]);

        $this->actingAs($this->user)
            ->get('/pembelajaran/kelas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('students.0.is_active_in_ta', false)
                ->where('students.1.is_active_in_ta', true)
                ->where('students.1.program', 'Boarding SMP')
            );

        $this->actingAs($this->user)
            ->post('/pembelajaran/kelas/add-students', [
                'student_ids' => [$student->id, $inactiveStudent->id],
                'target_academic_year_id' => $this->academicYear->id,
                'target_classroom_id' => $classroom->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('student_academic_records', [
            'student_id' => $inactiveStudent->id,
            'classroom_id' => $classroom->id,
        ]);

        $this->assertDatabaseHas('student_academic_records', [
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'unit' => 'SMPIT',
            'tingkat' => 7,
            'program' => 'Boarding SMP',
        ]);

        // Update classroom syncs linked records
        $this->actingAs($this->user)
            ->put("/pembelajaran/kelas/{$classroom->id}", [
                'unit' => 'SMPIT',
                'jenjang' => 'SMP',
                'grade' => 8,
                'name' => '8B',
                'capacity' => 32,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('classrooms', [
            'id' => $classroom->id,
            'name' => '8B',
            'grade' => 8,
            'capacity' => 32,
        ]);

        $this->assertDatabaseHas('student_academic_records', [
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'tingkat' => 8,
        ]);

        // Prevent delete when classroom still has students
        $this->actingAs($this->user)
            ->delete("/pembelajaran/kelas/{$classroom->id}")
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('classrooms', ['id' => $classroom->id]);

        // Remove member, then delete classroom
        $this->actingAs($this->user)
            ->post('/pembelajaran/kelas/remove-students', [
                'student_ids' => [$student->id],
                'academic_year_id' => $this->academicYear->id,
                'classroom_id' => $classroom->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($this->user)
            ->delete("/pembelajaran/kelas/{$classroom->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('classrooms', ['id' => $classroom->id]);
    }

    public function test_boarding_student_can_belong_to_formal_class_and_pptq_halaqah(): void
    {
        $formalClass = Classroom::create([
            'academic_year_id' => $this->academicYear->id,
            'unit' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
            'jenjang' => 'SMP',
            'grade' => 7,
            'name' => '7A',
        ]);

        $halaqah = Classroom::create([
            'academic_year_id' => $this->academicYear->id,
            'unit' => 'PPTQ Ulil Albab',
            'jenjang' => 'SMP',
            'grade' => 7,
            'name' => 'Halaqah Abiyu',
        ]);

        $student = Student::create([
            'nisn' => '0012345678',
            'nama' => 'Ahmad Boarding',
            'jk' => 'L',
            'unit' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
            'jenjang' => 'SMP',
            'program' => 'Boarding SMP',
            'status_keaktifan' => 'Aktif',
        ]);

        // Masukkan ke kelas formal 7A
        $this->actingAs($this->user)
            ->post('/pembelajaran/kelas/add-students', [
                'student_ids' => [$student->id],
                'target_academic_year_id' => $this->academicYear->id,
                'target_classroom_id' => $formalClass->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Masukkan juga ke Halaqah Abiyu (PPTQ) — tidak boleh menghapus dari 7A
        $this->actingAs($this->user)
            ->post('/pembelajaran/kelas/add-students', [
                'student_ids' => [$student->id],
                'target_academic_year_id' => $this->academicYear->id,
                'target_classroom_id' => $halaqah->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('classroom_student', [
            'student_id' => $student->id,
            'classroom_id' => $formalClass->id,
        ]);
        $this->assertDatabaseHas('classroom_student', [
            'student_id' => $student->id,
            'classroom_id' => $halaqah->id,
        ]);

        // Formal classroom tetap terjaga di student_academic_records
        $this->assertDatabaseHas('student_academic_records', [
            'student_id' => $student->id,
            'classroom_id' => $formalClass->id,
            'unit_pesantren' => 'PPTQ Ulil Albab',
        ]);

        // Daftar Kelas hanya memuat kelas formal, Daftar Halaqah hanya memuat PPTQ
        $this->actingAs($this->user)
            ->get('/pembelajaran/kelas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('scope', 'formal')
                ->has('classrooms', 1)
                ->where('classrooms.0.name', '7A')
                ->has('students.0.classroom_ids', 2)
            );

        $this->actingAs($this->user)
            ->get('/pembelajaran/halaqah')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('scope', 'halaqah')
                ->has('classrooms', 1)
                ->where('classrooms.0.name', 'Halaqah Abiyu')
                ->has('students.0.classroom_ids', 2)
            );

        // Keluarkan dari Halaqah tidak menghapus keanggotaan di 7A
        $this->actingAs($this->user)
            ->post('/pembelajaran/kelas/remove-students', [
                'student_ids' => [$student->id],
                'academic_year_id' => $this->academicYear->id,
                'classroom_id' => $halaqah->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('classroom_student', [
            'student_id' => $student->id,
            'classroom_id' => $halaqah->id,
        ]);
        $this->assertDatabaseHas('classroom_student', [
            'student_id' => $student->id,
            'classroom_id' => $formalClass->id,
        ]);
    }

    public function test_homeroom_teacher_and_halaqah_mentor_filtering_and_assignment(): void
    {
        $waliSdit = Employee::create([
            'nama' => 'Arif Setiawan',
            'status_keaktifan' => 'Aktif',
        ]);
        EmployeePosition::create([
            'employee_id' => $waliSdit->id,
            'unit_kerja' => 'SDIT Ulil Albab',
            'jabatan' => 'Wali Kelas',
        ]);

        $pembimbingPptq = Employee::create([
            'nama' => 'Abiyyu Rojul Aqli',
            'status_keaktifan' => 'Aktif',
        ]);
        EmployeePosition::create([
            'employee_id' => $pembimbingPptq->id,
            'unit_kerja' => 'PPTQ Ulil Albab',
            'jabatan' => 'Pembimbing Halaqah',
        ]);

        $musyrifOnly = Employee::create([
            'nama' => 'Musyrif Tanpa Halaqah',
            'status_keaktifan' => 'Aktif',
        ]);
        EmployeePosition::create([
            'employee_id' => $musyrifOnly->id,
            'unit_kerja' => 'PPTQ Ulil Albab',
            'jabatan' => 'Musyrif',
        ]);

        $guruOnly = Employee::create([
            'nama' => 'Guru Biasa',
            'status_keaktifan' => 'Aktif',
        ]);
        EmployeePosition::create([
            'employee_id' => $guruOnly->id,
            'unit_kerja' => 'SDIT Ulil Albab',
            'jabatan' => 'Guru SD',
        ]);

        $endedWali = Employee::create([
            'nama' => 'Mantan Wali',
            'status_keaktifan' => 'Aktif',
        ]);
        EmployeePosition::create([
            'employee_id' => $endedWali->id,
            'unit_kerja' => 'SDIT Ulil Albab',
            'jabatan' => 'Wali Kelas',
            'tst_jabatan' => '2025-06-30',
        ]);

        $kelas = Classroom::create([
            'academic_year_id' => $this->academicYear->id,
            'unit' => 'SDIT Ulil Albab',
            'jenjang' => 'SD',
            'grade' => 5,
            'name' => '5A',
        ]);

        $halaqah = Classroom::create([
            'academic_year_id' => $this->academicYear->id,
            'unit' => 'PPTQ Ulil Albab',
            'jenjang' => 'SMP',
            'grade' => 7,
            'name' => 'Halaqah Abiyu',
        ]);

        // Formal classes list only includes Wali Kelas candidates
        $this->actingAs($this->user)
            ->get('/pembelajaran/kelas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('mentorCandidates', 1)
                ->where('mentorCandidates.0.id', $waliSdit->id)
                ->where('mentorCandidates.0.assignments.0.unit_kerja', 'SDIT Ulil Albab')
            );

        // Halaqah list only includes Pembimbing Halaqah candidates
        $this->actingAs($this->user)
            ->get('/pembelajaran/halaqah')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('mentorCandidates', 1)
                ->where('mentorCandidates.0.id', $pembimbingPptq->id)
                ->where('mentorCandidates.0.assignments.0.unit_kerja', 'PPTQ Ulil Albab')
            );

        // Edit class assigns homeroom_teacher_id
        $this->actingAs($this->user)
            ->put("/pembelajaran/kelas/{$kelas->id}", [
                'unit' => 'SDIT Ulil Albab',
                'jenjang' => 'SD',
                'grade' => 5,
                'name' => '5A',
                'homeroom_teacher_id' => $waliSdit->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Edit halaqah assigns pembimbing
        $this->actingAs($this->user)
            ->put("/pembelajaran/kelas/{$halaqah->id}", [
                'unit' => 'PPTQ Ulil Albab',
                'jenjang' => 'SMP',
                'grade' => 7,
                'name' => 'Halaqah Abiyu',
                'homeroom_teacher_id' => $pembimbingPptq->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($this->user)
            ->get('/pembelajaran/kelas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('classrooms.0.homeroom_teacher_id', $waliSdit->id)
                ->where('classrooms.0.homeroom_teacher_name', 'Arif Setiawan')
            );

        $this->actingAs($this->user)
            ->get('/pembelajaran/halaqah')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('classrooms.0.homeroom_teacher_id', $pembimbingPptq->id)
                ->where('classrooms.0.homeroom_teacher_name', 'Abiyyu Rojul Aqli')
            );
    }
}

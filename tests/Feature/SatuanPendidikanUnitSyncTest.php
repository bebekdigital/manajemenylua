<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\RolePermission;
use App\Models\SchoolUnit;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SatuanPendidikanUnitSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_submenus_receive_satuan_pendidikan_units_from_organization_tab(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);

        Department::create(['name' => 'Badan Pelaksana Yayasan', 'unit_group' => 'Yayasan', 'order' => 1]);
        Department::create(['name' => 'SDIT Ulil Albab', 'unit_group' => 'Satuan Pendidikan', 'order' => 2]);
        Department::create(['name' => 'SMP IT TQ Ulil Albab', 'unit_group' => 'Satuan Pendidikan', 'order' => 3]);
        Department::create(['name' => 'PPTQ Ulil Albab', 'unit_group' => 'Satuan Pendidikan', 'order' => 4]);
        Department::create(['name' => 'SMA IT UAGS', 'unit_group' => 'Satuan Pendidikan', 'order' => 5]);

        $expectedUnits = [
            'SDIT Ulil Albab',
            'SMP IT TQ Ulil Albab',
            'PPTQ Ulil Albab',
            'SMA IT UAGS',
        ];

        $this->assertSame($expectedUnits, Department::satuanPendidikanUnits());

        $this->actingAs($admin)
            ->get('/students')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Students')
                ->where('educationUnits', $expectedUnits)
            );

        $this->actingAs($admin)
            ->get('/students/verval')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Students/Verval')
                ->where('educationUnits', $expectedUnits)
            );

        $this->actingAs($admin)
            ->get('/statistics')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Statistics/StudentStatistics')
                ->where('educationUnits', $expectedUnits)
            );
    }

    public function test_renaming_long_unit_names_and_department_syncs_all_related_tables_and_employee_scope(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);

        $smpDept = Department::create([
            'name' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
            'unit_group' => 'Satuan Pendidikan',
            'order' => 2,
        ]);
        $smaDept = Department::create([
            'name' => 'SMA IT Ulil Albab Global School',
            'unit_group' => 'Satuan Pendidikan',
            'order' => 4,
        ]);

        $smpSchoolUnit = SchoolUnit::create(['name' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar']);
        $smaSchoolUnit = SchoolUnit::create(['name' => 'SMA IT Ulil Albab Global School']);

        $year = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'Ganjil',
            'is_active' => true,
        ]);

        $classroom = Classroom::create([
            'academic_year_id' => $year->id,
            'unit' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
            'jenjang' => 'SMP',
            'grade' => 7,
            'name' => '7A',
        ]);

        $subject = Subject::create([
            'unit' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
            'name' => 'Matematika',
            'category' => 'Wajib',
            'jp_per_week' => 5,
            'minutes_per_jp' => 40,
            'order' => 1,
            'is_active' => true,
        ]);

        $student = Student::create([
            'nisn' => '0099887766',
            'nama' => 'Santri SMP',
            'unit' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
            'jenjang' => 'SMP',
        ]);

        $employee = Employee::create([
            'nama' => 'Kepala SMP',
            'nik' => '3313010101010001',
        ]);

        $position = EmployeePosition::create([
            'employee_id' => $employee->id,
            'jabatan' => 'Kepala Sekolah',
            'unit_kerja' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
            'tmt_jabatan' => '2026-07-01',
        ]);

        $kepalaUser = User::factory()->create([
            'name' => 'Kepala SMP',
            'role' => 'Kepala Sekolah',
            'unit' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
        ]);

        // Jalankan rename melalui DepartmentController::update
        $this->actingAs($admin)
            ->put("/portal/departments/{$smpDept->id}", [
                'name' => 'SMP IT TQ Ulil Albab',
                'unit_group' => 'Satuan Pendidikan',
                'order' => 2,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->put("/portal/departments/{$smaDept->id}", [
                'name' => 'SMA IT UAGS',
                'unit_group' => 'Satuan Pendidikan',
                'order' => 4,
            ])
            ->assertRedirect();

        $this->assertSame('SMP IT TQ Ulil Albab', $smpDept->fresh()->name);
        $this->assertSame('SMP IT TQ Ulil Albab', $smpSchoolUnit->fresh()->name);
        $this->assertSame('SMA IT UAGS', $smaDept->fresh()->name);
        $this->assertSame('SMA IT UAGS', $smaSchoolUnit->fresh()->name);
        $this->assertSame('SMP IT TQ Ulil Albab', $classroom->fresh()->unit);
        $this->assertSame('SMP IT TQ Ulil Albab', $subject->fresh()->unit);
        $this->assertSame('SMP IT TQ Ulil Albab', $student->fresh()->unit);
        $this->assertSame('SMP IT TQ Ulil Albab', $position->fresh()->unit_kerja);
        $this->assertSame('SMP IT TQ Ulil Albab', $kepalaUser->fresh()->unit);

        // Pastikan pegawai bawahan di unit yang sama tetap masuk cakupan unit role
        $teacher = Employee::create([
            'nama' => 'Guru SMP',
            'nik' => '3313010101010002',
        ]);
        EmployeePosition::create([
            'employee_id' => $teacher->id,
            'jabatan' => 'Guru',
            'unit_kerja' => 'SMP IT TQ Ulil Albab',
            'tmt_jabatan' => '2026-07-01',
        ]);

        $this->assertTrue(
            RolePermission::canAccessEmployee($kepalaUser->fresh(), $teacher->load('positions'), RolePermission::SCOPE_UNIT)
        );
    }
}

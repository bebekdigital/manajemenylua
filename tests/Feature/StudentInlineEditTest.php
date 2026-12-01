<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\StudentAcademicRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StudentInlineEditTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->user = User::first() ?? User::factory()->create();
    }

    public function test_students_index_loads_successfully_without_student_families_table(): void
    {
        $response = $this->actingAs($this->user)->get('/students');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Students')
            ->has('students')
        );
    }

    public function test_inline_edit_loads_successfully_without_family_relation(): void
    {
        $student = Student::orderBy('unit')->orderBy('nama')->firstOrFail();
        $student->update(['diterima_di_jenjang' => 'VII']);

        $activeYear = AcademicYear::current();
        if ($activeYear) {
            $classroom = Classroom::create([
                'academic_year_id' => $activeYear->id,
                'unit' => $student->unit ?: 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
                'jenjang' => 'SMP',
                'grade' => 8,
                'name' => '8A-Test',
            ]);

            StudentAcademicRecord::updateOrCreate(
                [
                    'student_id' => $student->id,
                    'academic_year_id' => $activeYear->id,
                ],
                [
                    'classroom_id' => $classroom->id,
                    'tingkat' => null,
                ]
            );
        }

        // Simulasikan session tahun ajaran lain yang belum memiliki data record
        $otherYear = AcademicYear::create([
            'name' => '2020/2021',
            'semester' => 'Genap',
            'start_date' => '2021-01-01',
            'end_date' => '2021-06-30',
        ]);

        $response = $this->actingAs($this->user)
            ->withSession(['selected_academic_year_id' => $otherYear->id])
            ->get('/students/inline-edit');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Students/InlineEdit')
            ->has('students')
            ->where('students.0.diterima_di_jenjang', 'VII')
            ->where('students.0.tingkat', 8)
        );
    }

    public function test_inline_update_saves_family_and_student_fields_directly_on_student(): void
    {
        $student = Student::orderBy('unit')->orderBy('nama')->firstOrFail();

        $response = $this->actingAs($this->user)->post('/students/inline-update', [
            'students' => [
                [
                    'nisn' => $student->nisn,
                    'nama' => 'Nama Diubah',
                    'unit' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
                    'unit_pesantren' => 'PPTQ Ulil Albab',
                    'angkatan' => '8',
                    'ayah_nama' => 'Ayah Diubah',
                    'ibu_nama' => 'Ibu Diubah',
                    'wali_nama' => 'Wali Diubah',
                    'status_pip' => true,
                    'status_kip' => true,
                ],
            ],
        ]);

        $response->assertRedirect();
        $student->refresh();
        $this->assertSame('Nama Diubah', $student->nama);
        $this->assertSame('SMP IT Tahfidzul Quran Ulil Albab Karanganyar', $student->unit);
        $this->assertSame('PPTQ Ulil Albab', $student->unit_pesantren);
        $this->assertSame('8', $student->angkatan);
        $this->assertSame('Ayah Diubah', $student->ayah_nama);
        $this->assertSame('Ibu Diubah', $student->ibu_nama);
        $this->assertSame('Wali Diubah', $student->wali_nama);
    }

    public function test_administration_identity_document_loads_without_family_relation(): void
    {
        $response = $this->actingAs($this->user)->get('/administration/identity-document');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Administration/IdentityDocument')
            ->has('students')
        );
    }
}

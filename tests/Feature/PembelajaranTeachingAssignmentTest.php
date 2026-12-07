<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\SchoolUnit;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PembelajaranTeachingAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_pembagian_jp_payload_filters_active_unit_employees_and_enforces_jp_quota_and_ta_date_bounds(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $unitSmp = 'SMP IT TQ Ulil Albab';
        $unitSd = 'SDIT Ulil Albab';

        SchoolUnit::create(['name' => $unitSmp]);
        SchoolUnit::create(['name' => $unitSd]);

        $ganjil = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
        ]);

        $kelas7A = Classroom::create([
            'academic_year_id' => $ganjil->id,
            'unit' => $unitSmp,
            'jenjang' => 'SMP',
            'grade' => 7,
            'name' => '7A',
        ]);

        $kelas7B = Classroom::create([
            'academic_year_id' => $ganjil->id,
            'unit' => $unitSmp,
            'jenjang' => 'SMP',
            'grade' => 7,
            'name' => '7B',
        ]);

        $mtk = Subject::create([
            'unit' => $unitSmp,
            'name' => 'Matematika',
            'category' => 'Wajib',
            'jp_per_week' => 5,
            'minutes_per_jp' => 40,
            'order' => 1,
            'is_active' => true,
        ]);

        $ipa = Subject::create([
            'unit' => $unitSmp,
            'name' => 'Ilmu Pengetahuan Alam (IPA)',
            'category' => 'Wajib',
            'jp_per_week' => 5,
            'minutes_per_jp' => 40,
            'order' => 2,
            'is_active' => true,
        ]);

        $guru1 = Employee::create([
            'nama' => 'Ahmad Sidiq',
            'gelar_belakang' => 'S.Pd.',
            'nik' => '3313010101010011',
            'status_keaktifan' => 'Aktif',
        ]);
        EmployeePosition::create([
            'employee_id' => $guru1->id,
            'unit_kerja' => $unitSmp,
            'jabatan' => 'Guru Matematika',
            'tmt_jabatan' => '2026-07-01',
        ]);

        $guru2 = Employee::create([
            'nama' => 'Budi Hartono',
            'nik' => '3313010101010012',
            'status_keaktifan' => 'Aktif',
        ]);
        EmployeePosition::create([
            'employee_id' => $guru2->id,
            'unit_kerja' => $unitSmp,
            'jabatan' => 'Guru MIPA',
            'tmt_jabatan' => '2026-07-01',
        ]);

        $guruNonAktif = Employee::create([
            'nama' => 'Guru Non Aktif',
            'nik' => '3313010101010013',
            'status_keaktifan' => 'Non-Aktif',
        ]);
        EmployeePosition::create([
            'employee_id' => $guruNonAktif->id,
            'unit_kerja' => $unitSmp,
            'jabatan' => 'Guru SMP',
        ]);

        $guruSd = Employee::create([
            'nama' => 'Guru SD',
            'nik' => '3313010101010014',
            'status_keaktifan' => 'Aktif',
        ]);
        EmployeePosition::create([
            'employee_id' => $guruSd->id,
            'unit_kerja' => $unitSd,
            'jabatan' => 'Guru Kelas',
        ]);

        // 1. Pastikan payload halaman Pembelajaran memuat pegawai aktif per unit
        $this->actingAs($user)
            ->get('/pembelajaran/perangkat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pembelajaran/Index')
                ->where('pembagianJpData.tableReady', true)
                ->has("pembagianJpData.employeesByUnit.{$unitSmp}", 2)
                ->has("pembagianJpData.employeesByUnit.{$unitSd}", 1)
            );

        // 2. Simpan pembagian JP yang valid (1 guru mengajar 2 mapel, dan Matematika dibagi 3 JP + 2 JP = 5 JP)
        $this->actingAs($user)
            ->post('/pembelajaran/pembagian-jp/save', [
                'academic_year_id' => $ganjil->id,
                'unit' => $unitSmp,
                'classroom_id' => $kelas7A->id,
                'rows' => [
                    [
                        'employee_id' => $guru1->id,
                        'subject_id' => $mtk->id,
                        'jp' => 3,
                        'no_sk' => '001/SK-KBM/2026',
                        'tanggal_sk' => '2026-07-01',
                        'tmt' => '2026-07-01',
                        'tst' => '2026-12-31',
                    ],
                    [
                        'employee_id' => $guru2->id,
                        'subject_id' => $mtk->id,
                        'jp' => 2,
                        'no_sk' => '001/SK-KBM/2026',
                        'tanggal_sk' => '2026-07-01',
                        'tmt' => '2026-07-01',
                        'tst' => '2026-12-31',
                    ],
                    [
                        'employee_id' => $guru2->id,
                        'subject_id' => $ipa->id,
                        'jp' => 4,
                        'no_sk' => '001/SK-KBM/2026',
                        'tanggal_sk' => '2026-07-01',
                        'tmt' => '2026-07-15',
                        'tst' => '2026-12-20',
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(3, TeachingAssignment::where('classroom_id', $kelas7A->id)->count());

        // 3. Tolak bila total JP mapel di 1 kelas melebihi ketentuan Atur Mapel (3 + 3 = 6 > 5 JP)
        $this->actingAs($user)
            ->post('/pembelajaran/pembagian-jp/save', [
                'academic_year_id' => $ganjil->id,
                'unit' => $unitSmp,
                'classroom_id' => $kelas7B->id,
                'rows' => [
                    [
                        'employee_id' => $guru1->id,
                        'subject_id' => $mtk->id,
                        'jp' => 3,
                        'tmt' => '2026-07-01',
                        'tst' => '2026-12-31',
                    ],
                    [
                        'employee_id' => $guru2->id,
                        'subject_id' => $mtk->id,
                        'jp' => 3,
                        'tmt' => '2026-07-01',
                        'tst' => '2026-12-31',
                    ],
                ],
            ])
            ->assertSessionHasErrors('rows');

        // 4. Tolak bila TMT atau TST berada di luar rentang TA-Semester (2026-07-01 s.d. 2026-12-31)
        $this->actingAs($user)
            ->post('/pembelajaran/pembagian-jp/save', [
                'academic_year_id' => $ganjil->id,
                'unit' => $unitSmp,
                'classroom_id' => $kelas7B->id,
                'rows' => [
                    [
                        'employee_id' => $guru1->id,
                        'subject_id' => $mtk->id,
                        'jp' => 5,
                        'tmt' => '2026-06-30',
                        'tst' => '2026-12-31',
                    ],
                ],
            ])
            ->assertSessionHasErrors('rows.0.tmt');

        $this->actingAs($user)
            ->post('/pembelajaran/pembagian-jp/save', [
                'academic_year_id' => $ganjil->id,
                'unit' => $unitSmp,
                'classroom_id' => $kelas7B->id,
                'rows' => [
                    [
                        'employee_id' => $guru1->id,
                        'subject_id' => $mtk->id,
                        'jp' => 5,
                        'tmt' => '2026-07-01',
                        'tst' => '2027-01-10',
                    ],
                ],
            ])
            ->assertSessionHasErrors('rows.0.tst');

        // 5. Rename Subject menyinkronkan subject_name pada teaching_assignments
        $mtk->update(['name' => 'Matematika Umum']);
        $this->assertSame(
            2,
            TeachingAssignment::where('subject_id', $mtk->id)->where('subject_name', 'Matematika Umum')->count()
        );
    }
}

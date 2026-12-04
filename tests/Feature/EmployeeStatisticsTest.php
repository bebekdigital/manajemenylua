<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeEducationHistory;
use App\Models\EmployeePosition;
use App\Models\EmployeeRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmployeeStatisticsTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->user = User::first() ?? User::factory()->create();
    }

    public function test_employee_statistics_page_loads_with_employees_units_and_metrics(): void
    {
        $employee = Employee::create([
            'nipy' => 'EMP-STATS-001',
            'nama' => 'Ahmad Statistik',
            'jk' => 'L',
            'status_keaktifan' => 'Aktif',
            'tmt_pengangkatan' => '2022-07-01',
        ]);

        EmployeePosition::create([
            'employee_id' => $employee->id,
            'unit_kerja' => 'SDIT Ulil Albab',
            'jabatan' => 'Guru Kelas',
            'jenis_kepegawaian' => 'Tenaga Pendidik',
            'tmt_jabatan' => '2022-07-01',
        ]);

        EmployeeRecord::create([
            'employee_id' => $employee->id,
            'jenjang_kepegawaian' => 'GTY',
            'tmt_kenaikan_jenjang' => '2023-07-01',
        ]);

        EmployeeEducationHistory::create([
            'employee_id' => $employee->id,
            'jenjang_pendidikan' => 'S1',
            'tahun_lulus' => '2018',
        ]);

        $response = $this->actingAs($this->user)->get('/staff/statistics');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Statistics/EmployeeStatistics')
            ->has('employees')
            ->where('employees.0.unit_kerja', 'SDIT Ulil Albab')
            ->where('employees.0.jenjang_kepegawaian', 'GTY')
            ->where('employees.0.pendidikan_terakhir', 'S1')
            ->has('metrics')
            ->where('metrics.active', fn ($val) => (int) $val >= 1)
            ->has('unitStats')
            ->has('employmentTypeStats')
        );
    }
}

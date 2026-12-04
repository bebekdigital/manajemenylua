<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentCompetition;
use App\Models\StudentCompetitionParticipant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StudentCompetitionTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected AcademicYear $academicYear;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->user = User::first() ?? User::factory()->create(['role' => 'superadmin']);
        $this->academicYear = AcademicYear::current() ?? AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'Ganjil',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(5)->toDateString(),
        ]);
    }

    public function test_kesiswaan_section_redirects_to_prestasi_siswa(): void
    {
        $this->actingAs($this->user)
            ->get('/section/kesiswaan')
            ->assertRedirect('/kesiswaan/prestasi-siswa');
    }

    public function test_prestasi_siswa_crud_and_participants_winners_workflow(): void
    {
        $this->get('/kesiswaan/prestasi-siswa')->assertRedirect('/');

        $studentA = Student::create([
            'nisn' => '0099887701',
            'nama' => 'Ahmad Juara Satu',
            'jk' => 'L',
            'unit' => 'SDIT Ulil Albab',
            'status_keaktifan' => 'Aktif',
        ]);

        $studentB = Student::create([
            'nisn' => '0099887702',
            'nama' => 'Fatimah Peserta',
            'jk' => 'P',
            'unit' => 'SDIT Ulil Albab',
            'status_keaktifan' => 'Aktif',
        ]);

        $pembina = Employee::create([
            'nipy' => 'EMP-PEMBINA-01',
            'nama' => 'Budi Pembina',
            'gelar_belakang' => 'S.Pd',
            'status_keaktifan' => 'Aktif',
        ]);

        // Create competition
        $this->actingAs($this->user)
            ->post('/kesiswaan/prestasi-siswa', [
                'academic_year_id' => $this->academicYear->id,
                'unit' => 'SDIT Ulil Albab',
                'nama_lomba' => 'OSN',
                'mata_lomba' => 'Matematika',
                'penyelenggara' => 'Pemerintah',
                'pembina_id' => $pembina->id,
                'tanggal_mulai' => '2026-11-10',
                'tanggal_selesai' => '2026-11-12',
                'is_berjenjang' => true,
                'tingkat' => 'Kabupaten/Kota',
                'kategori' => 'Akademik',
                'lokasi' => 'Karanganyar',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $competition = StudentCompetition::firstOrFail();
        $this->assertTrue($competition->is_berjenjang);
        $this->assertSame('Akademik', $competition->kategori);
        $this->assertSame('Matematika', $competition->mata_lomba);
        $this->assertSame($pembina->id, $competition->pembina_id);

        $studentC = Student::create([
            'nisn' => '0099887703',
            'nama' => 'Zaki Peserta Multi',
            'jk' => 'L',
            'unit' => 'SDIT Ulil Albab',
            'status_keaktifan' => 'Aktif',
        ]);

        // Add winner & multi-select regular participants
        $this->actingAs($this->user)
            ->post("/kesiswaan/prestasi-siswa/{$competition->id}/participants", [
                'student_id' => $studentA->id,
                'is_winner' => true,
                'peringkat' => 'Juara 1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($this->user)
            ->post("/kesiswaan/prestasi-siswa/{$competition->id}/participants", [
                'student_ids' => [$studentB->id, $studentC->id],
                'is_winner' => false,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Verify index renders competitions with participants & winners
        $this->actingAs($this->user)
            ->get('/kesiswaan/prestasi-siswa')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Kesiswaan/PrestasiSiswa')
                ->where('tableReady', true)
                ->has('employees', 1)
                ->has('competitions', 1)
                ->where('competitions.0.nama_lomba', 'OSN')
                ->where('competitions.0.mata_lomba', 'Matematika')
                ->where('competitions.0.pembina_id', $pembina->id)
                ->where('competitions.0.pembina_name', 'Budi Pembina, S.Pd')
                ->where('competitions.0.is_berjenjang', true)
                ->where('competitions.0.tingkat', 'Kabupaten/Kota')
                ->where('competitions.0.kategori', 'Akademik')
                ->where('competitions.0.participants_count', 3)
                ->where('competitions.0.winners_count', 1)
                ->where('competitions.0.participants.0.student_name', 'Ahmad Juara Satu')
                ->where('competitions.0.participants.0.peringkat', 'Juara 1')
            );

        // Update participant to winner
        $participantB = StudentCompetitionParticipant::where('student_id', $studentB->id)->firstOrFail();
        $this->actingAs($this->user)
            ->put("/kesiswaan/prestasi-siswa/{$competition->id}/participants/{$participantB->id}", [
                'cabang_lomba' => 'Matematika',
                'is_winner' => true,
                'peringkat' => 'Juara 3',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('student_competition_participants', [
            'id' => $participantB->id,
            'is_winner' => true,
            'peringkat' => 'Juara 3',
        ]);

        // Update competition category to Tahfidz dan Agama & non-berjenjang
        $this->actingAs($this->user)
            ->put("/kesiswaan/prestasi-siswa/{$competition->id}", [
                'academic_year_id' => $this->academicYear->id,
                'unit' => 'PPTQ Ulil Albab',
                'nama_lomba' => 'MHQ 5 Juz',
                'is_berjenjang' => false,
                'tingkat' => 'Provinsi',
                'kategori' => 'Tahfidz dan Agama',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('student_competitions', [
            'id' => $competition->id,
            'unit' => 'PPTQ Ulil Albab',
            'is_berjenjang' => false,
            'kategori' => 'Tahfidz dan Agama',
        ]);

        // Delete participant then competition
        $this->actingAs($this->user)
            ->delete("/kesiswaan/prestasi-siswa/{$competition->id}/participants/{$participantB->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('student_competition_participants', ['id' => $participantB->id]);

        $this->actingAs($this->user)
            ->delete("/kesiswaan/prestasi-siswa/{$competition->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('student_competitions', ['id' => $competition->id]);
    }
}

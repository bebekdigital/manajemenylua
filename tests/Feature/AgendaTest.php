<?php

namespace Tests\Feature;

use App\Models\Agenda;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AgendaTest extends TestCase
{
    use RefreshDatabase;

    public function test_agenda_crud_bulk_store_update_and_delete(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        Department::create(['name' => 'SMP IT TQ Ulil Albab', 'order' => 1]);
        Department::create(['name' => 'Yayasan Li Ulil Albab', 'order' => 2]);

        $storeResp = $this->actingAs($user)
            ->postJson('/agenda', [
                'items' => [
                    [
                        'title' => 'PSAS Gasal 2026/2027',
                        'category' => 'Akademik',
                        'date' => '2026-11-30',
                        'end_date' => '2026-12-05',
                        'is_full_day' => false,
                        'time_start' => '07:00',
                        'time_end' => '12:00',
                        'location' => 'Ruang Kelas Masing-Masing',
                        'organizer' => 'SMP IT TQ Ulil Albab',
                        'description' => 'Syarat Mengikuti PSAS',
                    ],
                    [
                        'title' => 'Libur Semester',
                        'category' => 'Libur & Cuti',
                        'date' => '2026-12-21',
                        'end_date' => '2026-12-31',
                        'is_full_day' => true,
                        'location' => 'Seluruh Unit',
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(2, 'agendas');

        $firstId = $storeResp->json('agendas.0.id');
        $this->assertDatabaseHas('agendas', [
            'id' => $firstId,
            'title' => 'PSAS Gasal 2026/2027',
            'time_label' => '07:00 - 12:00 WIB',
        ]);

        $this->actingAs($user)
            ->get('/agenda')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Agenda')
                ->has('agendas', 2)
                ->where('agendas.0.title', 'PSAS Gasal 2026/2027')
                ->where('agendas.0.organizer', 'SMP IT TQ Ulil Albab')
                ->where('organizerOptions', ['SMP IT TQ Ulil Albab', 'Yayasan Li Ulil Albab'])
            );

        $this->actingAs($user)
            ->putJson("/agenda/{$firstId}", [
                'title' => 'PSAS Gasal & Pembagian Kartu',
                'category' => 'Akademik',
                'date' => '2026-11-30',
                'end_date' => '2026-12-05',
                'is_full_day' => false,
                'time_start' => '07:30',
                'time_end' => '12:00',
                'location' => 'Ruang Kelas',
                'organizer' => 'Yayasan Li Ulil Albab',
                'description' => 'Updated',
            ])
            ->assertOk()
            ->assertJsonPath('agenda.title', 'PSAS Gasal & Pembagian Kartu')
            ->assertJsonPath('agenda.organizer', 'Yayasan Li Ulil Albab')
            ->assertJsonPath('agenda.time', '07:30 - 12:00 WIB');

        $this->actingAs($user)
            ->deleteJson("/agenda/{$firstId}")
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseMissing('agendas', ['id' => $firstId]);
        $this->assertSame(1, Agenda::count());
    }
}

<?php

namespace Tests\Feature;

use App\Models\SchoolLevel;
use App\Models\SchoolUnit;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PembelajaranSubjectTest extends TestCase
{
    use RefreshDatabase;

    public function test_subjects_page_prioritizes_smp_unit_and_allows_seeding_smp_defaults(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $sdUnit = SchoolUnit::create(['name' => 'SDIT Ulil Albab']);
        $smpUnit = SchoolUnit::create(['name' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar']);
        $sdLevel = SchoolLevel::create(['name' => 'SD', 'order' => 1]);
        $smpLevel = SchoolLevel::create(['name' => 'SMP', 'order' => 2]);
        $sdUnit->levels()->attach($sdLevel->id);
        $smpUnit->levels()->attach($smpLevel->id);

        $this->actingAs($user)
            ->get('/pembelajaran/mapel')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pembelajaran/Subjects')
                ->where('initialUnit', 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar')
                ->has('unitTabs', 2)
                ->where('smpReferenceMeta.jp_minutes', 40)
            );

        $this->actingAs($user)
            ->post('/pembelajaran/mapel/seed-smp', [
                'unit' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertEquals(
            count(Subject::defaultSmpSubjects()),
            Subject::where('unit', 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar')->count()
        );

        // Re-seeding tidak menduplikasi mapel yang sudah ada
        $this->actingAs($user)
            ->post('/pembelajaran/mapel/seed-smp', [
                'unit' => 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar',
            ])
            ->assertRedirect();

        $this->assertEquals(
            count(Subject::defaultSmpSubjects()),
            Subject::where('unit', 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar')->count()
        );
    }

    public function test_user_can_create_update_bulk_update_and_delete_subjects_and_integrate_with_pembelajaran(): void
    {
        $user = User::factory()->create(['role' => 'guru']);
        $unitName = 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar';
        SchoolUnit::create(['name' => $unitName]);

        // Create custom mapel
        $this->actingAs($user)
            ->post('/pembelajaran/mapel', [
                'unit' => $unitName,
                'name' => 'Bahasa Inggris',
                'category' => 'Wajib',
                'jp_per_week' => 4,
                'minutes_per_jp' => 40,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $subject = Subject::where('unit', $unitName)->where('name', 'Bahasa Inggris')->first();
        $this->assertNotNull($subject);
        $this->assertEquals(4, $subject->jp_per_week);

        // Duplicate name in same unit is rejected
        $this->actingAs($user)
            ->post('/pembelajaran/mapel', [
                'unit' => $unitName,
                'name' => 'bahasa inggris',
                'category' => 'Wajib',
                'jp_per_week' => 3,
                'minutes_per_jp' => 40,
            ])
            ->assertSessionHasErrors('name');

        // Same name in different unit is allowed
        $this->actingAs($user)
            ->post('/pembelajaran/mapel', [
                'unit' => 'SDIT Ulil Albab',
                'name' => 'Bahasa Inggris',
                'category' => 'Wajib',
                'jp_per_week' => 2,
                'minutes_per_jp' => 35,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Update single row
        $this->actingAs($user)
            ->put("/pembelajaran/mapel/{$subject->id}", [
                'name' => 'Bahasa Inggris Terapan',
                'category' => 'Wajib',
                'jp_per_week' => 5,
                'minutes_per_jp' => 40,
                'is_active' => true,
            ])
            ->assertRedirect();

        $subject->refresh();
        $this->assertEquals('Bahasa Inggris Terapan', $subject->name);
        $this->assertEquals(5, $subject->jp_per_week);

        // Bulk update
        $this->actingAs($user)
            ->put('/pembelajaran/mapel/bulk', [
                'unit' => $unitName,
                'items' => [
                    [
                        'id' => $subject->id,
                        'name' => 'Bahasa Inggris',
                        'category' => 'Wajib',
                        'jp_per_week' => 4,
                        'minutes_per_jp' => 40,
                        'is_active' => true,
                        'order' => 1,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertEquals('Bahasa Inggris', $subject->fresh()->name);
        $this->assertEquals(4, $subject->fresh()->jp_per_week);

        // SubMenu Pembelajaran menerima mapel per unit dari master subjects
        $this->actingAs($user)
            ->get('/pembelajaran/perangkat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pembelajaran/Index')
                ->where("subjectsByUnit.{$unitName}.0.name", 'Bahasa Inggris')
                ->where("subjectsByUnit.{$unitName}.0.jp_per_week", 4)
            );

        // Delete subject
        $this->actingAs($user)
            ->delete("/pembelajaran/mapel/{$subject->id}")
            ->assertRedirect();

        $this->assertNull(Subject::find($subject->id));
    }
}

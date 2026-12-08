<?php

namespace Tests\Feature;

use App\Models\RppAiSetting;
use App\Models\SchoolLevel;
use App\Models\SchoolUnit;
use App\Models\Subject;
use App\Models\SubjectMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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
                ->where('initialUnit', 'SDIT Ulil Albab')
                ->has('unitTabs', 2)
                ->where('unitTabs.0.name', 'SDIT Ulil Albab')
                ->where('unitTabs.1.name', 'SMP IT Tahfidzul Quran Ulil Albab Karanganyar')
                ->where('smpReferenceMeta.jp_minutes', 40)
                ->where('referenceMetaByLevel.SD.jp_minutes', 35)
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

    public function test_subject_materials_can_be_saved_and_generated_from_government_regulation_or_ai(): void
    {
        $user = User::factory()->create(['role' => 'guru']);
        $unitName = 'SMP IT TQ Ulil Albab';
        $smpUnit = SchoolUnit::create(['name' => $unitName]);
        $smpLevel = SchoolLevel::create(['name' => 'SMP', 'order' => 1]);
        $smpUnit->levels()->attach($smpLevel->id);

        $mtk = Subject::create([
            'unit' => $unitName,
            'name' => 'Matematika',
            'category' => 'Wajib',
            'jp_per_week' => 5,
            'minutes_per_jp' => 40,
            'order' => 1,
            'is_active' => true,
        ]);

        // 1. Halaman Atur Mapel mengirim opsi tingkat unit SMP (7, 8, 9)
        $this->actingAs($user)
            ->get('/pembelajaran/mapel')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pembelajaran/Subjects')
                ->where("gradeOptionsByUnit.{$unitName}", ['7', '8', '9'])
            );

        // 2. Generate materi Kelas 7 berdasarkan peraturan pemerintah (built-in katalog Kurikulum Merdeka)
        $this->actingAs($user)
            ->postJson("/pembelajaran/mapel/{$mtk->id}/materials/generate", [
                'grade_level' => '7',
                'mode' => 'replace',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('source', 'government_ref');

        $this->assertGreaterThanOrEqual(5, SubjectMaterial::where('subject_id', $mtk->id)->where('grade_level', '7')->count());

        // 3. Simpan edit manual materi Kelas 8
        $this->actingAs($user)
            ->postJson("/pembelajaran/mapel/{$mtk->id}/materials/save", [
                'grade_level' => '8',
                'items' => [
                    [
                        'chapter_number' => 1,
                        'topic' => 'Bilangan Berpangkat',
                        'subtopics' => "- Eksponen positif & negatif\n- Bentuk akar",
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('subject_materials', [
            'subject_id' => $mtk->id,
            'grade_level' => '8',
            'chapter_number' => 1,
            'topic' => 'Bilangan Berpangkat',
        ]);

        // 4. Generate via AI (prefer_ai = true) menggunakan fake AI response
        $setting = RppAiSetting::create([
            'is_enabled' => true,
            'provider' => 'groq',
            'model' => 'llama-3.3-70b-versatile',
        ]);
        $setting->setPlainApiKey('gsk-fake-test-key');
        $setting->save();

        Http::fake([
            'api.groq.com/*' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => json_encode([
                                'materials' => [
                                    [
                                        'chapter_number' => 1,
                                        'topic' => 'SPLDV Kontekstual',
                                        'subtopics' => "- Metode Grafik\n- Metode Eliminasi",
                                    ],
                                ],
                            ]),
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->postJson("/pembelajaran/mapel/{$mtk->id}/materials/generate", [
                'grade_level' => '9',
                'mode' => 'replace',
                'prefer_ai' => true,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('source', 'ai_government_ref');

        $this->assertDatabaseHas('subject_materials', [
            'subject_id' => $mtk->id,
            'grade_level' => '9',
            'topic' => 'SPLDV Kontekstual',
        ]);
    }

    public function test_pembelajaran_perangkat_exposes_unit_subjects_and_subject_materials(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        SchoolUnit::create(['name' => 'SMP IT TQ Ulil Albab']);

        $subject = Subject::create([
            'unit' => 'SMP IT TQ Ulil Albab',
            'name' => 'Matematika',
            'category' => 'Umum',
            'jp_per_week' => 5,
            'minutes_per_jp' => 40,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        SubjectMaterial::create([
            'subject_id' => $subject->id,
            'grade_level' => '7',
            'chapter_number' => 1,
            'topic' => 'Bilangan Bulat',
            'subtopics' => "- Operasi hitung bilangan bulat\n- Garis bilangan",
            'source' => 'manual',
        ]);

        $this->actingAs($user)
            ->get('/pembelajaran/perangkat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pembelajaran/Index')
                ->where('subjectsByUnit.SMP IT TQ Ulil Albab.0.name', 'Matematika')
                ->where('subjectsByUnit.SMP IT TQ Ulil Albab.0.minutes_per_jp', 40)
                ->where("subjectMaterialsBySubject.{$subject->id}.0.topic", 'Bilangan Bulat')
                ->where("subjectMaterialsBySubject.{$subject->id}.0.subtopics", "- Operasi hitung bilangan bulat\n- Garis bilangan")
                ->where("subjectMaterialsBySubject.{$subject->id}.0.subtopic_list", [
                    'Operasi hitung bilangan bulat',
                    'Garis bilangan',
                ])
            );
    }
}

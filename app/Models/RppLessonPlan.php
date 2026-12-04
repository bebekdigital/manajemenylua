<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RppLessonPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'academic_year_id',
        'user_id',
        'classroom_id',
        'unit',
        'jenjang',
        'kelas',
        'fase',
        'mapel',
        'topik_materi',
        'alokasi_waktu',
        'model_pembelajaran',
        'guru_name',
        'capaian_pembelajaran',
        'tujuan_pembelajaran',
        'profil_pelajar',
        'sarana_prasarana',
        'pemahaman_bermakna',
        'pertanyaan_pemantik',
        'kegiatan_pendahuluan',
        'kegiatan_inti',
        'kegiatan_penutup',
        'asesmen',
        'lkpd_ringkas',
        'refleksi_guru',
        'generated_by_ai',
        'ai_provider',
        'ai_model',
    ];

    protected function casts(): array
    {
        return [
            'generated_by_ai' => 'boolean',
        ];
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }
}

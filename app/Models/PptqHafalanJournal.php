<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PptqHafalanJournal extends Model
{
    use HasFactory;

    protected $fillable = [
        'academic_year_id',
        'student_id',
        'classroom_id',
        'tanggal',
        'sesi',
        'jenis',
        'surah_mulai',
        'ayat_mulai',
        'surah_selesai',
        'ayat_selesai',
        'juz',
        'jumlah_baris',
        'jumlah_halaman',
        'predikat',
        'hadir',
        'musyrif_name',
        'catatan',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'ayat_mulai' => 'integer',
            'ayat_selesai' => 'integer',
            'juz' => 'integer',
            'jumlah_baris' => 'integer',
            'jumlah_halaman' => 'float',
            'hadir' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}

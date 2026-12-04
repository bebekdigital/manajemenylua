<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KbmJournal extends Model
{
    use HasFactory;

    protected $fillable = [
        'academic_year_id',
        'classroom_id',
        'employee_id',
        'guru_name',
        'tanggal',
        'jam_ke',
        'jam_mulai',
        'jam_selesai',
        'durasi_jp',
        'mapel',
        'materi',
        'jumlah_hadir',
        'jumlah_total',
        'catatan',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'jam_mulai' => 'integer',
            'jam_selesai' => 'integer',
            'durasi_jp' => 'integer',
            'jumlah_hadir' => 'integer',
            'jumlah_total' => 'integer',
        ];
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}

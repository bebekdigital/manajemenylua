<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentCompetition extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    public const KATEGORI_OPTIONS = [
        'Akademik',
        'Tahfidz dan Agama',
        'Seni',
        'Olahraga',
    ];

    /**
     * @var list<string>
     */
    public const TINGKAT_OPTIONS = [
        'Sekolah',
        'Kecamatan',
        'Kabupaten/Kota',
        'Karesidenan',
        'Provinsi',
        'Nasional',
        'Internasional',
    ];

    protected $fillable = [
        'academic_year_id',
        'unit',
        'nama_lomba',
        'mata_lomba',
        'penyelenggara',
        'pembina_id',
        'tanggal_mulai',
        'tanggal_selesai',
        'is_berjenjang',
        'tingkat',
        'kategori',
        'lokasi',
        'catatan',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'pembina_id' => 'integer',
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'is_berjenjang' => 'boolean',
        ];
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function pembina(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'pembina_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(StudentCompetitionParticipant::class, 'competition_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

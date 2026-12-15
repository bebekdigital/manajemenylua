<?php

namespace App\Models;

use App\Services\StudentStatusService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Cache;

class Student extends Model
{
    use HasFactory;

    public const CACHE_VERSION_KEY = 'students_data_cache_version';

    public static function cacheVersion(): int
    {
        return (int) Cache::get(self::CACHE_VERSION_KEY, 1);
    }

    public static function bumpCacheVersion(): void
    {
        Cache::put(self::CACHE_VERSION_KEY, self::cacheVersion() + 1, now()->addDay());
        Cache::forget('dashboard_student_stats');
    }

    protected $fillable = [
        'nisn',
        'nama',
        'nipd',
        'nik',
        'no_kk',
        'jenjang',
        'unit',
        'program',
        'unit_pesantren',
        'angkatan',
        'jk',
        'tempat_lahir',
        'tanggal_lahir',
        'agama',
        'no_wa',
        'no_wa_2',
        'email',
        'sekolah_asal',
        'npsn',
        'status_keluarga',
        'anak_ke',
        'diterima_di_jenjang',
        'tanggal_diterima',
        'info_psb',
        'status_registrasi',
        'status_keaktifan',
        'keterangan_tidak_aktif',
        'tanggal_tidak_aktif',
        'tanggal_lulus',
        'jalan',
        'rt',
        'rw',
        'dusun',
        'desa',
        'kecamatan',
        'kabupaten',
        'provinsi',
        'jenis_tinggal',
        'alat_transportasi',
        'status_kip',
        'no_kip',
        'nama_di_kip',
        'status_pip',
        'pip_keterangan',
        'desil',
        'kebutuhan_khusus',
        'jarak_rumah',
        'foto',
        'ayah_nama',
        'ayah_tahun_lahir',
        'ayah_pendidikan',
        'ayah_pekerjaan',
        'ayah_penghasilan',
        'ayah_nik',
        'ayah_status',
        'ibu_nama',
        'ibu_tahun_lahir',
        'ibu_pendidikan',
        'ibu_pekerjaan',
        'ibu_penghasilan',
        'ibu_nik',
        'ibu_status',
        'wali_nama',
        'wali_tahun_lahir',
        'wali_pendidikan',
        'wali_pekerjaan',
        'wali_penghasilan',
        'wali_nik',
        'wali_hubungan',
        'has_bisnis',
        'jenis_bisnis',
    ];

    /**
     * Get the publicly accessible URL for the student's photo.
     */
    public function getPhotoUrlAttribute(): ?string
    {
        if (! isset($this->attributes['foto']) || ! $this->attributes['foto']) {
            return null;
        }

        // Ekstrak nama file dari path (karena $this->foto berisi 'student-photos/filename.ext')
        $filename = basename($this->attributes['foto']);

        return route('students.photo', ['filename' => $filename]);
    }

    protected function casts(): array
    {
        return [
            'tanggal_lahir' => 'date',
            'tanggal_diterima' => 'date',
            'tanggal_tidak_aktif' => 'date',
            'tanggal_lulus' => 'date',
            'anak_ke' => 'integer',
            'desil' => 'integer',
            'status_pip' => 'boolean',
            'status_kip' => 'boolean',
        ];
    }

    /**
     * Get the TTL (Tempat, Tanggal Lahir) formatted string.
     */
    public function getTtlAttribute(): string
    {
        if (! $this->tempat_lahir && ! $this->tanggal_lahir) {
            return '-';
        }

        $tanggal = $this->tanggal_lahir
            ? $this->tanggal_lahir->translatedFormat('d F Y')
            : '';

        return trim("{$this->tempat_lahir}, {$tanggal}", ', ');
    }

    public function siblings(): HasMany
    {
        return $this->hasMany(StudentSibling::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class);
    }

    /**
     * All academic records across all Tahun Ajaran.
     */
    public function academicRecords(): HasMany
    {
        return $this->hasMany(StudentAcademicRecord::class);
    }

    /**
     * Academic record for the currently active Tahun Ajaran.
     */
    public function currentRecord(): HasOne
    {
        $activeYear = AcademicYear::current();

        return $this->hasOne(StudentAcademicRecord::class)
            ->where('academic_year_id', $activeYear?->id);
    }

    /**
     * All classrooms assigned to this student across formal and pesantren units.
     */
    public function classrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class, 'classroom_student')
            ->withPivot('academic_year_id')
            ->withTimestamps();
    }

    /**
     * Otomatis sinkronkan status keaktifan semester pada student_academic_records
     * jika data pokok status keaktifan master siswa berubah.
     */
    protected static function booted(): void
    {
        static::saved(function (Student $student) {
            self::bumpCacheVersion();
            if ($student->wasChanged(['status_keaktifan', 'keterangan_tidak_aktif', 'tanggal_tidak_aktif', 'tanggal_lulus'])) {
                StudentStatusService::syncForStudent($student);
            }
        });

        static::deleted(fn () => self::bumpCacheVersion());
    }
}

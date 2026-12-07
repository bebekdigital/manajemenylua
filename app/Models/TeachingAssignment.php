<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeachingAssignment extends Model
{
    use HasFactory;

    protected $fillable = [
        'academic_year_id',
        'unit',
        'classroom_id',
        'employee_id',
        'subject_id',
        'subject_name',
        'jp',
        'no_sk',
        'tanggal_sk',
        'tmt',
        'tst',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jp' => 'integer',
            'tanggal_sk' => 'date',
            'tmt' => 'date',
            'tst' => 'date',
        ];
    }

    /**
     * @return BelongsTo<AcademicYear, $this>
     */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /**
     * @return BelongsTo<Classroom, $this>
     */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * Tentukan batas rentang tanggal mulai (start) dan selesai (end) untuk suatu TA & Semester.
     *
     * @return array{start: string, end: string}
     */
    public static function resolveAcademicYearBounds(AcademicYear $academicYear): array
    {
        $start = $academicYear->start_date?->format('Y-m-d');
        $end = $academicYear->end_date?->format('Y-m-d');

        if ($start && $end) {
            return [
                'start' => $start <= $end ? $start : $end,
                'end' => $end >= $start ? $end : $start,
            ];
        }

        $startYear = (int) now()->year;
        $endYear = $startYear + 1;
        if (preg_match('/(\d{4})\s*[\/\-]\s*(\d{4})/', (string) $academicYear->name, $matches)) {
            $startYear = (int) $matches[1];
            $endYear = (int) $matches[2];
        }

        $isGenap = strcasecmp(trim((string) $academicYear->semester), 'Genap') === 0;

        if ($isGenap) {
            return [
                'start' => $start ?: sprintf('%04d-01-01', $endYear),
                'end' => $end ?: sprintf('%04d-06-30', $endYear),
            ];
        }

        return [
            'start' => $start ?: sprintf('%04d-07-01', $startYear),
            'end' => $end ?: sprintf('%04d-12-31', $startYear),
        ];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Classroom extends Model
{
    use HasFactory;

    protected $fillable = [
        'academic_year_id',
        'unit',
        'jenjang',
        'grade',
        'name',
        'capacity',
        'homeroom_teacher_id',
    ];

    protected function casts(): array
    {
        return [
            'grade' => 'integer',
            'capacity' => 'integer',
            'homeroom_teacher_id' => 'integer',
        ];
    }

    /**
     * Get full display name, e.g. "SMPIT - Kelas 7A".
     */
    public function getFullNameAttribute(): string
    {
        return "{$this->unit} - Kelas {$this->name}";
    }

    public function isPesantrenUnit(): bool
    {
        $upper = strtoupper(trim((string) $this->unit));

        return str_contains($upper, 'PPTQ')
            || str_contains($upper, 'PESANTREN')
            || str_contains($upper, 'PONDOK');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function homeroomTeacher(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'homeroom_teacher_id');
    }

    public function studentRecords(): HasMany
    {
        return $this->hasMany(StudentAcademicRecord::class);
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'classroom_student')
            ->withPivot('academic_year_id')
            ->withTimestamps();
    }
}

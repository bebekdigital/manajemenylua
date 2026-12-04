<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentCompetitionParticipant extends Model
{
    use HasFactory;

    protected $fillable = [
        'competition_id',
        'student_id',
        'cabang_lomba',
        'is_winner',
        'peringkat',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'is_winner' => 'boolean',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(StudentCompetition::class, 'competition_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}

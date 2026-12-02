<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeePosition extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id',
        'unit_kerja',
        'jabatan',
        'jenis_kepegawaian',
        'no_sk',
        'tmt_jabatan',
        'tst_jabatan',
    ];

    protected function casts(): array
    {
        return [
            'tmt_jabatan' => 'date',
            'tst_jabatan' => 'date',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function isCurrentlyActive(?Carbon $referenceDate = null): bool
    {
        $today = ($referenceDate ?? now())->copy()->startOfDay();

        if ($this->tmt_jabatan && $this->tmt_jabatan->copy()->startOfDay()->gt($today)) {
            return false;
        }

        return empty($this->tst_jabatan) || $this->tst_jabatan->copy()->startOfDay()->gte($today);
    }
}

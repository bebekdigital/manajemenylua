<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'category',
        'title',
        'file_path',
        'file_name',
        'file_size',
        'mime_type',
    ];

    protected $appends = [
        'formatted_file_size',
        'preview_url',
        'download_url',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function getFormattedFileSizeAttribute(): string
    {
        $bytes = $this->file_size ?? 0;
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }

    public function getPreviewUrlAttribute(): string
    {
        $version = $this->updated_at ? $this->updated_at->timestamp : time();

        return route('students.documents.preview', [
            'id' => $this->student_id,
            'documentId' => $this->id,
        ]).'?v='.$version;
    }

    public function getDownloadUrlAttribute(): string
    {
        $version = $this->updated_at ? $this->updated_at->timestamp : time();

        return route('students.documents.download', [
            'id' => $this->student_id,
            'documentId' => $this->id,
        ]).'?v='.$version;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RppAiUsageLog extends Model
{
    protected $fillable = [
        'user_id',
        'usage_date',
        'count',
        'last_provider',
    ];

    protected function casts(): array
    {
        return [
            'count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

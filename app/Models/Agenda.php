<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Agenda extends Model
{
    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'title',
        'category',
        'start_date',
        'end_date',
        'is_full_day',
        'time_start',
        'time_end',
        'time_label',
        'location',
        'organizer',
        'attendees',
        'description',
        'created_by',
        'reminded_30m_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'is_full_day' => 'boolean',
            'reminded_30m_at' => 'datetime',
        ];
    }
}

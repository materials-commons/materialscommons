<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectSummary extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'sources' => 'array',
        'generated_at' => 'datetime',
        'stage_started_at' => 'datetime',
        'progress_at' => 'datetime',
        'progress_bytes' => 'integer',
    ];
}
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlumniAchievement extends Model
{
    protected $fillable = [
        'student_id',
        'title',
        'description',
        'achieved_on',
        'is_public',
    ];

    protected $casts = [
        'achieved_on' => 'date',
        'is_public' => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}

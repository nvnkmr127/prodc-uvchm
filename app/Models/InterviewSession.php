<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InterviewSession extends Model
{
    protected $fillable = [
        'student_id', 'role', 'minutes', 'lesson_ids', 'status',
        'scores', 'summary', 'model', 'tokens_used', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'lesson_ids' => 'array',
            'scores' => 'array',
            'minutes' => 'integer',
            'tokens_used' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function turns(): HasMany
    {
        return $this->hasMany(InterviewTurn::class)->orderBy('position');
    }
}

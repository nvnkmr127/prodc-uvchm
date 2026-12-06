<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class QuizAttempt extends Model
{
    protected $fillable = [
        'owner_type', 'owner_id', 'lesson_ids', 'score', 'max_score', 'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'lesson_ids' => 'array',
            'score' => 'integer',
            'max_score' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function answers(): HasMany
    {
        return $this->hasMany(QuizAttemptAnswer::class);
    }
}

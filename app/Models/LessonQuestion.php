<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LessonQuestion extends Model
{
    protected $fillable = [
        'lesson_id', 'type', 'question', 'options', 'answer', 'explanation',
        'difficulty', 'topic_tags', 'status', 'generated_by', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'topic_tags' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(LearningLesson::class, 'lesson_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LessonTranscript extends Model
{
    public const SOURCES = ['whisper', 'pdf_text', 'manual', 'ai_translation'];

    protected $fillable = [
        'lesson_id', 'language', 'segments', 'source', 'text', 'word_count', 'uploaded_by',
    ];

    // Paid-content text: never serialise it into an API response by accident.
    protected $hidden = ['text', 'segments'];

    protected $casts = [
        'segments' => 'array',
        'word_count' => 'integer',
    ];

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(LearningLesson::class, 'lesson_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InterviewTurn extends Model
{
    protected $fillable = [
        'interview_session_id', 'position', 'question', 'question_id', 'answer', 'feedback', 'score',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'score' => 'integer',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(InterviewSession::class, 'interview_session_id');
    }
}

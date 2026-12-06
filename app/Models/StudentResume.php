<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property array<string, mixed>|null $profile
 * @property Carbon|null $ai_generated_at
 */
class StudentResume extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'profile',
        'ai_summary',
        'ai_generated_at',
        'template_no',
        'r2_key',
    ];

    protected function casts(): array
    {
        return [
            'profile' => 'array',
            'ai_generated_at' => 'datetime',
            'template_no' => 'integer',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}

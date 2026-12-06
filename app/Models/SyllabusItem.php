<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $completed_at
 */
class SyllabusItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id',
        'course_term_id',
        'subject_id',
        'unit_number',
        'title',
        'description',
        'hours',
        'is_practical',
        'is_completed',
        'completed_at',
        'completed_by',
    ];

    protected function casts(): array
    {
        return [
            'unit_number' => 'integer',
            'hours' => 'integer',
            'is_practical' => 'boolean',
            'is_completed' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(CourseTerm::class, 'course_term_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}

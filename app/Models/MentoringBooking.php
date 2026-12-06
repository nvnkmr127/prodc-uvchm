<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $reminded_at
 */
class MentoringBooking extends Model
{
    use HasFactory;

    protected $fillable = [
        'slot_id',
        'student_id',
        'status',
        'topic',
        'reminded_at',
    ];

    protected function casts(): array
    {
        return [
            'reminded_at' => 'datetime',
        ];
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(MentoringSlot::class, 'slot_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(MentoringFeedback::class, 'booking_id');
    }
}

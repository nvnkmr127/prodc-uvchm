<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $log_date
 * @property Carbon|null $approved_at
 */
class OjtLogbook extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'hotel',
        'department',
        'log_date',
        'activities',
        'supervisor_photo_r2_key',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'log_date' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

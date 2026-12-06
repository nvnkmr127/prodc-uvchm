<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $started_at
 */
class CallLog extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'device_id',
        'phone_hash',
        'phone_last4',
        'external_ref',
        'direction',
        'started_at',
        'duration_seconds',
        'sim_label',
        'follow_up_id',
        'deleted_reason',
        'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'duration_seconds' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function followUp(): BelongsTo
    {
        return $this->belongsTo(FollowUp::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(CallLogLink::class);
    }

    public function recording(): HasOne
    {
        return $this->hasOne(CallRecording::class);
    }
}

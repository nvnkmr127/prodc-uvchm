<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyUpdate extends Model
{
    protected $fillable = [
        'batch_id',
        'subject_id',
        'faculty_id',
        'title',
        'body',
        'attachments',
        'published_at',
    ];

    protected $casts = [
        'attachments' => 'array',
        'published_at' => 'datetime',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(User::class, 'faculty_id');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(DailyUpdateRead::class);
    }
}

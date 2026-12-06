<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LearningLesson extends Model
{
    use HasFactory;

    protected $fillable = [
        'module_id',
        'title',
        'type',
        'position',
        'r2_prefix',
        'duration_seconds',
        'is_free_preview',
        'encryption_key',
        'encryption_iv',
        'packaging_status',
    ];

    protected $hidden = [
        'encryption_key',
        'encryption_iv',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'duration_seconds' => 'integer',
            'is_free_preview' => 'boolean',
            'encryption_key' => 'encrypted',
        ];
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(LearningModule::class, 'module_id');
    }

    public function progress(): HasMany
    {
        return $this->hasMany(LearningProgress::class, 'lesson_id');
    }
}

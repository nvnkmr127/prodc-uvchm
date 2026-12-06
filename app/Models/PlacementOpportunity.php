<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $deadline
 * @property array<string, mixed>|null $eligibility
 */
class PlacementOpportunity extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'employer',
        'country',
        'type',
        'description',
        'eligibility',
        'deadline',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'eligibility' => 'array',
            'deadline' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(PlacementApplication::class, 'opportunity_id');
    }
}

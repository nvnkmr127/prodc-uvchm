<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DeviceToken extends Model
{
    protected $fillable = [
        'tokenable_type',
        'tokenable_id',
        'device_id',
        'device_name',
        'fcm_token',
        'platform',
        'app_version',
        'token_id',
        'app',
        'notifications_enabled',
        'last_seen_at',
        'revoked_at',
    ];

    protected $casts = [
        'notifications_enabled' => 'boolean',
        'last_seen_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function tokenable(): MorphTo
    {
        return $this->morphTo();
    }
}

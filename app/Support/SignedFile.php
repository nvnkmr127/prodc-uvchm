<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class SignedFile
{
    public static function url(string $key, int $seconds = 60): string
    {
        return Storage::disk('r2')->temporaryUrl($key, now()->addSeconds($seconds));
    }
}

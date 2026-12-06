<?php

namespace App\Console\Commands;

use App\Services\Calls\CallRecordingService;
use Illuminate\Console\Command;

class PurgeExpiredCallRecordings extends Command
{
    protected $signature = 'calls:purge-recordings';

    protected $description = 'Delete call recordings older than their 6-month retention window';

    public function handle(CallRecordingService $recordings): int
    {
        $deleted = $recordings->purgeExpired();
        $this->info("Expired call recordings deleted: {$deleted}");

        return self::SUCCESS;
    }
}

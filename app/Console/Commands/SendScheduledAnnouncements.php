<?php

namespace App\Console\Commands;

use App\Services\AnnouncementService;
use Illuminate\Console\Command;

class SendScheduledAnnouncements extends Command
{
    protected $signature = 'announcements:send-due';

    protected $description = 'Dispatch scheduled announcements whose send_at timestamp has passed';

    public function handle(AnnouncementService $service): int
    {
        $count = $service->dispatchDue();
        $this->info("Dispatched {$count} due announcement(s).");

        return self::SUCCESS;
    }
}

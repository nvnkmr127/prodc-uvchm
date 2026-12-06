<?php

namespace App\Console\Commands;

use App\Services\MentoringService;
use Illuminate\Console\Command;

class SendMentoringReminders extends Command
{
    protected $signature = 'mentoring:send-reminders';

    protected $description = 'Send push reminders 1 hour before confirmed mentoring sessions';

    public function handle(MentoringService $mentoring): int
    {
        $sent = $mentoring->sendUpcomingReminders();
        $this->info("Mentoring reminders sent: {$sent}");

        return self::SUCCESS;
    }
}

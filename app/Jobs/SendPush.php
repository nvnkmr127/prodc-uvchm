<?php

namespace App\Jobs;

use App\Models\Attendance\NotificationLog;
use App\Models\Attendance\ParentContact;
use App\Models\DeviceToken;
use App\Models\Student;
use App\Services\Push\FcmSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendPush implements ShouldQueue, ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    /**
     * @param  array<string, scalar|null>  $data
     */
    public function __construct(
        public string $notifiableType,
        public int $notifiableId,
        public string $title,
        public string $body,
        public array $data,
        public string $channel = 'account',
        public string $priority = 'normal',
        public int $badge = 0,
        public ?string $collapseTag = null,
    ) {}

    public function handle(FcmSender $fcmSender): void
    {
        $tokens = DeviceToken::query()
            ->where('tokenable_type', $this->notifiableType)
            ->where('tokenable_id', $this->notifiableId)
            ->whereNotNull('fcm_token')
            ->whereNull('revoked_at')
            ->get();

        if ($tokens->isEmpty()) {
            return;
        }

        $recipientType = match ($this->notifiableType) {
            Student::class => 'student',
            ParentContact::class => 'parent',
            default => 'faculty',
        };

        foreach ($tokens as $deviceToken) {
            $result = $fcmSender->send(
                (string) $deviceToken->fcm_token,
                $this->title,
                $this->body,
                $this->data,
                $this->channel,
                $this->priority,
                $this->badge,
                $this->collapseTag,
            );

            if ($result['unregistered']) {
                $deviceToken->delete();
            }

            NotificationLog::create([
                'notification_type' => 'custom',
                'category' => 'system',
                'priority' => $this->priority === 'high' ? 'high' : 'normal',
                'channel' => 'push',
                'recipient_type' => $recipientType,
                'recipient_id' => (string) $this->notifiableId,
                'student_id' => $this->notifiableType === Student::class ? $this->notifiableId : null,
                'parent_contact_id' => $this->notifiableType === ParentContact::class ? $this->notifiableId : null,
                'subject' => $this->title,
                'message' => $this->body,
                'delivery_status' => $result['success'] ? 'sent' : 'failed',
                'error_message' => $result['error'],
                'sent_at' => $result['success'] ? now() : null,
            ]);
        }
    }
}

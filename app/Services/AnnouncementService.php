<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\Attendance\NotificationLog;
use App\Models\DeviceToken;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class AnnouncementService
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {}

    /**
     * @param  array{
     *     title: string,
     *     body: string,
     *     audience: array{batches?: array<int, int>, courses?: array<int, int>, roles?: array<int, string>, all?: bool},
     *     channel?: string,
     *     send_at?: string|null
     * }  $data
     */
    public function createAndMaybeDispatch(User $creator, array $data): Announcement
    {
        $sendAt = isset($data['send_at']) && $data['send_at'] !== ''
            ? Carbon::parse((string) $data['send_at'], 'Asia/Kolkata')->utc()
            : null;

        $announcement = Announcement::create([
            'created_by' => $creator->id,
            'title' => (string) $data['title'],
            'body' => (string) $data['body'],
            'audience' => $data['audience'],
            'channel' => (string) ($data['channel'] ?? 'announcements'),
            'send_at' => $sendAt,
        ]);

        if ($sendAt === null || $sendAt->lte(now())) {
            $this->dispatchAnnouncement($announcement);
            $announcement->refresh();
        }

        return $announcement;
    }

    public function dispatchAnnouncement(Announcement $announcement): int
    {
        if ($announcement->sent_at !== null) {
            return (int) $announcement->recipients_count;
        }

        $recipients = $this->resolveRecipients($announcement->audience ?? []);
        if ($recipients !== []) {
            $this->notificationService->notify(
                $recipients,
                'announcement',
                $announcement->title,
                $announcement->body,
                [
                    'target' => 'announcement',
                    'announcement_id' => $announcement->id,
                ],
                $announcement->channel ?: 'announcements',
                $announcement->channel ?: 'announcements',
            );
        }

        $count = count($recipients);
        $announcement->update([
            'sent_at' => now(),
            'recipients_count' => $count,
        ]);

        return $count;
    }

    public function dispatchDue(): int
    {
        $due = Announcement::query()
            ->whereNull('sent_at')
            ->whereNotNull('send_at')
            ->where('send_at', '<=', now())
            ->orderBy('send_at')
            ->get();

        foreach ($due as $announcement) {
            $this->dispatchAnnouncement($announcement);
        }

        return $due->count();
    }

    /**
     * @return array{sent: int, delivered: int, failed: int, notifications_off_devices: int, active_devices: int}
     */
    public function pushStats(): array
    {
        $base = NotificationLog::query()->where('channel', 'push');

        return [
            'sent' => (clone $base)->where('delivery_status', 'sent')->count(),
            'delivered' => (clone $base)->where('delivery_status', 'delivered')->count(),
            'failed' => (clone $base)->where('delivery_status', 'failed')->count(),
            'notifications_off_devices' => DeviceToken::query()
                ->whereNull('revoked_at')
                ->where('notifications_enabled', false)
                ->count(),
            'active_devices' => DeviceToken::query()
                ->whereNull('revoked_at')
                ->where('notifications_enabled', true)
                ->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $audience
     * @return list<Model>
     */
    private function resolveRecipients(array $audience): array
    {
        /** @var array<string, Model> $unique */
        $unique = [];

        $add = static function (iterable $models) use (&$unique): void {
            foreach ($models as $model) {
                if (! $model instanceof Model) {
                    continue;
                }
                $unique[$model->getMorphClass().':'.$model->getKey()] = $model;
            }
        };

        $sendAll = (bool) ($audience['all'] ?? false);
        if ($sendAll) {
            $add(Student::query()->where('status', '!=', 'dropout')->get());
            $add(User::query()->get());

            return array_values($unique);
        }

        $batches = array_values(array_filter(array_map('intval', (array) ($audience['batches'] ?? []))));
        if ($batches !== []) {
            $add(Student::query()->whereIn('batch_id', $batches)->where('status', '!=', 'dropout')->get());
        }

        $courses = array_values(array_filter(array_map('intval', (array) ($audience['courses'] ?? []))));
        if ($courses !== []) {
            $add(Student::query()->whereIn('course_id', $courses)->where('status', '!=', 'dropout')->get());
        }

        $roles = array_values(array_filter(array_map('strval', (array) ($audience['roles'] ?? []))));
        if ($roles !== []) {
            $add(User::role($roles)->get());
        }

        return array_values($unique);
    }
}

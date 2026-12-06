<?php

namespace App\Services;

use App\Events\RealTimeNotification;
use App\Jobs\SendPush;
use App\Models\NotificationPreference;
use App\Models\Setting;
use App\Models\SystemNotification;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class NotificationService
{
    protected $defaultSounds = [
        'success' => '/sounds/success.mp3',
        'error' => '/sounds/error.mp3',
        'warning' => '/sounds/warning.mp3',
        'info' => '/sounds/notification.mp3',
        'urgent' => '/sounds/urgent-alert.mp3',
        'payment' => '/sounds/payment-success.mp3',
    ];

    /**
     * Send a notification
     */
    public function send(array $data)
    {
        try {
            // Validate and clean data
            $cleanData = $this->validateData($data);

            // Create notification record
            $notification = SystemNotification::create($cleanData);

            // Broadcast notification if enabled
            if (config('app.broadcasting_enabled', false)) {
                $users = isset($data['users']) ? $data['users'] : [];
                $roles = isset($data['roles']) ? $data['roles'] : [];
                event(new RealTimeNotification($notification, $users, $roles));
            }

            Log::info('Notification sent successfully', [
                'notification_id' => $notification->id,
                'title' => $notification->title,
                'category' => $notification->category,
            ]);

            return $notification;

        } catch (\Exception $e) {
            Log::error('Failed to send notification', [
                'error' => $e->getMessage(),
                'data' => $data,
            ]);
            throw $e;
        }
    }

    /**
     * ✅ FIXED: Send academic notification compatible with older PHP
     */
    public function sendAcademicNotification($type, $data)
    {
        // ✅ FIX: Extract values safely before using in strings
        $studentName = isset($data['student_name']) ? $data['student_name'] : 'Unknown Student';
        $studentId = isset($data['student_id']) ? $data['student_id'] : 1;
        $courseName = isset($data['course_name']) ? $data['course_name'] : 'Unknown Course';
        $attendancePercentage = isset($data['attendance_percentage']) ? $data['attendance_percentage'] : '0';
        $batchName = isset($data['batch_name']) ? $data['batch_name'] : 'Unknown Batch';

        $configs = [
            'new_admission' => [
                'title' => 'New Admission',
                'message' => "New student admission: {$studentName} in {$courseName}",
                'type' => 'info',
                'priority' => 'normal',
                'play_sound' => false,
                'action_url' => $this->generateUrl('students.show', $studentId),
                'action_text' => 'View Student',
                'roles' => ['super-admin', 'college-admin'],
            ],
            'low_attendance' => [
                'title' => 'Low Attendance Alert',
                'message' => "{$studentName} has {$attendancePercentage}% attendance",
                'type' => 'warning',
                'priority' => 'high',
                'play_sound' => true,
                'requires_action' => true,
                'action_url' => $this->generateUrl('students.show', $studentId),
                'action_text' => 'View Student',
                'roles' => ['super-admin', 'college-admin', 'staff'],
            ],
            'batch_assigned' => [
                'title' => 'Student Batch Assignment',
                'message' => "Student {$studentName} has been assigned to batch {$batchName}",
                'type' => 'info',
                'priority' => 'normal',
                'play_sound' => false,
                'action_url' => $this->generateUrl('students.show', $studentId),
                'action_text' => 'View Student',
                'roles' => ['super-admin', 'college-admin'],
            ],
        ];

        // ✅ FIX: Use isset instead of null coalescing operator
        if (isset($configs[$type])) {
            $baseConfig = $configs[$type];
            $configType = isset($configs[$type]['type']) ? $configs[$type]['type'] : 'info';
        } else {
            $baseConfig = [
                'title' => 'Academic Notification',
                'message' => 'Academic update for '.$studentName,
                'type' => 'info',
                'priority' => 'normal',
                'play_sound' => false,
                'roles' => ['super-admin', 'college-admin'],
            ];
            $configType = 'info';
        }

        $config = array_merge($baseConfig, [
            'category' => 'academic',
            'data' => $data,
            'sound_file' => $this->getSoundFile($configType),
        ]);

        return $this->send($config);
    }

    /**
     * Send system alert
     */
    public function sendSystemAlert($message, $priority = 'normal', $data = [])
    {
        return $this->send([
            'title' => 'System Alert',
            'message' => $message,
            'type' => $priority === 'urgent' ? 'error' : 'warning',
            'category' => 'system',
            'priority' => $priority,
            'play_sound' => in_array($priority, ['urgent', 'high']),
            'sound_file' => $this->getSoundFile($priority === 'urgent' ? 'error' : 'warning'),
            'data' => $data,
            'roles' => ['super-admin'],
            'requires_action' => $priority === 'urgent',
        ]);
    }

    /**
     * Fixed method to handle attendance notifications safely
     */
    public function processAttendanceNotification($student, $attendanceData = [])
    {
        try {
            // Safely get attendance percentage with fallback
            $attendancePercentage = 0;

            if (isset($attendanceData['attendance_percentage'])) {
                $attendancePercentage = $attendanceData['attendance_percentage'];
            } elseif (isset($student->attendance_percentage)) {
                $attendancePercentage = $student->attendance_percentage;
            } else {
                $attendancePercentage = $this->calculateAttendancePercentage($student);
            }

            if (empty($attendancePercentage)) {
                $attendancePercentage = 0;
            }

            // Get threshold from settings
            $threshold = $this->getSetting('low_attendance_threshold', 75);

            // Only send notification if attendance is below threshold
            if ($attendancePercentage < $threshold) {
                $this->sendLowAttendanceNotification($student, $attendancePercentage, $threshold);
            }

            return true;

        } catch (\Exception $e) {
            $studentId = isset($student->id) ? $student->id : 'unknown';
            Log::error('Attendance notification failed', [
                'student_id' => $studentId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return false;
        }
    }

    /**
     * Safe setting getter
     */
    private function getSetting($key, $default = null)
    {
        try {
            if (function_exists('setting')) {
                return setting($key, $default);
            }

            if (class_exists(Setting::class)) {
                $setting = Setting::where('key', $key)->first();

                return $setting ? $setting->value : $default;
            }

            return $default;
        } catch (\Exception $e) {
            Log::warning('Failed to get setting', [
                'key' => $key,
                'error' => $e->getMessage(),
            ]);

            return $default;
        }
    }

    /**
     * Calculate attendance percentage for a student
     */
    private function calculateAttendancePercentage($student)
    {
        try {
            if (! $student) {
                return 0;
            }

            // Try different methods to get attendance data
            if (method_exists($student, 'attendances')) {
                $totalClasses = $student->attendances()->count();
                $presentClasses = $student->attendances()->where('status', 'present')->count();
            } elseif (method_exists($student, 'attendanceRecords')) {
                $totalClasses = $student->attendanceRecords()->count();
                $presentClasses = $student->attendanceRecords()->where('status', 'present')->count();
            } else {
                return 0;
            }

            if ($totalClasses === 0) {
                return 0;
            }

            return round(($presentClasses / $totalClasses) * 100, 2);

        } catch (\Exception $e) {
            $studentId = isset($student->id) ? $student->id : 'unknown';
            Log::warning('Failed to calculate attendance percentage', [
                'student_id' => $studentId,
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    /**
     * Validate notification data
     */
    protected function validateData(array $data)
    {
        return [
            'title' => strip_tags(isset($data['title']) ? $data['title'] : 'Notification'),
            'message' => strip_tags(isset($data['message']) ? $data['message'] : ''),
            'type' => $this->validateType(isset($data['type']) ? $data['type'] : 'info'),
            'category' => $this->validateCategory(isset($data['category']) ? $data['category'] : 'general'),
            'priority' => $this->validatePriority(isset($data['priority']) ? $data['priority'] : 'normal'),
            'data' => isset($data['data']) ? $data['data'] : null,
            'action_url' => isset($data['action_url']) ? $data['action_url'] : null,
            'action_text' => isset($data['action_text']) ? $data['action_text'] : null,
            'requires_action' => isset($data['requires_action']) ? $data['requires_action'] : false,
            'play_sound' => isset($data['play_sound']) ? $data['play_sound'] : false,
            'sound_file' => isset($data['sound_file']) ? $data['sound_file'] : $this->getSoundFile(isset($data['type']) ? $data['type'] : 'info'),
            'is_persistent' => isset($data['is_persistent']) ? $data['is_persistent'] : false,
            'expires_at' => isset($data['expires_at']) ? $data['expires_at'] : null,
            'sent_to_roles' => isset($data['roles']) ? $data['roles'] : [],
            'sent_to_users' => isset($data['users']) ? $data['users'] : [],
        ];
    }

    /**
     * Generate URL safely
     */
    protected function generateUrl($route, $parameter = null)
    {
        try {
            if ($parameter) {
                return route($route, $parameter);
            }

            return route($route);
        } catch (\Exception $e) {
            return '#';
        }
    }

    /**
     * Get sound file for notification type
     */
    protected function getSoundFile($type)
    {
        return isset($this->defaultSounds[$type]) ? $this->defaultSounds[$type] : $this->defaultSounds['info'];
    }

    /**
     * Send low attendance notification
     */
    private function sendLowAttendanceNotification($student, $attendancePercentage, $threshold)
    {
        try {
            $message = "Low attendance alert for {$student->name}. Current attendance: {$attendancePercentage}% (Required: {$threshold}%)";

            // Send the notification using the academic notification method
            $this->sendAcademicNotification('low_attendance', [
                'student_id' => $student->id,
                'student_name' => $student->name,
                'attendance_percentage' => $attendancePercentage,
                'threshold' => $threshold,
            ]);

            // Send email notification if enabled
            if ($this->getSetting('email_notifications', true)) {
                $this->sendEmailNotification($student, $message);
            }

            // Send SMS notification if enabled
            if ($this->getSetting('sms_notifications', false)) {
                $this->sendSMSNotification($student, $message);
            }

            return true;

        } catch (\Exception $e) {
            $studentId = isset($student->id) ? $student->id : 'unknown';
            Log::error('Failed to send low attendance notification', [
                'student_id' => $studentId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Validate notification type
     */
    private function validateType($type)
    {
        $validTypes = ['success', 'error', 'warning', 'info'];

        return in_array($type, $validTypes) ? $type : 'info';
    }

    /**
     * Validate notification category
     */
    private function validateCategory($category)
    {
        $validCategories = ['financial', 'academic', 'system', 'attendance', 'general'];

        return in_array($category, $validCategories) ? $category : 'general';
    }

    /**
     * Validate notification priority
     */
    private function validatePriority($priority)
    {
        $validPriorities = ['low', 'normal', 'high', 'urgent'];

        return in_array($priority, $validPriorities) ? $priority : 'normal';
    }

    /**
     * Send email notification
     */
    private function sendEmailNotification($student, $message)
    {
        try {
            // Add your email sending logic here
            // Example: Mail::to($student->email)->send(new AttendanceNotificationMail($student, $message));

            $email = isset($student->email) ? $student->email : 'No email';
            Log::info('Email notification sent', [
                'student_id' => $student->id,
                'email' => $email,
            ]);

        } catch (\Exception $e) {
            Log::error('Email notification failed', [
                'student_id' => $student->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Send SMS notification
     */
    private function sendSMSNotification($student, $message)
    {
        try {
            // Add your SMS sending logic here
            // Example: SMS::send($student->phone, $message);

            $phone = isset($student->student_mobile) ? $student->student_mobile : 'No phone';
            Log::info('SMS notification sent', [
                'student_id' => $student->id,
                'phone' => $phone,
            ]);

        } catch (\Exception $e) {
            Log::error('SMS notification failed', [
                'student_id' => $student->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Create an in-app inbox notification and queue a mobile push after commit.
     *
     * @param  iterable<int, Model>|Model  $recipients
     * @param  array<string, scalar|null>  $data
     */
    public function notify(
        iterable|Model $recipients,
        string $type,
        string $title,
        string $body,
        array $data = [],
        string $channel = 'account',
        ?string $category = null,
        bool $mobilePush = true,
    ): void {
        $recipientList = $recipients instanceof Model ? [$recipients] : $recipients;
        $category ??= $channel;

        foreach ($recipientList as $recipient) {
            if (! $recipient instanceof Model) {
                continue;
            }

            $notificationId = (string) Str::uuid();
            $payload = array_merge($data, [
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'channel' => $channel,
                'recipient_type' => $recipient->getMorphClass(),
                'recipient_id' => $recipient->getKey(),
            ]);

            DatabaseNotification::create([
                'id' => $notificationId,
                'type' => $type,
                'notifiable_type' => $recipient->getMorphClass(),
                'notifiable_id' => $recipient->getKey(),
                'data' => $payload,
                'read_at' => null,
            ]);

            if (! $mobilePush || ! $this->isPushEnabledFor($recipient, $category)) {
                continue;
            }

            $importance = (string) config("push.channels.{$channel}.importance", 'default');
            $priority = $importance === 'high' ? 'high' : 'normal';
            $unreadCount = DatabaseNotification::query()
                ->where('notifiable_type', $recipient->getMorphClass())
                ->where('notifiable_id', $recipient->getKey())
                ->whereNull('read_at')
                ->count();

            $pushData = array_merge($payload, ['notification_id' => $notificationId]);
            $job = SendPush::dispatch(
                $recipient->getMorphClass(),
                (int) $recipient->getKey(),
                $title,
                $body,
                $pushData,
                $channel,
                $priority,
                $unreadCount,
                $type,
            )->afterCommit();

            $delayUntil = $this->quietHoursReleaseTime($channel);
            if ($delayUntil !== null) {
                $job->delay($delayUntil);
            }
        }
    }

    private function isPushEnabledFor(Model $recipient, string $category): bool
    {
        $unmutable = config('push.unmutable_categories', []);
        if (in_array($category, $unmutable, true)) {
            return true;
        }

        $enabled = NotificationPreference::query()
            ->where('notifiable_type', $recipient->getMorphClass())
            ->where('notifiable_id', $recipient->getKey())
            ->where('notification_type', 'push')
            ->where('category', $category)
            ->value('enabled');

        return $enabled === null ? true : (bool) $enabled;
    }

    private function quietHoursReleaseTime(string $channel): ?Carbon
    {
        $exempt = config('push.quiet_hours.exempt_channels', ['urgent', 'alerts']);
        if (in_array($channel, $exempt, true)) {
            return null;
        }

        $tz = (string) config('push.quiet_hours.timezone', 'Asia/Kolkata');
        $now = now($tz);
        $hour = $now->hour;

        if ($hour >= 21) {
            return $now->copy()->addDay()->setTime(7, 0);
        }

        if ($hour < 7) {
            return $now->copy()->setTime(7, 0);
        }

        return null;
    }
}

/**
 * Helper function to get setting value safely.
 */
if (! function_exists('setting')) {
    function setting($key, $default = null)
    {
        try {
            if (class_exists(Setting::class)) {
                $setting = Setting::where('key', $key)->first();

                return $setting ? $setting->value : $default;
            }

            return $default;
        } catch (\Exception $e) {
            return $default;
        }
    }

}

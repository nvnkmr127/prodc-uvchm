<?php

namespace App\Services\Calls;

use App\Models\Attendance\ParentContact;
use App\Models\CallLog;
use App\Models\CallLogLink;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\User;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CallSyncService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    public static function phoneKey(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $digits = (string) preg_replace('/[^0-9]/', '', $raw);
        if (strlen($digits) < 6) {
            return null;
        }

        return strlen($digits) >= 8 ? substr($digits, -8) : $digits;
    }

    /**
     * @return array<int, string>
     */
    public function visibleMatchKeys(User $staff): array
    {
        return array_keys($this->callerDirectory($staff));
    }

    /**
     * @return array<string, string>
     */
    public function callerDirectory(User $staff): array
    {
        $directory = [];

        $students = Student::query()
            ->where('status', 'active')
            ->get(['id', 'name', 'student_mobile', 'father_mobile']);

        foreach ($students as $student) {
            foreach ([$student->student_mobile, $student->father_mobile] as $phone) {
                $key = self::phoneKey($phone);
                if ($key !== null && ! isset($directory[$key])) {
                    $directory[$key] = $student->name;
                }
            }
        }

        $parents = ParentContact::query()
            ->where('is_active', true)
            ->with('student:id,name')
            ->get();

        foreach ($parents as $parent) {
            $phone = $parent->primary_phone;
            $key = self::phoneKey($phone);
            if ($key !== null && ! isset($directory[$key])) {
                $studentName = $parent->student?->name;
                $directory[$key] = $studentName
                    ? "{$parent->contact_name} ({$studentName})"
                    : $parent->contact_name;
            }
        }

        $enquiries = Enquiry::query()
            ->where('status', '!=', 'Admitted')
            ->get(['id', 'student_name', 'phone_number']);

        foreach ($enquiries as $enquiry) {
            $key = self::phoneKey($enquiry->phone_number);
            if ($key !== null && ! isset($directory[$key])) {
                $directory[$key] = "Enquiry: {$enquiry->student_name}";
            }
        }

        return $directory;
    }

    /**
     * @param  array<int, array<string, mixed>>  $calls
     * @return array<string, mixed>
     */
    public function sync(User $staff, array $calls, ?string $deviceId = null): array
    {
        $received = count($calls);
        $matched = 0;
        $logged = 0;

        $students = Student::query()->get(['id', 'name', 'student_mobile', 'father_mobile', 'mentor_id']);
        $parents = ParentContact::query()->where('is_active', true)->get();
        $enquiries = Enquiry::query()->get(['id', 'student_name', 'phone_number', 'next_follow_up_date', 'created_at']);

        foreach ($calls as $item) {
            $number = (string) ($item['number'] ?? '');
            $key = self::phoneKey($number);
            if ($key === null) {
                continue;
            }

            $startedAt = Carbon::parse((string) $item['started_at'])->utc();
            $duration = (int) ($item['duration_sec'] ?? 0);
            $direction = (string) ($item['direction'] ?? 'outgoing');
            $externalRef = (string) $item['external_ref'];
            $alertedOnDevice = (bool) ($item['alerted_on_device'] ?? false);

            $links = $this->resolveLinks($key, $startedAt, $students, $parents, $enquiries);
            if ($links === []) {
                continue;
            }

            $matched++;

            $digits = (string) preg_replace('/[^0-9]/', '', $number);
            $last4 = strlen($digits) >= 4 ? substr($digits, -4) : $digits;
            $phoneHash = ParentContact::phoneHash($digits) ?? hash('sha256', $key);

            $callLog = DB::transaction(function () use (
                $staff,
                $deviceId,
                $phoneHash,
                $last4,
                $externalRef,
                $direction,
                $startedAt,
                $duration,
                $item,
                $links,
                &$logged
            ): CallLog {
                $existing = CallLog::withTrashed()
                    ->where('user_id', $staff->id)
                    ->where('external_ref', $externalRef)
                    ->first();

                if ($existing) {
                    return $existing;
                }

                $created = CallLog::create([
                    'user_id' => $staff->id,
                    'device_id' => $deviceId,
                    'phone_hash' => $phoneHash,
                    'phone_last4' => $last4,
                    'external_ref' => $externalRef,
                    'direction' => $direction,
                    'started_at' => $startedAt,
                    'duration_seconds' => $duration,
                    'sim_label' => isset($item['sim_label']) ? (string) $item['sim_label'] : null,
                ]);

                foreach ($links as $link) {
                    CallLogLink::create([
                        'call_log_id' => $created->id,
                        'linkable_type' => $link['type'],
                        'linkable_id' => $link['id'],
                        'student_id' => $link['student_id'],
                        'started_at' => $startedAt,
                    ]);
                }

                $logged++;

                return $created;
            });

            if (! $callLog->wasRecentlyCreated) {
                continue;
            }

            if ($duration > 0) {
                $this->completeDueEnquiryFollowUps($links);
            }

            if ($direction === 'incoming' && $duration === 0 && $startedAt->gte(now()->subHours(24))) {
                $this->notifyMissedCall($staff, $callLog, $links, $alertedOnDevice);
            }
        }

        $syncedAt = now();
        $staff->forceFill(['last_call_sync_at' => $syncedAt])->save();

        return [
            'received' => $received,
            'matched' => $matched,
            'logged' => $logged,
            'status' => [
                'last_sync_at' => $syncedAt->toIso8601String(),
                'logged_today' => CallLog::query()
                    ->where('user_id', $staff->id)
                    ->where('started_at', '>=', now('Asia/Kolkata')->startOfDay()->utc())
                    ->count(),
            ],
        ];
    }

    /**
     * @param  Collection<int, Student>  $students
     * @param  Collection<int, ParentContact>  $parents
     * @param  Collection<int, Enquiry>  $enquiries
     * @return array<int, array{type: class-string, id: int, student_id: int|null, mentor_id: int|null}>
     */
    private function resolveLinks(
        string $key,
        Carbon $startedAt,
        $students,
        $parents,
        $enquiries,
    ): array {
        $links = [];

        foreach ($students as $student) {
            if (self::phoneKey($student->student_mobile) === $key || self::phoneKey($student->father_mobile) === $key) {
                $links[] = [
                    'type' => Student::class,
                    'id' => $student->id,
                    'student_id' => $student->id,
                    'mentor_id' => $student->mentor_id ? (int) $student->mentor_id : null,
                ];
            }
        }

        foreach ($parents as $parent) {
            if (self::phoneKey($parent->primary_phone) === $key) {
                $links[] = [
                    'type' => ParentContact::class,
                    'id' => $parent->id,
                    'student_id' => (int) $parent->student_id,
                    'mentor_id' => null,
                ];
            }
        }

        foreach ($enquiries as $enquiry) {
            if (self::phoneKey($enquiry->phone_number) !== $key) {
                continue;
            }
            if ($enquiry->created_at && $startedAt->lt($enquiry->created_at->copy()->subDays(30))) {
                continue;
            }
            $links[] = [
                'type' => Enquiry::class,
                'id' => $enquiry->id,
                'student_id' => null,
                'mentor_id' => null,
            ];
        }

        return $links;
    }

    /**
     * @param  array<int, array{type: class-string, id: int, student_id: int|null, mentor_id: int|null}>  $links
     */
    private function completeDueEnquiryFollowUps(array $links): void
    {
        $enquiryIds = collect($links)
            ->where('type', Enquiry::class)
            ->pluck('id')
            ->unique()
            ->all();

        if ($enquiryIds === []) {
            return;
        }

        $today = now('Asia/Kolkata')->toDateString();

        Enquiry::query()
            ->whereIn('id', $enquiryIds)
            ->whereNotNull('next_follow_up_date')
            ->where('next_follow_up_date', '<=', $today)
            ->update(['next_follow_up_date' => null]);
    }

    /**
     * @param  array<int, array{type: class-string, id: int, student_id: int|null, mentor_id: int|null}>  $links
     */
    private function notifyMissedCall(User $staff, CallLog $callLog, array $links, bool $alertedOnDevice): void
    {
        if (! $alertedOnDevice) {
            $this->notifications->notify(
                $staff,
                'missed_call',
                'Missed ERP call',
                "Missed call ending in {$callLog->phone_last4}.",
                ['call_log_id' => $callLog->id],
                'calls',
            );
        }

        $studentIds = collect($links)->pluck('student_id')->filter()->unique()->all();
        if ($studentIds === []) {
            return;
        }

        $mentorIds = Student::query()
            ->whereIn('id', $studentIds)
            ->whereNotNull('mentor_id')
            ->pluck('mentor_id')
            ->unique()
            ->reject(fn ($id) => (int) $id === (int) $staff->id)
            ->all();

        if ($mentorIds !== []) {
            $mentors = User::whereIn('id', $mentorIds)->get();
            $this->notifications->notify(
                $mentors,
                'missed_call',
                'Missed call from mentee/parent',
                "Staff missed a call ending in {$callLog->phone_last4}.",
                ['call_log_id' => $callLog->id],
                'calls',
            );
        }
    }
}

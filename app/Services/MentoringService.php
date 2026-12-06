<?php

namespace App\Services;

use App\Models\MentoringBooking;
use App\Models\MentoringFeedback;
use App\Models\MentoringSlot;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class MentoringService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listMentors(?string $department = null): array
    {
        $query = User::role('staff')
            ->where('status', 'active')
            ->orderBy('name');

        if ($department !== null && $department !== '') {
            $query->where('department', $department);
        }

        $mentors = $query->get(['id', 'name', 'department', 'email', 'is_available']);
        $upcomingCounts = MentoringSlot::query()
            ->where('starts_at', '>', now())
            ->whereIn('mentor_id', $mentors->pluck('id'))
            ->selectRaw('mentor_id, count(*) as total')
            ->groupBy('mentor_id')
            ->pluck('total', 'mentor_id');

        return $mentors->map(fn (User $mentor) => [
            'id' => $mentor->id,
            'name' => $mentor->name,
            'department' => $mentor->department,
            'email' => $mentor->email,
            'is_available' => (bool) $mentor->is_available,
            'upcoming_slots_count' => (int) ($upcomingCounts[$mentor->id] ?? 0),
        ])->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listAvailableSlots(int $mentorId): array
    {
        $slots = MentoringSlot::query()
            ->where('mentor_id', $mentorId)
            ->where('starts_at', '>', now())
            ->withCount([
                'bookings as active_bookings_count' => fn ($q) => $q->where('status', '!=', 'cancelled'),
            ])
            ->orderBy('starts_at')
            ->get();

        return $slots->map(function (MentoringSlot $slot) {
            $booked = (int) ($slot->getAttribute('active_bookings_count') ?? 0);

            return [
                'id' => $slot->id,
                'mentor_id' => $slot->mentor_id,
                'starts_at' => $slot->starts_at->toIso8601String(),
                'ends_at' => $slot->ends_at->toIso8601String(),
                'capacity' => $slot->capacity,
                'spots_remaining' => max(0, $slot->capacity - $booked),
                'mode' => $slot->mode,
                'notes' => $slot->notes,
            ];
        })->values()->all();
    }

    public function bookSlot(Student $student, MentoringSlot $slot, ?string $topic = null): MentoringBooking
    {
        $booking = DB::transaction(function () use ($student, $slot, $topic) {
            $lockedSlot = MentoringSlot::query()->lockForUpdate()->findOrFail($slot->id);

            $existing = MentoringBooking::query()
                ->where('slot_id', $lockedSlot->id)
                ->where('student_id', $student->id)
                ->first();

            if ($existing && $existing->status !== 'cancelled') {
                throw new InvalidArgumentException('You have already booked this slot.');
            }

            $bookedCount = MentoringBooking::query()
                ->where('slot_id', $lockedSlot->id)
                ->where('status', '!=', 'cancelled')
                ->count();

            if ($bookedCount >= $lockedSlot->capacity) {
                throw new InvalidArgumentException('This mentoring slot is full.');
            }

            if ($existing) {
                $existing->update([
                    'status' => 'confirmed',
                    'topic' => $topic,
                    'reminded_at' => null,
                ]);

                return $existing->fresh();
            }

            return MentoringBooking::create([
                'slot_id' => $lockedSlot->id,
                'student_id' => $student->id,
                'status' => 'confirmed',
                'topic' => $topic,
            ]);
        });

        $mentor = $slot->mentor;
        if ($mentor instanceof User) {
            $this->notifications->notify(
                $mentor,
                'mentoring_booked',
                'New mentoring booking',
                "{$student->name} booked your slot on ".$slot->starts_at->timezone('Asia/Kolkata')->format('d M, h:i A'),
                ['booking_id' => $booking->id, 'slot_id' => $slot->id],
                'mentoring',
            );
        }

        return $booking;
    }

    public function submitFeedback(Student $student, MentoringBooking $booking, int $rating, ?string $comment = null): MentoringFeedback
    {
        if ((int) $booking->student_id !== (int) $student->id) {
            throw new InvalidArgumentException('Unauthorized booking.');
        }

        return MentoringFeedback::updateOrCreate(
            ['booking_id' => $booking->id],
            ['rating' => $rating, 'comment' => $comment],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createSlot(User $mentor, array $data): MentoringSlot
    {
        return MentoringSlot::create([
            'mentor_id' => $mentor->id,
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'capacity' => (int) ($data['capacity'] ?? 1),
            'mode' => (string) ($data['mode'] ?? 'in_person'),
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function sendUpcomingReminders(): int
    {
        $now = now();
        $windowEnd = $now->copy()->addMinutes(60);

        $bookings = MentoringBooking::query()
            ->where('status', 'confirmed')
            ->whereNull('reminded_at')
            ->whereHas('slot', fn ($q) => $q->whereBetween('starts_at', [$now, $windowEnd]))
            ->with(['slot.mentor', 'student'])
            ->get();

        $sent = 0;

        foreach ($bookings as $booking) {
            $slot = $booking->slot;
            $student = $booking->student;
            if (! $slot || ! $student) {
                continue;
            }

            $timeLabel = $slot->starts_at->timezone('Asia/Kolkata')->format('h:i A');
            $mentorName = $slot->mentor?->name ?? 'Mentor';

            $this->notifications->notify(
                $student,
                'mentoring_reminder',
                'Mentoring session in 1 hour',
                "Your session with {$mentorName} starts at {$timeLabel}.",
                ['booking_id' => $booking->id, 'slot_id' => $slot->id],
                'mentoring',
            );

            if ($slot->mentor instanceof User) {
                $this->notifications->notify(
                    $slot->mentor,
                    'mentoring_reminder',
                    'Upcoming mentoring session',
                    "Session with {$student->name} starts at {$timeLabel}.",
                    ['booking_id' => $booking->id, 'slot_id' => $slot->id],
                    'mentoring',
                );
            }

            $booking->update(['reminded_at' => now()]);
            $sent++;
        }

        return $sent;
    }
}

<?php

namespace Tests\Feature\Api\V1;

use App\Jobs\SendPush;
use App\Models\MentoringBooking;
use App\Models\MentoringSlot;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MentoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_creates_slot_student_books_submits_feedback_and_reminders_fire(): void
    {
        Queue::fake();
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);

        $mentor = User::factory()->create(['status' => 'active', 'department' => 'Front Office']);
        $mentor->assignRole('staff');
        $staffToken = $mentor->createToken('StaffApp', ['staff', 'device:mobile'])->plainTextToken;

        $student = Student::factory()->create();
        $studentToken = $student->createToken('Phone', ['student', 'device:mobile'])->plainTextToken;

        $startsAt = now()->addMinutes(30)->toIso8601String();
        $endsAt = now()->addMinutes(60)->toIso8601String();

        $slotRes = $this->withToken($staffToken)
            ->postJson('/api/v1/staff/mentoring/slots', [
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'capacity' => 2,
                'mode' => 'in_person',
            ])
            ->assertCreated();

        $slotId = (int) $slotRes->json('data.id');

        $this->withToken($studentToken)
            ->getJson('/api/v1/mentors')
            ->assertOk()
            ->assertJsonPath('data.0.id', $mentor->id);

        $this->withToken($studentToken)
            ->getJson("/api/v1/mentors/{$mentor->id}/slots")
            ->assertOk()
            ->assertJsonPath('data.0.spots_remaining', 2);

        $bookingRes = $this->withToken($studentToken)
            ->postJson('/api/v1/bookings', [
                'slot_id' => $slotId,
                'topic' => 'Internship prep',
            ])
            ->assertCreated();

        $bookingId = (int) $bookingRes->json('data.id');

        $this->withToken($studentToken)
            ->postJson("/api/v1/bookings/{$bookingId}/feedback", [
                'rating' => 5,
                'comment' => 'Very helpful!',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rating', 5);

        $this->artisan('mentoring:send-reminders')->assertSuccessful();

        $booking = MentoringBooking::find($bookingId);
        $this->assertNotNull($booking?->reminded_at);
        Queue::assertPushed(SendPush::class);
    }

    public function test_booking_full_slot_returns_422(): void
    {
        Queue::fake();
        $mentor = User::factory()->create(['status' => 'active']);
        $slot = MentoringSlot::create([
            'mentor_id' => $mentor->id,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addMinutes(30),
            'capacity' => 1,
            'mode' => 'online',
        ]);

        $student1 = Student::factory()->create();
        $student2 = Student::factory()->create();

        $t1 = $student1->createToken('Phone', ['student'])->plainTextToken;
        $t2 = $student2->createToken('Phone', ['student'])->plainTextToken;

        $this->withToken($t1)->postJson('/api/v1/bookings', ['slot_id' => $slot->id])->assertCreated();
        $this->withToken($t2)->postJson('/api/v1/bookings', ['slot_id' => $slot->id])->assertStatus(422);
    }
}

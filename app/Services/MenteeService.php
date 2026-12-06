<?php

namespace App\Services;

use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class MenteeService
{
    public function isAssignedOrElevated(User $user, Student $student): bool
    {
        if ($user->hasRole('super-admin') || $user->can('manage students')) {
            return true;
        }

        return (int) $student->mentor_id === (int) $user->id
            || (int) $student->counselor_id === (int) $user->id
            || ($student->mentorGroup && ((int) $student->mentorGroup->faculty_id === (int) $user->id || (int) $student->mentorGroup->counselor_id === (int) $user->id));
    }

    /**
     * @return Collection<int, Student>
     */
    public function listMentees(User $user): Collection
    {
        /** @var Collection<int, Student> */
        return $user->assignedMentees()
            ->orderBy('name')
            ->get(['id', 'name', 'enrollment_number', 'batch_id', 'student_mobile', 'needs_escalation']);
    }

    /**
     * @param  array{notes: string, outcome?: string|null, interaction_type?: string|null, follow_up_date?: string|null}  $data
     */
    public function addNote(User $user, Student $student, array $data): void
    {
        $student->followUps()->create([
            'user_id' => $user->id,
            'notes' => $data['notes'],
            'outcome' => $data['outcome'] ?? null,
            'interaction_type' => $data['interaction_type'] ?? null,
            'follow_up_date' => $data['follow_up_date'] ?? null,
        ]);
    }

    public function toggleEscalation(User $user, Student $student): bool
    {
        if ($student->needs_escalation) {
            $student->update([
                'needs_escalation' => false,
                'escalated_at' => null,
                'escalated_by' => null,
            ]);

            return false;
        }

        $student->update([
            'needs_escalation' => true,
            'escalated_at' => now(),
            'escalated_by' => $user->id,
        ]);

        return true;
    }

    public function toggleAvailability(User $user): bool
    {
        $next = ! (bool) $user->is_available;
        $user->update(['is_available' => $next]);

        return $next;
    }
}

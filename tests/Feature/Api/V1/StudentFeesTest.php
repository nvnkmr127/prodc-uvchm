<?php

namespace Tests\Feature\Api\V1;

use App\Models\Attendance\ParentContact;
use App\Models\FeeCategory;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentFee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentFeesTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_and_parent_can_read_fees_summary_installments_and_payments(): void
    {
        $student = Student::factory()->create(['father_mobile' => '9876543210']);
        $otherStudent = Student::factory()->create();
        $contact = ParentContact::create([
            'student_id' => $student->id,
            'contact_type' => 'primary',
            'contact_name' => 'Parent',
            'relationship' => 'father',
            'primary_phone' => '9876543210',
            'is_active' => true,
        ]);

        $category = FeeCategory::create(['name' => 'Tuition Fee', 'code' => 'TF']);

        StudentFee::create([
            'student_id' => $student->id,
            'fee_category_id' => $category->id,
            'amount' => 50000,
            'paid_amount' => 30000,
            'concession_amount' => 5000,
            'due_date' => now()->addDays(10)->format('Y-m-d'),
            'status' => 'partial',
        ]);

        $payment = Payment::create([
            'student_id' => $student->id,
            'receipt_number' => 'RCP-2026-001',
            'total_amount' => 30000,
            'amount' => 30000,
            'payment_date' => now()->format('Y-m-d'),
            'payment_method' => 'upi',
            'payment_type' => 'component',
            'status' => 'completed',
        ]);

        $studentToken = $student->createToken('Phone', ['student', 'device:mobile'])->plainTextToken;
        $this->withToken($studentToken)
            ->getJson('/api/v1/fees/summary')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'student_id' => $student->id,
                    'total_fee' => 50000,
                    'paid_amount' => 30000,
                    'concession_amount' => 5000,
                    'pending_amount' => 15000,
                ],
            ]);

        $this->withToken($studentToken)
            ->getJson('/api/v1/fees/installments')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->withToken($studentToken)
            ->getJson('/api/v1/payments')
            ->assertStatus(200)
            ->assertJsonFragment(['receipt_number' => 'RCP-2026-001']);

        // Other student cannot access receipt
        $otherToken = $otherStudent->createToken('Phone2', ['student', 'device:mobile'])->plainTextToken;
        $this->withToken($otherToken)
            ->getJson("/api/v1/payments/{$payment->id}/receipt")
            ->assertStatus(403);

        // Parent can read summary
        $parentToken = $contact->createToken('Parent', ['parent'])->plainTextToken;
        $this->withToken($parentToken)
            ->withHeader('X-Student-Id', (string) $student->id)
            ->getJson('/api/v1/parent/fees/summary')
            ->assertStatus(200)
            ->assertJson(['data' => ['pending_amount' => 15000]]);
    }
}

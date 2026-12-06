<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Admin\ComponentPaymentController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\FeeCategory;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentFee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class StudentFeesController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $fees = StudentFee::withoutGlobalScope('academic_year')
            ->where('student_id', $student->id)
            ->get();

        $totalFee = (float) $fees->sum('amount');
        $paidAmount = (float) $fees->sum('paid_amount');
        $concessionAmount = (float) $fees->sum('concession_amount');
        $pendingAmount = max(0.0, $totalFee - $paidAmount - $concessionAmount);

        return ApiResponse::ok([
            'student_id' => $student->id,
            'total_fee' => round($totalFee, 2),
            'paid_amount' => round($paidAmount, 2),
            'concession_amount' => round($concessionAmount, 2),
            'pending_amount' => round($pendingAmount, 2),
        ]);
    }

    public function installments(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $categoryNames = FeeCategory::pluck('name', 'id');

        $fees = StudentFee::withoutGlobalScope('academic_year')
            ->where('student_id', $student->id)
            ->orderBy('due_date')
            ->get()
            ->map(function (StudentFee $fee) use ($categoryNames) {
                $amount = (float) $fee->amount;
                $paid = (float) ($fee->paid_amount ?? 0);
                $concession = (float) ($fee->concession_amount ?? 0);

                return [
                    'id' => $fee->id,
                    'category' => $categoryNames[$fee->fee_category_id] ?? 'Fee',
                    'amount' => round($amount, 2),
                    'paid_amount' => round($paid, 2),
                    'concession_amount' => round($concession, 2),
                    'remaining_amount' => round(max(0.0, $amount - $paid - $concession), 2),
                    'due_date' => $fee->due_date->format('Y-m-d'),
                    'status' => $fee->status,
                ];
            })
            ->values();

        return ApiResponse::ok($fees);
    }

    public function payments(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $payments = Payment::withoutGlobalScope('academic_year')
            ->where('student_id', $student->id)
            ->orderByDesc('payment_date')
            ->get(['id', 'receipt_number', 'total_amount', 'amount', 'payment_date', 'payment_method', 'payment_type', 'status'])
            ->map(fn (Payment $p) => [
                'id' => $p->id,
                'receipt_number' => $p->receipt_number,
                'amount' => round((float) ($p->total_amount ?? $p->amount ?? 0), 2),
                'payment_date' => $p->payment_date->format('Y-m-d'),
                'payment_method' => $p->payment_method,
                'payment_type' => $p->payment_type,
                'status' => $p->status,
            ])
            ->values();

        return ApiResponse::ok($payments);
    }

    public function receipt(
        Request $request,
        Payment $payment,
        ComponentPaymentController $webReceiptController,
    ): Response {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        if ((int) $payment->student_id !== (int) $student->id) {
            return ApiResponse::fail('FORBIDDEN', 'You do not have access to this receipt.', 403);
        }

        return $webReceiptController->downloadPublicReceipt((string) $payment->receipt_number);
    }

    private function resolveStudent(Request $request): ?Student
    {
        $student = $request->attributes->get('parent_student') ?? $request->user();

        return $student instanceof Student ? $student : null;
    }
}

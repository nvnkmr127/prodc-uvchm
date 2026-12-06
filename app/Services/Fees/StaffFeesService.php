<?php

namespace App\Services\Fees;

use App\Models\FeeCategory;
use App\Models\FeeStructure;
use App\Models\Payment;
use App\Models\PaymentReminder;
use App\Models\Student;
use App\Models\StudentFee;
use App\Services\ComponentPaymentService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class StaffFeesService
{
    public function __construct(
        private readonly ComponentPaymentService $componentPayments,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<Payment>
     */
    public function listPayments(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $perPage = max(1, min(50, $perPage));
        $query = Payment::query()->latest('id');

        if (! empty($filters['student_id'])) {
            $query->where('student_id', (int) $filters['student_id']);
        }

        if (! empty($filters['payment_mode'])) {
            $query->where('payment_mode', (string) $filters['payment_mode']);
        }

        if (! empty($filters['from'])) {
            $query->whereDate('payment_date', '>=', (string) $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('payment_date', '<=', (string) $filters['to']);
        }

        /** @var LengthAwarePaginator<Payment> */
        return $query->paginate($perPage);
    }

    /**
     * Monthly collection & balance totals (shared for web/API parity).
     *
     * @return array<string, mixed>
     */
    public function monthlyTotals(string $month): array
    {
        $start = Carbon::parse($month.'-01', 'Asia/Kolkata')->startOfMonth()->toDateString();
        $end = Carbon::parse($month.'-01', 'Asia/Kolkata')->endOfMonth()->toDateString();

        $payments = Payment::query()
            ->whereBetween('payment_date', [$start, $end])
            ->get(['amount', 'payment_mode']);

        $fees = StudentFee::query()->get(['total_amount', 'paid_amount', 'concession_amount', 'status']);

        return [
            'month' => $month,
            'payments_count' => $payments->count(),
            'collected_total' => round((float) $payments->sum('amount'), 2),
            'fee_total' => round((float) $fees->sum('total_amount'), 2),
            'fee_paid_total' => round((float) $fees->sum('paid_amount'), 2),
            'concession_total' => round((float) $fees->sum('concession_amount'), 2),
            'outstanding_total' => round(max(0.0, (float) $fees->sum('total_amount') - (float) $fees->sum('paid_amount') - (float) $fees->sum('concession_amount')), 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function studentDashboard(Student $student): array
    {
        return $this->componentPayments->getStudentFinancialSummary($student);
    }

    /**
     * @return LengthAwarePaginator<FeeCategory>
     */
    public function listFeeCategories(int $perPage = 25): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<FeeCategory> */
        return FeeCategory::query()->orderBy('name')->paginate(max(1, min(50, $perPage)));
    }

    /**
     * @return LengthAwarePaginator<FeeStructure>
     */
    public function listFeeStructures(int $perPage = 25): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<FeeStructure> */
        return FeeStructure::query()->latest('id')->paginate(max(1, min(50, $perPage)));
    }

    /**
     * @return LengthAwarePaginator<StudentFee>
     */
    public function listStudentFees(?int $studentId = null, ?string $status = null, int $perPage = 25): LengthAwarePaginator
    {
        $query = StudentFee::query()->latest('id');

        if ($studentId !== null) {
            $query->where('student_id', $studentId);
        }

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        /** @var LengthAwarePaginator<StudentFee> */
        return $query->paginate(max(1, min(50, $perPage)));
    }

    /**
     * @return LengthAwarePaginator<PaymentReminder>
     */
    public function listReminders(?string $status = null, int $perPage = 25): LengthAwarePaginator
    {
        $query = PaymentReminder::query()->with(['student:id,name,enrollment_number'])->latest('id');

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        /** @var LengthAwarePaginator<PaymentReminder> */
        return $query->paginate(max(1, min(50, $perPage)));
    }
}

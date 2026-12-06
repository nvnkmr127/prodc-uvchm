<?php

namespace App\Http\Controllers\Api\V1\Fees;

use App\Http\Controllers\Admin\ComponentPaymentController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PaymentEditController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Payment;
use App\Models\Student;
use App\Services\Fees\StaffFeesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffComponentPaymentController extends Controller
{
    public function __construct(
        private readonly StaffFeesService $fees,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->fees->listPayments(
            $request->only(['student_id', 'payment_mode', 'from', 'to']),
            $request->integer('per_page', 25),
        );

        return ApiResponse::ok($paginator->items(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function monthlyTotals(Request $request): JsonResponse
    {
        $month = $request->string('month')->trim()->toString();
        if ($month === '') {
            $month = now('Asia/Kolkata')->format('Y-m');
        }

        return ApiResponse::ok($this->fees->monthlyTotals($month));
    }

    public function store(Request $request): mixed
    {
        return app(ComponentPaymentController::class)->store($request);
    }

    public function show(Payment $componentPayment): JsonResponse
    {
        return ApiResponse::ok($componentPayment->load(['student:id,name,enrollment_number', 'feeCategory:id,name']));
    }

    public function update(Request $request, Payment $componentPayment): mixed
    {
        return app(ComponentPaymentController::class)->update($request, $componentPayment);
    }

    public function destroy(Payment $componentPayment): mixed
    {
        return app(ComponentPaymentController::class)->destroy($componentPayment);
    }

    public function bulkAction(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:delete'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:payments,id'],
        ]);

        $count = Payment::whereIn('id', $validated['ids'])->delete();

        return ApiResponse::ok(['deleted' => $count]);
    }

    public function bulkCreate(): mixed
    {
        return app(ComponentPaymentController::class)->bulkCreate();
    }

    public function bulkStore(Request $request): mixed
    {
        return app(ComponentPaymentController::class)->bulkStore($request);
    }

    public function componentData(Request $request): mixed
    {
        return app(ComponentPaymentController::class)->getComponentData($request);
    }

    public function export(Request $request): JsonResponse
    {
        $paginator = $this->fees->listPayments($request->only(['student_id', 'payment_mode', 'from', 'to']), 50);

        return ApiResponse::ok($paginator->items());
    }

    public function storeQuick(Request $request): mixed
    {
        return app(ComponentPaymentController::class)->storeQuickPayment($request);
    }

    public function form(Student $student): mixed
    {
        return app(ComponentPaymentController::class)->componentPaymentForm($student);
    }

    public function record(Request $request, Student $student): mixed
    {
        return app(ComponentPaymentController::class)->recordComponentPayment($request, $student);
    }

    public function studentDashboard(Student $student): JsonResponse
    {
        return ApiResponse::ok($this->fees->studentDashboard($student));
    }

    public function history(Payment $payment): mixed
    {
        return app(PaymentEditController::class)->history($payment);
    }

    public function revert(Request $request, Payment $payment): mixed
    {
        return app(PaymentEditController::class)->revert($request, $payment);
    }

    public function updatePayment(Request $request, Payment $payment): mixed
    {
        return app(PaymentEditController::class)->update($request, $payment);
    }

    public function resendWebhook(Payment $payment): mixed
    {
        return app(PaymentController::class)->resendWebhook($payment);
    }

    public function showReceiptById(Payment $payment): mixed
    {
        return app(ComponentPaymentController::class)->showReceiptById($payment);
    }

    public function showReceipt(Student $student, Payment $payment): mixed
    {
        return app(ComponentPaymentController::class)->showReceipt($student, $payment);
    }

    public function downloadReceipt(Student $student, Payment $payment): mixed
    {
        return app(ComponentPaymentController::class)->downloadReceipt($student, $payment);
    }

    public function showPdfReceipt(Student $student, Payment $payment): mixed
    {
        return app(ComponentPaymentController::class)->showPdfReceipt($student, $payment);
    }

    public function showPublicReceipt(string $receiptNumber): mixed
    {
        return app(ComponentPaymentController::class)->showPublicReceipt($receiptNumber);
    }

    public function downloadPublicReceipt(string $receiptNumber): mixed
    {
        return app(ComponentPaymentController::class)->downloadPublicReceipt($receiptNumber);
    }

    public function exportMyPayments(Request $request): JsonResponse
    {
        $payments = Payment::query()
            ->where('received_by', $request->user()?->id)
            ->latest('id')
            ->limit(100)
            ->get();

        return ApiResponse::ok($payments);
    }

    public function applyGenderConcession(Student $student): mixed
    {
        return app(ComponentPaymentController::class)->applyGenderBasedConcession($student);
    }

    public function applyConcession(Request $request, Student $student): mixed
    {
        return app(ComponentPaymentController::class)->applyConcession($request, $student);
    }
}

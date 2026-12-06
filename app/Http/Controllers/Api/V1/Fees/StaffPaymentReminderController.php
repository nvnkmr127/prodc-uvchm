<?php

namespace App\Http\Controllers\Api\V1\Fees;

use App\Http\Controllers\Admin\PaymentReminderController;
use App\Http\Controllers\Admin\PaymentReminderSettingsController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\FeeCategory;
use App\Models\PaymentReminder;
use App\Models\Student;
use App\Services\ComponentPaymentService;
use App\Services\Fees\StaffFeesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffPaymentReminderController extends Controller
{
    public function __construct(
        private readonly StaffFeesService $fees,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->fees->listReminders(
            $request->filled('status') ? $request->string('status')->trim()->toString() : null,
            $request->integer('per_page', 25),
        );

        return ApiResponse::ok($paginator->items(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function store(Request $request): mixed
    {
        return app(PaymentReminderController::class)->store($request);
    }

    public function show(PaymentReminder $reminder): JsonResponse
    {
        return ApiResponse::ok($reminder->load(['student:id,name,enrollment_number']));
    }

    public function update(Request $request, PaymentReminder $reminder): mixed
    {
        return app(PaymentReminderController::class)->update($request, $reminder);
    }

    public function destroy(PaymentReminder $reminder): mixed
    {
        return app(PaymentReminderController::class)->destroy($reminder);
    }

    public function bulkAction(Request $request): mixed
    {
        return app(PaymentReminderController::class)->bulkAction($request);
    }

    public function bulkCancel(Request $request): JsonResponse
    {
        $request->merge(['action' => 'cancel']);

        return app(PaymentReminderController::class)->bulkAction($request);
    }

    public function bulkReschedule(Request $request): JsonResponse
    {
        $request->merge(['action' => 'reschedule']);

        return app(PaymentReminderController::class)->bulkAction($request);
    }

    public function bulkSend(Request $request): JsonResponse
    {
        $request->merge(['action' => 'send']);

        return app(PaymentReminderController::class)->bulkAction($request);
    }

    public function dashboard(): mixed
    {
        return app(PaymentReminderController::class)->dashboard();
    }

    public function export(Request $request): mixed
    {
        return app(PaymentReminderController::class)->export($request);
    }

    public function healthCheck(): mixed
    {
        return app(PaymentReminderController::class)->healthCheck();
    }

    public function processPending(): mixed
    {
        return app(PaymentReminderController::class)->processPending();
    }

    public function analytics(ComponentPaymentService $service): JsonResponse
    {
        return ApiResponse::ok($service->getPaymentBehaviorAnalytics());
    }

    public function summaryReport(ComponentPaymentService $service): JsonResponse
    {
        return ApiResponse::ok($service->getCollectionSummary());
    }

    public function sendCategoryReminders(Request $request, FeeCategory $feeCategory): mixed
    {
        return app(PaymentReminderController::class)->sendCategoryReminders($request, $feeCategory);
    }

    public function sendStudentReminder(Request $request, Student $student): mixed
    {
        return app(PaymentReminderController::class)->sendStudentReminder($request, $student);
    }

    public function settings(): mixed
    {
        return app(PaymentReminderSettingsController::class)->index();
    }

    public function updateSettings(Request $request): mixed
    {
        return app(PaymentReminderSettingsController::class)->update($request);
    }

    public function sendTest(Request $request): mixed
    {
        return app(PaymentReminderController::class)->sendTestReminder($request);
    }

    public function cancel(PaymentReminder $paymentReminder): mixed
    {
        return app(PaymentReminderController::class)->cancel($paymentReminder);
    }

    public function queueReminder(PaymentReminder $paymentReminder): mixed
    {
        return app(PaymentReminderController::class)->queueReminder($paymentReminder);
    }

    public function reschedule(Request $request, PaymentReminder $paymentReminder): mixed
    {
        return app(PaymentReminderController::class)->reschedule($request, $paymentReminder);
    }

    public function send(PaymentReminder $paymentReminder): mixed
    {
        return app(PaymentReminderController::class)->send($paymentReminder);
    }
}

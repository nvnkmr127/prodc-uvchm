<?php

namespace App\Http\Controllers\Api\V1\Admissions;

use App\Http\Controllers\Admin\EnquiryController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Enquiry;
use App\Models\User;
use App\Services\Admissions\EnquiryService;
use App\Services\LeadDistributionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class StaffEnquiryController extends Controller
{
    public function __construct(
        private readonly EnquiryService $enquiries,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->enquiries->list(
            $request->only(['status', 'course_id', 'source', 'assigned_to_user_id', 'search']),
            $request->integer('per_page', 25),
        );

        return ApiResponse::ok($paginator->items(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_name' => ['required', 'string', 'max:255'],
            'phone_number' => ['required', 'string', 'min:10'],
            'address' => ['nullable', 'string'],
            'course_id' => ['nullable', 'exists:courses,id'],
            'source' => ['nullable', 'string', 'max:255'],
            'referral_name' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'assigned_to_user_id' => ['nullable', 'exists:users,id'],
            'test_attended' => ['nullable', 'boolean'],
            'test_marks' => ['nullable', 'integer'],
            'discount_offered' => ['nullable', 'numeric'],
            'agreed_fee' => ['nullable', 'numeric', 'min:0'],
            'include_uniform' => ['nullable', 'boolean'],
            'uniform_price' => ['nullable', 'numeric', 'min:0'],
            'include_books' => ['nullable', 'boolean'],
            'books_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $enquiry = $this->enquiries->create($validated, $actor);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::fail('DUPLICATE_MOBILE', $e->getMessage(), 422);
        }

        return ApiResponse::ok($enquiry->load(['course:id,name', 'assignedTo:id,name']), [], 201);
    }

    public function show(Enquiry $enquiry): JsonResponse
    {
        return ApiResponse::ok($enquiry->load(['course', 'assignedTo', 'followUps.user:id,name']));
    }

    public function update(Request $request, Enquiry $enquiry): JsonResponse
    {
        $validated = $request->validate([
            'student_name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone_number' => ['sometimes', 'required', 'string', 'min:10'],
            'address' => ['nullable', 'string'],
            'course_id' => ['nullable', 'exists:courses,id'],
            'source' => ['nullable', 'string', 'max:255'],
            'referral_name' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'status' => ['nullable', 'in:New,Contacted,Interested,Not Interested,Follow-up,Admitted,Interested Next Year,Next Entrance Exam'],
            'assigned_to_user_id' => ['nullable', 'exists:users,id'],
            'next_follow_up_date' => ['nullable', 'date'],
        ]);

        $enquiry->update($validated);

        return ApiResponse::ok($enquiry->fresh(['course:id,name', 'assignedTo:id,name']));
    }

    public function destroy(Enquiry $enquiry): JsonResponse
    {
        $enquiry->delete();

        return ApiResponse::ok(['deleted' => true]);
    }

    public function quickUpdate(Request $request, Enquiry $enquiry): JsonResponse
    {
        $validated = $request->validate([
            'field' => ['required', 'in:assigned_to_user_id,next_follow_up_date,status,source,test_attended,test_marks,discount_offered,include_uniform,include_books,agreed_fee'],
            'value' => ['nullable'],
        ]);

        $updated = $this->enquiries->quickUpdate(
            $enquiry,
            (string) $validated['field'],
            $validated['value'] ?? null,
        );

        return ApiResponse::ok($updated);
    }

    public function addFollowUp(Request $request, Enquiry $enquiry): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['required', 'string', 'max:1000'],
            'follow_up_date' => ['nullable', 'date'],
            'next_follow_up_date' => ['nullable', 'date'],
            'status' => ['nullable', 'in:pending,completed,cancelled'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        $followUp = $this->enquiries->addFollowUp(
            $enquiry,
            $actor,
            (string) $validated['notes'],
            isset($validated['follow_up_date']) ? (string) $validated['follow_up_date'] : null,
            isset($validated['next_follow_up_date']) ? (string) $validated['next_follow_up_date'] : null,
            isset($validated['status']) ? (string) $validated['status'] : null,
        );

        return ApiResponse::ok($followUp, [], 201);
    }

    public function checkMobile(Request $request): JsonResponse
    {
        $phone = $request->string('phone')->trim()->toString();

        return ApiResponse::ok($this->enquiries->checkDuplicateMobile($phone));
    }

    public function ajaxSearch(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->toString();

        return ApiResponse::ok($this->enquiries->ajaxSearch($q));
    }

    public function convertToAdmission(Enquiry $enquiry): JsonResponse
    {
        return ApiResponse::ok([
            'enquiry' => $enquiry->load('course:id,name'),
            'prefill' => [
                'enquiry_id' => $enquiry->id,
                'full_name' => $enquiry->student_name,
                'phone_number' => $enquiry->phone_number,
                'address' => $enquiry->address,
                'course_id' => $enquiry->course_id,
            ],
        ]);
    }

    public function bulkAssign(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:enquiries,id'],
            'assigned_to_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $count = Enquiry::whereIn('id', $validated['ids'])
            ->update(['assigned_to_user_id' => $validated['assigned_to_user_id']]);

        return ApiResponse::ok(['updated' => $count]);
    }

    public function bulkUpdate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:enquiries,id'],
            'status' => ['nullable', 'in:New,Contacted,Interested,Not Interested,Follow-up,Admitted,Interested Next Year,Next Entrance Exam'],
            'source' => ['nullable', 'string', 'max:255'],
        ]);

        $updates = array_filter([
            'status' => $validated['status'] ?? null,
            'source' => $validated['source'] ?? null,
        ], fn ($v) => $v !== null);

        $count = $updates !== [] ? Enquiry::whereIn('id', $validated['ids'])->update($updates) : 0;

        return ApiResponse::ok(['updated' => $count]);
    }

    public function bulkDelete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:enquiries,id'],
        ]);

        $count = Enquiry::whereIn('id', $validated['ids'])->delete();

        return ApiResponse::ok(['deleted' => $count]);
    }

    public function facebookLeads(Request $request): JsonResponse
    {
        $paginator = $this->enquiries->list(
            ['source' => 'Facebook'] + $request->only(['status', 'search']),
            $request->integer('per_page', 25),
        );

        return ApiResponse::ok($paginator->items(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function export(Request $request): mixed
    {
        return app(EnquiryController::class)->export($request);
    }

    public function exportSelected(Request $request): mixed
    {
        return app(EnquiryController::class)->exportSelected($request);
    }

    public function import(Request $request, LeadDistributionService $leadDistribution): mixed
    {
        return app(EnquiryController::class)->import($request, $leadDistribution);
    }

    public function downloadSample(): mixed
    {
        return app(EnquiryController::class)->downloadSample();
    }
}

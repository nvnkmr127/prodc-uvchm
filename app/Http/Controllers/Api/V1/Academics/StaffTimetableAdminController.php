<?php

namespace App\Http\Controllers\Api\V1\Academics;

use App\Http\Controllers\Admin\ClassroomController;
use App\Http\Controllers\Admin\EventController;
use App\Http\Controllers\Admin\HolidayController;
use App\Http\Controllers\Admin\TimeSlotController;
use App\Http\Controllers\Admin\TimetableController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Classroom;
use App\Models\Event;
use App\Models\Holiday;
use App\Models\TimeSlot;
use App\Models\Timetable;
use App\Services\Academics\StaffAcademicsAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffTimetableAdminController extends Controller
{
    public function __construct(
        private readonly StaffAcademicsAdminService $academics,
    ) {}

    public function classrooms(Request $request): JsonResponse
    {
        $p = $this->academics->listClassrooms($request->integer('per_page', 25));

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function storeClassroom(Request $request): mixed
    {
        return app(ClassroomController::class)->store($request);
    }

    public function showClassroom(Classroom $classroom): JsonResponse
    {
        return ApiResponse::ok($classroom);
    }

    public function updateClassroom(Request $request, Classroom $classroom): mixed
    {
        return app(ClassroomController::class)->update($request, $classroom);
    }

    public function destroyClassroom(Classroom $classroom): mixed
    {
        return app(ClassroomController::class)->destroy($classroom);
    }

    public function events(Request $request): JsonResponse
    {
        $p = $this->academics->listEvents($request->integer('per_page', 25));

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function storeEvent(Request $request): mixed
    {
        return app(EventController::class)->store($request);
    }

    public function showEvent(Event $event): JsonResponse
    {
        return ApiResponse::ok($event);
    }

    public function updateEvent(Request $request, Event $event): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);
        $event->update($validated);

        return ApiResponse::ok($event->fresh());
    }

    public function destroyEvent(Event $event): mixed
    {
        return app(EventController::class)->destroy($event);
    }

    public function holidays(Request $request): JsonResponse
    {
        $p = $this->academics->listHolidays($request->integer('per_page', 25));

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function storeHoliday(Request $request): mixed
    {
        return app(HolidayController::class)->store($request);
    }

    public function showHoliday(Holiday $holiday): JsonResponse
    {
        return ApiResponse::ok($holiday);
    }

    public function updateHoliday(Request $request, Holiday $holiday): mixed
    {
        return app(HolidayController::class)->update($request, $holiday);
    }

    public function destroyHoliday(Holiday $holiday): mixed
    {
        return app(HolidayController::class)->destroy($holiday);
    }

    public function timeSlots(Request $request): JsonResponse
    {
        $p = $this->academics->listTimeSlots($request->integer('per_page', 25));

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function storeTimeSlot(Request $request): mixed
    {
        return app(TimeSlotController::class)->store($request);
    }

    public function showTimeSlot(TimeSlot $timeSlot): JsonResponse
    {
        return ApiResponse::ok($timeSlot);
    }

    public function updateTimeSlot(Request $request, TimeSlot $timeSlot): mixed
    {
        return app(TimeSlotController::class)->update($request, $timeSlot);
    }

    public function destroyTimeSlot(TimeSlot $timeSlot): mixed
    {
        return app(TimeSlotController::class)->destroy($timeSlot);
    }

    public function timeSlotDropdown(): mixed
    {
        return app(TimeSlotController::class)->getForDropdown();
    }

    public function timeSlotBulkAction(Request $request): mixed
    {
        return app(TimeSlotController::class)->bulkAction($request);
    }

    public function timeSlotExport(): mixed
    {
        return app(TimeSlotController::class)->export();
    }

    public function generateTimeSlots(Request $request): mixed
    {
        return app(TimeSlotController::class)->generateSlots($request);
    }

    public function generateTimeSlotsForm(): mixed
    {
        return app(TimeSlotController::class)->showGenerateForm();
    }

    public function storeTimetable(Request $request): mixed
    {
        return app(TimetableController::class)->store($request);
    }

    public function showTimetable(Timetable $timetable): JsonResponse
    {
        return ApiResponse::ok($timetable);
    }

    public function updateTimetable(Request $request, Timetable $timetable): mixed
    {
        return app(TimetableController::class)->update($request, $timetable);
    }

    public function destroyTimetable(Timetable $timetable): mixed
    {
        return app(TimetableController::class)->destroy($timetable);
    }

    public function bulkDeleteTimetable(Request $request): JsonResponse
    {
        $validated = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer', 'exists:timetables,id']]);
        $count = Timetable::whereIn('id', $validated['ids'])->delete();

        return ApiResponse::ok(['deleted' => $count]);
    }

    public function bulkMoveTimetable(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:timetables,id'],
            'schedule_date' => ['required', 'date'],
        ]);
        $count = Timetable::whereIn('id', $validated['ids'])->update(['schedule_date' => $validated['schedule_date']]);

        return ApiResponse::ok(['updated' => $count]);
    }

    public function deleteTimetableClass(int $id): mixed
    {
        return app(TimetableController::class)->deleteClass($id);
    }

    public function timetableConflicts(Request $request): mixed
    {
        return app(TimetableController::class)->conflicts($request);
    }

    public function timetableEvents(Request $request): mixed
    {
        return app(TimetableController::class)->events($request);
    }

    public function exportTimetable(Request $request, string $format): JsonResponse
    {
        $p = $this->academics->listTimetable(
            $request->filled('batch_id') ? $request->integer('batch_id') : null,
            $request->filled('date') ? $request->string('date')->trim()->toString() : null,
            50,
        );

        return ApiResponse::ok(['format' => $format, 'entries' => $p->items()]);
    }

    public function generateTimetable(Request $request): mixed
    {
        return app(TimetableController::class)->generate($request);
    }

    public function generateLabTimetable(Request $request): mixed
    {
        return app(TimetableController::class)->generate($request);
    }

    public function timetableHub(Request $request): mixed
    {
        return app(TimetableController::class)->hub($request);
    }

    public function exportTimetableHubPdf(Request $request): JsonResponse
    {
        return $this->exportTimetable($request, 'pdf');
    }

    public function manualUpdateTimetable(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:timetables,id'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $row = Timetable::findOrFail((int) $validated['id']);
        $row->update(array_filter([
            'classroom_id' => $validated['classroom_id'] ?? null,
            'user_id' => $validated['user_id'] ?? null,
        ], fn ($v) => $v !== null));

        return ApiResponse::ok($row->fresh());
    }

    public function moveTimetable(Request $request): mixed
    {
        return app(TimetableController::class)->move($request);
    }

    public function timetablePdf(Request $request): JsonResponse
    {
        return $this->exportTimetable($request, 'pdf');
    }

    public function quickScheduleTimetable(Request $request): mixed
    {
        return app(TimetableController::class)->quickSchedule($request);
    }

    public function conflictReport(Request $request): mixed
    {
        return app(TimetableController::class)->conflicts($request);
    }

    public function utilizationReport(Request $request): JsonResponse
    {
        return ApiResponse::ok(['total_entries' => Timetable::count()]);
    }

    public function timetableToday(Request $request): mixed
    {
        return app(TimetableController::class)->today($request);
    }

    public function testLabGeneration(Request $request): JsonResponse
    {
        return ApiResponse::ok(['status' => 'ok']);
    }
}

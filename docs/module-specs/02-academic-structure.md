# Module 02: Academic Structure — Micro-Level Functional Specification

> **Source of Truth**: Generated directly from the UVCHM Laravel 11 ERP codebase at `/Users/naveenadicharla/Documents/test/prodc-uvchm`.
> Cross-checked against [ACADEMIC_YEARS.md](file:///Users/naveenadicharla/Documents/test/prodc-uvchm/ACADEMIC_YEARS.md) and [docs/ADMIN_BATCHES.md](file:///Users/naveenadicharla/Documents/test/prodc-uvchm/docs/ADMIN_BATCHES.md).

---

## 1. Module Overview

Module 02 (**Academic Structure**) defines the institutional skeleton of the UVCHM ERP: academic years, courses, course terms, subjects, batches, faculty-subject assignments, classrooms/labs, time slots, timetables, practical/lab groups, syllabus items, internal marks, holidays, events, and the unified calendar.

It serves three surfaces:
1. **Web Admin (`/admin/*`)** — Blade-based management console protected by `auth`, `permission:view backend`, and module-specific Spatie permissions (`manage courses`, `manage hr`, `manage timetable`, `manage lab allocation`).
2. **Staff Mobile API (`/api/v1/staff/*`)** — Protected by `auth:sanctum` + `abilities:staff` plus role/permission middleware.
3. **Student / Parent Mobile API (`/api/v1/*` and `/api/v1/parent/*`)** — Read-only views of timetable, syllabus progress, internal marks, and active faculty directory.

---

## 2. Features & Sub-Features

| Feature | Sub-Features | Web | Staff API | Student/Parent API |
| --- | --- | --- | --- | --- |
| **Academic Years** | CRUD, overlap check, set system current year, session viewing-year switch, auto-switch CLI, health-check CLI | Yes | Yes (mixed JSON/web-delegated) | Indirect (scoping) |
| **Courses** | CRUD, enrollment prefix, duration (years/months), max batch size, fee sum display | Yes | Yes | Via `/catalog` (separate) |
| **Course Structure (Terms)** | Add/delete ordered `Academic` or `Training` terms per course | Yes | Yes | Read via syllabus/marks |
| **Course–Subject Mapping** | Checkbox sync of subjects per course (`course_subject`) | Yes | Yes | Read via syllabus |
| **Subjects** | CRUD, `requires_lab` flag, AJAX assign/remove faculty | Yes | Yes | Read via syllabus/marks/timetable |
| **Batches** | CRUD, status enum, internship toggle, student sync (capacity & course guard), graduation (marks students `graduated` & batch `completed`) | Yes | Yes | Implicit via `student.batch_id` |
| **Faculty** | CRUD (staff role), leave balance init, biometric mapping (list/bulk/import/export/auto-generate), subject sync | Yes | Yes (HR/academics) | Read-only directory |
| **Classrooms / Labs** | CRUD (`lecture`, `lab`, `auditorium`), capacity | Yes | Yes | Read via timetable |
| **Time Slots** | CRUD, overlap conflict check, bulk generator, CSV export, bulk activate/deactivate/delete, dropdown AJAX | Yes | Yes | Read via timetable |
| **Timetables** | CRUD, today view, hub calendar, drag-and-drop move, conflict checks, bulk delete/move, manual update | Partial | Partial (some stubs) | Weekly read |
| **Lab Allocation (Practical Groups)** | Automated chunk allocation, manual student add/remove, utilization stats, group manage view | Yes | Yes (exports return JSON) | Implicit |
| **Syllabus Items** | Create unit items, toggle completion with timestamp/user | No web UI | Yes | Read with progress % |
| **Internal Marks** | Record theory/practical marks with remarks and assessment date | No web UI | Yes | Read with summary % |
| **Holidays** | CRUD, unique date, displayed on unified calendar | Yes | Yes | Indirect |
| **Events** | List/create/delete events linked to course/subject/faculty/classroom | Partial | Partial | No |
| **Unified Calendar** | Combines holidays + enquiry follow-ups (30d past to 90d future), drag-and-drop reschedule | Yes | Yes | No |

---

## 3. Functional Logic

### 3.1 Academic Years
- **Web Routes** (`routes/web.php:211-213`, middleware: `auth`, `permission:view backend`):
  - `Route::resource('academic-years', AcademicYearController::class)` → `index`, `create`, `store`, `edit`, `update`, `destroy` (no `show` method).
  - `POST /admin/academic-year/switch` (`admin.academic-years.switch`) → `AcademicYearController@switch` sets `session(['selected_academic_year_id' => $request->academic_year_id])`.
  - `POST /admin/academic-years/{academicYear}/set-current` (`admin.academic-years.set-current`) → `AcademicYearController@setCurrent` clears `is_current` on all rows, sets target `is_current = true`, and syncs `session(['selected_academic_year_id' => $academicYear->id])`.
- **Staff API** (`routes/api_v1_staff.php:250-256`, middleware: `role:staff|faculty|super-admin|admin|college-admin`):
  - `GET /academic-years` → `StaffAcademicStructureController@academicYears` → `StaffAcademicsAdminService::listAcademicYears()`.
  - `GET /academic-years/{academic_year}` → `showAcademicYear()` (JSON).
  - `POST /academic-years`, `PUT|PATCH /academic-years/{academic_year}`, `DELETE /academic-years/{academic_year}`, `POST /academic-year/switch`, `POST /academic-years/{academicYear}/set-current` → **delegate directly to `AcademicYearController`**, returning redirects instead of JSON.
- **Service** (`app/Services/AcademicYearService.php`):
  - `getCurrentAcademicYear()`: caches `AcademicYear::where('is_current', true)->first()` under key `academic_year_current` (TTL `3600s`); throws `MissingAcademicYearException` if absent.
  - `getActiveAcademicYearId()`: returns `session('selected_academic_year_id')`, else falls back to `getCurrentAcademicYear()->id`.
  - `resolveAcademicYearName($id)`: caches `AcademicYear::find($id)?->name` under `academic_year_name_{id}` (TTL `3600s`).
  - `clearCache()`: forgets `academic_year_current` only (individual name caches are not invalidated).
- **Commands**:
  - `academic-year:auto-switch` (`app/Console/Commands/AutoSwitchAcademicYear.php`): finds latest `auto_switch_enabled = true`, `start_date <= today`, `is_current = false` year, flips `is_current` in transaction, creates a `SystemNotification` for `user_id = 1`. **Not scheduled in `routes/console.php`.**
  - `app:health-check-academic-year` (`app/Console/Commands/HealthCheckAcademicYear.php`): verifies exactly one `is_current = true` row and that `AcademicYearService::getCurrentAcademicYear()` matches `getActiveAcademicYearId()`.

### 3.2 Courses, Terms & Course–Subject Mapping
- **Web Routes** (`routes/web.php:324, 344-360`, middleware: `permission:manage courses`):
  - `Route::resource('courses', CourseController::class)` → `show()` redirects to `edit()`. `index()` loads `batches.students`, `withCount('batches')`, and `withSum('feeStructures', 'total_amount')`. `destroy()` blocks if `batches()->count() > 0`.
  - `GET /courses/{course}/structure` → `CourseStructureController@show`.
  - `POST /courses/{course}/structure` → `CourseStructureController@store` (enforces unique `sequence` per course).
  - `DELETE /course-terms/{term}` → `CourseStructureController@destroy`.
  - `GET /courses/{course}/subjects/edit` → `CourseSubjectController@edit`.
  - `PUT /courses/{course}/subjects` → `CourseSubjectController@update` (`$course->subjects()->sync(...)`).
- **Staff API** (`routes/api_v1_staff.php:369-378`, middleware: `permission:manage courses`):
  - `GET /courses`, `POST /courses`, `GET /courses/{course}`, `GET /courses/{course}/structure`, `GET /courses/{course}/terms`, `GET /courses/{course}/lab-prerequisites` (subjects with `requires_lab = true`) return JSON via `ApiResponse::ok()`.
  - `PUT|PATCH /courses/{course}`, `DELETE /courses/{course}`, `POST /courses/{course}/structure`, `DELETE /course-terms/{term}`, `PUT /courses/{course}/subjects` delegate directly to web controllers.

### 3.3 Subjects & Faculty–Subject Assignment
- **Web Routes** (`routes/web.php:325, 363-371, 529-534`):
  - `Route::resource('subjects', SubjectController::class)` (`permission:manage courses`).
  - `GET /subjects/{subject}/faculty-data` → `SubjectController@getFacultyData` (JSON: assigned + all `staff`).
  - `POST /subjects/{subject}/assign-faculty` → `SubjectController@assignFaculty` (checks `hasRole('staff')` and duplicate).
  - `POST /subjects/{subject}/remove-faculty` → `SubjectController@removeFaculty`.
  - `GET|PUT /faculty/{user}/subjects` (`permission:manage hr`) → `FacultySubjectController@edit` / `update` (syncs subjects, checks `hasRole('staff')`).
- **Staff API** (`routes/api_v1_staff.php:380-387, 452-454`):
  - `GET /subjects`, `POST /subjects`, `GET /subjects/{subject}` return JSON.
  - `updateSubject`, `destroySubject`, `assignSubjectFaculty`, `subjectFacultyData`, `removeSubjectFaculty`, `updateFacultySubjects` delegate to web controllers.

### 3.4 Batches
- **Web Routes** (`routes/web.php:326-341`, middleware: `permission:manage courses`):
  - `Route::resource('batches', BatchController::class)` → `index`, `store`, `update`, `destroy`.
  - `GET /batches/{batch}/manage-students` → `BatchController@manageStudents` (uses `withoutGlobalScope('academic_year')`).
  - `POST /batches/{batch}/sync-students` → `BatchController@syncStudents`.
  - `POST /batches/{batch}/graduate` → `BatchController@graduate`.
  - `POST /batches/{batch}/toggle-internship` → `BatchController@toggleInternship` (AJAX JSON).
- **Staff API** (`routes/api_v1_staff.php:358-367, 456-458`):
  - `GET /batches`, `POST /batches`, `GET /batches/{batch}`, `GET /batches/{batch}/practical-groups`, `GET /v1/admin/batches` (`permission:manage students`) return JSON.
  - `updateBatch`, `destroyBatch`, `graduateBatch`, `manageBatchStudents`, `syncBatchStudents`, `toggleBatchInternship` delegate to `BatchController`.

### 3.5 Faculty
- **Web Routes** (`routes/web.php:498-506`, middleware: `permission:manage hr`):
  - Biometric routes defined **before** resource: `biometric-mapping` (GET), `export` (GET), `import` (POST), `sample` (GET), `bulk` (POST), `auto-generate` (POST).
  - `Route::resource('faculty', FacultyController::class)->except(['show'])` (though `show()` exists on the controller).
  - `FacultyController@store`: auto-generates random `@example.com` email & 10-char password, assigns `staff` role, auto-assigns biometric code if blank, initializes `LeaveBalance` for all `LeaveType` rows for current year.
  - `FacultyController@destroy`: detaches subjects, attempts `$faculty->timetableEntries()->detach()` / `timetables()->detach()`, removes `staff` role, deletes user.
- **Student/Parent API**: `GET /api/v1/faculty` & `GET /api/v1/parent/faculty` → `StudentAcademicsController@faculty` → `AcademicsService::getFacultyDirectory()` (active `staff` users with subjects, filterable by `q`, `department`, `subject_id`).

### 3.6 Classrooms, Time Slots & Timetables
- **Web Routes** (`routes/web.php:683-752`, middleware: `permission:manage timetable`):
  - `Route::resource('classrooms', ClassroomController::class)`.
  - `Route::resource('time-slots', TimeSlotController::class)`, plus `generate/form`, `generate/bulk`, `bulk-action`, `export/csv`, `api/dropdown`.
  - Timetable routes: `hub`, `create`, `events`, `conflicts`, `today`, `store`, `generate`, `generate-lab`, `quick-schedule`, `move`, `bulk-delete`, `bulk-move`, `manual-update`, `hub/pdf`, `pdf`, `export/{format}`, `reports/utilization`, `reports/conflicts`, `edit`, `update`, `destroy`, `show`, `deleteClass`.
  - Helper routes under `permission:manage courses` (`routes/web.php:374-382`): `courses/{course}/terms`, `courses/{course}/lab-prerequisites`, `batches/{batch}/practical-groups`.
- **Staff API** (`routes/api_v1_staff.php:390-436`, middleware: `permission:manage timetable`):
  - JSON-native endpoints: `classrooms` (list/show), `events` (list/show/update), `holidays` (list/show), `time-slots` (list/show), `timetable` (show), `bulk-delete`, `bulk-move`, `export/{format}`, `hub/pdf`, `manual-update`, `pdf`, `reports/utilization`, `test-lab-generation`.
  - Remaining endpoints delegate directly to `ClassroomController`, `EventController`, `HolidayController`, `TimeSlotController`, `TimetableController`.
- **Student/Parent API** (`routes/api_v1.php:85, 126`):
  - `GET /api/v1/timetable?week=YYYY-MM-DD` & `GET /api/v1/parent/timetable?week=YYYY-MM-DD` → `StudentTimetableController@index` (Asia/Kolkata week Mon–Sun for student's `batch_id`).

### 3.7 Lab Allocation (Practical Groups)
- **Web Routes** (`routes/web.php:1193-1223`, middleware: `permission:manage lab allocation`):
  - `GET /lab-allocation` → `LabAllocationController@index`.
  - `POST /lab-allocation/automate` → `LabAllocationController@automate`.
  - `GET /lab-allocation/group/{group}/manage` → `manageGroup`.
  - `POST /lab-allocation/group/{group}/add` → `addStudentToGroup`.
  - `DELETE /lab-allocation/group/{group}/remove/{student}` → `removeStudentFromGroup`.
  - Export routes (`pdf/{batch}`, `pdf/students/{batch}`, `excel/{batch}`, `pdf/all`, `pdf/students/all`) reference methods missing from `LabAllocationController`.
- **Staff API** (`routes/api_v1_staff.php:439-450`):
  - Export endpoints (`generateExcel`, `generatePDF`, `generateStudentsPDF`, `generateAllBatchesPDF`, `generateAllBatchesStudentsPDF`) return JSON payloads of `PracticalGroup` records instead of binary PDF/Excel files.
  - Other endpoints delegate directly to `LabAllocationController`.

### 3.8 Syllabus Items & Internal Marks
- **Staff API** (`routes/api_v1_staff.php:108-110`, middleware: `role:faculty|staff|super-admin|admin|college-admin`):
  - `POST /api/v1/staff/syllabus` → `StaffAcademicsController@storeSyllabus` (`StoreSyllabusItemRequest`).
  - `PATCH /api/v1/staff/syllabus/{item}/complete` → `StaffAcademicsController@toggleSyllabusComplete` (uses `now('Asia/Kolkata')`, sets `completed_by`).
  - `POST /api/v1/staff/marks` → `StaffAcademicsController@storeMark` (`StoreMarkRequest`, sets `recorded_by`, defaults `assessed_at` to today in `Asia/Kolkata`).
- **Student/Parent API** (`routes/api_v1.php:86-87, 127-128`):
  - `GET /syllabus` / `/parent/syllabus` (optional `subject_id`, `term_id`) → `AcademicsService::getStudentSyllabus()`.
  - `GET /marks` / `/parent/marks` (optional `subject_id`, `term_id`) → `AcademicsService::getStudentMarks()`.

### 3.9 Holidays, Events & Unified Calendar
- **Web Routes**:
  - `Route::resource('holidays', HolidayController::class)` (`permission:manage timetable`).
  - `Route::resource('events', EventController::class)` (`permission:manage timetable`).
  - `GET /admin/calendar` → `UnifiedCalendarController@index` (`permission:view backend`).
  - `POST /admin/follow-up-calendar/update` → `UnifiedCalendarController@updateDate` (`permission:view backend`).
- **Staff API**:
  - `GET /api/v1/staff/calendar` & `POST /api/v1/staff/follow-up-calendar/update` → `StaffCalendarProfileController` → `UnifiedCalendarService`.
- **Service** (`app/Services/UnifiedCalendarService.php`):
  - Loads all `Holiday` rows (red `#e74a3b`, non-editable) and `Enquiry` rows with `next_follow_up_date` in `[now-30d, now+90d]` excluding `Not Interested` (scoped to `assigned_to_user_id` unless user has role `admin`/`super-admin`/`Admin`/`Super-admin`).

---

## 4. Business Logic

### 4.1 Academic Year Scoping Rules
- Governed by `App\Traits\HasAcademicYear` and `config('app.enable_academic_year_global_scope')` (`true` in `config/app.php:152`).
- Global scope applies **only** when:
  1. `config('app.enable_academic_year_global_scope', true)` is truthy,
  2. `! app()->runningInConsole()`,
  3. `! request()->is('api/*')`.
- Active year resolution: `session('selected_academic_year_id')` → fallback to cached `academic_years.is_current = true`.
- If the model defines `$academic_year_column` (non-ID string column), `HasAcademicYear` resolves the ID to the year `name` via `AcademicYearService::resolveAcademicYearName()`.
- Route model binding (`resolveRouteBindingQuery`) strips the `academic_year` global scope so direct URL edits work across years.
- `Batch` uses `HasAcademicYear`; `Timetable` and `PracticalGroup` do **not** use the trait (they provide manual `forAcademicYear` / `forCurrentYear` scopes).

### 4.2 Academic Year Overlap & Auto-Switch Rules
- `AcademicYear::checkOverlap($start, $end, $excludeId)` checks three conditions:
  - existing `start_date` between `[$start, $end]`,
  - existing `end_date` between `[$start, $end]`,
  - existing range fully encloses `[$start, $end]` (`start_date <= $start AND end_date >= $end`).
- Only one year should be `is_current = true`; `store()`, `update()` (when checked), `setCurrent()`, and `AutoSwitchAcademicYear` mass-reset `is_current = false` before enabling the target row inside `DB::transaction()`.
- `AcademicYearController@update` allows unchecking `is_current` without assigning a replacement, which can leave **zero** current years.
- `auto-switch` picks the row with `auto_switch_enabled = true`, `start_date <= today`, `is_current = false` ordered by `start_date desc`.

### 4.3 Course Term & Batch Rules
- Each `CourseTerm` has `type` in `Academic | Training` and a unique `sequence` (>= 1) per course enforced in `CourseStructureController@store`.
- **Batch Capacity & Integrity** (`BatchController@syncStudents`):
  - Blocks if `count($assignedStudentIds) > $batch->course->max_batch_size`.
  - Blocks if any assigned student has `students.course_id != $batch->course_id`.
- **Batch Graduation** (`BatchController@graduate`):
  - Computes count of graduating active students with outstanding fees (`max(0, amount - concession_amount - paid_amount) > 0`) as an informational note only (never blocks graduation).
  - In a transaction: updates `active` students in batch to `graduated` and sets `batch.status = 'completed'`.
- **Batch Internship Toggle** (`BatchController@toggleInternship`):
  - Flips `is_on_internship`; sets `internship_start_date = now()` when turning ON, `null` when turning OFF.
- **Batch Deletion Guard** (`BatchController@destroy`):
  - Blocks deletion if batch has `students`, `timetableEntries`, or a `feeStructure`.

### 4.4 Time Slot Overlap & Bulk Generation
- `TimeSlotController` checks overlap against existing slots using half-open boundaries:
  - new starts inside existing (`start_time <= $newStart AND end_time > $newStart`),
  - new ends inside existing (`start_time < $newEnd AND end_time >= $newEnd`),
  - new completely encloses existing (`start_time >= $newStart AND end_time <= $newEnd`).
- Bulk generation iterates from `start_time` in increments of `duration + break_duration` while `$current + duration <= $end`, skipping conflicting intervals and naming slots `{prefix} {n}`.

### 4.5 Timetable Clash Rules
- **Model-level (`Timetable::hasConflicts()` / `getConflicts()`)**:
  - Filters by `(schedule_date, time_slot_id, academic_year_id)`.
  - Flags clash on same `user_id` (faculty) OR same `classroom_id`.
  - For **regular classes** (`is_lab_session = false`): clashes with any entry for the same `batch_id`.
  - For **lab sessions** (`is_lab_session = true`) with a `practical_group_id`: clashes only with regular classes (`is_lab_session = false`) of the same `batch_id` (allowing parallel lab groups in the same batch/slot in different rooms/faculty).
- **Controller-level (`TimetableController::checkSchedulingConflicts()`)**:
  - Checks `(schedule_date, time_slot_id)` without `academic_year_id` and **has a query-builder mutation bug** (see Section 12 & 13).

### 4.6 Lab / Practical Grouping Logic
- `LabAllocationController@automate`:
  - Fetches `Classroom::where('type', 'lab')->orderBy('name')`.
  - Fetches active students in the batch who are **not** in any `PracticalGroup` for the given `academic_year_id`.
  - Splits students into chunks of `lab_capacity` (default `30`, validated `10..50`).
  - Assigns chunk `i` to lab `i` (`{batch} - {lab} - Group {i+1}`); warns (does not block) if chunk exceeds `lab->capacity`; stops if fewer labs than chunks.
  - Requires `force_recreate` checkbox if groups already exist for `(batch_id, academic_year_id)`.
- Manual assignment (`PracticalGroup::canAddStudent()` & `LabAllocationController@addStudentToGroup`):
  - Enforces one practical group per student per academic year.
  - Warns (does not block) when group reaches lab capacity.
  - `PracticalGroup::status` attribute thresholds by utilization %: `>= 95` (`full`/`danger`), `>= 80` (`high`/`warning`), `>= 50` (`medium`/`info`), `< 50` (`low`/`secondary`).

### 4.7 Syllabus Progress & Marks Calculations (`AcademicsService`)
- Syllabus progress: `round((completed_units / total_units) * 100, 1)` (0.0 if `total_units === 0`), computed both overall and per subject.
- Marks summary buckets: `theory` (`assessment_type === 'theory'`), `practical` (`assessment_type === 'practical'`), and `overall` (all records).
- Each bucket returns `count`, `obtained` (`round(sum, 2)`), `max` (`round(sum, 2)`), and `percentage` (`max > 0 ? round((obtained / max) * 100, 1) : null`).
- Per-record percentage: `max_marks > 0 ? round((marks_obtained / max_marks) * 100, 1) : 0.0`.

---

## 5. Options & Configurations

| Option / Config | Location | Default / Allowed Values |
| --- | --- | --- |
| `app.enable_academic_year_global_scope` | `config/app.php:152` | `true` |
| Timezone for API "today" / timestamps | `StaffAcademicsController`, `StudentTimetableController` | `Asia/Kolkata` |
| Academic year cache keys & TTL | `AcademicYearService` | `academic_year_current`, `academic_year_name_{id}`, TTL `3600s` |
| `Batch.status` enum | DB migration / `BatchController` | `active`, `inactive`, `completed`, `cancelled` (default `active`) |
| `CourseTerm.type` | `CourseStructureController` | `Academic`, `Training` |
| `Classroom.type` | `ClassroomController` | Intended: `lecture`, `lab`, `auditorium` (first validate blocks `auditorium`) |
| `Mark.assessment_type` | `StoreMarkRequest` | `theory`, `practical` (DB default `theory`) |
| `LabAllocation.lab_capacity` | `LabAllocationController@automate` | Default `30`, validated `10..50` |
| Timetable calendar colors | `TimetableController@getEventColor` | Lab: `#28a745`, Regular: `#007bff` |
| Unified calendar colors | `UnifiedCalendarService` | Holiday: `#e74a3b`; Enquiries: `New #4e73df`, `Contacted #36b9cc`, `Interested #f6c23e`, `Follow-up #fd7e14`, `Admitted #1cc88a`, `Not Interested #858796` |
| API pagination | `StaffAcademicsAdminService` | Default `25`, clamped `1..50` |

---

## 6. User Workflows

1. **Annual Rollover**: Create Academic Year (`store`) → optionally enable `auto_switch_enabled` → set as current (`set-current` or edit checkbox) → verify via `php artisan app:health-check-academic-year`.
2. **Course Setup**: Create Course → configure ordered Terms (`structure`) → link Subjects (`courses/{course}/subjects/edit`) → assign Faculty to Subjects (from either Subjects page or Faculty page).
3. **Batch Lifecycle**: Create Batch (year + course + dates) → `manage-students` / `sync-students` → optionally toggle internship (`toggle-internship`) → run Lab Allocation (`lab-allocation/automate`) → schedule Timetables → at completion, `graduate` (students → `graduated`, batch → `completed`).
4. **Time Slot & Timetable Scheduling**: Generate Time Slots in bulk (`time-slots/generate/bulk`) → create/edit/move timetable entries → monitor conflicts and today's classes.
5. **Syllabus & Marks (API)**: Staff creates syllabus units (`POST /staff/syllabus`) → toggles unit complete as taught (`PATCH /staff/syllabus/{item}/complete`) → records marks (`POST /staff/marks`) → Student/Parent views progress & breakdown (`GET /syllabus`, `GET /marks`).
6. **Calendar Management**: Manage Holidays (`admin/holidays`) and Enquiries → view combined feed in Unified Calendar (`admin/calendar`) → drag follow-ups to reschedule.

---

## 7. Input & Output

- **Web Admin**: Standard HTML form posts with session flash messages (`success`, `error`, `warning`, `info`). AJAX endpoints return raw JSON (`toggleInternship`, `SubjectController` faculty actions, `TimeSlotController` ajax/conflict/dropdown, `TimetableController` events/move/conflicts, `UnifiedCalendarController` updateDate, `LabAllocationController` getStats).
- **Student/Parent & JSON-native Staff APIs**: `{success, data, error, meta}` envelope via `App\Http\Responses\ApiResponse`.
- **Key API Payloads**:
  - `GET /api/v1/timetable`: `{week_start, week_end, entries: [{id, date, start_time, end_time, subject, classroom, faculty, is_lab_session, notes}]}`.
  - `GET /api/v1/syllabus`: `{course, summary: {total_units, completed_units, progress_percent}, terms[], subjects: [{..., marks_summary, items[]}]}`.
  - `GET /api/v1/marks`: `{summary: {theory, practical, overall}, records: [{..., percentage, assessed_at}]}`.
  - `GET /api/v1/faculty`: `{departments[], faculty: [{id, name, department, email, phone, is_available, subjects[]}]}`.
  - `POST /api/v1/staff/syllabus`: `StoreSyllabusItemRequest` (`course_id`, `course_term_id?`, `subject_id`, `unit_number?`, `title`, `description?`, `hours?`, `is_practical?`).
  - `POST /api/v1/staff/marks`: `StoreMarkRequest` (`student_id`, `subject_id`, `course_term_id?`, `assessment_type`, `exam_name`, `marks_obtained`, `max_marks`, `remarks?`, `assessed_at?`).

---

## 8. Validations & Error Handling

| Entity | Key Validation Rules |
| --- | --- |
| `AcademicYear` | `name` unique; `start_date` date; `end_date` after `start_date`; custom overlap check |
| `Course` | `name` unique; `code` unique nullable; `duration_in_years` 0.5–10; `duration_months` 1–120; `max_batch_size` 1–200 (API store is looser & skips unique checks) |
| `CourseTerm` | `name` req; `type` in `Academic,Training`; `sequence` int >= 1 unique per course |
| `Subject` | `name` req; `code` unique nullable; `requires_lab` bool (API store omits unique check on `code`) |
| `Batch` | `academic_year_id`, `course_id` exist; `end_date >= start_date`; `status` in `active,inactive,completed,cancelled` (API store makes `academic_year_id`, `start_date`, `end_date` nullable) |
| `Faculty` | `name` req; `email` unique on update; `employee_id`, `biometric_employee_code` unique; custom times `H:i`; biometric bulk regex `/^[a-zA-Z0-9\-]*$/` |
| `Classroom` | `name` req; `capacity` 1–1000 nullable; `type` `in:lecture,lab` (1st validate) then `in:lecture,lab,auditorium` (2nd validate) |
| `TimeSlot` | `start_time`/`end_time` `H:i`, `end_time > start_time`, overlap check; bulk `duration` 1–480, `break_duration` 0–120 |
| `Timetable` | `batch_id`, `subject_id`, `user_id`, `classroom_id`, `time_slot_id` exist; `schedule_date` date; `update` also requires `academic_year_id` |
| `PracticalGroup` | `automate`: `batch_id`, `academic_year_id`, `lab_capacity` (10–50); `addStudentToGroup`: `student_id` exists |
| `SyllabusItem` | `StoreSyllabusItemRequest`: `course_id`, `subject_id` exist; `unit_number`/`hours` 1–500; `title` max 255 |
| `Mark` | `StoreMarkRequest`: `marks_obtained` `>= 0` and `<= max_marks`; `max_marks` `> 0` and `<= 1000`; `assessment_type` in `theory,practical` |
| `Holiday` | `name` req; `date` unique; `description` max 500 (dropped on save) |
| `Event` | Conflicting double validation in `EventController@store` (see Section 13) |

---

## 9. Roles & Permissions

| Route Group | Middleware / Spatie Permission |
| --- | --- |
| Web `/admin/academic-years*`, `/admin/calendar`, `/admin/follow-up-calendar/update` | `auth` + `permission:view backend` |
| Web `/admin/courses*`, `subjects*`, `batches*`, `course-terms/*`, `courses/{course}/terms`, `lab-prerequisites`, `batches/{batch}/practical-groups` | `permission:manage courses` |
| Web `/admin/faculty*`, `/admin/faculty/{user}/subjects` | `permission:manage hr` |
| Web `/admin/timetable*`, `classrooms*`, `time-slots*`, `holidays*`, `events*` | `permission:manage timetable` |
| Web `/admin/lab-allocation*` | `permission:manage lab allocation` |
| Staff API `/academic-year*` | `auth:sanctum`, `abilities:staff`, `role:staff\|faculty\|super-admin\|admin\|college-admin` |
| Staff API `/courses*`, `/course-terms/*`, `/batches*`, `/subjects*` | `permission:manage courses` |
| Staff API `/classrooms*`, `/events*`, `/holidays*`, `/time-slots*`, `/timetable*` | `permission:manage timetable` |
| Staff API `/lab-allocation*` | `permission:manage lab allocation` |
| Staff API `/faculty/{user}/subjects` | `permission:manage hr` |
| Staff API `/v1/admin/batches` | `permission:manage students` |
| Staff API `/syllabus`, `/syllabus/{item}/complete`, `/marks` | `role:faculty\|staff\|super-admin\|admin\|college-admin` |
| Staff API `/calendar`, `/follow-up-calendar/update` | `auth:sanctum`, `abilities:staff` (scoping checks `admin`/`super-admin`/`Admin`/`Super-admin` inside service) |
| Student / Parent API `/timetable`, `/syllabus`, `/marks`, `/faculty` | `auth:sanctum`, `abilities:student` (or `abilities:parent` + `parent.student`) |

---

## 10. Dependencies & Integrations

- **Webhooks**: `WebhookEnabled` trait is attached to `AcademicYear`, `Course`, `CourseTerm`, `Subject`, `Batch`, `Classroom`, `TimeSlot`, `Timetable`, `PracticalGroup`, `Holiday`, `Event` — model mutations emit outbound webhooks. (`SyllabusItem` and `Mark` do not use it.)
- **Activity Log (Spatie)**: `LogsActivity` on `Course` and `Subject`; manual `activity()` calls in `Timetable` and `PracticalGroup` `boot()` hooks.
- **Fees & Admissions**: `Batch` links `hasOne(FeeStructure)` and is referenced by `Attendance`, `Student`, `Admission`, `Enquiry`, `StudentFee`, `Payment` via `academic_year_id`.
- **HR / Biometrics / Leave**: `FacultyController` integrates with `FacultyBiometricMappingService` and initializes `LeaveBalance` from `LeaveType`.
- **Daily Summary Webhook**: Reads `Batch.is_on_internship` to exclude internship cohorts from active attendance counts (per `docs/ADMIN_BATCHES.md`).
- **Notifications**: `AutoSwitchAcademicYear` creates a `SystemNotification` row for `user_id = 1`.

---

## 11. Database & Data Flow

| Table | Key Columns & FKs |
| --- | --- |
| `academic_years` | `id`, `name` (unique), `start_date`, `end_date`, `is_current`, `auto_switch_enabled` |
| `courses` | `id`, `name`, `code`, `enrollment_prefix`, `duration_in_years`, `duration_months`, `max_batch_size`, `description` |
| `course_terms` | `id`, `course_id` (FK), `name`, `type`, `sequence` |
| `subjects` | `id`, `name`, `code`, `requires_lab` |
| `course_subject` | pivot (`course_id`, `subject_id`) |
| `subject_user` | pivot (`subject_id`, `user_id`, timestamps) |
| `batches` | `id`, `course_id` (FK cascade), `academic_year_id` (FK cascade), `name`, `start_date`, `end_date`, `status` (enum), `is_on_internship`, `internship_start_date` |
| `classrooms` | `id`, `name`, `capacity`, `type` |
| `time_slots` | `id`, `start_time`, `end_time`, `name`, `duration`, `is_active`, `sort_order`, `description` (last 5 missing from `$fillable`) |
| `timetables` | `id`, `batch_id`, `practical_group_id`, `subject_id`, `user_id`, `classroom_id`, `time_slot_id`, `academic_year_id`, `schedule_date`, `is_lab_session`, `notes` |
| `practical_groups` | `id`, `name`, `batch_id`, `classroom_id`, `academic_year_id`, `is_active`, `description` |
| `practical_group_student` | pivot (`practical_group_id`, `student_id`, timestamps) |
| `syllabus_items` | `id`, `course_id` (FK cascade), `course_term_id` (FK nullOnDelete), `subject_id` (FK cascade), `unit_number`, `title`, `description`, `hours`, `is_practical`, `is_completed`, `completed_at`, `completed_by` |
| `marks` | `id`, `student_id` (FK cascade), `subject_id` (FK cascade), `course_term_id` (FK nullOnDelete), `assessment_type`, `exam_name`, `marks_obtained`, `max_marks`, `remarks`, `recorded_by`, `assessed_at` |
| `holidays` | `id`, `name`, `date` |
| `events` | `id`, `name`, `course_id`, `subject_id`, `user_id`, `classroom_id`, `event_date`, `start_time`, `end_time` |

**Core relationship chain**:
`AcademicYear 1─* Batch *─1 Course 1─* CourseTerm`
`Course *─* Subject *─* User(staff)`
`Batch 1─* Student`, `Batch 1─* PracticalGroup *─* Student`, `Batch 1─* Timetable`
`Timetable` links `Batch`, `PracticalGroup?`, `Subject`, `User`, `Classroom`, `TimeSlot`, `AcademicYear`.

---

## 12. Edge Cases

- **Zero current academic year**: Unchecking `is_current` on the active year in `AcademicYearController@update` leaves no current year, causing `AcademicYearService::getCurrentAcademicYear()` to throw `MissingAcademicYearException` (caught silently in `HasAcademicYear` and `Timetable`).
- **Stale academic-year name cache**: `AcademicYearService::clearCache()` clears `academic_year_current` but not `academic_year_name_{id}`.
- **Session vs explicit filter mismatch**: On `BatchController@index`, combining session `selected_academic_year_id` global scope with an explicit `academic_year_id` query param `AND`s both conditions and returns empty results when they differ.
- **Unassigned students across years**: `BatchController@manageStudents` / `syncStudents` deliberately bypass the `academic_year` global scope.
- **Over-capacity lab groups**: Both `LabAllocationController@automate` and `addStudentToGroup` warn on capacity overflow but **still insert** the student(s).
- **Lab allocation shortage**: If more student chunks exist than `lab` classrooms, remaining students are skipped with a report warning.
- **Timetable `store()` missing `academic_year_id`**: Does not populate `academic_year_id`, does not check conflicts, and redirects to non-existent route name `timetable.index`.
- **UnifiedCalendarService unknown status**: `$statusColors[$enquiry->status]` has no fallback (`??`), causing an undefined array key warning if an unexpected status appears.
- **Holiday creation/update**: `description` is validated in `HolidayController` but not in `$fillable` or DB schema.
- **API `storeBatch` / `storeCourse` / `storeSubject`**: Looser validation than web controllers (e.g., `Batch` allows null `academic_year_id`, `start_date`, `end_date`; `Course` and `Subject` omit uniqueness checks).

---

## 13. Existing Functionality Verification

### Feature Checklist
- [x] Academic year CRUD, overlap detection, session switch, `set-current`, auto-switch & health-check commands exist.
- [x] Course CRUD, term structure CRUD, course–subject sync exist.
- [x] Subject CRUD and faculty–subject assignment exist.
- [x] Batch CRUD, student sync (with capacity & course checks), internship toggle, and graduation exist.
- [x] Faculty CRUD, biometric mapping (list/bulk/import/export/auto-gen), and leave balance init exist.
- [x] Classroom CRUD, TimeSlot CRUD + bulk generator + CSV export exist.
- [x] Timetable CRUD, hub, events, today view, move exist (with bugs below).
- [x] Lab allocation automation and manual group management exist.
- [x] Syllabus items and internal marks APIs (staff write, student/parent read) exist.
- [x] Holidays CRUD and Unified Calendar (web + staff API) exist.

### Discrepancies, Bugs & Gaps Found in Code
1. **Staff API returns Blade views / redirects**: `StaffAcademicStructureController`, `StaffLabAllocationController`, and `StaffTimetableAdminController` delegate dozens of endpoints directly to Admin web controllers, violating the `AGENTS.md` rule *"Never return Blade from an API"*.
2. **Broken `TimetableController` queries & conflict logic**:
   - Queries non-existent `is_active` column on `Batch`, `Subject`, and `Classroom` (`TimetableController.php:46,61-64,173-176,294`).
   - `FacultySubjectController.php:27,82` also queries non-existent `Subject.is_active`.
   - `checkSchedulingConflicts()` (`TimetableController.php:356-386`) mutates the same `$query` object across faculty, classroom, and batch checks, turning OR checks into AND checks.
   - `store()` omits `academic_year_id`, skips conflict checks, writes non-fillable `status`, and redirects to missing route `timetable.index`.
   - `generate()`, `quickSchedule()`, and `conflicts()` are unimplemented stubs.
   - `routes/web.php` registers 12 `TimetableController` methods and 5 `LabAllocationController` export methods that do **not** exist in those controllers.
3. **`TimeSlot` model incomplete**: `TimeSlot::$fillable` contains only `['start_time', 'end_time']` (dropping `name`, `duration`, `is_active`, `sort_order`, `description` on mass assignment), and `TimeSlot` lacks the `timetables()` relationship called by `TimeSlotController::destroy()` and `bulkAction()`.
4. **`ClassroomController` double validation**: Both `store()` and `update()` validate `type` as `in:lecture,lab` before validating `in:lecture,lab,auditorium`, blocking `auditorium`.
5. **`EventController` double validation & missing CRUD**: `store()` has two conflicting `$request->validate()` blocks; `edit`, `update`, and `show` are missing despite `Route::resource`. Meanwhile `StaffTimetableAdminController::updateEvent()` validates `title, description, start_date, end_date`, none of which exist on `Event`.
6. **`FacultyController::destroy()` invalid detach**: Calls `$faculty->timetableEntries()->detach()` / `timetables()->detach()`, which is invalid for a `hasMany` relationship.
7. **`Holiday` description mismatch**: Validated in `HolidayController` but absent from `Holiday::$fillable` and migrations.
8. **`docs/ADMIN_BATCHES.md` is outdated on 4 items**: `BatchController` has already fixed the `status` enum mismatch (`inactive`/`cancelled` now allowed, `archived` removed), added `timetableEntries`/`feeStructure` delete guards, added `max_batch_size` and course-integrity guards in `syncStudents()`, and made `graduate()` mark `batch.status = 'completed'`. However, the Edit modal internship-reset caveat from the doc should still be verified in the Blade view.
9. **`academic-year:auto-switch` not scheduled**: Exists as a CLI command, not registered in `routes/console.php` (also noted in `ACADEMIC_YEARS.md`).
10. **No Web Admin UI for `SyllabusItem` or `Mark`**: Both exist only as `/api/v1/*` and `/api/v1/staff/*` endpoints.
11. **Missing `Timetable` `HasAcademicYear` trait & `AutoSwitchAcademicYear` cache note**: `AutoSwitchAcademicYear` uses `query()->update()` before `$yearToActivate->update()` (which triggers `saved` and clears `academic_year_current`), and `ACADEMIC_YEARS.md` omits `academic_year_id` on `timetables` and `practical_groups`.
12. **API `LabAllocation` export endpoints**: Return raw JSON arrays instead of PDF/Excel files.

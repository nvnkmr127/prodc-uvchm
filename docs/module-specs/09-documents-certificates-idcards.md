# Module 09: Documents, Certificates & ID Cards — Functional Specification

> **Source of truth:** Laravel 11 ERP codebase (`/Users/naveenadicharla/Documents/test/prodc-uvchm`). All routes, methods, columns, validations, and bugs below are taken directly from inspected source files.

---

## 1. Module Overview

Module 09 handles two distinct certificate subsystems, printable student ID cards, and uploaded-file security validation for Excel/CSV imports:

1. **Admin Document Templates & Generators (Web + Staff API)**
   - **Certificate Templates** (`certificate_templates`): HTML/CSS templates with paper size, orientation, content type (`full` / `letterhead`), background image, margins (mm), and filename format.
   - **Certificate Generator**: Single-student PDF streaming and batch-level ZIP download using DomPDF (`PDF::loadHtml`).
   - **Certificate Receipt Tracking Report** (`students.is_certificate_received`, `students.certificate_type`): Tracks whether active students have physically received certificates, with course/batch/status/type filters and summary stats.
   - **ID Card Templates & Generator** (`id_card_templates`): HTML/CSS card templates rendered per batch via Blade preview (`admin.id_cards.show`).
2. **Online Learning Certificates & Public Verification (Student/Learner API + Public Web)**
   - **Automated Completion Certificates** (`student_certificates`): Issued via `CertificateService::issueIfCompleted()` when a `Student` or `Learner` completes a `LearningCourse`. Rendered via `resources/views/certificates/completion.blade.php`, stored on Cloudflare R2 (`r2` disk), appended to student resume profile, and notified via `NotificationService`.
   - **Student/Learner API**: Lists issued certificates and returns 60-second signed download URLs (`SignedFile::url()`).
   - **Public Verification**: Unauthenticated lookup at `GET /verify/{code}`.
3. **Spreadsheet Import Security Validation**
   - `App\Services\SecureFileValidator`: Reusable validator for `xlsx`, `xls`, and `csv` imports (size, extension, MIME type, magic bytes, CSV structure, Excel sheet scan, suspicious-content regexes).

> **Scope note:** Uploaded KYC/student documents (`StudentDocument`, `StudentDocumentController`, `StaffDocumentController`) are separate from this module's core template/generator/certificate-verification scope and are only cross-referenced where routes overlap.

---

## 2. Features & Sub-Features

### 2.1 Certificate Template Management
- List all certificate templates (latest first on web; ordered by `name` on staff API).
- Create, view, edit, and delete certificate templates.
- Optional background image upload (`public` disk under `certificates/backgrounds`, max 2 MB).
- Configurable layout metadata: `paper_size`, `orientation`, `content_type`, margins (`margin_top`, `margin_right`, `margin_bottom`, `margin_left`), `filename_format`, `description`.

### 2.2 Single & Bulk Certificate Generation
- **Single generation**: Pick a student and a template; renders HTML placeholders and streams a PDF (`Str::slug($student->name.'-'.$template->name).'.pdf'`).
- **Bulk generation**: Pick an active batch and a template; generates one PDF per student in memory, names each via `filename_format` placeholder rendering + `Str::slug().'.pdf'`, packs into a temporary ZIP in `storage/app/public/`, and streams it with `deleteFileAfterSend(true)`.

### 2.3 Certificate Receipt Report & Status Updates
- Lists active students (`students.status = 'active'`) with batch and course.
- Search across `name`, `enrollment_number`, `student_mobile`.
- Filter by `status` (`received` / `pending`), `certificate_type`, `course_id`, `batch_id`.
- Sort by `course`, `batch`, or any `students` column (`sort_by`, `sort_order`).
- Summary metrics: `total`, `received`, `pending`, `typeStats` (received grouped by `certificate_type`), `coursePendingStats` (pending grouped by course).
- AJAX partial rendering (`admin.reports.certificates._table` + JSON `stats`).
- Inline status update per student (`is_certificate_received`, `certificate_type`).

### 2.4 ID Card Template Management & Batch Preview Generator
- CRUD for HTML/CSS ID card templates (`id_card_templates`).
- Generator screen loads all batches (with course) and all templates; when `batch_id` and `template_id` are provided, loads all students in that batch and renders `admin.id_cards.show` with `IdCardController::renderCard()`.

### 2.5 Learning Completion Certificates & Public Verification
- Idempotent issuance per `(owner_type, owner_id, course_id)` when a course is completed (`LearningService` line 146).
- Supports both `Student` (`kind = 'student'`) and `Learner` (`kind = 'online'`) polymorphic owners.
- Generates a 10-character uppercase random `verify_code`.
- Stores PDF in R2 (`certificates/{kind}/{owner_id}/{course_id}-{code}.pdf`).
- Updates student resume profile (`profile.certificates[]`) when owner is a `Student`.
- Sends `certificate_issued` notification (`learning` channel/category).
- Student/Learner API lists certificates and generates 60-second signed URLs.
- Public web route `/verify/{code}` displays verification badge, recipient name, kind label, course title, issue date (IST), and code — or a "Not Found" state.

### 2.6 Secure File Validation (`SecureFileValidator`)
- Used by `StudentImportController`, `StudentController`, and `FacultyController` for `xlsx`, `xls`, and `csv` uploads.
- Multi-stage pipeline: basic checks (size ≤ 5 MB, extension, MIME) → magic-byte signature verification → content inspection (CSV column count & first 10 lines; Excel load & first 5 rows × columns A–J) → suspicious pattern detection.

---

## 3. Functional Logic

### 3.1 Web Routes (`routes/web.php`)

| Method | URI | Name | Middleware | Controller Action |
|---|---|---|---|---|
| `GET` | `/verify/{code}` | `public.verify` | Public | `PublicVerifyController@show` |
| `RESOURCE` | `admin/id-card-templates` | `admin.id-card-templates.*` | `permission:manage documents` | `Admin\IdCardTemplateController` (7 resource actions) |
| `GET` | `admin/id-card-generator` | `admin.id-cards.show` | `permission:manage documents` | `Admin\IdCardController@show` |
| `RESOURCE` | `admin/certificate-templates` | `admin.certificate-templates.*` | `permission:manage documents` | `Admin\CertificateTemplateController` (7 resource actions) |
| `GET` | `admin/certificate-generator` | `admin.certificate.generator.show` | `permission:manage documents` | `Admin\CertificateGeneratorController@showForm` |
| `POST` | `admin/certificate-generator/generate` | `admin.certificate.generator.generate` | `permission:manage documents` | `Admin\CertificateGeneratorController@generate` |
| `GET` | `admin/certificate-generator/bulk` | `admin.certificate-generator.bulk` | `permission:manage documents` | `Admin\CertificateGeneratorController@showBulkForm` |
| `POST` | `admin/certificate-generator/bulk` | *(unnamed)* | `permission:manage documents` | `Admin\CertificateGeneratorController@bulkGenerate` |
| `GET` | `admin/reports/certificates` | `admin.reports.certificates.index` | `permission:manage reports` | `Admin\CertificateReportController@index` |
| `POST` | `admin/reports/certificates/{student}/update-status` | `admin.reports.certificates.update-status` | `permission:manage reports` | `Admin\CertificateReportController@updateStatus` |

*(Admin routes inherit the surrounding admin prefix/name group in `routes/web.php`.)*

### 3.2 Student / Learner API Routes (`routes/api_v1.php`)

| Method | URI | Name | Controller Action |
|---|---|---|---|
| `GET` | `/api/v1/certificates` | `certificates.index` | `Api\V1\StudentCertificateController@index` |
| `GET` | `/api/v1/certificates/{certificate}/url` | `certificates.url` | `Api\V1\StudentCertificateController@url` |

*(Note: `GET /api/v1/me/id-card` and `GET /api/v1/parent/me/id-card` exist in `routes/api_v1.php` via `StudentProfileController@idCard` — outside the listed controllers.)*

### 3.3 Staff API Routes (`routes/api_v1_staff.php`)

| Method | URI | Name | Middleware | Controller Action |
|---|---|---|---|---|
| `GET` | `/api/v1/staff/reports/certificates` | `reports.certificates` | `permission:manage reports` | `StaffDocumentsTemplatesController@certificateReports` |
| `POST` | `/api/v1/staff/reports/certificates/{student}/update-status` | `reports.certificates.update-status` | `permission:manage reports` | `StaffDocumentsTemplatesController@updateCertificateReportStatus` |
| `GET` | `/api/v1/staff/certificate-generator` | `certificate-generator.index` | `permission:manage documents` | `StaffDocumentsTemplatesController@certificateGeneratorForm` |
| `GET` | `/api/v1/staff/certificate-generator/bulk` | `certificate-generator.bulk` | `permission:manage documents` | `StaffDocumentsTemplatesController@certificateGeneratorBulkForm` |
| `POST` | `/api/v1/staff/certificate-generator/bulk` | `certificate-generator.bulk.store` | `permission:manage documents` | `StaffDocumentsTemplatesController@bulkGenerateCertificates` |
| `POST` | `/api/v1/staff/certificate-generator/generate` | `certificate-generator.generate` | `permission:manage documents` | `StaffDocumentsTemplatesController@generateCertificate` |
| `GET` | `/api/v1/staff/certificate-templates` | `certificate-templates.index` | `permission:manage documents` | `StaffDocumentsTemplatesController@certificateTemplates` |
| `POST` | `/api/v1/staff/certificate-templates` | `certificate-templates.store` | `permission:manage documents` | `StaffDocumentsTemplatesController@storeCertificateTemplate` |
| `GET` | `/api/v1/staff/certificate-templates/{certificate_template}` | `certificate-templates.show` | `permission:manage documents` | `StaffDocumentsTemplatesController@showCertificateTemplate` |
| `PUT/PATCH` | `/api/v1/staff/certificate-templates/{certificate_template}` | `certificate-templates.update` | `permission:manage documents` | `StaffDocumentsTemplatesController@updateCertificateTemplate` |
| `DELETE` | `/api/v1/staff/certificate-templates/{certificate_template}` | `certificate-templates.destroy` | `permission:manage documents` | `StaffDocumentsTemplatesController@destroyCertificateTemplate` |
| `GET` | `/api/v1/staff/id-card-generator` | `id-card-generator.index` | `permission:manage documents` | `StaffDocumentsTemplatesController@idCardGenerator` |
| `GET` | `/api/v1/staff/id-card-templates` | `id-card-templates.index` | `permission:manage documents` | `StaffDocumentsTemplatesController@idCardTemplates` |
| `POST` | `/api/v1/staff/id-card-templates` | `id-card-templates.store` | `permission:manage documents` | `StaffDocumentsTemplatesController@storeIdCardTemplate` |
| `GET` | `/api/v1/staff/id-card-templates/{id_card_template}` | `id-card-templates.show` | `permission:manage documents` | `StaffDocumentsTemplatesController@showIdCardTemplate` |
| `PUT/PATCH` | `/api/v1/staff/id-card-templates/{id_card_template}` | `id-card-templates.update` | `permission:manage documents` | `StaffDocumentsTemplatesController@updateIdCardTemplate` |
| `DELETE` | `/api/v1/staff/id-card-templates/{id_card_template}` | `id-card-templates.destroy` | `permission:manage documents` | `StaffDocumentsTemplatesController@destroyIdCardTemplate` |

> **Important API note:** `StaffDocumentsTemplatesController` delegates `store*`, `update*`, `destroy*`, `idCardGenerator`, and `certificateReports` directly to the Admin web controllers, which return Blade `view()` or `redirect()` responses instead of the `{success, data, error, meta}` JSON envelope (`ApiResponse`). Only `certificateGeneratorForm`, `certificateGeneratorBulkForm`, `certificateTemplates`, `showCertificateTemplate`, `idCardTemplates`, and `showIdCardTemplate` return `ApiResponse::ok(...)`.

### 3.4 Key Service Methods
- `App\Services\Learning\CertificateService::issueIfCompleted(Model $owner, LearningCourse $course): ?StudentCertificate`
  - Checks existing row by `(owner_type, owner_id, course_id)`; returns early if already issued.
  - Determines `kind` (`'online'` if `$owner instanceof Learner`, else `'student'`).
  - Generates `verify_code = strtoupper(Str::random(10))`.
  - Renders `certificates.completion` via `Barryvdh\DomPDF\Facade\Pdf::loadView(...)` with `issuedAt = now('Asia/Kolkata')`.
  - Uploads PDF bytes to `Storage::disk('r2')->put($r2Key, $pdf->output())`.
  - Inserts `StudentCertificate` with `issued_at = now()`.
  - If `$owner instanceof Student`, fetches/creates resume via `ResumeService::getOrCreate()` and appends `$course->title` to `resume.profile['certificates']` if not already present.
  - If `$owner instanceof Student || $owner instanceof Learner`, calls `NotificationService::notify()` with type `'certificate_issued'`, title `'Certificate ready'`, category `'learning'`.
- `App\Services\Learning\CertificateService::signedUrl(StudentCertificate $certificate): ?string`
  - Returns `null` if `r2_key` is falsy; otherwise returns `SignedFile::url($certificate->r2_key, 60)`.
- `App\Services\SecureFileValidator::validateFile(UploadedFile $file, array $allowedTypes = ['xlsx', 'xls', 'csv']): array`
  - Runs `performBasicValidation()`, `validateMagicBytes()`, and `validateFileContent()`, returning `['valid' => bool, 'message'|'error' => string]`.

---

## 4. Business Logic

### 4.1 Template Placeholders

#### Certificate Templates (`CertificateGeneratorController::renderCertificate`)
Replaced via plain `str_replace` (no HTML escaping):

| Placeholder | Value |
|---|---|
| `[student_name]` | `$student->name` |
| `[enrollment_number]` | `$student->enrollment_number` |
| `[course_name]` | `$student->batch->course->name ?? 'N/A'` |
| `[batch_name]` | `$student->batch->name ?? 'N/A'` |
| `[father_name]` | `$student->father_name ?? ''` |
| `[dob]` | `$student->dob ? $student->dob->format('d-m-Y') : ''` |
| `[issue_date]` | `now()->format('F j, Y')` |
| `[college_name]` | `setting('college_name', 'My College')` |
| `[college_logo_url]` | `setting('college_logo') ? asset('storage/'.setting('college_logo')) : ''` |
| `[attendance_percentage]` | Hardcoded `'N/A'` (TODO comment in source) |
| `[grade]` | Hardcoded `'A'` (placeholder logic in source) |

#### ID Card Templates (`IdCardController::renderCard`)
Text fields are escaped with `e()`:

| Placeholder | Value |
|---|---|
| `[student_name]` | `e($student->name)` |
| `[student_photo_url]` | `$student->photo ? Storage::url($student->photo) : 'https://ui-avatars.com/api/?name='.urlencode($student->name).'&size=150'` |
| `[enrollment_number]` | `e($student->enrollment_number)` |
| `[course_name]` | `e($student->batch->course->name ?? 'N/A')` |
| `[batch_name]` | `e($student->batch->name ?? 'N/A')` |
| `[batch_end_date]` | `$student->batch ? Carbon::parse($student->batch->end_date)->format('M Y') : 'N/A'` |
| `[college_name]` | `e(setting('college_name', 'My College'))` |
| `[college_address]` | `e(setting('college_address', 'College Address'))` |
| `[college_logo_url]` | `setting('college_logo') ? Storage::url(setting('college_logo')) : ''` |

### 4.2 PDF Generation (`CertificateGeneratorController::generatePdfInstance`)
- Renders template body through `renderCertificate($student, $template->body)`.
- If `$template->content_type === 'full'` and `$template->background_image` is set:
  - Resolves `public_path('storage/'.$template->background_image)`.
  - If file exists, base64-encodes it into a `data:image/{ext};base64,...` CSS `background-image` (`cover`, `no-repeat`, `center`).
- Applies `@page { margin: {top}mm {right}mm {bottom}mm {left}mm; }`.
- Font family: `'DejaVu Sans', sans-serif` (for Unicode support).
- Calls `PDF::loadHtml($fullHtml)` and `$pdf->setPaper($paperSize, $template->orientation)`.
- If `paper_size === 'custom'`, falls back to A4 points `[0, 0, 595.28, 841.89]` (no custom dimensions columns exist in DB yet).
- Single generation streams inline via `$pdf->stream($fileName)` (note: comment says "download" but method calls `stream()`).

### 4.3 Bulk Generation (`CertificateGeneratorController::bulkGenerate`)
- Only lists batches where `status = 'active'` in `showBulkForm()`; `bulkGenerate()` itself only validates `exists:batches,id` (does not enforce `active`).
- Creates ZIP at `storage_path('app/public/certificates-'.Str::slug($batch->name).'-'.time().'.zip')`.
- Iterates `$batch->students`, calls `generatePdfInstance()`, formats each entry's filename with `renderCertificate($student, $template->filename_format ?? '[student_name]-[template_name]')`, slugifies, appends `.pdf`, and adds via `$zip->addFromString()`.
- Streams ZIP using `response()->download($zipFilePath)->deleteFileAfterSend(true)`.
- Note: `[template_name]` is **not** in `renderCertificate()`'s replacement array, so the literal text `template-name` appears in filenames that use the default format.

### 4.4 Verification Codes & QR Codes
- **Learning certificates** (`student_certificates`):
  - `verify_code`: `strtoupper(Str::random(10))`, unique index `student_certificates_verify_code_unique` (`VARCHAR(64)`).
  - `verify_url`: `url("/verify/{$code}")`.
  - Lookup in `PublicVerifyController::show()`: normalizes input with `strtoupper(trim($code))`.
  - **QR codes**: Not implemented anywhere in `CertificateService`, `completion.blade.php`, or `verify-certificate.blade.php` — only the plain-text code and URL are printed.
- **Admin template-generated certificates**: No DB record, no `verify_code`, no QR code, no R2 persistence.

### 4.5 File Validation Rules (`SecureFileValidator`)
1. **File size**: Maximum `5 * 1024 * 1024` bytes (5 MB).
2. **Allowed extensions**: Default `['xlsx', 'xls', 'csv']` (lowercase client extension).
3. **Allowed MIME types**: `text/csv`, `application/csv`, `text/plain`, `application/vnd.ms-excel`, `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`.
4. **Magic bytes** (first 16 bytes, uppercase hex prefix match; skipped for `csv`):
   - `xlsx`: `504B0304`, `504B0506`, `504B0708`
   - `xls`: `D0CF11E0A1B11AE1`, `09080600`, `FD377A58`
5. **Content structure**:
   - `csv`: Reads up to 10 lines; rejects suspicious content; line 1 must have ≥ 2 CSV columns (`str_getcsv`).
   - `xlsx`/`xls`: Loads via `PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile()` (read-data-only); checks `highestRow >= 1`; scans rows `1..min(highestRow, 5)` and columns `A..min(highestColumn, J)` using `getCalculatedValue()` for suspicious content.
6. **Suspicious content regexes**:
   - `<script[^>]*>`, `<\/script>`, `<\?php`, `<\?=`
   - `\.(exe|bat|cmd|com|pif|scr|vbs|js)$`
   - `\b(union|select|insert|update|delete|drop|create|alter)\s+`
   - `javascript:`, `vbscript:`, `onload=`, `onerror=`
   - `\.\.\/`, `\.\.\\`

---

## 5. Options & Configurations

| Option / Field | Default | Values / Notes |
|---|---|---|
| `certificate_templates.paper_size` | `'a4'` | Free string in validation; `'custom'` maps to A4 `[0, 0, 595.28, 841.89]` |
| `certificate_templates.orientation` | `'portrait'` | Free string (e.g. `portrait`, `landscape`) |
| `certificate_templates.content_type` | `'full'` | `'full'` (renders background image) or `'letterhead'` (skips background image) |
| `certificate_templates.margin_top/right/bottom/left` | `10` (mm) | Nullable integer in validation |
| `certificate_templates.filename_format` | `'[student_name]-[template_name]'` | Used in bulk ZIP entry naming |
| Background upload disk/path | `public` / `certificates/backgrounds` | `image|max:2048` (2 MB) |
| Learning certificate R2 key | `certificates/{kind}/{owner_id}/{course_id}-{code}.pdf` | Stored on `r2` disk |
| Signed URL TTL | `60` seconds | Returned as `expires_in: 60` |
| Certificate report pagination | `15` per page | Preserves query string via `withQueryString()` |
| Certificate report default sort | `name` `asc` | Special joins for `course` and `batch` |
| Timezone for learning cert display | `Asia/Kolkata` | Used in `CertificateService` PDF & `verify-certificate.blade.php` |
| College settings | `setting('college_name')`, `setting('college_address')`, `setting('college_logo')` | Fallbacks: `'My College'`, `'College Address'`, `''` |

---

## 6. User Workflows

1. **Create & Generate Certificate (Web Admin)**
   - Admin opens `admin/certificate-templates/create` → configures HTML body, paper size, orientation, content type, margins, optional background image, filename format → saves.
   - Opens `admin/certificate-generator` → selects student + template → submits `POST certificate-generator/generate` → PDF opens inline in browser.
2. **Bulk Generate Batch Certificates (Web Admin)**
   - Admin opens `admin/certificate-generator/bulk` → selects active batch + template → submits `POST certificate-generator/bulk` → downloads ZIP containing one PDF per student.
3. **Track Physical Certificate Receipt (Web Admin)**
   - Admin opens `admin/reports/certificates` → filters by course/batch/status/type or searches student → sees summary counts & charts → toggles `is_certificate_received` and sets `certificate_type` via `POST reports/certificates/{student}/update-status`.
4. **Design & Print ID Cards (Web Admin)**
   - Admin creates HTML/CSS template in `admin/id-card-templates` → opens `admin/id-card-generator` → picks batch + template → views rendered cards for all students in batch.
5. **Automated Course Completion Certificate (Student / Learner)**
   - User finishes course in `LearningService` → `CertificateService::issueIfCompleted()` runs → PDF uploaded to R2, `student_certificates` row created, resume updated (for students), push/in-app notification sent.
   - User fetches list via `GET /api/v1/certificates` → requests signed download link via `GET /api/v1/certificates/{certificate}/url` (valid 60s).
6. **Public Certificate Verification**
   - Third party visits `/verify/{code}` → sees verified recipient, certificate type, course title, IST issue date, and code — or "Invalid Verification Code".

---

## 7. Input & Output

### 7.1 `CertificateTemplateController` (`store` / `update`)
- **Input**: `name`, `body`, `description`, `paper_size`, `orientation`, `content_type`, `background_image` (file), `margin_top`, `margin_right`, `margin_bottom`, `margin_left`, `filename_format`.
- **Output (Web)**: Redirect to `admin.certificate-templates.index` with flash `success`.

### 7.2 `CertificateGeneratorController`
- **`generate`**: Input `{student_id, template_id}`. Output: `application/pdf` stream (`{slug}.pdf`).
- **`bulkGenerate`**: Input `{batch_id, template_id}`. Output: `application/zip` download (`certificates-{batch-slug}-{timestamp}.zip`), deleted after send.

### 7.3 `CertificateReportController`
- **`index`**: Query params `sort_by`, `sort_order`, `course_id`, `batch_id`, `status` (`received`|`pending`), `certificate_type`, `search`. Output: Blade view or JSON `{html, stats: {total, received, pending, typeStats, coursePendingStats}}` on AJAX.
- **`updateStatus`**: Input `{is_certificate_received: bool, certificate_type?: string}`. Output: JSON `{success: true, message: 'Certificate status updated successfully.'}`.

### 7.4 `IdCardTemplateController` (`store` / `update`)
- **Input**: `name`, `content`, `description`, `is_active`.
- **Output (Web)**: Redirect to `admin.id-card-templates.index` with flash `success`.

### 7.5 `IdCardController@show`
- **Input**: Optional query params `batch_id`, `template_id`.
- **Output**: Blade view `admin.id_cards.show`.

### 7.6 `StudentCertificateController` (JSON API)
- **`index`**: `ApiResponse::ok([{id, course_id, course_title, kind, verify_code, verify_url, issued_at}])` (`issued_at` ISO-8601).
- **`url`**: `ApiResponse::ok({url, expires_in: 60})` or `ApiResponse::fail('FORBIDDEN'|'NOT_FOUND', ...)`.

### 7.7 `PublicVerifyController@show`
- **Input**: Path param `{code}`.
- **Output**: Blade view `public.verify-certificate` with `certificate` (`StudentCertificate|null`) and normalized `code`.

---

## 8. Validations & Error Handling

| Controller / Service | Rules | Failure Behaviour |
|---|---|---|
| `CertificateTemplateController@store` | `name: required\|string\|max:255\|unique:certificate_templates,name`, `body: nullable\|string`, `description: nullable\|string\|max:500`, `paper_size: required\|string`, `orientation: required\|string`, `content_type: required\|string`, `background_image: nullable\|image\|max:2048`, `margin_*: nullable\|integer`, `filename_format: nullable\|string` | Standard Laravel redirect/422 validation error |
| `CertificateTemplateController@update` | Same as `store`, with `Rule::unique('certificate_templates')->ignore($certificateTemplate->id)` | Standard Laravel redirect/422 validation error |
| `CertificateGeneratorController@generate` | `student_id: required\|exists:students,id`, `template_id: required\|exists:certificate_templates,id` | 404/validation error |
| `CertificateGeneratorController@bulkGenerate` | `batch_id: required\|exists:batches,id`, `template_id: required\|exists:certificate_templates,id` | Redirect back with flash `error` if batch has no students or `ZipArchive::open()` fails |
| `CertificateReportController@updateStatus` | `is_certificate_received: required\|boolean`, `certificate_type: nullable\|string\|max:255` | 422 JSON validation error |
| `IdCardTemplateController@store` | `name: required\|string\|max:255\|unique:id_card_templates,name`, `content: required\|string\|min:10`, `description: nullable\|string\|max:500`, `is_active: boolean` | Standard Laravel redirect/422 validation error |
| `IdCardTemplateController@update` | Same as `store`, with `Rule::unique('id_card_templates')->ignore($idCardTemplate->id)` | Standard Laravel redirect/422 validation error |
| `StudentCertificateController@index` | Checks `$request->user()` is non-null | `401 UNAUTHORIZED` |
| `StudentCertificateController@url` | Checks `$owner` matches `owner_type` & `owner_id` (int cast) | `403 FORBIDDEN` if mismatch; `404 NOT_FOUND` if `signedUrl()` returns null |
| `SecureFileValidator::validateFile` | Size, extension, MIME, magic bytes, CSV/Excel content, regex scan | Logs exception via `Log::error`, returns `['valid' => false, 'error' => ...]` |

---

## 9. Roles & Permissions

| Surface | Middleware / Guard | Exact Spatie Permission |
|---|---|---|
| Public certificate verification (`/verify/{code}`) | None (public) | None |
| Admin certificate templates, certificate generator (single & bulk), ID card templates, ID card generator | Web auth + admin group | `permission:manage documents` |
| Admin certificate receipt report & status update | Web auth + admin group | `permission:manage reports` |
| Staff API certificate/ID-card templates & generators | `auth:sanctum` + `abilities:staff` (route file) | `permission:manage documents` |
| Staff API certificate receipt report & status update | `auth:sanctum` + `abilities:staff` (route file) | `permission:manage reports` |
| Student/Learner API certificates (`/api/v1/certificates*`) | `routes/api_v1.php` auth group + owner check | Ownership-scoped (`owner_type` + `owner_id`) |

No custom Spatie roles are hardcoded in any of the Module 09 routes.

---

## 10. Dependencies & Integrations

- **PDF engine**: `Barryvdh\DomPDF\Facade\Pdf` (and `PDF` facade alias in `CertificateGeneratorController`).
- **ZIP archive**: PHP `ZipArchive` extension.
- **Spreadsheets**: `PhpOffice\PhpSpreadsheet\IOFactory` (in `SecureFileValidator`).
- **Cloud storage**: `Storage::disk('r2')` for `student_certificates` + `App\Support\SignedFile::url($key, 60)`.
- **Local public storage**: `Storage::disk('public')` for `certificates/backgrounds` and temporary bulk ZIPs (`storage_path('app/public/...')`).
- **Internal services**: `App\Services\NotificationService`, `App\Services\ResumeService`, `App\Services\Learning\LearningService` (caller).
- **Traits**: `App\Traits\WebhookEnabled` on both `CertificateTemplate` and `IdCardTemplate`.
- **Global helper**: `setting()` for `college_name`, `college_address`, `college_logo`.
- **External avatar fallback**: `https://ui-avatars.com/api/?name=...&size=150` in `IdCardController::renderCard()` when a student has no photo.

---

## 11. Database & Data Flow

### 11.1 `certificate_templates`
Created by `2025_06_28_105303_create_certificate_templates_table.php`, extended by `2025_12_26_115206_add_customization_fields_to_certificate_templates_table.php`:
- `id` (PK)
- `name` (string, unique)
- `body` (longText, NOT NULL in schema)
- `paper_size` (string, default `'a4'`)
- `orientation` (string, default `'portrait'`)
- `background_image` (string, nullable)
- `content_type` (string, default `'full'`)
- `margin_top` (integer, default `10`)
- `margin_right` (integer, default `10`)
- `margin_bottom` (integer, default `10`)
- `margin_left` (integer, default `10`)
- `filename_format` (string, default `'[student_name]-[template_name]'`)
- `timestamps`

### 11.2 `id_card_templates`
Created by `2025_06_28_045555_create_id_card_templates_table.php`:
- `id` (PK)
- `name` (string, unique)
- `content` (text)
- `timestamps`

### 11.3 `students` (Certificate Tracking Columns)
Added by `2026_02_12_151932_add_certificate_fields_to_students_table.php`:
- `is_certificate_received` (boolean, default `false`, after `status`)
- `certificate_type` (string, nullable, after `is_certificate_received`)

### 11.4 `student_certificates`
Created by `2026_12_06_000024_create_student_certificates_table.php`:
- `id` (PK)
- `owner_type` (string 120)
- `owner_id` (unsignedBigInteger)
- `course_id` (FK → `learning_courses.id`, `restrictOnDelete`)
- `kind` (string 20, default `'student'`; values `'student'` | `'online'`)
- `verify_code` (string 64, unique)
- `r2_key` (string 500, nullable)
- `issued_at` (timestamp)
- `timestamps`
- Unique constraint: `student_certificates_owner_course_unique` on `(owner_type, owner_id, course_id)`

### 11.5 Data Flow Summary
- **Admin templates/generators**: `Admin Controller` → `CertificateTemplate` / `IdCardTemplate` + `Student` / `Batch` → `DomPDF` / `ZipArchive` / Blade → browser stream/download (stateless; nothing recorded in DB).
- **Learning certificates**: `LearningService` → `CertificateService::issueIfCompleted()` → `DomPDF` (`certificates.completion`) → `Storage::disk('r2')` + `StudentCertificate` row + `ResumeService` + `NotificationService` → `StudentCertificateController` (signed R2 URL) / `PublicVerifyController`.

---

## 12. Edge Cases

1. **Duplicate certificate issuance**: `CertificateService::issueIfCompleted()` checks `(owner_type, owner_id, course_id)` first and returns the existing row (also backed by DB unique index).
2. **Verify code collision**: `Str::random(10)` has no retry loop if a unique-constraint collision occurs on insert.
3. **Missing background image**: `generatePdfInstance()` checks `file_exists($bgPath)` and silently renders without a background image if missing.
4. **Empty batch in bulk generation**: `bulkGenerate()` redirects back with flash error `'No students found in this batch.'`.
5. **Custom paper size**: Selecting `paper_size = 'custom'` silently defaults to A4 dimensions `[0, 0, 595.28, 841.89]`.
6. **Student without batch/course**: Placeholders `[course_name]`, `[batch_name]`, and `[batch_end_date]` gracefully fall back to `'N/A'`.
7. **Student without photo (ID card)**: Falls back to `ui-avatars.com` URL.
8. **Missing `r2_key` or deleted object**: `StudentCertificateController::url()` returns `404 NOT_FOUND`.
9. **Certificate report sorting**: `sort_by` is passed directly to `$query->orderBy($sortBy, $sortOrder)` for values other than `'course'` and `'batch'` without an allowlist.
10. **Excel `getCalculatedValue()`**: In `SecureFileValidator`, calling `getCalculatedValue()` executes formula evaluation on uploaded spreadsheets.

---

## 13. Existing Functionality Verification

### 13.1 Feature Checklist
- [x] Certificate Template CRUD (`admin/certificate-templates`, staff API index/show return JSON)
- [x] Single certificate PDF generation (`certificate-generator/generate`)
- [x] Bulk batch certificate ZIP generation (`certificate-generator/bulk`)
- [x] Certificate receipt report with search, filters, sorting, stats, AJAX refresh, and status updates
- [x] ID Card Template CRUD (`admin/id-card-templates`, staff API index/show return JSON)
- [x] ID Card batch preview generator (`admin/id-card-generator`)
- [x] Automated learning completion certificates stored in R2 (`CertificateService::issueIfCompleted`)
- [x] Resume profile auto-update & `certificate_issued` notification on completion
- [x] Student/Learner certificate listing & 60s signed download URLs (`/api/v1/certificates*`)
- [x] Public certificate verification page (`/verify/{code}`)
- [x] Spreadsheet import security validation (`SecureFileValidator`)

### 13.2 Discrepancies, Bugs & Gaps Found in Code

1. **Broken `destroy()` calls on missing relationships** (Runtime 500):
   - `CertificateTemplateController::destroy()` calls `$certificateTemplate->certificates()->count()`, but `CertificateTemplate` defines **no** `certificates()` relationship.
   - `IdCardTemplateController::destroy()` calls `$idCardTemplate->idCards()->count()`, but `IdCardTemplate` defines **no** `idCards()` relationship.
2. **Schema vs. validation / `$fillable` mismatches**:
   - `certificate_templates.body` is `NOT NULL` in migration `2025_06_28_105303`, but `CertificateTemplateController` validates it as `nullable|string`.
   - `certificate_templates` has **no** `description` column in migrations, though `description` is in `$fillable` and validated in `CertificateTemplateController`.
   - `id_card_templates` has **no** `description` or `is_active` columns in migrations (and neither is in `IdCardTemplate::$fillable`), though `IdCardTemplateController` validates both and sets `$validated['is_active']`.
3. **Staff API returns Blade views / redirects instead of JSON envelope**:
   - `StaffDocumentsTemplatesController` forwards `store*`, `update*`, `destroy*`, `idCardGenerator`, and `certificateReports` directly to Admin web controllers, violating the `{success, data, error, meta}` API convention.
4. **Placeholder mismatch in bulk filename format**:
   - Default `filename_format` is `'[student_name]-[template_name]'`, but `CertificateGeneratorController::renderCertificate()` does not replace `[template_name]`.
5. **Unescaped placeholders in certificates (XSS/HTML injection risk)**:
   - `CertificateGeneratorController::renderCertificate()` injects `$student->name`, `$student->father_name`, etc., without `e()`, unlike `IdCardController::renderCard()` which escapes text values.
6. **Hardcoded placeholders in certificates**:
   - `[attendance_percentage]` is hardcoded to `'N/A'` and `[grade]` is hardcoded to `'A'`.
7. **Unvalidated `sort_by` / `sort_order` in `CertificateReportController@index`**:
   - Passed directly to `orderBy($sortBy, $sortOrder)` when not `'course'` or `'batch'`, allowing invalid column 500s or unintended sorting.
8. **Missing QR code generation**:
   - Learning certificates print plain-text `verify_code` and `verify_url` only; no QR image is generated.
9. **No audit trail or verification for template-generated certificates**:
   - Certificates created via `CertificateGeneratorController` are streamed on the fly and never persisted to `student_certificates` or logged.
10. **Bulk ZIPs written to `storage/app/public/`**:
    - Temporarily places student certificate ZIPs in a web-accessible directory (`app/public/`) and relies on `deleteFileAfterSend(true)` (which the code comment notes may not work reliably on all server configs).
11. **Missing `verify_code` collision retry & `CertificateGeneratorController::generate()` naming mismatch**:
    - `generate()` comment says "download" but calls `$pdf->stream($fileName)`.
    - `CertificateService::issueIfCompleted()` uses `now('Asia/Kolkata')` for the PDF text, `now()` for the DB `issued_at` column, and does not retry on `verify_code` uniqueness collisions.
12. **`SecureFileValidator` gaps**:
    - `validateFile()` checks `getMimeType()` against CSV/Excel only; `validateExcelContent()` uses `getCalculatedValue()`, which evaluates spreadsheet formulas during validation.
    - SQL-keyword regex (`/\b(union|select|insert|update|delete|drop|create|alter)\s+/i`) can cause false positives on legitimate text (e.g., student names or addresses containing "select" or "update").

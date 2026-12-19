# Module 10: LMS, Learning & AI Practice — Functional Specification

## 1. Module Overview

Module 10 delivers UVCHM's **Learning Management System (LMS)**, **encrypted digital content delivery**, **AI-powered practice (quizzes & mock interviews)**, **placement readiness scoring**, and **daily batch updates** across the Laravel 11 web admin and `/api/v1/` (student/learner/parent) + `/api/v1/staff/` REST APIs.

- **Audience / Actors:**
  - **Students** (`abilities:student` / `ability:student,learner`): browse published courses, consume encrypted video/audio/textbook lessons, track progress, take AI-graded quizzes, run AI mock interviews (controller implemented; routes missing — see §13), view readiness score, read batch daily updates.
  - **Learners** (`ability:student,learner`): external paid learners created by admins (`POST /api/v1/staff/learners`); same course/quiz access as students, no daily updates/interviews/readiness score.
  - **Parents** (`abilities:parent`, `parent.student`): read-only access to their linked child's daily updates and attachment URLs.
  - **Faculty / Staff** (`role:faculty|staff|super-admin|admin|college-admin`): post/list daily updates, view batch weak topics from quiz answers.
  - **Admins** (`role:super-admin|admin|college-admin`): manage courses/modules/lessons, upload/encrypt textbooks, mark packaged HLS lessons ready, create learners, manually unlock enrollments, upload lesson transcripts, curate/approve/reject the question bank.
- **Core Capabilities:**
  - Course → Module → Lesson hierarchy with free previews and sequential lesson unlocking.
  - AES-256-GCM textbook encryption and AES-128 HLS key delivery gated by active enrollment, sequential unlock, and 1-device session checks.
  - Cloudflare R2 signed URLs (60-second expiry) via `App\Support\SignedFile`.
  - Transcript ingestion → queued OpenRouter AI question generation → faculty review workflow (draft/approved/rejected).
  - Quiz generation from watched lessons, MCQ exact-match + AI short-answer grading, quiz history, and batch weak-topic analytics.
  - Multi-turn AI mock interviews grounded in lesson transcripts and approved bank questions, with 4-axis rubric scoring (implemented in controller/service; routes currently missing in `routes/api_v1.php`).
  - Placement readiness score (0–100 across 5 × 20-point components).
  - Batch daily updates with R2 attachments, push/in-app notifications, and per-student read tracking.

---

## 2. Features & Sub-Features

1. **Course Catalogue & Management**
   - Admin web CRUD (create, view, publish/unpublish) for courses, modules, and lessons.
   - Admin staff API CRUD for creating learners, courses, modules, and lessons.
   - Student/learner catalogue listing (published courses only) and course detail with per-lesson unlock/progress state.
   - Manual course unlock (enrollment creation) by admin with payment reference and validity window.
   - Student/learner course purchase request notification to all `super-admin` users.
2. **Encrypted Content Packaging & Playback**
   - Textbook PDF encryption (AES-256-GCM) via web upload or Artisan CLI (`learning:encrypt-textbook`).
   - Video/audio source upload to R2 (external packaging required; admin marks lesson `ready` with key & prefix).
   - Playback manifest payload with 60s R2 signed URL and key endpoint URL.
   - Key delivery endpoint returning raw binary AES-128 key (HLS) or JSON `{key_b64, iv_b64}` (AES-256-GCM textbook).
   - 1-device active session enforcement (`X-Device-Id` + latest Sanctum token check).
3. **Progress Tracking & Auto-Certification**
   - Upsert `learning_progress` keeping max `watched_seconds`.
   - Automatic completion at ≥90% duration (or explicit `completed=true`).
   - Automatic call to `CertificateService::issueIfCompleted()` when course progress reaches 100%.
4. **Transcripts & Question Bank**
   - Transcript upload (`en` language) with source enum (`whisper`, `pdf_text`, `manual`, `ai_translation`) and optional timestamped segments.
   - Automatic after-commit dispatch of `GenerateLessonQuestions` job.
   - AI generation of 10–15 MCQ/short questions (replaces only unreviewed `ai`/`draft` rows).
   - Staff manual question creation (auto-approved), editing, approval, and rejection.
5. **AI Quizzes & Practice Analytics**
   - 10-question quiz builder drawn from approved questions on watched lessons (≥80% watched or completed), avoiding last 3 attempts' questions when possible.
   - Quiz submission with case-insensitive trimmed MCQ matching and OpenRouter 1–5 grading for short answers.
   - Paginated quiz attempt history.
   - Practice summary (quizzes taken, avg score %, interviews done/this month/remaining, avg interview score). *Controller exists; route missing.*
   - Staff batch weak-topics aggregation (top 10 lowest-accuracy tags with ≥5 answers).
6. **AI Mock Interviews** *(Service & controller implemented; API routes not registered)*
   - Start session (`role`, `minutes` ∈ `{10, 20}`), capped at 4 sessions/month.
   - Turn-by-turn question generation seeded with approved bank questions.
   - Finish session with OpenRouter 4-dimension rubric (`accuracy`, `clarity`, `professionalism`, `confidence`, 1–5 each), summary, and per-turn feedback, grounded in lesson transcripts.
7. **Placement Readiness Score**
   - 0–100 composite score from 5 equal 20-point components: attendance, fee clearance, training/OJT logs, resume completeness, and practice (quiz + interview average).
8. **Daily Updates**
   - Faculty/admin post updates per batch (and optional subject) with up to 5 R2 attachments (web & staff API).
   - Active students in the batch receive `daily_update` notification (channel/category: `classes`).
   - Student & parent paginated feed with optional `subject_id` filter and `is_read` flag.
   - Student mark-read endpoint (idempotent via `firstOrCreate`).
   - Student & parent 60s signed attachment URL endpoint.

---

## 3. Functional Logic

### 3.1 Web Admin Routes (`routes/web.php`)
All routes are under `/admin` (`admin.*`), middleware `['auth', 'permission:view backend']`.

| Method | URI | Name | Middleware | Controller Method |
|---|---|---|---|---|
| GET | `/admin/daily-updates` | `admin.daily-updates.index` | group | `DailyUpdateWebController@index` |
| POST | `/admin/daily-updates` | `admin.daily-updates.store` | group | `DailyUpdateWebController@store` |
| GET | `/admin/learning` | `admin.learning.index` | `role:super-admin\|admin\|college-admin` | `LearningAdminWebController@index` |
| POST | `/admin/learning/courses` | `admin.learning.courses.store` | same | `LearningAdminWebController@storeCourse` |
| GET | `/admin/learning/courses/{course}` | `admin.learning.show` | same | `LearningAdminWebController@show` |
| POST | `/admin/learning/courses/{course}/publish` | `admin.learning.courses.publish` | same | `LearningAdminWebController@togglePublish` |
| POST | `/admin/learning/courses/{course}/modules` | `admin.learning.modules.store` | same | `LearningAdminWebController@storeModule` |
| POST | `/admin/learning/modules/{module}/lessons` | `admin.learning.lessons.store` | same | `LearningAdminWebController@storeLesson` |
| POST | `/admin/learning/lessons/{lesson}/ready` | `admin.learning.lessons.ready` | same | `LearningAdminWebController@markReady` |

> **Note:** Both the `/daily-updates` routes (`routes/web.php:205-208`) and the entire `learning` route group (`routes/web.php:843-860`) are registered **twice** verbatim.

### 3.2 Student / Learner / Parent API Routes (`routes/api_v1.php`, prefix `/api/v1`)

| Method | URI | Name | Middleware | Controller Method | Service Method |
|---|---|---|---|---|---|
| GET | `/courses` | `courses.index` | `auth:sanctum`, `ability:student,learner`, `throttle:api-v1-read` | `LearningCourseController@index` | `LearningService::listCoursesForOwner` |
| GET | `/courses/{course}` | `courses.show` | same | `LearningCourseController@show` | `LearningService::courseDetailForOwner` |
| POST | `/courses/{course}/request` | `courses.request` | `auth:sanctum`, `ability:student,learner`, `throttle:api-v1-write` | `LearningCourseController@requestPurchase` | `LearningService::requestPurchase` |
| POST | `/lessons/{lesson}/progress` | `lessons.progress` | same | `LearningCourseController@updateProgress` | `LearningService::recordProgress` |
| GET | `/lessons/{lesson}/playback` | `lessons.playback` | `auth:sanctum`, `ability:student,learner`, `throttle:api-v1-read` | `LearningContentController@playback` | `ContentKeyService::verifyActiveDevice`, `playbackPayload` |
| GET | `/lessons/{lesson}/key` | `lessons.key` | `auth:sanctum`, `ability:student,learner`, `throttle:content-key` | `LearningContentController@key` | `ContentKeyService::verifyActiveDevice`, `keyMaterial` |
| POST | `/quizzes` | `quizzes.store` | `auth:sanctum`, `ability:student,learner`, `throttle:api-v1-write` | `StudentQuizController@store` | `AiPracticeService::buildQuiz` |
| POST | `/quizzes/{quiz}/submit` | `quizzes.submit` | same | `StudentQuizController@submit` | `AiPracticeService::submitQuiz` |
| GET | `/quizzes/history` | `quizzes.history` | `auth:sanctum`, `ability:student,learner`, `throttle:api-v1-read` | `StudentQuizController@history` | Direct query on `QuizAttempt` |
| GET | `/readiness-score` | `readiness-score` | `auth:sanctum`, `abilities:student`, `throttle:api-v1-read` | `StudentPlacementController@readinessScore` | `ReadinessScoreService::calculate` |
| GET | `/daily-updates` | `daily-updates.index` | `auth:sanctum`, `abilities:student`, `throttle:api-v1-read` | `StudentDailyUpdateController@index` | `DailyUpdateService::feedForStudent` |
| GET | `/daily-updates/{dailyUpdate}/attachments/{index}` | `daily-updates.attachment` | same | `StudentDailyUpdateController@attachmentUrl` | `DailyUpdateService::attachmentUrl` |
| POST | `/daily-updates/{dailyUpdate}/read` | `daily-updates.read` | `auth:sanctum`, `abilities:student`, `throttle:api-v1-write` | `StudentDailyUpdateController@markRead` | `DailyUpdateService::markRead` |
| GET | `/parent/daily-updates` | `parent.daily-updates.index` | `auth:sanctum`, `abilities:parent`, `parent.student`, `throttle:api-v1-read` | `StudentDailyUpdateController@index` | `DailyUpdateService::feedForStudent` |
| GET | `/parent/daily-updates/{dailyUpdate}/attachments/{index}` | `parent.daily-updates.attachment` | same | `StudentDailyUpdateController@attachmentUrl` | `DailyUpdateService::attachmentUrl` |

**Unrouted Controller Actions** (imported in `routes/api_v1.php:20,25` but no `Route::` definitions):
- `StudentPracticeController@summary` → `AiPracticeService::summary`
- `StudentInterviewController@store` → `AiPracticeService::startInterview`
- `StudentInterviewController@answer` → `AiPracticeService::answerInterview`
- `StudentInterviewController@finish` → `AiPracticeService::finishInterview`
- `StudentInterviewController@show` → direct `InterviewSession` load with `turns`

### 3.3 Staff API Routes (`routes/api_v1_staff.php`, prefix `/api/v1/staff`)

| Method | URI | Name | Middleware | Controller Method | Service Method |
|---|---|---|---|---|---|
| GET | `/daily-updates` | `daily-updates.index` | `role:faculty\|staff\|super-admin\|admin\|college-admin` | `StaffDailyUpdateController@index` | Direct query (limit 50) |
| POST | `/daily-updates` | `daily-updates.store` | same | `StaffDailyUpdateController@store` | `DailyUpdateService::post` |
| GET | `/practice/batch/{batch}/weak-topics` | `practice.weak-topics` | same | `StaffPracticeController@weakTopics` | `AiPracticeService::batchWeakTopics` |
| POST | `/learners` | `learners.store` | `role:super-admin\|admin\|college-admin` | `StaffLearningAdminController@storeLearner` | Direct `Learner::create` |
| POST | `/learning/courses` | `learning.courses.store` | same | `StaffLearningAdminController@storeCourse` | Direct `LearningCourse::create` |
| POST | `/learning/courses/{course}/modules` | `learning.modules.store` | same | `StaffLearningAdminController@storeModule` | Direct `$course->modules()->create` |
| POST | `/learning/modules/{module}/lessons` | `learning.lessons.store` | same | `StaffLearningAdminController@storeLesson` | Direct `$module->lessons()->create` |
| POST | `/learning/unlock` | `learning.unlock` | same | `StaffLearningAdminController@unlockCourse` | `LearningEnrollment::create` + `NotificationService::notify` |
| POST | `/learning/lessons/{lesson}/transcript` | `learning.lessons.transcript` | same | `StaffQuestionBankController@storeTranscript` | `AiPracticeService::saveTranscript` |
| GET | `/learning/questions` | `learning.questions.index` | same | `StaffQuestionBankController@index` | Direct query on `LessonQuestion` |
| POST | `/learning/lessons/{lesson}/questions` | `learning.lessons.questions.store` | same | `StaffQuestionBankController@store` | `AiPracticeService::createQuestion` |
| PUT | `/learning/questions/{question}` | `learning.questions.update` | same | `StaffQuestionBankController@update` | `AiPracticeService::reviewQuestion` |
| POST | `/learning/questions/{question}/approve` | `learning.questions.approve` | same | `StaffQuestionBankController@approve` | `AiPracticeService::reviewQuestion` |
| POST | `/learning/questions/{question}/reject` | `learning.questions.reject` | same | `StaffQuestionBankController@reject` | `AiPracticeService::reviewQuestion` |

### 3.4 Background Jobs & Artisan Commands
- **Job:** `App\Jobs\GenerateLessonQuestions` — implements `ShouldQueue, ShouldQueueAfterCommit`. `$tries = 3`, `$backoff = [60, 300, 900]`. Calls `AiPracticeService::generateQuestions($lesson)` if lesson exists.
- **Command:** `learning:encrypt-textbook {lesson} {pdf}` (`EncryptLearningTextbook`) — reads local PDF, encrypts via `ContentKeyService::encryptTextbookBytes()`, uploads to R2 at `{prefix}/book.enc`, sets `type = 'textbook'`, `encryption_key`, `encryption_iv`, `packaging_status = 'ready'`.

---

## 4. Business Logic

### 4.1 Content Encryption & Decryption Keys (`ContentKeyService`)
- **Textbook encryption (`encryptTextbookBytes`):**
  - Generates 32-byte random key (`random_bytes(32)`) and 12-byte random IV (`random_bytes(12)`).
  - Encrypts plaintext PDF with `aes-256-gcm`, `OPENSSL_RAW_DATA`.
  - Stores `ciphertext . $tag` at R2 key `{prefix}/book.enc` (default prefix: `textbooks/{course_id}/lesson-{lesson_id}`).
  - Persists `key_hex` (`bin2hex($key)`) in `learning_lessons.encryption_key` (Laravel `encrypted` cast, `$hidden`) and `iv_b64` (`base64_encode($iv)`) in `encryption_iv` (`$hidden`).
- **Key delivery (`keyMaterial` & `LearningContentController@key`):**
  - Verifies active device AND `hasAccess()`.
  - Hex-decodes `encryption_key` (`@hex2bin`). If `hex2bin` returns `false`, returns the raw string as fallback.
  - For `type === 'textbook'`: returns JSON envelope `{key_b64, iv_b64}`.
  - For `video` / `audio`: returns raw binary bytes with `Content-Type: application/octet-stream` and `Cache-Control: no-store, no-cache, must-revalidate, private`.
- **1-Device Enforcement (`verifyActiveDevice`):**
  - Rejects if `$token` is null.
  - Looks up `DeviceToken` matching `(tokenable_type, tokenable_id, token_id)`. If found AND `X-Device-Id` header is non-empty AND does not match `boundDevice->device_id`, throws `AccessDeniedHttpException`.
  - Queries latest `PersonalAccessToken` id for `(tokenable_type, tokenable_id)`. If `$latestTokenId !== $token->id`, throws `AccessDeniedHttpException` ("A newer device is active on this account.").

### 4.2 R2 Signed URLs (`SignedFile::url`)
- Calls `Storage::disk('r2')->temporaryUrl($key, now()->addSeconds($seconds))`.
- Manifest key mapping in `ContentKeyService::playbackPayload`:
  - `textbook` → `{r2_prefix}/book.enc`
  - `audio` → `{r2_prefix}/audio.m3u8`
  - `video` (default) → `{r2_prefix}/master.m3u8`
- Both lesson playback URLs and daily update attachment URLs use a **60-second** TTL (`expires_in: 60`).
- If `r2_prefix` is empty on a lesson, `stream_url` is returned as `null`.

### 4.3 Enrollment & Sequential Progress Tracking (`LearningService`)
- **Listing (`listCoursesForOwner`):** Only `is_published = true` courses. Enrollment considered active if `expires_at >= now()` (note: does **not** check `starts_at <= now()` here, unlike `courseDetailForOwner` and `hasAccess`).
- **Detail (`courseDetailForOwner`):** Active enrollment requires `starts_at <= now() AND expires_at >= now()`. Iterates modules ordered by `position` and lessons ordered by `position`.
- **Sequential unlocking rule:** First lesson is unlocked if enrolled (or free preview). Subsequent lesson is unlocked iff `lesson.is_free_preview === true` OR (`isEnrolled && previousLesson.completed_at !== null`).
- **Progress recording (`recordProgress`):**
  - `watched_seconds` is monotonic: `max(existing, incoming)`.
  - Marks `completed_at = existing ?? now()` if `completed === true` OR (`duration_seconds > 0 && watched_seconds >= floor(duration_seconds * 0.9)`).
  - If completed, recomputes course progress; when `progress_percent >= 100.0`, calls `CertificateService::issueIfCompleted($owner, $course)`.
- **Purchase request (`requestPurchase`):** Notifies all users with Spatie role `super-admin` (`type: course_purchase_request`, category: `learning`).

### 4.4 AI Question Generation (`AiPracticeService`)
- Triggered automatically when `saveTranscript()` runs (upserts on `(lesson_id, language='en')`, dispatches `GenerateLessonQuestions` after commit).
- Uses only the first **24,000 characters** (`TRANSCRIPT_PROMPT_CHARS`) of the English transcript.
- Prompts OpenRouter for 10–15 questions (~2/3 MCQ, 4 options, 1-sentence explanation, difficulty, 1–3 lowercase `topic_tags`).
- Decodes JSON by slicing between the first `{` and last `}`.
- Validation (`cleanGeneratedQuestion`):
  - `type` must be `mcq` or `short`; non-empty `question` and `answer`.
  - For `mcq`: 2–6 non-empty trimmed `options` AND exact match `in_array($answer, $options, true)`.
  - `difficulty` defaults to `medium` if invalid. `topic_tags` lowercased, trimmed, max 3.
- Inside a DB transaction: deletes all existing `generated_by='ai'` AND `status='draft'` questions for that lesson (preserving approved, rejected, and faculty-written questions), then inserts new drafts.
- **Faculty-authored questions (`createQuestion`):** Skip draft; created directly as `status='approved'`, `generated_by='faculty'`, `reviewed_by=$authorId`, `reviewed_at=now()`.

### 4.5 Quiz Building & Scoring (`AiPracticeService`)
- **Watched lessons threshold (`watchedLessonIds`):** Lesson counts as watched if `completed_at IS NOT NULL` OR `watched_seconds >= duration_seconds * 0.8` (note: 80% here vs 90% for lesson completion).
- **Question selection (`pickQuestions`):**
  - Target size: `QUIZ_SIZE = 10`.
  - Excludes question IDs from the owner's last 3 submitted `QuizAttempt` rows.
  - Fetches approved questions in random order. If fewer than 10 remain, backfills with previously seen approved questions from watched lessons.
- **Scoring (`submitQuiz`):**
  - **MCQ:** `is_correct = strtolower(trim(response)) === strtolower(trim(answer))`. `ai_score = is_correct ? 1 : 0`.
  - **Short answer:** Empty response → `ai_score = 0`, `ai_feedback = "No answer provided."`. Non-empty → OpenRouter grades 1–5 (default `3` if JSON missing); `is_correct = ai_score >= 3`.
  - Attempt `score` = count of `is_correct === true` answers (`max_score` = total questions in attempt).
- **Batch Weak Topics (`batchWeakTopics`):**
  - Queries `students` table directly (bypassing `Student` academic-year global scope) for `batch_id`.
  - Aggregates `topic_tags` across all submitted student quiz answers in PHP.
  - Filters tags with ≥ **5** answers (`WEAK_TOPIC_MIN_ANSWERS`), sorts ascending by accuracy %, returns top **10** (`WEAK_TOPIC_LIMIT`).

### 4.6 AI Mock Interviews (`AiPracticeService`)
- **Monthly limit:** `INTERVIEW_LIMIT_PER_MONTH = 4` (counted from `now()->startOfMonth()` regardless of status).
- **Roles:** `Front Office`, `F&B Service`, `Food Production`, `Housekeeping`, `Bartending`, `Cruise/International`.
- **Duration:** `10` minutes (~6 questions) or `20` minutes (~12 questions).
- **Context & grounding:**
  - Lists module/lesson titles the student has watched.
  - Draws up to **8** (`INTERVIEW_BANK_QUESTIONS`) approved questions from those lessons using `inRandomOrder($session->id)` so every turn sees the same seeded bank.
  - On `finishInterview`, slices up to **8,000** total chars (`INTERVIEW_TRANSCRIPT_CHARS`) equally across the session's English transcripts for grading accuracy against taught material.
- **Rubric:** OpenRouter returns `{scores: {accuracy, clarity, professionalism, confidence}, summary, turns: [{position, score, feedback}]}`, each 1–5 (fallback: all 3s). Updates session `status = 'finished'`, `finished_at = now()`, and updates per-turn `feedback`/`score`.

### 4.7 Readiness Score Formula (`ReadinessScoreService`)
Total = `clamp(0, 100, round(attendance + fee_clearance + training_and_courses + resume + practice))`, each component capped at **20** points:

| Component | Max | Formula |
|---|---|---|
| `attendance` | 20 | If 0 rows → `20.0` (100%). Else `pct = present/total*100` (`present` ∈ `present, late, half_day`). Threshold = `Setting::get('attendance_threshold', 75)`. If `pct >= threshold` → `20.0`, else `round(pct / max(1, threshold) * 20, 1)`. |
| `fee_clearance` | 20 | If no `StudentFee` rows or none in `unpaid`/`partial` → `20.0`. Else `round(min(1, paid_sum / total_sum) * 20, 1)`. |
| `training_and_courses` | 20 | `min(20, ojt_logbook_count * 4.0)`. *(Does not currently include LMS course completion despite the key name.)* |
| `resume` | 20 | No resume → `0.0`. Base `8.0`, `+4.0` if `profile.headline` & `profile.skills` non-empty, `+4.0` if `ai_summary` non-empty, `+4.0` if `r2_key` non-empty. |
| `practice` | 20 | Takes mean of available percentages: `avg_quiz_score` (if `quizzes_taken > 0`) and `avg_interview_score / 5 * 100` (if finished interviews exist). Score = `round(min(100, avgPct) / 100 * 20, 1)`. Returns `0.0` if neither done. |

### 4.8 Daily Updates & Read Tracking (`DailyUpdateService`)
- Uploads each attachment to R2 under `daily-updates/{batch_id}/{uuid}.{ext}` and saves metadata array (`key`, `name`, `mime`, `size`).
- Creates `DailyUpdate` with `published_at = now()`.
- Queries `students` where `batch_id = $batchId` and `status = 'active'`, dispatches `NotificationService::notify(..., 'daily_update', ..., 'classes')`.
- Student/parent feed filters by `student.batch_id ?? 0` and optional `subject_id`, adds `is_read` via `withExists`, ordered by `published_at DESC, id DESC`, `per_page` clamped `[1, 50]`.
- `markRead` uses `firstOrCreate` on `(daily_update_id, student_id)`.

---

## 5. Options & Configurations

| Config / Env / Setting | Default | Used In |
|---|---|---|
| `services.openrouter.key` (`OPENROUTER_API_KEY`) | `null` (required; throws if empty) | `AiPracticeService::chat` |
| `services.openrouter.model` (`OPENROUTER_MODEL`) | `meta-llama/llama-3.1-8b-instruct:free` | `AiPracticeService::chat`, `startInterview` |
| `services.openrouter.base_url` (`OPENROUTER_BASE_URL`) | `https://openrouter.ai/api/v1` | `AiPracticeService::chat` |
| `Setting::get('attendance_threshold', 75)` | `75` | `ReadinessScoreService::attendanceScore` |
| Filesystem disk `r2` | R2 S3-compatible disk | `DailyUpdateService`, `LearningAdminWebController`, `EncryptLearningTextbook`, `SignedFile` |
| Rate limiter `api-v1-read` | 60 req/min per user/IP | `routes/api_v1.php`, `routes/api_v1_staff.php` |
| Rate limiter `api-v1-write` | 30 req/min per user/IP | `routes/api_v1.php`, `routes/api_v1_staff.php` |
| Rate limiter `content-key` | 30 req/min per user/IP | `GET /api/v1/lessons/{lesson}/key` |
| Rate limiter `ai-interview` | 10 req/min per user/IP | Defined in `RouteServiceProvider.php:70` (unused) |
| Quiz size / Interview limit | `10` questions / `4` per month | `AiPracticeService` constants |
| Weak topics thresholds | Min `5` answers, top `10` topics | `AiPracticeService` constants |
| Transcript prompt limits | `24000` chars (gen), `8000` chars (interview) | `AiPracticeService` constants |
| HTTP timeout for OpenRouter | `30` seconds | `AiPracticeService::chat` |
| Signed URL expiry | `60` seconds | `ContentKeyService`, `DailyUpdateService`, `SignedFile` |

---

## 6. User Workflows

1. **Admin Publishes a Course & Encrypted Textbook:**
   Admin creates course (`is_published=false`) → adds module(s) → adds textbook lesson with PDF upload (auto-encrypted with AES-256-GCM to R2, marked `ready`) or video/audio (source uploaded, marked `pending`, later packaged externally & marked `ready` with key via `/ready`) → toggles publish.
2. **Admin Onboards External Learner & Unlocks Course:**
   `POST /api/v1/staff/learners` → `POST /api/v1/staff/learning/unlock` with `owner_type`, `owner_id`, `course_id`, `payment_reference`, optional `validity_days` → creates `LearningEnrollment` and sends `course_unlocked` notification.
3. **Student / Learner Consumes a Lesson:**
   `GET /courses` → `GET /courses/{id}` → `GET /lessons/{id}/playback` (with `X-Device-Id`) → fetches `stream_url` from R2 → fetches `GET /lessons/{id}/key` to decrypt → periodically calls `POST /lessons/{id}/progress`. Reaching ≥90% completes the lesson and unlocks the next; 100% triggers certificate issuance.
4. **Content Ingestion → AI Question Bank Review:**
   Admin posts `POST /api/v1/staff/learning/lessons/{lesson}/transcript` → `GenerateLessonQuestions` runs async after commit → creates draft AI questions → admin reviews via `GET /learning/questions?status=draft`, edits via `PUT`, and calls `/approve` or `/reject`.
5. **Student Takes Practice Quiz:**
   Watches ≥80% of ≥1 lesson → `POST /api/v1/quizzes` (gets 10 approved questions, no answers) → `POST /api/v1/quizzes/{quiz}/submit` → receives score, per-question correctness, model answers, and AI short-answer feedback → views `GET /quizzes/history`.
6. **Faculty Posts Daily Update & Student/Parent Reads:**
   Faculty posts via web `/admin/daily-updates` or API `POST /api/v1/staff/daily-updates` with attachments → active batch students notified → students/parents fetch `/daily-updates` (or `/parent/daily-updates`), open attachment via `/attachments/{index}` (60s signed URL), students mark read via `POST /daily-updates/{id}/read`.

---

## 7. Input & Output

All API responses use `App\Http\Responses\ApiResponse` envelope: `{ "success": bool, "data": ..., "error": ..., "meta": ... }`.

- **`POST /api/v1/lessons/{lesson}/progress`** (`UpdateLessonProgressRequest`):
  - Input: `{ watched_seconds: int (0..86400, required), completed: bool (nullable) }`
  - Output: `LearningProgress` model JSON.
- **`GET /api/v1/lessons/{lesson}/playback`**:
  - Header: optional `X-Device-Id`
  - Output: `{ lesson_id, type, duration_seconds, stream_url, key_url, expires_in: 60 }`.
- **`GET /api/v1/lessons/{lesson}/key`**:
  - Header: optional `X-Device-Id`
  - Output: JSON `{ key_b64, iv_b64 }` for `textbook`; raw binary `application/octet-stream` for `video`/`audio`.
- **`POST /api/v1/quizzes`**: Output (`201`): `{ id, score, max_score, submitted_at, questions: [{ question_id, type, question, difficulty, options? }] }`.
- **`POST /api/v1/quizzes/{quiz}/submit`**:
  - Input: `{ answers: [{ question_id: int, response: string|null (max:2000) }] }`
  - Output: Same as above plus `your_response`, `is_correct`, `correct_answer`, `ai_score`, `ai_feedback`.
- **`GET /api/v1/quizzes/history`**: Query `per_page` (1–100, default 20). Output: array of `{ id, score, max_score, percentage, submitted_at }`, `meta: { page, per_page, total }`.
- **`GET /api/v1/readiness-score`**: Output: `{ score: int, breakdown: { attendance, fee_clearance, training_and_courses, resume, practice } }`.
- **`POST /api/v1/staff/daily-updates` / `/admin/daily-updates`** (`StoreDailyUpdateRequest`):
  - Input: `batch_id` (req, exists), `subject_id` (nullable, exists), `title` (req, max:200), `body` (req, max:5000), `attachments[]` (nullable, max:5, `pdf,jpg,jpeg,png,doc,docx`, max 10MB each).
- **`GET /api/v1/daily-updates` & `/parent/daily-updates`**:
  - Query: `subject_id` (opt), `per_page` (default 20, clamped 1–50).
  - Output: array with `id, batch_id, subject_id, subject, faculty_name, title, body, attachments[{index,name,mime,size}], is_read, published_at`, `meta: { current_page, last_page, per_page, total }`.
- **`POST /api/v1/staff/learning/lessons/{lesson}/transcript`**:
  - Input: `text` (min:200, max:500000), `source` (`whisper|pdf_text|manual|ai_translation`), `segments[]` (`start`, `end`, `text`).
  - Output (`201`): `{ lesson_id, language, word_count, questions_queued: true }`.
- **`GET /api/v1/staff/practice/batch/{batch}/weak-topics`**:
  - Output: `{ batch_id, students_practised, topics: [{ topic, answers, correct, accuracy }] }`.

---

## 8. Validations & Error Handling

- **Quiz errors (`422 QUIZ_ERROR`):** No watched lessons; no approved questions; quiz already submitted. Ownership mismatch returns `403 FORBIDDEN`.
- **Interview errors (`422 INTERVIEW_ERROR`):** Monthly limit (4) reached; interview not active; no pending question. Ownership mismatch returns `403 FORBIDDEN`.
- **Content key/playback errors (`403 FORBIDDEN`):** Missing token; `X-Device-Id` mismatch; newer device token active; not enrolled or lesson locked; missing `encryption_key`.
- **Course detail (`404 NOT_FOUND`):** Unpublished course accessed via `GET /courses/{course}`.
- **Daily update errors:** Wrong batch on `markRead` or `attachmentUrl` → `403 FORBIDDEN`; missing attachment index → `404 NOT_FOUND`.
- **Question bank errors (`422 INVALID_QUESTION`):** Incomplete MCQ (<2 or >6 options, or `answer` not strictly equal to one option) or blank question/answer.
- **OpenRouter failures:** Missing API key or non-2xx HTTP response throws `RuntimeException` (surfaces as `422` in quiz/interview controllers, or retries up to 3× in `GenerateLessonQuestions` job with backoff `[60, 300, 900]`s).
- **Web admin validation:** `file` on `storeLesson` accepts `max:512000` (500 MB); `markReady` requires `encryption_key` (`min:16, max:128`).

---

## 9. Roles & Permissions

No custom module-specific Spatie permissions exist; access is controlled by **roles** and Sanctum **token abilities** (plus `permission:view backend` on web admin):

| Area | Web / API Guard | Exact Requirement |
|---|---|---|
| Admin Learning Web | `web` | `auth` + `permission:view backend` + `role:super-admin\|admin\|college-admin` |
| Admin Daily Updates Web | `web` | `auth` + `permission:view backend` (no extra role/permission restriction) |
| Staff Learning & Question Bank API | `sanctum` | `abilities:staff` + `role:super-admin\|admin\|college-admin` |
| Staff Daily Updates & Weak Topics API | `sanctum` | `abilities:staff` + `role:faculty\|staff\|super-admin\|admin\|college-admin` |
| Courses, Playback, Key, Quizzes | `sanctum` | `ability:student,learner` |
| Daily Updates (student) & Readiness Score | `sanctum` | `abilities:student` |
| Daily Updates (parent read-only) | `sanctum` | `abilities:parent` + `parent.student` |

---

## 10. Dependencies & Integrations

- **Cloudflare R2 (`r2` disk):** Stores encrypted textbooks (`book.enc`), raw video/audio uploads (`source.*`), packaged HLS streams (`master.m3u8` / `audio.m3u8`), and daily update attachments. Signed URLs generated via `App\Support\SignedFile::url()`.
- **OpenRouter API:** Chat completions endpoint (`POST {base_url}/chat/completions`, Bearer token, 30s timeout) for question generation, short-answer grading, mock interview turn generation, and interview rubric scoring.
- **Laravel Queue (`ShouldQueueAfterCommit`):** Runs `GenerateLessonQuestions` with 3 retries and `[60, 300, 900]`s backoff.
- **Notifications (`App\Services\NotificationService`):** Sends `course_purchase_request` (to `super-admin`), `course_unlocked` (to student/learner), and `daily_update` (to active batch students).
- **Certificates (`App\Services\Learning\CertificateService`):** Called by `LearningService::recordProgress()` at 100% course completion.
- **Device Tokens (`App\Models\DeviceToken`) & Sanctum (`PersonalAccessToken`):** Used by `ContentKeyService::verifyActiveDevice()`.
- **Readiness Score Dependencies:** `Attendance`, `StudentFee`, `OjtLogbook`, `StudentResume`, `Setting`, and `AiPracticeService`.

---

## 11. Database & Data Flow

### Migrations
- `2026_12_06_000008_create_daily_updates_tables.php`
- `2026_12_06_000022_create_learning_centre_tables.php`
- `2026_12_06_200000_create_ai_practice_tables.php`
- `2026_12_07_100000_create_lesson_transcripts_table.php`

### Tables & Key Relationships
- `learning_courses` (title, slug unique, description, price decimal(10,2), validity_days=365, is_published)
  - 1→N `learning_modules` (`App\Models\LearningModule`; `HasFactory`; fillable `course_id`, `title`, `position`; cast `position`→`integer`; relations `course()` `BelongsTo`, `lessons()` `HasMany` ordered by `position`; idx `[course_id, position]`)
    - 1→N `learning_lessons` (`App\Models\LearningLesson`; `HasFactory`; fillable `module_id`, `title`, `type`=`video|audio|textbook`, `position`, `r2_prefix`, `duration_seconds`, `is_free_preview`, `encryption_key` [encrypted cast, `$hidden`], `encryption_iv` [`$hidden`], `packaging_status`=`pending|ready|failed`; casts `position`/`duration_seconds`→`integer`, `is_free_preview`→`boolean`; relations `module()` `BelongsTo`, `progress()` `HasMany`)
      - 1→N `lesson_transcripts` (`App\Models\LessonTranscript`; `const SOURCES = ['whisper', 'pdf_text', 'manual', 'ai_translation']`; fillable `lesson_id`, `language`=`en` default, `segments`, `source`, `text`, `word_count`, `uploaded_by`; `$hidden = ['text', 'segments']` to prevent leaking paid content; casts `segments`→`array`, `word_count`→`integer`; relation `lesson()` `BelongsTo`; unique `[lesson_id, language]`)
      - 1→N `lesson_questions` (lesson_id cascade, type=`mcq|short`, question, options JSON, answer, explanation, difficulty, topic_tags JSON, status=`draft|approved|rejected`, generated_by=`ai|faculty`, reviewed_by, reviewed_at; idx `[lesson_id, status]`)
      - 1→N `learning_progress` (polymorphic `owner_type/owner_id`, lesson_id cascade, watched_seconds, completed_at; unique `[owner_type, owner_id, lesson_id]`)
  - 1→N `learning_enrollments` (polymorphic `owner_type/owner_id`, course_id **restrictOnDelete**, unlocked_by nullOnDelete, payment_reference, starts_at, expires_at)
- `quiz_attempts` (morphs `owner`, lesson_ids JSON, score, max_score, submitted_at)
  - 1→N `quiz_attempt_answers` (`App\Models\QuizAttemptAnswer`; fillable `quiz_attempt_id`, `question_id`, `response`, `is_correct`, `ai_score`, `ai_feedback`; casts `is_correct`→`boolean`, `ai_score`→`integer`; relations `attempt()` `BelongsTo(QuizAttempt)`, `question()` `BelongsTo(LessonQuestion)`; FK `quiz_attempt_id` cascade, `question_id` **restrictOnDelete**)
- `interview_sessions` (student_id cascade, role, minutes, lesson_ids JSON, status=`active|finished|abandoned`, scores JSON, summary, model, tokens_used, started_at, finished_at)
  - 1→N `interview_turns` (`App\Models\InterviewTurn`; fillable `interview_session_id`, `position`, `question`, `question_id`, `answer`, `feedback`, `score`; casts `position`/`score`→`integer`; relation `session()` `BelongsTo(InterviewSession)`; FK `interview_session_id` cascade, `question_id` nullOnDelete)
- `daily_updates` (batch_id cascade, subject_id nullOnDelete, faculty_id cascade, title, body, attachments JSON, published_at; idx `[batch_id, published_at]`)
  - 1→N `daily_update_reads` (`App\Models\DailyUpdateRead`; fillable `daily_update_id`, `student_id`, `read_at`; cast `read_at`→`datetime`; relations `dailyUpdate()` `BelongsTo(DailyUpdate)`, `student()` `BelongsTo(Student)`; FK cascade, unique `[daily_update_id, student_id]`)

---

## 12. Edge Cases

1. **Duplicate `course` enrollment:** `learning_enrollments` has no unique index on `(owner, course_id)`. Re-unlocking creates another row; `listCoursesForOwner()` uses `keyBy('course_id')`, picking the last row arbitrarily.
2. **Enrollment `starts_at` inconsistency:** `listCoursesForOwner()` checks only `expires_at >= now()`, while `courseDetailForOwner()` and `ContentKeyService::hasAccess()` check both `starts_at <= now()` and `expires_at >= now()`.
3. **Watched vs. completed threshold mismatch:** Quizzes unlock a lesson at **80%** watched (`AiPracticeService::watchedLessonIds`), while sequential course progression completes a lesson at **90%** (`LearningService::recordProgress`).
4. **Zero-duration lessons:** If `duration_seconds === 0`, the SQL condition `watched_seconds >= 0` in `watchedLessonIds()` evaluates to true for **any** `learning_progress` row (even `watched_seconds = 0`).
5. **Unpublished course access:** `GET /courses/{course}` blocks unpublished courses (`404`), but `POST /courses/{course}/request`, `POST /lessons/{lesson}/progress`, and `ContentKeyService::hasAccess()` do not check `is_published`.
6. **Lesson progress authorization:** `LearningCourseController@updateProgress` does not verify that the caller is enrolled in or has unlocked the lesson before recording progress.
7. **Unverified `r2_prefix` / `encryption_key` in Staff API:** `StaffLearningAdminController@storeLesson` accepts `r2_prefix` directly without uploading or encrypting content, and does not expose `markReady` via API.
8. **AI JSON parsing failures:** `decodeJson()` slices first `{` to last `}`. If OpenRouter returns malformed JSON during quiz short-answer grading or interview scoring, it silently defaults to score `3`.
9. **Transcript truncation:** Only the first 24k chars of a lesson transcript are used for question generation; interview grounding equally splits 8k chars across lessons from the start.
10. **Daily update `attachments` index:** `attachmentUrl($update, $index)` relies on array index matching; deleting or reordering stored JSON elements would shift links.

---

## 13. Existing Functionality Verification

### Feature Checklist
- [x] Web admin course/module/lesson CRUD & publish toggle (`LearningAdminWebController`)
- [x] Web admin daily update list & post (`DailyUpdateWebController`)
- [x] AES-256-GCM textbook encryption (web upload + `learning:encrypt-textbook` CLI)
- [x] R2 60s signed playback URL & key delivery with 1-device check (`ContentKeyService`)
- [x] Course catalogue, detail, purchase request, progress tracking, auto-certificate hook (`LearningService`)
- [x] Staff API: learners, courses, modules, lessons, unlock (`StaffLearningAdminController`)
- [x] Staff API: transcript upload + queued AI question generation (`StaffQuestionBankController`, `GenerateLessonQuestions`)
- [x] Staff API: question bank list/create/update/approve/reject (`StaffQuestionBankController`)
- [x] Student/learner API: quiz create, submit, history (`StudentQuizController`)
- [x] Staff API: batch weak topics (`StaffPracticeController`)
- [x] Student API: placement readiness score (`StudentPlacementController@readinessScore`)
- [x] Student/parent/staff API: daily updates feed, mark read, signed attachment URL (`StudentDailyUpdateController`, `StaffDailyUpdateController`)
- [ ] Student API: practice summary (`StudentPracticeController@summary` — **unrouted**)
- [ ] Student API: AI mock interviews (`StudentInterviewController` — **unrouted**)

### Discrepancies & Gaps Found in Code
1. **Unrouted Controllers (Critical):** `StudentPracticeController` and `StudentInterviewController` are imported in `routes/api_v1.php` (lines 20 & 25), and `RateLimiter::for('ai-interview')` is configured in `RouteServiceProvider.php:70`, **but zero routes are registered for either controller.**
2. **Duplicate Route Registrations:** `routes/web.php` defines both `/admin/daily-updates` (lines 205–208) and the entire `/admin/learning/*` group (lines 843–860) twice verbatim.
3. **`tokens_used` Always Zero:** `AiPracticeService::scoreInterview()` hardcodes `'tokens' => 0` (`AiPracticeService.php:624`) and never reads usage from OpenRouter's response, so `interview_sessions.tokens_used` is never populated.
4. **Missing LMS Course Signal in Readiness Score:** `ReadinessScoreService::trainingScore()` uses the key `training_and_courses` but only counts `OjtLogbook` rows (`4.0` pts each, max 20). LMS course completion is not factored in.
5. **No `quiz_attempts` / `interview_turns.question_id` Linkage:** `interview_turns.question_id` exists in the migration and model `$fillable`, but `AiPracticeService` never sets it when creating turns.
6. **No Enrollment Check on `POST /lessons/{lesson}/progress`:** Any authenticated student/learner can post progress against any lesson ID, which could satisfy `watchedLessonIds()` for quizzes on courses they are not enrolled in.
7. **No `starts_at` Check in `listCoursesForOwner()`:** Future-dated enrollments appear as `is_enrolled: true` in the course list even though `courseDetailForOwner()` and `hasAccess()` deny access until `starts_at`.
8. **No Non-English Transcript Support:** `lesson_transcripts` supports a `language` column, but `AiPracticeService::saveTranscript()`, `generateQuestions()`, and `interviewTranscriptExcerpts()` all hardcode `'en'`.
9. **Daily Update `attachments` Has No Download/Delete API:** Staff can create daily updates with attachments via API, but there are no edit/delete routes or attachment download endpoint for staff.
10. **In-Memory Weak Topics Aggregation:** `AiPracticeService::batchWeakTopics()` loads all answer rows into PHP memory (`ponytail:` comment notes upgrade path to SQL `JSON_TABLE` at 100k+ rows).
11. **Missing Eloquent Convenience Relations:** `LearningLesson` defines only `module()` and `progress()` (no `transcripts()` or `questions()` relations); `InterviewTurn` includes `question_id` in `$fillable` but defines no `question()` `BelongsTo` relation.

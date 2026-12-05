# 09. Push Notifications (Student App & Staff App)

How both apps get push notifications: which events send one, to whom, and how they are built on the ERP's existing notification code.

**Short version:** one Firebase project, one Laravel sender, two apps. Each notification is saved first in the person's in-app inbox, then sent to their phones by a queued job. Push is free, so it is the default. WhatsApp stays only for parent-critical alerts. **This is a copy of Ridhzo's push system** (client and server), the same way the call logs are ([07 §6](./07-staff-app.md#6-call-logs-students--parents)).

---

## 1. What exists today, and what is missing

| Already in the ERP | Reuse it as |
| :--- | :--- |
| Laravel `notifications` table (`notifiable` morph, `data`, `read_at`); `User` already uses `Notifiable` | **The per-person inbox** for staff, students and parents. Add `Notifiable` to `Student` and `Attendance\ParentContact` |
| `system_notifications` + `App\Services\NotificationService` (`send`, `sendAcademicNotification`, `sendSystemAlert`, `processAttendanceNotification`), Pusher broadcast | Stays as the web admin's bell. `NotificationService` becomes the **one entry point**: it writes the inbox row and queues the push |
| `notification_preferences` (`user_id`, `notification_type` email/push/sound/desktop, `category`, `enabled`) | Per-person mute settings. Made polymorphic so students and parents can use it (§6) |
| `notification_logs` (channel enum already includes `push`, `delivery_status`, `recipient_type` student/parent/faculty/admin) | Delivery log for every push. No new log table |
| `parent_contacts.notification_preferences`, `preferred_language` | Parent's language (English / Telugu) and opt-outs |
| Scheduled jobs: `payments:enhanced-reminders`, `attendance:send-daily-absent-webhook`, `webhook:daily-summary` (17:00), `webhook:send-birthday` (09:00), `attendance:faculty-summary` (11:00, 18:00, monthly), `backup:health-check`, `etimeoffice:auto-sync` | Event sources. Each one also calls `NotificationService` (§4) |
| Planned `device_tokens` table and `POST auth/device/fcm-token` ([05](./05-api-auth-and-data-model.md#4-new-tables--key-columns)), `POST staff/devices/fcm-token` ([08 §5](./08-api-catalogue.md#5-new-apis-that-dont-come-from-a-web-route)) | Where both apps register their phone |

**Missing:** no FCM code anywhere in the ERP, `Student` and `ParentContact` can't receive Laravel notifications, and no notification has a mobile deep link.

---

## 2. How it works

```
Event (fee due, leave request, missed call…)
  → NotificationService::notify($recipients, $type, $vars)
      1. writes one inbox row per person (notifications table)   ← always, even with no phone
      2. checks preferences + quiet hours
      3. queues SendPush (after the DB commit)
           → FCM HTTP v1 → every active device_token of that person
           → notification_logs row; dead tokens deleted
```

### What to copy from Ridhzo
| Ridhzo file | What it does | UVCHM destination |
| :--- | :--- | :--- |
| `ridhzo/src/lib/push/fcm.ts` | FCM HTTP v1 sender: service account → signed JWT → OAuth token (cached 1 h), Android `priority` + `channel_id` + badge count, detects dead tokens (`UNREGISTERED` / 404), never throws | Laravel `App\Services\Push\FcmSender`: same logic with `Http::` and `openssl_sign`, **no Firebase SDK** |
| `ridhzo/src/lib/push/channels.ts` | One list of Android channel ids, shared by server and app | `config/push.php` (§5) |
| `ridhzo/src/domains/notifications/service.ts` | Writes the inbox row, then sends the push with `{type, notificationId, userId, leadId}`, the channel for the type, and the unread count as badge; `mobilePush: false` for alerts the phone already showed | `NotificationService::notify()` |
| `ridhzo/src/lib/push/fcm.test.ts`, `service.test.ts` | Server tests | Port to PHPUnit first (`Http::fake()` for FCM) |
| `ridhzo app/lib/push.ts` | Creates Android channels, asks permission, registers the token, re-registers on token change **without the self-triggering loop** Ridhzo hit (12 requests/s per phone), unregisters on sign-out, badge, deep-link routes | **Staff app** `apps/staff/lib/push.ts`, copied |
| `ridhzo app/components/PushHandler.tsx` | Registers after sign-in; tap opens the right screen once auth and navigation are ready; marks it read; ignores a push meant for another account on the same phone; refreshes data when a push arrives with the app open | **Staff app** `apps/staff/components/PushHandler.tsx`, copied. The student app ports the same logic to Capacitor |

### The two apps
| | Student app (Capacitor, Play Store) | Staff app (Expo, APK) |
| :--- | :--- | :--- |
| Library | `@capacitor/push-notifications` (FCM) | `expo-notifications` (FCM, raw device token, as Ridhzo does on Android) |
| Firebase | One Firebase project "UVCHM", Android app `…student` | Same project, Android app `…staff` (separate `google-services.json`) |
| Registers as | the student, or the parent (one token, all their children) | the staff `User` |
| Devices | One active device (the existing 1-device lock) | Several allowed; listed and removable under `staff/devices` |

### Payload rules
* **Data sent:** `type`, `notification_id`, `recipient` (type + id), and `student_id` / `target_id` when relevant. **Only a pointer:** the app refetches, and the server re-checks permission.
* **Nothing private on the lock screen:** no fee amounts, marks, salaries, call-recording details, health or discipline matters in the title or text. *"Fee reminder: due on 10 Dec"*, not *"₹12,000 due"*. Details show only after opening the app.
* **Shared phones:** a tap whose `recipient` is not the signed-in person opens nothing (Ridhzo's rule). A parent's push names the child: *"Ravi was marked absent today"*.
* Sent as **notification + data** messages, so Android shows them even when a battery saver has killed the app.

---

## 3. Device tokens

* **Register:** right after sign-in (Android 13+ drops every push until `POST_NOTIFICATIONS` is granted), again when the app comes back to the foreground, and when FCM rotates the token.
* **Unregister:** on sign-out, device reset (student 1-device lock), remote sign-out of a lost staff phone, and account deletion.
* **Upsert by token:** if the same phone signs in as someone else, the token moves to them. A token is never linked to two people.
* **Clean-up:** tokens FCM reports dead are deleted at once; tokens not seen for 60 days are deleted nightly.
* `device_tokens` gains `notifications_enabled` (the phone's permission state, reported by the app) so admins can see who will not get alerts.

---

## 4. Notification catalogue

**Channel** = the Android notification channel (§5). **WA** = also sent on WhatsApp (§7).

### Students and parents (student app)
| Event | Who gets it | Channel | Triggered by | WA |
| :--- | :--- | :--- | :--- | :---: |
| Marked absent today | Parent, student | Attendance | `attendance:send-daily-absent-webhook` / biometric sync | Parent |
| Attendance below threshold (weekly) | Student, parent | Attendance | `SendLowAttendanceAlerts` (configurable threshold) | Parent |
| Fee due in 3 days / overdue | Student, parent | Fees | `payments:enhanced-reminders` | Parent |
| Payment recorded, receipt ready | Student, parent | Fees | `PaymentController` / `ComponentPaymentController` store | — |
| Timetable change, class cancelled, holiday | Batch | Classes | `TimetableController`, `HolidayController` | — |
| Faculty daily update / homework posted | Batch (or subject group) | Classes | `daily_updates` (Module 2) | — |
| Event or college announcement | Selected batches or all | Announcements | `EventController`, admin broadcast | — |
| **Emergency / college closed** | Everyone | Urgent | Admin broadcast (`emergency_alert`) | All parents |
| Document approved / rejected | Student | Account | S14 document approvals | — |
| Profile change request approved / rejected | Student | Account | `StudentRequestController` | — |
| Mentoring slot booked, reminder 1 hour before | Student | Classes | `mentoring_bookings` | — |
| New lesson unlocked; "continue your course" nudge after 7 days inactive (max 1 a week) | Enrolled student / learner | Learning | `learning_enrollments`, `learning_progress` | — |
| New quiz ready, interview feedback ready (Phase 7) | Student | Learning | Module 11 | — |
| New placement opportunity for my course; application status changed | Student, alumni | Placements | `placement_opportunities`, `placement_applications` | — |
| Certificate ready | Student | Account | `student_certificates`, `CertificateGeneratorController` | — |
| Birthday wish (09:00) | Student | Announcements | `webhook:send-birthday` | — |
| Signed in on a new phone | Student | Account | Device lock (security) | — |

### Staff (staff app)
| Event | Who gets it | Channel | Triggered by |
| :--- | :--- | :--- | :--- |
| Missed call from a student or parent | Staff whose phone rang (**inbox only**: the phone already showed it, [07 §6](./07-staff-app.md#follow-ups-and-alerts)) + the student's mentor | Calls | `CallSyncService` |
| New enquiry assigned to me | Counsellor | Admissions | Website `enquire`, `external-leads` webhook, lead distribution |
| Follow-ups due today (09:00 summary) and when one becomes overdue | Assigned counsellor | Admissions | `enquiries.next_follow_up_date`, `FollowUpCalendarController` |
| Leave request waiting for me / my leave approved or rejected | Approver / applicant | Approvals | `LeaveApplicationController` |
| Student profile change request, document to verify | Admin staff (`manage students`) | Approvals | `StudentRequestController`, S14 |
| Mentoring slot booked with me | Faculty | Faculty | `mentoring_bookings` |
| Attendance not marked 15 min after my class ends | Faculty | Faculty | `timetables` + `attendances` check, every 15 min |
| Mentee absent 3 days in a row, or below threshold | Mentor | Faculty | `MentorAllocation` + attendance |
| Payment edited or deleted | Accountant, management | Alerts | `PaymentEditController` (audit) |
| Daily summary (17:00), faculty attendance summary (11:00, 18:00, monthly) | Management, principal, HR | Updates | `webhook:daily-summary`, `attendance:faculty-summary` |
| Backup failed, scheduler stopped, biometric sync failed | Super-admin | Alerts | `backup:health-check`, `CronHealthCheck`, `etimeoffice:auto-sync` |
| AI questions waiting for approval (Phase 7), Telugu script to review (Phase 8) | Subject faculty | Faculty | Modules 11–12 |
| My account signed in on a new phone; my phone signed out by an admin | That staff member | Alerts | Staff devices (security) |

New events are added to this table first, then built. An event not in the table does not send a push.

---

## 5. Android channels

Created by each app on first launch. Staff and students can silence any channel in Android settings; the app shows which are off.

| Student app channel | Importance | Staff app channel | Importance |
| :--- | :--- | :--- | :--- |
| Urgent (emergencies) | High, sound | Calls | High, sound |
| Attendance | High | Approvals | High |
| Fees | High | Admissions | High |
| Classes & updates | Default | Faculty | Default |
| Learning | Low | Alerts (system, security) | High |
| Placements | Default | Updates (summaries) | Low |
| Announcements | Default | | |
| Account | Default | | |

High-importance channels go as FCM `priority: high` (delivered immediately, even in Doze). Others go `normal`.

---

## 6. Rules

* **Quiet hours:** 21:00–07:00 Asia/Kolkata. Pushes in that window wait until 07:00. Exceptions: **Urgent** (emergencies) and staff **Alerts** for system failures.
* **No floods:** several pushes of the same type to one person within 10 minutes collapse into one (*"3 new homework posts"*), using an Android tag per type. Learning nudges: at most 1 a week.
* **Preferences:** in the app's settings, per category, stored in `notification_preferences` (`notification_type = push`). The table gets a `notifiable_type` / `notifiable_id` pair (backfilled from `user_id`) so students and parents can have settings too. **Cannot be muted in the app:** Urgent, fee and attendance alerts to parents, security alerts. Muting a category still keeps the inbox row.
* **Language:** student and parent pushes use `parent_contacts.preferred_language` or the student's app language (English / Telugu), from Laravel language files. Staff pushes are English.
* **Deep links:** each `type` maps to one screen (e.g. `fee_due` → Fees, `leave_request` → that leave request, `missed_call` → the student's Calls tab). An unknown type opens the inbox.
* **Inbox:** every push is also in the in-app inbox (unread count = app badge), kept 90 days. Reading on one device marks it read everywhere.
* **Never blocks the action:** pushes are queued after the database commit. If FCM is down, the job retries 3 times (1, 5, 15 minutes) and then logs `failed`. The fee, leave or attendance save still succeeds.
* **Who may send broadcasts:** batch or college-wide announcements need the new permission `send announcements` (recommend principal, admin, academic-coordinator). Every broadcast is in the activity log with its audience.

---

## 7. Push, WhatsApp or SMS

| Situation | Push | WhatsApp | SMS |
| :--- | :---: | :---: | :---: |
| Everything in §4 for students and staff | ✓ | — | — |
| Parent: absent today, low attendance, fee due or overdue, emergency | ✓ | ✓ (existing `WhatsAppService`, approved templates) | — |
| Parent or student with no active app device for 30 days, for a WA-marked event | — | ✓ | — |
| OTP login | — | ✓ | Fallback |

Push is free and unlimited; each WhatsApp message costs money and needs an approved template. So push is the default. WhatsApp is kept where a parent might not have the app (Decision #6 still picks the WhatsApp provider).

---

## 8. APIs and tables

**Endpoints** (added to [05 §3](./05-api-auth-and-data-model.md#3-endpoint-map-by-module) and [08 §5](./08-api-catalogue.md#5-new-apis-that-dont-come-from-a-web-route)):

| App | Endpoints |
| :--- | :--- |
| Student app | `POST auth/device/fcm-token` `{token, device_id, notifications_enabled}`, `DELETE auth/device/fcm-token`, `GET notifications` (cursor, `?unread=1`), `POST notifications/{id}/read`, `POST notifications/read-all`, `GET notifications/unread-count`, `GET/PUT notification-preferences` |
| Staff app | Same under `/api/v1/staff/` (`devices/fcm-token`, `notifications…`, `notification-preferences`) |
| Staff app (admin) | `POST staff/announcements` `{title, body, audience: {batches[], courses[], roles[], all}, channel, send_at?}` (`send announcements`), `GET staff/announcements`, `GET staff/push/stats` (sent, delivered, failed, phones with notifications off; `manage settings`) |

**Table changes** (in [05 §4](./05-api-auth-and-data-model.md#4-new-tables--key-columns)):
* `device_tokens` + `notifications_enabled`, `app` (`student` / `staff`).
* `notification_preferences`: add `notifiable_type`, `notifiable_id`; make `user_id` nullable; unique on (notifiable, type, category).
* `notifications`: unchanged; `data` holds `type`, `title`, `body`, `target`, `student_id`.
* `announcements` (new): `id`, `created_by`, `title`, `body`, `audience` (JSON), `channel`, `send_at`, `sent_at`, `recipients_count`.
* `notification_logs`: unchanged (`channel = push`).

**Config:** `FIREBASE_PROJECT_ID`, `FIREBASE_CLIENT_EMAIL`, `FIREBASE_PRIVATE_KEY` in `.env` only, never in the repo or the apps. Server must allow outbound HTTPS to `oauth2.googleapis.com` and `fcm.googleapis.com`.

---

## 9. Build plan and cost

| When | Work | Effort |
| :--- | :--- | :--- |
| **Student Phase 1** (weeks 1–3) | Firebase project; `FcmSender` + tests; `NotificationService::notify()`; `device_tokens`; `Notifiable` on `Student` and `ParentContact`; preferences migration; inbox + token endpoints; Capacitor push, channels, deep links | ~1.5 weeks backend + 3 days app |
| **Staff S-A** (weeks 1–3) | Copy Ridhzo `push.ts` + `PushHandler.tsx`; staff token + inbox endpoints; Alerts channel (security, system) | 3 days app |
| **Each later phase** | Adds its own rows from §4 as the feature ships (fees in Phase 2 / S-D, approvals in S-B, admissions and calls in S-C…) | ~0.5 day per event, including its test |
| **Student Phase 5 / Staff S-F** | Announcements screen, push stats, WhatsApp fallback after 30 days | 3 days |

**Cost:** FCM is free. Development fits inside the existing phase budgets ([04](./04-budget-roadmap-and-decisions.md#1-budget--operating-expenses-200300-students)): the Laravel extensions line already includes FCM, and the staff app budget includes the S1 Notifications module.

---

## 10. Testing and risks

**Tests** (added to [06 §1](./06-quality-compliance-and-risks.md#1-testing-strategy)):
* **Unit (PHPUnit, `Http::fake()`):** audience for each §4 event (right parent, every sibling's parent, mentor, approver); quiet hours; collapsing; preferences and unmutable categories; dead-token removal; no amounts in push text.
* **Integration:** the event (e.g. a leave request) creates the inbox row and queues exactly one push per device; a failed FCM call does not roll back the save.
* **Device checklist:** push arrives with the app closed on Xiaomi, Oppo/Realme, Vivo, Samsung and a stock Android phone; tap opens the right screen on a cold start; sign out → no more pushes; second account on the same phone does not get the first account's pushes.

**Risks** (added to [06 §5](./06-quality-compliance-and-risks.md#5-risk-register)): too many pushes → people mute the app (limits in §6, category settings); a push goes to the wrong parent (audience tests on sibling and shared numbers, pointer-only payloads); FCM service-account key leaked (`.env` only, rotate yearly); battery savers delay pushes (high priority for time-sensitive channels; WhatsApp stays for critical parent alerts).

# AGENTS.md: rules for AI coding agents (Antigravity and others)

This repo is the **UVCHM college ERP** (Laravel 11, live in production) and, under `mobile/`, the **Student app** and **Staff app** being built on top of it.

## What to read first
1. [`docs/mobile-platform/10-prd.md`](docs/mobile-platform/10-prd.md): what we are building and why.
2. [`docs/mobile-platform/11-build-plan.md`](docs/mobile-platform/11-build-plan.md): the ordered task list. **Work only on tasks from this file**, one at a time.
3. The detail doc each task links to (01–09 in `docs/mobile-platform/`). They hold the exact endpoints, tables and rules. If code and a doc disagree, stop and say so in the PR.

Use the `/build-task` workflow (`.agents/workflows/build-task.md`) to run a task.

## Never
* **Never run tests or migrations against the real database.** Tests must use `.env.testing` with a database ending in `_testing`. If `.env.testing` does not exist yet, do task T0.1 first. Never run `migrate:fresh`, `db:wipe` or seeders against `.env`.
* **Never read, print, commit or copy** `.env`, Firebase service-account JSON, `google-services.json`, keystores, R2 keys or API keys. No secrets in `mobile/` code: AI, Firebase admin, R2 and content keys live only on the server.
* **Never change an existing migration.** Add a new, reversible one.
* **Never change how the web admin behaves** unless the task says so. When moving logic out of a controller, write tests pinning today's behaviour first, and keep them passing.
* **Never invent permissions.** A staff API uses exactly the Spatie permission or role of its web route (shown in `08-api-catalogue.md` §8).
* **Never log request bodies** of OTP, call-sync or upload endpoints.
* **Never edit the Ridhzo source** (`~/Documents/ridhzo app`, `~/Documents/ridhzo`). Copy files into this repo, then change the copies.
* Don't touch `vendor/`, `node_modules/`, `storage/`, `public/build/`, `affected_parents_nov19.csv`.

## Stop and ask (write the question in the PR or chat, don't guess)
* Adding a Composer or npm package that the task or detail docs don't name.
* Anything that changes fee, payment, salary or attendance calculations (tasks marked ✋).
* Deleting a route, table or column that has callers, or data in production.
* A management decision the PRD lists as open (§10) affects the task.

## Backend conventions (Laravel)
* PHP 8.2+, Laravel 11. Follow the existing style; run `vendor/bin/pint --dirty`.
* Student/parent/learner API in `routes/api_v1.php` under `/api/v1/`; staff API in `routes/api_v1_staff.php` under `/api/v1/staff/` with `auth:sanctum` + `abilities:staff` + the web route's permission.
* Public OpenAPI 3.0.3 docs are served at `/api-docs` (`/api-docs/json`) dynamically from `routes/api_v1*.php` and `FormRequest` rules via `App\Http\Controllers\Api\ApiDocumentationController`; keep `FormRequest` classes used on API routes safe to instantiate without an authenticated user.
* Every response uses the envelope `{success, data, error, meta}` through `App\Http\Responses\ApiResponse` (created in T1.1). Use Form Requests for input and API Resources for output. Never return Blade from an API.
* **Business logic lives in services** (`app/Services`, reuse the 29 that exist) and is shared by the web controller and the API controller. API controllers stay thin.
* Queued jobs dispatch **after commit**. External calls (FCM, WhatsApp, OpenRouter, R2) never make the user's request fail; they retry in the queue.
* Dates and "today" in **Asia/Kolkata**.
* Tests: PHPUnit feature tests in `tests/Feature/Api/…`, Arrange-Act-Assert, descriptive names. `Http::fake()` for every outside service. ≥ 80% coverage on new code. Run `php artisan test` and `vendor/bin/phpstan analyse`.

## App conventions (`mobile/`)
* npm workspaces. `apps/student`: Vite + React + TypeScript + Tailwind + Capacitor. `apps/staff`: Expo + Expo Router + TypeScript, built like the Ridhzo app. Shared only: `packages/api-client`, `packages/schemas`. UI components are not shared between the two apps.
* Server data through TanStack Query; forms through React Hook Form + Zod schemas from `packages/schemas` (same rules as the Laravel Form Request).
* Tokens only in encrypted storage. No sensitive data written to disk in the Staff app. `FLAG_SECURE` on learning-content screens (student) and fee/salary screens (staff).
* Student and parent text in English and Telugu (i18n keys, no hard-coded strings). Staff app in English.
* Run `npm run typecheck && npm test` in `mobile/`. Test logic (hooks, utils, call matching) with Vitest/Jest; check screens on a real Android phone for device-checklist tasks.

## Commands
```bash
cp .env.testing.example .env.testing    # first-time test DB setup
php artisan migrate --env=testing       # migrate uvchm_testing
php artisan test                        # uses .env.testing
vendor/bin/pint --dirty
vendor/bin/phpstan analyse
php artisan route:list --path=api/v1
cd mobile && npm run typecheck && npm test
```

## Pull requests
* Title: conventional commit, e.g. `feat: student OTP login (T1.7)`. Types: feat, fix, refactor, docs, test, chore, perf, ci.
* Body: task ID, what changed, how it was tested (commands and results), anything left undone, any doc corrected.
* In the same PR, tick the task in `11-build-plan.md` and add the PR link.

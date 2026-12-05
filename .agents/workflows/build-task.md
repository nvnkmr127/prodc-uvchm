---
description: Build one task from docs/mobile-platform/11-build-plan.md end to end (usage /build-task T1.7, or /build-task to take the next one)
---

1. Read `AGENTS.md`. Follow it for the whole task.
2. Open `docs/mobile-platform/11-build-plan.md`. If a task ID was given, take that task. Otherwise take the first unchecked task whose "Needs" are all checked. If its "Needs" are not all checked, stop and say which ones are missing.
3. Read the PRD requirement IDs and every detail doc section the task links to. Read the existing code it touches (controllers, models, services, routes, tests) and trace the real flow before planning.
4. If the task says "Split first": write the sub-tasks into the build plan as `<ID>a`, `<ID>b`… (each small enough for one PR), open a PR with only that change, and stop.
5. Write a short plan in chat: files to add or change, tests to write, anything that needs the owner (✋ tasks, new packages, open decisions). If something needs the owner, stop here and ask.
6. Create the branch `task/<id>-<short-name>` from the latest `main`.
7. Write the tests first and run them: they must fail for the right reason.
8. Implement the smallest change that makes them pass, reusing existing services and code.
9. Run `php artisan test`, `vendor/bin/pint --dirty`, `vendor/bin/phpstan analyse`, and for app changes `cd mobile && npm run typecheck && npm test`. Fix until everything is green.
10. Tick the task in `11-build-plan.md`. Correct any detail doc the work proved wrong.
11. Commit with a conventional message that names the task, push the branch, and open a PR with: task ID, what changed, test commands and results, what is not done. Do not merge.
12. Report the PR link and anything the reviewer should check by hand (device checks, web pages to click through).

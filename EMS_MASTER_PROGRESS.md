# EMS Master Progress and Handover

Updated: 2026-12-02
Project: `D:\EMS`

## Current environment access

- Project source at `D:\EMS` is readable and writable from this Codex session.
- The Windows Docker CLI is present, but this session cannot connect to the existing Docker Desktop engine. Both `docker version` and `docker compose ps` return `permission denied` for `npipe:////./pipe/dockerDesktopLinuxEngine`.
- Local `Backend/vendor/autoload.php` is absent, so local Artisan and PHPUnit cannot start. Do not reinstall dependencies in Windows; the project uses its existing Docker backend.
- The Angular source is present, but its local `node_modules` does not contain the configured `@angular/build:application` package. The local production build therefore cannot run.
- No Docker container, database, volume, dependency set, or project data was changed during this update.

## Work present in source

The project already contains the foundation, attendance, assessment/results, and authentication work documented in the conversation. The following incremental source additions are present:

- Student mobility: additive migration, model, controller, API routes, permission setup, Angular service/workspace/navigation, and feature tests.
- Timetables: additive migration, model/resource/controller, school/teacher visibility and review workflow, Angular API/workspace/navigation, and feature tests.
- Assignments: additive migration and models, teacher draft/publish flow, student submissions, teacher grading, scoped API access, notification events, Angular workspace/navigation, and feature tests.
- Communication: additive announcement/message migration, models, notification type, school-scoped APIs, teacher-to-assigned-student messaging and recipient lookup, Angular workspace/navigation, and feature tests.

These changes have not been runtime-verified in the current environment. Feature tests exist in the source tree, but their results must be confirmed in the existing backend container before describing the modules as passing.

## Verification performed in this Codex session

- PHP syntax check passed for 96 files across backend application code, current migrations, seeders, routes, and related feature tests.
- Laravel Pint check passed for the selected changed controllers.
- `php artisan --version` could not run because local `vendor/autoload.php` is missing.
- `npm run build` could not run because `@angular/build:application` is not installed in the local frontend environment.
- Docker engine checks could not run beyond the CLI client because this session lacks access to the Docker Desktop named pipe.

## Remaining work

1. In a Windows PowerShell session that can access the already-running Docker Desktop engine, inspect the current compose services and confirm the backend autoloader exists. Do not recreate containers or reinstall dependencies.
2. Apply the new additive migrations against `ems_test_database` only, then run mobility, timetable, assignment, communication, attendance, and assessment feature tests. Preserve the existing `ems_database` and all volumes.
3. Run the Angular production build inside the existing frontend container; fix any compiler errors that appear.
4. Review authorization and school/region scope across new workflows after runtime tests.
5. Continue the remaining requested product areas, including student documents/IDs/transcripts and role-specific dashboards/reports, after the current increments are verified.
6. Update this handover with exact test/build results and outstanding work. Do not mark a feature complete without successful verification.

## Safe verification commands for the existing Docker environment

From Windows PowerShell in `D:\EMS`, first inspect, without recreating services:

```powershell
docker compose ps
docker compose exec backend sh -lc "test -f vendor/autoload.php && echo 'Dependencies exist'"
docker compose exec backend php artisan --version
```

Before running tests, ensure the backend is pointed at `ems_test_database` through the existing test configuration. Then run the feature suites individually:

```powershell
docker compose exec backend php artisan test --compact tests/Feature/Students/StudentMobilityTest.php
docker compose exec backend php artisan test --compact tests/Feature/Timetables/TimetableWorkflowTest.php
docker compose exec backend php artisan test --compact tests/Feature/Assignments/AssignmentWorkflowTest.php
docker compose exec backend php artisan test --compact tests/Feature/Communication/CommunicationWorkflowTest.php
docker compose exec backend php artisan test --compact tests/Feature/Attendance
docker compose exec backend php artisan test --compact tests/Feature/Assessments
```

Run new migrations only after confirming the test database configuration:

```powershell
docker compose exec backend php artisan migrate --database=pgsql
```

Build Angular inside its existing container:

```powershell
docker compose exec frontend npm run build
```

## Account workflows and final acceptance audit (2026-11-25)

### Verification results reported by the user before this increment

- Student-operation suite: **3 tests, 14 assertions passed**.
- Full backend feature suite: **38 tests, 212 assertions passed**.
- Angular production build completed successfully.
- These results predate the account/profile changes below and are recorded as user-reported, not as checks run in this Codex session.

### Account and profile gap closed

The prior authentication surface contained login, logout, and current-user retrieval only. I added:

- An authenticated self-profile update for the signed-in user's name and email. Changes require the current password; only the current user's own profile fields are accepted. Role assignments, school memberships, active status, and passwords cannot be supplied through this endpoint.
- An authenticated password-change workflow requiring the current password, a confirmed new password of at least 12 characters, and rotation of the remember token.
- A rate-limited password-reset request and completion workflow using Laravel's existing password broker, `password_reset_tokens` table, and reset notification. The response is the same whether an account exists or not. Reset links target the Angular `/reset-password` route using `EMS_FRONTEND_URL` (default `http://localhost:4200`).
- Email verification for changed email addresses using Laravel's signed, expiring verification links. Verification links use a signed API route and redirect to Angular login with a completion message. Users can request another verification email from their profile page.
- Angular screens for profile/password changes, forgot password, and reset password; added role-independent profile navigation and the login recovery link. These use the configured CSRF-cookie flow, loading/validation/error/success states, and do not expose account role or school controls.
- Seven focused backend feature tests covering authentication, profile updates and forbidden extra fields, incorrect current password, verification/resend, password change, reset enumeration privacy, token completion, and invalid-token rejection.

### Database and calendar findings

- No migration was added. Profile updates use existing `users` columns (`name`, `email`, `email_verified_at`, `password`, `remember_token`) and reset uses the existing `password_reset_tokens` table. No database data or encryption key was changed.
- The current academic schema has `academic_years.school_id` and a school-local unique `(school_id, name)`; each `terms` row belongs to one school-owned `academic_year_id`. There is no regional calendar entity or shared period identifier. Different date ranges do not reliably prove that schools consider two periods equivalent, so I did not add a guessed mapping.
- Interim regional export behavior remains exact matching on academic-year and term labels within the Education Officer's configured school/region/global scope. It excludes outside-scope schools and student identifiers. If the supervisor wants cross-label calendar normalization, the required decision is whether and how schools link local academic years and terms to a centrally governed regional period, including what happens when dates or labels differ.

### Recheck of roles and essential workflows

Source review of the current API routes, permission seeder, policies/controllers, Angular routes/workspaces, and feature tests confirms these existing paths:

| Role | Existing authorized demonstration path |
| --- | --- |
| Teacher | Assigned-section roster; attendance; assessment and mark entry/submission; class assignments and grading; assigned timetable; student/parent messages. |
| Record Officer | Student registration and enrollment (including the new existing-student enrollment action); promotion/transfer requests; documents and ID cards; school-scoped attendance and result reports/CSV; academic and timetable setup. |
| Director | School-scoped attendance, result, transfer, timetable, and document reviews; result publication; school reports/CSV. |
| Student | Own attendance, schedule, assignments, documents/ID card, and published results/transcript only. |
| Parent | Linked children's schedules, assignments, documents/ID cards, attendance, and published results only. |
| Education Officer | Timetable/announcement data and aggregate regional result CSV limited to the configured school, region, or global scope; no individual-student export. |

The earlier handover's workflow tests and the user's prior passing results cover attendance (18 tests / 82 assertions), assessment workflow (3 / 33), student records (3 / 24), student operations (3 / 14), and regional reports (1 / 9). These are historical results and are not new verification of the account changes. The role and module paths are present, but the newly added screens/endpoints remain unverified until the commands below pass in Docker.

### Remaining limitations

- There is no system-administrator role or permission for creating users, assigning their roles, creating role profiles, or managing school memberships. Those powers are deliberately excluded from self-service profile updates. Before adding privileged account provisioning, the supervisor must identify which existing trusted role (if any) may create each role/profile and set school or regional scope. Interim: provision accounts through the existing trusted setup process, then users manage only their own profile and credentials.
- Password-reset and verification emails use Laravel's configured mail transport. The application configuration defaults to the log mailer when no `MAIL_MAILER` is set; production delivery therefore needs an approved mail transport configured outside source control. No environment file or mail credential was changed.
- Regional cross-calendar normalization remains a supervisor data-governance decision as described above.

### Verification in this Codex session

- PHP syntax checks passed for all eight changed backend PHP files: `AuthController`, `EmailVerificationController`, `PasswordResetController`, `AppServiceProvider`, `User`, API routes, services config, and `AuthAccountWorkflowTest`.
- Pint passed on temporary copies of all changed PHP files, and source files matched the formatted copies. Direct formatting of `D:\EMS` source files was blocked by the local file-write boundary.
- One Docker access attempt failed before reaching the engine with `permission denied while trying to connect to the docker API at npipe:////./pipe/dockerDesktopLinuxEngine`. As instructed, no repeat Docker attempts were made. The new account tests, current full feature suite, and current Angular build were **not run**.
- Local runtime checks are unavailable here: `Backend/vendor/autoload.php`, `frontend/node_modules/typescript/bin/tsc`, and `frontend/node_modules/@angular/build` are absent.
- No migrations, containers, databases, volumes, `.env`, `.env.docker`, or running app encryption settings were changed.

Run these commands from Windows PowerShell with access to the existing Docker Desktop engine. They run tests only against `ems_test_database`; no migration or reset is required:

```powershell
Set-Location D:\EMS
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature/Auth/AuthAccountWorkflowTest.php'
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature'
docker compose exec frontend npm run build
```

## End-to-end completion pass and existing-student enrollment (2026-11-25)

### State and role audit

- Read this handover, `Backend/AGENTS.md`, the API routes, role permission seeder, policies, reporting controller/test, student operations controller/policy/tests, and the Angular routes and role workspaces before selecting the change.
- Confirmed that all six roles have guarded workspace routes and role-scoped backend workflows: Teacher, Record Officer, Director, Student, Parent, and Education Officer. The source includes student registration, first enrollment, mobility, attendance submission/review, results approval/publication, timetables, assignments/submissions, communication, protected student records/ID cards, transcripts, and school/regional result CSV reports.
- The backend already supported adding an enrollment to an existing student, and `StudentApiService.enroll()` already called it. The student operations screen had no action for that API, leaving an essential path unavailable to Record Officers.
- Existing access boundaries remain enforced by the backend: teacher assignment scope; active school memberships for school staff; regional/global officer profile scope; linked student/parent ownership; published-only student results; and authorized private document download routes.

### Implemented

- Added a Record Officer action to enroll an existing learner in another academic year from the authorized student roster. The form selects an available school year, a class within that year, a section within that class, and an enrollment date. It uses the existing API and shows request validation errors, busy state, success notice, and cancellation.
- Added a focused `StudentOperationsTest` case that verifies a valid new-year enrollment is persisted and a second enrollment for that same student/year is rejected without creating an extra row.
- No backend behavior or migration changed in this increment. No database, container, volume, credential, or existing record was changed.

### Migration/table effects already present in the project

No migration was added in this pass. The existing additive EMS migrations cover:

| Migration area | Tables created or extended |
| --- | --- |
| Foundation and access control | Extends `users`; creates regions, schools, roles/permissions and their pivots, students, parents and parent links, teachers, education officers, academic years/terms, grade levels, classes, sections, subjects, class subjects, enrollments, and teacher assignments. |
| Attendance | Attendance sessions, student attendance records, and teacher attendance records. |
| Assessment/results | Grading scales/items, assessments, result batches, marks, workflow events, corrections, mark changes, and notifications. |
| Student mobility | Student mobility requests. |
| Timetables | Timetable records. |
| Assignments | Assignments and student submissions. |
| Communication | Announcements and messages. |
| Student records | Student documents and student ID cards. |

These migrations are already part of the project history; this report does not recommend rerunning or resetting them. The student-record migration and its isolated-database test were previously reported applied/passing by the user.

### Verification status for this pass

- `php -l Backend/tests/Feature/Students/StudentOperationsTest.php` passed.
- Pint passed on a temporary copy of the changed PHP test, and the checked source matched Pint's formatted output. Pint could not write directly to the protected source file, so it was used only as a non-mutating check of the actual source.
- `docker version` reached the Docker CLI but failed to connect to the running engine with `permission denied` for `npipe:////./pipe/dockerDesktopLinuxEngine`. Per the request, no further Docker attempts were made. The new student enrollment test, full feature suite, and Angular build have **not** been run in this session.
- The user-reported earlier results remain prior results: student records focused tests **3 tests / 24 assertions**; assessment workflow **3 / 33**; regional report **1 / 9**; Angular production build succeeded after dashboard/reports changes; earlier full feature suite **36 / 195** before the latest report change. None of these confirms the new enrollment UI/test.

### Remaining acceptance gaps and demonstration path

- New source changes need runtime verification in the existing containers. Local backend autoload and Angular build packages are absent in this Codex environment, and Docker named-pipe access is blocked.
- The EMS has no self-service account/profile provisioning screen; demo users, their role/profile records, school memberships, and parent-child links must already be provisioned through the existing approved setup process.
- Regional result aggregation matches school academic-year and term names because the schema has school-owned calendars and no shared regional calendar mapping. Schools using different labels for equivalent periods will not be combined automatically.
- After verification, demonstrate with existing accounts and data: (1) Teacher selects assigned section, records/submits attendance and marks, and uses assignments/messages; (2) Record Officer registers a learner, enrolls an existing learner in a later year, requests promotion/transfer, uploads records, and exports school results; (3) Director reviews attendance/results/transfers/timetables/documents and publishes results; (4) Student sees only own published results, schedule, assignments, attendance, documents, and ID card; (5) Parent sees only linked children's published results and records; (6) Education Officer sees only the configured school/region/global aggregate report and permitted schedule/announcement data.

Run these checks in the already-running Docker environment from Windows PowerShell, with tests explicitly pointed at `ems_test_database`:

```powershell
Set-Location D:\EMS
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature/Students/StudentOperationsTest.php'
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature'
docker compose exec frontend npm run build
```

Do not use destructive migration/reset commands. No migration is needed for the new enrollment screen.

Never use destructive reset commands such as `migrate:fresh`, `db:wipe`, `docker compose down -v`, or volume-prune commands for this work.

## Follow-up session confirmation (2026-11-25)

### State checked in this session

- `D:\EMS\EMS_MASTER_PROGRESS.md`, `Backend\AGENTS.md`, project routes, current migrations, related models/controllers, Angular assessment screens, and related feature tests were inspected before edits.
- No `.ai/rules` directory was found. No local Git repository was found at `D:\EMS` or `D:\EMS\Backend`.
- The source files for mobility, timetables, assignments, and communication are present. Their prior tests are present, but were not run in this session.
- `Backend\vendor` contains package folders and Pint, but `Backend\vendor\autoload.php` is absent. Local Artisan therefore remains unavailable.
- `frontend\node_modules\@angular\build` is absent. The production build was attempted and failed because the configured `@angular/build:application` builder package could not be found.
- `docker version` and `docker compose ps` were attempted again; both are blocked by permission denied for `npipe:////./pipe/dockerDesktopLinuxEngine`. `docker compose config --quiet` passed, which validates only the Compose file and does not prove service access.

### Source changes made

- Added `GET /api/results/students/{student}/transcript`, reusing the existing result calculator and the same `viewResults` authorization used for student/parent results.
- The endpoint labels the response `unofficial_student_transcript`, includes a generated timestamp, and receives only results exposed by the calculator after publication.
- Added a student/parent print view in the Angular assessment workspace.
- Extended the assessment workflow feature test to assert that approved-but-unpublished results do not appear in a transcript, published results do appear, and an unrelated student is denied.
- No database migration, database record, Docker service, or volume was changed.

### Verification in this session

- PHP syntax checks passed for `StudentResultsController.php`, `routes/api.php`, and `AssessmentResultsWorkflowTest.php`.
- Pint passed for those three changed PHP files.
- The assessment workflow test was not executed because Docker is inaccessible and local Laravel autoloading is missing.
- Angular production build was attempted and failed because `@angular/build:application` is missing locally.
- No runtime check or feature test should be considered passing based on this session.

### Next steps

1. Run the assessment workflow test, mobility/timetable/assignment/communication tests, and existing attendance tests from a PowerShell session that can access the existing Docker engine. Use `ems_test_database`; never reset either database.
2. Build Angular in the existing frontend container.
3. Complete and runtime-verify the student document and ID-card increment. Its backend API is now present; its frontend workspace remains outstanding. Then continue role-specific dashboards and reports.

### Published-results transcript increment

- `StudentResultsController` now exposes an unofficial transcript response derived from `AssessmentResultCalculator`; its `viewResults` Gate check limits access to the same student or linked parent allowed by the existing results API.
- The calculator filters to result batches whose status is `published`; the transcript returns the calculator output and labels itself unofficial.
- Added a print-friendly transcript view and service call to the Angular assessment workspace.
- Added regression assertions for unpublished-result exclusion, published transcript content, and denial for an unrelated student.
- No migration was needed and no database was accessed for this change.
- Checks performed: PHP lint passed for the changed controller, API routes, and assessment workflow test; Pint passed for those PHP files. The targeted feature test was not run because this session cannot access Docker and local `vendor/autoload.php` is missing. Angular build was attempted and failed because `@angular/build:application` is missing locally.

To verify after this session is opened in a PowerShell environment with Docker access, first confirm `ems_test_database` is the test database used for commands. Then run:

```powershell
Set-Location D:\EMS
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature/Assessments/AssessmentResultsWorkflowTest.php'
docker compose exec frontend npm run build
```

## Angular type-error follow-up (2026-11-25)

### Confirmed source behavior and fixes

- `AssignmentResource` emits a `grade` field when its section relation is loaded. The field can be `null` if its related grade level is absent, so `AssignmentView` now declares `grade: string | null`.
- The announcement form stores `school_id` as `number | null` while the school selector is unselected. `publish()` now returns when no school is selected, then builds an explicit request payload using the narrowed numeric ID. No unsafe cast or backend change was made.

### Verification

- The user reported that the assessment workflow suite passed earlier with 3 tests and 33 assertions. That is a user-provided result, not a test run performed in this session.
- I retried `docker compose exec frontend npm run build` after the edits. It did not reach the frontend container; Docker returned `permission denied` for `npipe:////./pipe/dockerDesktopLinuxEngine`.
- No assessment test rerun was needed for these frontend-only type fixes, and no database, migration, container, or volume was changed.

Run this in a Windows PowerShell session with access to the existing Docker Desktop engine to verify the build:

```powershell
Set-Location D:\EMS
docker compose exec frontend npm run build
```


## Latest user verification and student records increment (2026-11-25)

### User-reported runtime results

- The user confirmed that `docker compose exec frontend npm run build` completed successfully in the existing frontend container, ending with “Application bundle generation complete.”
- The user confirmed that the assessment workflow test passed with 3 tests and 33 assertions.
- These are accurately recorded as user-verified results. This Codex session could not independently rerun them because Docker Desktop named-pipe access is still denied here.

### Next priority selected after inspection

- The transcript endpoint and print view were already present; they were not recreated.
- Current source search found no student document or ID-card implementation. The handover already listed these ahead of broader dashboards, so student records were selected as the next gap.

### Student records source changes

- Added an additive migration for `student_documents` and `student_id_cards`, with school/student/user foreign keys, review and issuance history, unique card numbers, and lookup indexes.
- Added Eloquent models, relationships, factories, API resources, scoped routes, and `StudentRecordsController` endpoints for listing/uploading/downloading/reviewing private documents and viewing/issuing current student ID cards.
- Student/parent access is limited to their own linked student. School staff access requires the relevant seeded permission and active membership in the record’s school. Teachers and unrelated schools are denied.
- Uploaded files use Laravel’s configured `local` disk under its private storage root, receive generated filenames, are not exposed as paths in API responses, and are served only through an authorized download route. Upload validation accepts PDF/JPEG/PNG up to 10 MB.
- Re-issuing an ID card revokes the previous active card for that student and school. The migration is additive. At the time of this earlier update, it had not yet been applied.
- Added `StudentRecordsTest` coverage for upload, download, director review, student ownership, cross-school denial, and card replacement. At the time of this earlier update, the tests had not yet been run.

### Verification in this session

- PHP syntax checks passed for the 13 changed PHP files.
- Pint formatting passed for all 13 changed PHP files when checked and formatted on writable temporary copies. The direct formatter could not write to `D:\EMS\Backend\app\Policies\StudentPolicy.php`; the formatted result was applied through the approved source-edit path and the temporary-copy check then passed.
- Docker access was retried. `docker version` and a backend test-database config check both failed before reaching a container with `permission denied` for `npipe:////./pipe/dockerDesktopLinuxEngine`.
- No migration, feature test, database update, container operation, or volume operation was performed.

### Student-record status after user follow-up

- The user later confirmed that the migration was applied to `ems_test_database` and `StudentRecordsTest` passed (3 tests, 24 assertions).
- The Angular documents and ID-card workspace was subsequently added, and the user reported its production build succeeded before the role-dashboard changes below.
- The role-dashboard changes have a separate, current build/test verification status documented in the final section of this progress file. Do not rerun the student-record migration; it is already applied according to the user.

## Student documents and ID-card Angular workspace (2026-11-25)

### Backend behavior confirmed before frontend work

- `routes/api.php` exposes only list/upload documents, protected document download, document review, current ID-card lookup, and ID-card issuance. The workspace contains no delete or separate revoke action because the API does not provide those actions.
- Upload accepts the backend's five document types and PDF/JPEG/PNG files up to 10 MB. Rejected documents require a review note. ID-card issue dates cannot be in the future and expiry must be after issue date.
- The policy limits linked students and parents to their linked records. Record officers need active membership and the document-management or ID-card permission to upload/issue. Directors need active membership and the document-review permission to review documents. Private downloads pass through the authorized API endpoint.
- The document API resource includes a `download_url`, but the Angular UI does not render or use it. It requests the private file by document ID from the protected download endpoint and creates a short-lived browser object URL only after that authorized request succeeds.

### Frontend changes

- Added `StudentRecordsApiService` interfaces and calls for the existing endpoints.
- Added a standalone student records workspace: record officers can find students within an active school, upload/review document status, download permitted files, and issue/replace cards; directors can find in-scope students, download documents, and verify/reject pending documents; students and parents can view/download only the records exposed for their own or linked student accounts and view current cards.
- Added the `/student-records` route with role guards and a matching workspace navigation entry for the supported roles.
- UI includes loading, empty, success, and error states, backend validation-message display, upload size guidance, required rejection notes, and confirmation before card replacement. No backend files or database structures were changed in this increment.

### Verification and current state

- The user confirmed the student-record migration was applied to `ems_test_database` after confirming the configured database name, and the focused backend suite passed: **3 tests, 24 assertions**. This is user-reported; it was not rerun in this session.
- Attempted the requested `docker compose exec frontend npm run build`. It failed before reaching the frontend container with `permission denied while trying to connect to the docker API at npipe:////./pipe/dockerDesktopLinuxEngine`. Therefore this Angular change has not been build-verified here.
- No containers, databases, migrations, or volumes were modified in this session.

Run this in the existing PowerShell session that can access Docker Desktop to verify the Angular build:

```powershell
Set-Location D:\EMS
docker compose exec frontend npm run build
```

Then continue with the remaining role dashboards and reporting gaps after the student-record workspace build is confirmed.

## Role dashboard and navigation increment (2026-11-25)

### Confirmed starting state

- The user reported that the Angular production build succeeded after the student-record workspace was added, and reported the student-record migration/test result above. Those are user-provided results, not checks rerun at the start of this increment.
- The `/workspace` page previously showed the signed-in user and role labels with module links but no role-specific live summary.
- Existing API review confirmed server-side scope for the data used below: teacher assignments/assessments are limited to assigned teaching records; record officers and directors are limited to active school memberships; director review queues are scoped; student endpoints are self-scoped; parent assignments/timetables/results are scoped to linked children; education-officer timetable and announcements follow the officer's school, regional, or global scope.
- `/attendance` already had student/parent history-only views and allowed those roles, but the workspace hid its link from students and parents.

### Changes

- Added role-specific workspace summary cards using existing APIs only:
  - Teacher: assigned class subjects, visible assessment count, and assignments in assigned classes.
  - Record officer: visible student-record count and permitted timetable-entry count.
  - Director: student-record count, submitted result batches and attendance sessions awaiting review, and timetable-entry count.
  - Student: published subject-result count, available published assignments, and approved schedule entries for active enrollment.
  - Parent: linked-student count, assignments for linked active enrollments, and approved schedule entries for linked active enrollments.
  - Education officer: approved timetable-entry and announcement counts within the officer's authorized scope.
- Added up to three recent, role-visible announcement titles to the workspace. The announcements API scopes schools and audiences before returning data.
- Dashboard totals request one row and display the server's scoped pagination total to avoid loading unnecessary student or assessment records.
- Added loading, retry, error, and true empty-announcement states. No fabricated metrics or new backend endpoints were added.
- Exposed the existing attendance-history link to students and parents; their route guards and backend access rules were already present.
- Added optional page-size parameters to existing assessment, assignment, and timetable API service methods for the dashboard's one-row count requests.

### Verification

- The user reported a successful Angular production build after the student-record screen was added. That build predates this dashboard increment.
- I attempted `docker compose exec frontend npm run build` after these dashboard changes. Docker denied access before the command reached the container: `permission denied while trying to connect to the docker API at npipe:////./pipe/dockerDesktopLinuxEngine`. This increment's Angular build is therefore **not verified** in this session.
- I attempted the backend feature suite using `ems_test_database`:
  `docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature'`.
  It was denied by the same Docker named-pipe permission error before any test ran. No test result is claimed.
- No backend source, database, migration, container, or volume was changed in this increment. No new backend tests were needed for this frontend-only work.

Run in the existing PowerShell session that can access Docker Desktop:

```powershell
Set-Location D:\EMS
docker compose exec frontend npm run build
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature'
```

## Test-only encryption key and full feature-suite follow-up (2026-11-25)

### Initial results reported by the user

- The user confirmed the Angular production build succeeded after the role-dashboard changes.
- The user reported the full feature suite against `ems_test_database` had 35 passing tests and one failure: `Tests\Feature\ExampleTest` raised `MissingAppKeyException`.

### Diagnosis and change

- `Backend/phpunit.xml` sets `APP_ENV=testing` but previously did not define `APP_KEY`.
- `Backend/tests/TestCase.php` uses Laravel's standard base test case and has no custom application bootstrap or key setup. `ExampleTest` performs a request to `/`, which passes through the web middleware stack and requires encryption.
- Added a fixed non-secret base64 key to `phpunit.xml` with `force="true"`. PHPUnit applies it to test processes only, so a Docker-provided key or `.env` value cannot become the test key. No `.env`, `.env.docker`, generated key, or running application configuration was changed.

### Verification

- The user confirmed the Angular production build succeeded after the role-dashboard changes.
- Parsed `Backend/phpunit.xml` successfully and verified the test key setting is forced, applies under `APP_ENV=testing`, and decodes to the 32 bytes Laravel expects.
- Attempted the requested full feature-suite rerun with the exact command below. Docker denied access before starting the backend container: `permission denied while trying to connect to the docker API at npipe:////./pipe/dockerDesktopLinuxEngine`. No tests ran, so the suite is not yet confirmed passing.
- A request for access to the Docker named pipe could not be represented by the available filesystem permission tool. Run this from the existing PowerShell session that can access Docker Desktop:

```powershell
Set-Location D:\EMS
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature'
```

## Follow-up: force and assert the effective PHPUnit app key (2026-11-25)

### Investigation

- The user reported that the full suite still showed **35 passed, 1 failed** at `ExampleTest` with `MissingAppKeyException` despite the `APP_KEY` entry in `phpunit.xml`.
- `docker-compose.yml` bind-mounts `./Backend` to `/var/www/html`, so edits under `Backend` should be reflected in the existing container when using the existing `D:\EMS` compose project. This was confirmed from the compose file, not by inspecting the live container.
- `Backend/bootstrap/cache/config.php` is absent in the host source tree. The actual container PHPUnit environment and any alternate cached-config path could not be queried because Docker access failed with `permission denied while trying to connect to the docker API at npipe:////./pipe/dockerDesktopLinuxEngine`.
- Therefore the runtime cause of why the PHPUnit XML value did not become Laravel's effective key is not confirmed in this session. A cached configuration or environment/bootstrap precedence is possible, but not proven.

### Test-only hardening

- `Backend/tests/TestCase.php` now forces the known non-secret test key into the PHPUnit process environment and Laravel's already-booted config repository during test setup. This overrides any cached `app.key` value before test requests run and does not touch app environment files or the running app.
- `Backend/tests/Feature/ExampleTest.php` now asserts that Laravel's effective `config('app.key')` equals that test key before making its request, so future failures identify the effective configuration directly.
- `php -l` passed for both changed PHP test files.

### Verification status

- Tried the requested first step, `ExampleTest`, against `ems_test_database`. Docker denied access before the command reached the backend container with the named-pipe permission error above. The test did not run.
- Per the requested order, the full feature suite was not rerun because the isolated `ExampleTest` result could not be obtained.
- The user-reported dashboard build remains recorded as successful. No app key file, database, volume, or container was changed.

Run first in the existing PowerShell session that can access Docker Desktop:

```powershell
Set-Location D:\EMS
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature/ExampleTest.php'
```

If that passes, run the full feature suite:

```powershell
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature'
```

## Reporting and export workflow increment (2026-11-25)

### User-reported verification before this increment

- The user reported that the test-only key fix was verified: `ExampleTest` passed and the full backend feature suite passed with **36 tests, 195 assertions**.
- The user reported that the Angular production build succeeded after the role dashboard changes. These are prior, user-provided results and do not verify this report increment.

### Audit findings

- The existing class-results CSV endpoint already requires `reports.view_school` and active school membership, and scopes student rows to that school, academic year, active enrollments, and published result batches.
- The existing regional CSV endpoint already restricts exports to the Education Officer profile's global, regional, or single-school scope and exports aggregate school/subject rows without student names.
- The regional endpoint filtered on one `academic_year_id` and one `term_id`. Those IDs belong to a single school, so a regional export could omit same-labeled academic years and terms from other authorized schools.
- The report screen asked staff to type school, year, and term IDs manually. Existing authenticated school membership and academic-options APIs can provide authorized school/year/section/term choices for Record Officers and Directors.

### Implemented

- Added an Education Officer regional report-options API that returns academic years and terms only for the officer's configured school, region, or global scope.
- Updated the regional CSV to validate the selected academic year and term against that scope, then aggregate matching academic-year and term **names** across every authorized school. The aggregation query continues to enforce school, enrollment, section, published-batch, and soft-deleted-assessment boundaries; the CSV does not include student identifiers or names.
- Replaced manual numeric IDs in the class-results UI with active-school, academic-year, optional term, and optional section selectors sourced from the existing school-scoped academic-options API.
- Replaced manual IDs in the regional report UI with authorized academic-year and term selectors. Export actions show errors and success messages and download the existing CSV format.
- Added `AssessmentReportsTest` coverage for same-labeled calendars across two in-region schools, exclusion of an outside-region school, exclusion of student names, and rejection of an out-of-scope academic year.
- No database migration, database reset, volume operation, or app credential change was needed.

### Verification

- PHP syntax checks passed for `AssessmentReportsController.php`, `routes/api.php`, and `AssessmentReportsTest.php`.
- Laravel Pint passed on writable temporary copies of those PHP files. Pint could not write directly to the protected `D:\EMS` source path in this session.
- Attempted the focused report feature test against `ems_test_database` in the existing backend container. Docker denied access before the command reached the container: `permission denied while trying to connect to the docker API at npipe:////./pipe/dockerDesktopLinuxEngine`. The test did not run.
- Attempted the requested production build in the existing frontend container; it was denied by the same Docker named-pipe error before reaching the container. A local build also could not run because `frontend/node_modules/@angular/build` is unavailable in this execution environment.
- No backend runtime test or Angular build result is claimed for this increment.

### Remaining verification and reporting gap

- Regional aggregation matches academic-year and term labels exactly. If schools use different names for the same calendar, those calendars will not be combined; the EMS currently has no central regional academic-calendar normalization.
- Run the following from the existing PowerShell session with Docker access:

```powershell
Set-Location D:\EMS
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature/Assessments/AssessmentReportsTest.php'
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature/Assessments/AssessmentResultsWorkflowTest.php'
docker compose exec frontend npm run build
```

## Password-reset test rate-limit isolation (2026-11-25)

### Starting results reported by the user

- `AuthAccountWorkflowTest.php`: **7 passed, 44 assertions** when run on its own.
- Full feature suite: **43 passed, 2 failed, 250 assertions**. The two password-reset cases returned HTTP 429 instead of their expected 200 and 422.
- Angular production build succeeded. This was user-reported and was not rerun for this backend test-only fix.

### Confirmed cause

- `/api/auth/login`, `/api/auth/password/forgot`, `/api/auth/password/reset`, and the signed email-verification link share the public `auth` route group's `throttle:6,1` middleware. Laravel's numeric throttle key for anonymous requests is based on the route domain and client IP, so these endpoints consume the same six-request bucket. This is the intended production limit and is left unchanged.
- `docker-compose.yml` sets `CACHE_STORE=file`. The test process reported `config('cache.default')` as `file`, despite the XML's earlier array-cache setting. Laravel's `RateLimiter` is built from `cache.limiter`; because this app leaves that value unset, it uses `cache.default`. The file cache persists throttle counters across PHPUnit invocations, so a focused run can affect a full run started before the one-minute window expires.
- There is no `Backend/bootstrap/cache/config.php` in the mounted source tree; the conflicting cache setting is the Docker process environment, not a cached Laravel config file.

### Test-only fix and regression coverage

- An initial `phpunit.xml` `CACHE_STORE=array force="true"` adjustment did not change the effective cache observed by the user and was removed. The effective test cache is now selected directly in the shared `Tests\TestCase::setUp()`: set both `cache.default` and `cache.limiter` to `array`, set the test app's CacheManager default to `array`, and forget only that app's resolved cache-store and RateLimiter services so they are rebuilt with the array store. This does not clear or change the shared file cache. Production cache configuration and real throttling are unchanged.
- Added a focused test that confirms the configured test store is `array` and that six invalid requests shared between the forgot-password and reset-password routes are allowed through to validation, while the seventh is rate-limited. This protects the actual shared production limit behavior without clearing or disabling it.
- No application controller, route middleware, database, migration, volume, `.env`, `.env.docker`, or encryption key was changed.

### Verification in this Codex session

- The user reported the follow-up run after the ineffective XML change: account workflow tests **7 passed, 1 failed**; full feature suite **45 passed, 1 failed**. Both failures were the new rate-limit test observing `cache.default=file`.
- After the direct `Tests\TestCase` cache setup change, `php -l` passed for `tests/TestCase.php` and `AuthAccountWorkflowTest.php`; PHPUnit XML parsed successfully; Pint passed on temporary copies of both files and the source matched.
- Tried the focused account test followed by the full suite against `ems_test_database`. Docker denied access before either test reached the backend container: `permission denied while trying to connect to the docker API at npipe:////./pipe/dockerDesktopLinuxEngine`. Neither test was run after the direct setup fix, and the suite is **not confirmed passing**.

Run these in the existing Windows PowerShell session that can access Docker Desktop:

```powershell
Set-Location D:\EMS
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature/Auth/AuthAccountWorkflowTest.php'
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature'
```

## Final acceptance pass and verification update (2026-11-25)

### Latest user-reported results

- `AuthAccountWorkflowTest.php`: **8 tests, 53 assertions passed**.
- Full backend feature suite: **46 tests, 265 assertions passed**.
- Angular production build succeeded before the latest backend-only test-cache change.
- These are user-reported results from before the regional-report change below. They are not post-change verification results from this Codex session.

### Acceptance review and change

- Rechecked the API routes, role-scoped guards, communication workspace, report controller, academic-year/term relationships, report tests, and the existing six-role demonstration paths.
- Notifications were not a missing workflow: the communication screen already lists the authenticated user's notifications and lets that user mark them read; the API queries notifications through the authenticated user's relationship.
- Found a regional-report correctness gap. Regional exports previously matched academic-year and term names across schools. In this schema, each academic year belongs to one school and each term belongs to that local academic year; there is no shared regional period identifier or approved mapping. Equal labels alone do not establish equivalent periods.
- Changed the export to use the exact selected `academic_year_id` and, when selected, exact `term_id`. The school owning that academic year must be within the Education Officer's allowed scope. This safe interim export summarizes only that selected school's calendar and never presents name-matched local calendars as a regional comparison.
- Updated the Education Officer report screen with this limitation and changed the button, success text, error text, and download filename to identify the selected-school summary accurately.
- Updated the focused report test to require that a same-labeled school in the same region is excluded from the selected school's export, while the outside-region school remains excluded. Added an assertion that a term from another school's calendar is rejected.
- No migration was added. No table is created or changed. No database, volume, container, environment file, or application key was changed.

### Remaining decisions and limitations

- Phase 1 account authority is now specified by the supervisor as the System Admin role. Its implementation and runtime verification status are documented in the Phase 1 section below. Regional calendar mapping remains unresolved.
- Cross-school regional period comparison remains unavailable until the supervisor defines who governs a shared calendar mapping and how each school's local academic year and term link to it. Current interim behavior is an authorized Education Officer selecting one accessible school's calendar for a summary; it is not a cross-school comparison.
- Therefore those two supervisor-dependent capabilities remain incomplete; the EMS should not be described as fully complete until their authority and data-governance decisions are resolved and implementation is verified.

### Verification in this Codex session

- `php -l` passed for `AssessmentReportsController.php` and `AssessmentReportsTest.php`.
- Laravel Pint passed for those two changed PHP files.
- `docker version` was attempted after the changes. Docker CLI is present (29.6.1), but it could not connect to the existing Docker Desktop engine: `permission denied while trying to connect to the Docker API at npipe:////./pipe/dockerDesktopLinuxEngine`.
- Because Docker access failed before reaching any container, neither the focused regional-report test, full feature suite, nor Angular production build could run after this change. No post-change runtime pass is claimed.
- No local Laravel/Angular fallback was used; the host workspace lacks the installed backend/frontend dependencies documented above.
- Source files changed in this pass: `Backend/app/Http/Controllers/Api/Assessments/AssessmentReportsController.php`, `Backend/tests/Feature/Assessments/AssessmentReportsTest.php`, and `frontend/src/app/features/assessments/assessment-workspace.component.ts`. This progress document was also updated.

### Demonstration path for all six roles

1. Sign in as a **Teacher**; open attendance to record an assigned section, assessments to enter and submit marks, assignments to publish and grade work, timetable to view approved assigned periods, and communication to message assigned students/parents.
2. Sign in as a **Record Officer**; register and enroll a student, enroll an existing student, promote/request transfer, manage documents and issue an ID card, prepare attendance/results, manage academic/timetable setup, publish announcements, and export school-scoped reports.
3. Sign in as a **Director**; review and approve/reject attendance, assessment results, transfers, documents, and timetable submissions for the director's school; publish approved results and view school reports.
4. Sign in as a **Student**; view personal attendance, approved timetable, published assignments and own submissions/results/transcript, authorized records/ID card, messages, announcements, and notifications.
5. Sign in as a **Parent**; verify only linked children appear, then view their attendance, timetable, assignments, published results, protected records/ID cards, messages, announcements, and notifications.
6. Sign in as an **Education Officer**; view only the configured school/region/global scope, export the selected accessible school's local-calendar aggregate, and confirm individual student identifiers are not included.

### PowerShell verification in the existing Docker session

Run after restoring this Codex session's access to Docker Desktop. These tests explicitly target `ems_test_database`; no migration or reset is needed:

```powershell
Set-Location D:\EMS
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature/Assessments/AssessmentReportsTest.php'
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature'
docker compose exec frontend npm run build
```

## Phase 1 — accounts and access (2026-11-26)

### Implemented in source

- Added a `system_admin` role with only the `accounts.manage` permission. The System Admin account-management API also checks both role and permission.
- Added `SystemAdminBootstrapSeeder` as the initial account setup path. It prompts for the first admin's name, email, and temporary password, hashes the password through the existing User model, requires a password change at first sign-in, and never stores a reusable default password. `DatabaseSeeder` invokes this bootstrap seeder; subsequent runs leave an existing System Admin unchanged.
- Added staff account creation and immediate role/school/region access updates for System Admins. The last System Admin cannot be reassigned, and an admin cannot change their own role or scope. Director and Education Officer changes do not use an approval workflow.
- Historical account-workflow note (superseded by the 2026-12-02 separate-registration decision below): the earlier implementation created student/parent accounts during student registration; those account events were audited against the authenticated Record Officer.
- Added secure generated temporary credentials and a forced first-login password-change middleware and screen. Password-reset also clears the forced-change flag because the user has chosen a replacement password.
- Historical account-workflow note (superseded 2026-12-02): public self-registration remained unavailable, and the earlier source bundled student/parent creation in a school-authorized registration flow. Current requirement separates these workflows.
- Restricted System Admins to account/access management and ordinary self-profile/password actions, including when an account has an accidental additional education role. The middleware denies education API routes; profile and password reset flows remain available to ordinary users.
- Added the System Admin navigation and account-management screen with role/scope forms and audit history.
- No regional reporting code or behavior was changed in this phase.

### Files changed

Backend: `app/Models/AccountAuditEvent.php`, `app/Models/User.php`, `app/Http/Controllers/Api/AccountManagementController.php`, `app/Http/Controllers/Api/AuthController.php`, `app/Http/Controllers/Api/PasswordResetController.php`, `app/Http/Controllers/Api/Students/StudentController.php`, `app/Http/Middleware/RequireFirstLoginPasswordChange.php`, `app/Http/Middleware/RestrictSystemAdminToAccountAccess.php`, `bootstrap/app.php`, `routes/api.php`, `database/migrations/2026_11_26_000000_add_account_access_auditing.php`, `database/seeders/DatabaseSeeder.php`, `database/seeders/EmsAccessControlSeeder.php`, and `database/seeders/SystemAdminBootstrapSeeder.php`.

Tests: `tests/Feature/Auth/AuthAccountWorkflowTest.php` and `tests/Feature/Students/StudentOperationsTest.php`.

Frontend: `src/app/core/auth/auth.models.ts`, `src/app/core/auth/auth.service.ts`, `src/app/core/auth/authenticated.guard.ts`, `src/app/app.routes.ts`, `src/app/features/auth/login-page.component.ts`, `src/app/features/auth/first-login-password.component.ts`, `src/app/features/admin/account-management.service.ts`, `src/app/features/admin/account-management.component.ts`, `src/app/features/students/student-api.service.ts`, `src/app/features/students/student-operations.component.ts`, and `src/app/features/workspace/workspace-page.component.ts`.

### Migration impact and data safety

The additive migration `2026_11_26_000000_add_account_access_auditing.php` modifies `users` by adding indexed `must_change_password` (default false) and creates `account_audit_events` with actor/subject references, event details, old/new JSON values, timestamps, and indexes. No migration was applied in this Codex session. No database, container, volume, environment file, or application key was changed.

### Verification in this Codex session

- `php -l` passed for all 16 changed backend PHP files (models, controller, middleware, bootstrap/routes, migration, seeders, and focused tests).
- Docker CLI is installed (29.6.1), but `docker version` failed before reaching Docker Desktop: `permission denied while trying to connect to the Docker API at npipe:////./pipe/dockerDesktopLinuxEngine`.
- Therefore the focused account tests, student registration tests, full backend feature suite, Pint formatting, migration, and Angular production build were **not run** after these changes. No runtime pass is claimed. Local `Backend/vendor/autoload.php` and `frontend/node_modules/@angular/build` are absent.

### Remaining Phase 1 verification

Run these commands from Windows PowerShell after this Codex session can access the existing Docker Desktop engine. The migration affects only `ems_test_database` in this sequence; it changes `users` and creates `account_audit_events` as stated above. Do not run the migration against `ems_database`.

```powershell
Set-Location D:\EMS

docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan migrate --database=pgsql --path=database/migrations/2026_11_26_000000_add_account_access_auditing.php --force'
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature/Auth/AuthAccountWorkflowTest.php'
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature/Students/StudentOperationsTest.php'
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature'
docker compose exec backend sh -lc 'vendor/bin/pint --format agent app/Models/AccountAuditEvent.php app/Models/User.php app/Http/Controllers/Api/AccountManagementController.php app/Http/Controllers/Api/AuthController.php app/Http/Controllers/Api/PasswordResetController.php app/Http/Controllers/Api/Students/StudentController.php app/Http/Middleware/RequireFirstLoginPasswordChange.php app/Http/Middleware/RestrictSystemAdminToAccountAccess.php bootstrap/app.php routes/api.php database/migrations/2026_11_26_000000_add_account_access_auditing.php database/seeders/DatabaseSeeder.php database/seeders/EmsAccessControlSeeder.php database/seeders/SystemAdminBootstrapSeeder.php tests/Feature/Auth/AuthAccountWorkflowTest.php tests/Feature/Students/StudentOperationsTest.php'
docker compose exec frontend npm run build
```

Phase 1 is not marked complete until those checks pass. No supervisor decision is currently needed for account authority; the newly specified System Admin policy is implemented in source. Remaining regional calendar authority/mapping stays outside this phase and unchanged. Stop here for supervisor review before regional reports.


## Continuation and recovery assessment (2026-11-26; inspection only)

Scope: read-only inspection of architecture, current account controls, regional assessment reports, migration files, and tests. No application implementation, migration, database query, or test suite was run.

### 1. Confirmed project architecture

- `D:\EMS` exists and is accessible.
- `docker-compose.yml` declares `backend`, `frontend`, and `postgres`; the database image is PostgreSQL 18 Alpine. It declares named volumes for PostgreSQL data, backend vendor dependencies, and frontend node modules. No containers or volumes were changed.
- Backend `composer.json` requires Laravel `^13.17`; `composer.lock` resolves Laravel Framework `v13.43.0` and Sanctum `v4.5.0`. The backend Dockerfile uses PHP `8.5-cli` and installs PostgreSQL PDO support.
- **Angular version mismatch:** `frontend/package.json` and lockfile resolve Angular `22.3.0`; this does not match the stated Angular 21 architecture. Nothing was changed. Clarify the version requirement before relying on Angular 21 compatibility.
- Sanctum protected API routes and SPA configuration are present in source. Live browser authentication was not verified.

### 2. Existing completed features (source inspection)

- Historical summary (superseded 2026-12-02 for parent registration): account source includes System Admin role and `accounts.manage`, bootstrap seeding, staff account management, Record Officer account workflows, first-login password change, audit events, System Admin API restriction, and Angular account-management route/screen.
- The bootstrap seeder prompts for the initial administrator's own credentials and requires a password change. Staff/student/parent account creation generates temporary credentials. Public registration route is absent; student/parent roles are assigned by the authorized registration implementation rather than request input.
- Focused Phase 1 tests exist in `Backend/tests/Feature/Auth/AuthAccountWorkflowTest.php` and `Backend/tests/Feature/Students/StudentOperationsTest.php`.
- Assessment reporting source includes school-level class-results CSV, Education Officer report options scoped to accessible schools, and a selected-school summary CSV. The regional summary selects one local `academic_year_id`, restricts its school to the officer's scope, and validates an optional term against that exact year. Its output contains school/subject aggregates and no student identifiers.

### 3. Incomplete features

- There is no shared regional reporting-period identifier or school-calendar mapping in the inspected migrations/models. Cross-school aggregation by equivalent academic period is therefore not implemented; the safe interim behavior is a selected-school calendar summary.
- Phase 1 runtime verification (account migration status, focused tests, full feature suite, Pint, Angular build) remains unverified in this session.
- This inspection focused on Phase 1 and regional reporting; it does not assert that all broader six-role acceptance work is complete.

### 4. Potential bugs or inconsistencies found

- `frontend/src/app/features/assessments/assessment-workspace.component.ts` still contains help copy saying matching year/term labels combine calendars across the authorized scope. That conflicts with the current backend's selected-school behavior and the surrounding selected-school UI text. It is misleading; no fix was made.
- `SystemAdminBootstrapSeeder` writes null `actor_user_id` and labels the event with the new admin's email. The actual bootstrap operator is not captured, so audit attribution is ambiguous and may imply the new admin created their own account. Decide whether to identify the event as bootstrap/setup or request an operator label; do not invent a person.

### 5. Phase 1 verification status

Source inspection confirms the role/permission checks, account endpoints, first-login flag flow, self-access-change rejection, audit writes, registration-specific student/parent account flow, and System Admin restriction on education API routes. These are source findings, not runtime proof. Phase 1 is not verified complete.

### 6. Phase 2 implementation status

No shared-period migration, model, mapping interface, or cross-school shared-period aggregation exists in inspected source. The current regional report implementation is an interim selected-school export. No Phase 2 code was changed.

### 7. Existing migrations and applied status

Migration files present: `0001_01_01_000000_create_users_table.php`, `0001_01_01_000001_create_cache_table.php`, `0001_01_01_000002_create_jobs_table.php`, `2026_11_24_000000_create_ems_foundation_tables.php`, `2026_11_24_000001_create_attendance_tables.php`, `2026_11_25_000000_create_assessment_and_results_tables.php`, `2026_11_25_000001_create_student_mobility_requests_table.php`, `2026_11_25_000002_create_timetables_table.php`, `2026_11_25_000003_create_assignments_tables.php`, `2026_11_25_000004_create_announcements_and_messages_tables.php`, `2026_11_25_000005_create_student_records_tables.php`, and `2026_11_26_000000_add_account_access_auditing.php`.

The account-audit migration adds indexed `users.must_change_password` and creates `account_audit_events`. Files show intended schema only. Applied state in `ems_test_database` and `ems_database` could not be queried. The previous progress entry reported the account migration was not applied in that earlier session; that historical observation is not treated as current database state. No migration was run now.

### 8. Tests actually run in this assessment

- No PHP tests, Pint, Angular build, Artisan command, or database query was run.
- `docker compose config --services` succeeded and listed `postgres`, `backend`, and `frontend`; this reads local Compose configuration only.
- `docker version` and `docker compose ps` failed before engine access with `permission denied while trying to connect to the Docker API at npipe:////./pipe/dockerDesktopLinuxEngine`.
- Results in earlier progress entries or user messages are historical reports, not tests performed in this assessment.

### 9. Data and functionality risks

- No implementation, migration, database, container, volume, environment file, or encryption key was changed.
- Because the database could not be inspected, do not assume the account migration is pending/applied. Read migration status in `ems_test_database` before deciding whether to apply it. Do not use `ems_database` for test runs.
- Angular version mismatch, stale regional-report copy, and bootstrap audit attribution need resolution in a later authorized pass.

### 10. Recommended Phase 2 sequence (not started)

1. Resolve Angular 21 requirement versus checked-in Angular 22.3 before frontend changes.
2. Restore Docker engine access and read `ems_test_database` migration status; do not migrate until pending state is known.
3. Decide who governs shared regional reporting periods and approves mapping each school's local academic year/term to the shared period. Labels are insufficient.
4. Design an additive shared-period mapping with uniqueness, school/region validation, auditability, and access rules; report affected tables before applying its migration.
5. Add tests for mapping authorization, duplicate/missing mappings, cross-region isolation, and aggregate correctness.
6. Update API and Angular selection to use explicit shared periods and correct the stale help copy.
7. Run focused and full tests, formatting, and frontend production build in the existing containers; record only observed results.

## Local dependency restoration and release verification (2026-11-26)

### Completed and verified in this pass

- Restored backend dependencies from `Backend/composer.lock` with Composer 2.11.2. The install completed with no package upgrades; PHP 8.5.3 satisfies the locked platform requirements, and `php artisan --version` reports Laravel Framework 13.43.0.
- Restored frontend dependencies with `npm ci` from `frontend/package-lock.json`; the lockfile was not regenerated. The installed Node 24.14.1 is below Angular 22's minimum supported Node 24.15.0, so its initial build was correctly rejected. A temporary, non-project Node 24.15.0 runtime was used; `npm run build` then completed successfully.
- PHP syntax validation passed for 142 files across application code, migrations, seeders, routes, and tests.
- PostgreSQL 18 is installed and its Windows service is running. Local ports 5432 and 5433 accepted readiness probes.
- Updated the root README with local, non-container development instructions and a mandatory live `ems_test_database` identity check. Corrected the schema overview's role count, test-database guidance, and outdated planned-module list.

### Blocked checks and safety outcome

- A read-only Laravel connection probe explicitly selected PostgreSQL and `ems_test_database`, but authentication to the local PostgreSQL 18 listener failed. The live database name therefore could not be established.
- Per the database safety requirements, no migration status/schema query, migration, database-backed test, or SQLite substitute was run. No database or application data was changed.
- The complete Laravel test suite, regression suites, migration status/effects, PHP formatting check, and browser/runtime integration remain unverified. Do not treat historical test results elsewhere in this document as current verification.
- No Docker command was run. No `.env`, `.env.docker`, credential, encryption key, dependency manifest, or lockfile was modified.

### Required unblock

Provide a valid local PostgreSQL connection configuration for the existing `ems_test_database` through the approved private environment setup, without sharing credentials in documentation or chat. Then verify `current_database()` reports exactly `ems_test_database`, inspect its migration ledger/schema, and only then run pending additive migrations and the PostgreSQL-backed Laravel suites. The Angular build can be repeated after selecting a supported Node version (24.15.0 was verified here).

## Phase 2 — Regional reporting design preparation (2026-11-26; no implementation)

The supervisor-approved authority model is final: Education Officers manage shared reporting periods within their access scope; Directors map only their own school's academic terms. System Admin remains accounts-only. No migration or application code was created or changed for this design.

### 1. Confirmed architecture and 2. Angular version findings

Source facts: Compose declares backend, frontend, and PostgreSQL services; PostgreSQL image is version 18. Backend Dockerfile uses PHP 8.5; Composer requires Laravel `^13.17`, and lockfile resolves Laravel 13.43.0 and Sanctum 4.5.0. The app has Sanctum-protected REST routes. Frontend `package.json` and lockfile resolve Angular 22.3.0; `frontend/README.md` says it was generated with Angular CLI 22.3.0, and `angular.json` uses `@angular/build:application`.

Recommendation: treat Angular 22.3.0 as the checked-in/current implementation version; all available frontend manifests agree, and the README identifies that CLI version. This is evidence of current project use, not proof that the separate Angular 21 supervisor requirement was intentionally superseded. Ask the requirements owner to reconcile that requirement before implementation. No dependencies were changed and no frontend build ran.

### 3. Proposed minimum additive database design

There is no shared regional period mapping in the inspected schema. `academic_years` belongs to a school; `terms` belongs to one local academic year. Assessment rows already link through `assessments.term_id`, and published status is held in `assessment_result_batches`. Use two operational tables plus a separate immutable event table for the required audit history; the existing account audit table is not a general domain audit log.

**`regional_reporting_periods`** — one shared period definition.

- Columns: `id`; `region_id`; `label`; `starts_on`; `ends_on`; `status` (active/archived); `created_by`; timestamps.
- FKs: `region_id -> regions.id` with restricted deletion; `created_by -> users.id` with restricted deletion.
- Constraints: `starts_on <= ends_on`; unique `(region_id, label, starts_on, ends_on)` to prevent duplicate period definitions while allowing recurring labels; index `(region_id, status, starts_on, ends_on)` for scoped listings and date review.
- Isolation: each period has exactly one region; controllers derive allowed regions from the authenticated Education Officer profile. Do not permit hard deletion after mappings/reports exist; archive and retain references instead.

**`school_term_reporting_periods`** — explicit mapping of one local term to one shared period.

- Columns: `id`; `term_id`; `academic_year_id`; `school_id`; `region_id`; `regional_reporting_period_id`; `mapped_by`; timestamps.
- FKs: term to `terms`; `(academic_year_id, school_id)` to `academic_years`; `(school_id, region_id)` to `schools`; `(regional_reporting_period_id, region_id)` to `regional_reporting_periods`; `mapped_by -> users.id`. The composite references require additive unique indexes on referenced key pairs if they do not already exist: `(terms.id, terms.academic_year_id)`, `(academic_years.id, academic_years.school_id)`, `(schools.id, schools.region_id)`, and `(regional_reporting_periods.id, regional_reporting_periods.region_id)`.
- Constraints/indexes: unique `term_id` (a school term maps to at most one shared period); index `(regional_reporting_period_id, school_id)` for report drill-down; index `(region_id, school_id, term_id)` for school status. Keep all denormalized keys consistent via composite FKs so a term's school's region must equal the reporting period's region. Database uniqueness prevents duplicate mapping; a remap updates the one row inside a transaction and audits old/new values.
- Isolation: API validates the director has active Director access to `school_id`, that the term's academic year belongs to that school, and that the period's region equals that school's region. Composite FKs independently reject inconsistent school/region/period combinations.

**`regional_reporting_audit_events`** — append-only event history for period and mapping changes.

- Columns: `id`; `actor_user_id` nullable; `actor_label` snapshot; `action`; `region_id`; nullable `school_id`; nullable `academic_year_id`; nullable `term_id`; nullable `regional_reporting_period_id`; `old_values` JSON; `new_values` JSON; `created_at`.
- FKs: actor to users with null-on-delete plus preserved actor label; region required; school/year/term/period references nullable only where not applicable, otherwise restricted from deletion. Index `(region_id, created_at)` and `(school_id, created_at)`; optional period/term indexes for audit lookup.
- Store `period.created`, `period.updated`, `period.archived`, `school_term.mapped`, and `school_term.remapped`. Do not hard-delete periods or mappings; corrections are new audited updates. This is separate from account auditing because `account_audit_events` requires account subject data and has no domain region/school keys.

No migrations have been created. Exact table/index/FK names and whether existing PostgreSQL indexes already satisfy the composite references must be confirmed against the live schema before a migration is drafted.

### 4. Proposed API endpoints

- `GET /api/regional-reporting/periods`: Education Officer lists periods only in authorized regions.
- `POST /api/regional-reporting/periods`: Education Officer creates a period only in an authorized region.
- `PATCH /api/regional-reporting/periods/{period}`: Education Officer edits/archive only within authorized region; reject invalid date range and edits that would make existing mappings invalid if date rules are adopted.
- `GET /api/regional-reporting/periods/{period}/unmapped-terms`: Education Officer sees local terms in authorized region without mappings; show exact reason `not included: period not mapped`.
- `GET /api/schools/{school}/term-reporting-mappings`: Director views mapping status for own school only, with available periods limited to that school's region.
- `PUT /api/schools/{school}/terms/{term}/reporting-period`: Director creates or changes that school's term mapping to a period in the same region; request cannot supply/override a different school or region.
- `GET /api/regional-reporting/periods/{period}/summary`: Education Officer aggregate summary for mapped terms only, within authorized region.
- `GET /api/regional-reporting/periods/{period}/schools/{school}`: Education Officer drill-down to aggregate school results, after checking the period and school share the authorized region and the school's terms are mapped to the selected period.
- CSV response may be offered for summary/drill-down using the same aggregate query; no student names, registration numbers, enrollment IDs, or individual marks.
- Preserve existing school-level `/api/assessments/reports/class-results` and its current policy. Do not expose it to Education Officers. Replace the current interim regional endpoint only as part of implementation after a compatible API transition is planned.

### 5. Authorization design

| Role | Regional periods | School-term mappings | Regional reports |
|---|---|---|---|
| Education Officer | Create/edit/archive within profile's global, regional, or school scope | Read unmapped terms in authorized scope; no mapping edits | Summary and school aggregate drill-down only in authorized scope |
| Director | Read periods for their own school's region | Create/remap/view mappings only for actively assigned school(s) | No regional report authority unless already independently authorized by an existing permission; preserve existing school reports |
| System Admin | No access | No access | No access; retain accounts-only middleware and `accounts.manage` only |
| Record Officer | No create/edit | No create/edit | Existing school reports only |
| Teacher | No create/edit | No create/edit | Existing role permissions only |
| Student | No access | No access | No access to regional aggregates |
| Parent | No access | No access | No access to regional aggregates |

Add narrowly named permissions such as `regional_periods.manage` for Education Officers and `regional_periods.map_school_terms` for Directors; grant only to those roles. Existing `reports.view_region` can continue to gate report reads. Every endpoint checks role, permission, active profile/membership, target region, and route-bound resource. Queries start from the user's authorized region/schools, then join exact mapping IDs. Never accept a client-provided scope as authorization. Composite database constraints enforce region consistency at persistence level; policies/query scopes enforce actor authority. System Admin must remain denied by the existing `system-admin.scope` middleware and must not gain academic permissions.

### 6. Audit design and bootstrap admin actor

Use `regional_reporting_audit_events` as described above; capture actor ID and a stable actor label, action, old/new snapshots, region/school/period/term references, and server timestamp. Audit period creation, all edits/archive, first mapping, and remapping. Avoid hard deletion so the references and audit history remain meaningful.

The inspected `SystemAdminBootstrapSeeder` writes null `actor_user_id` but uses the newly created admin's email as `actor_label`; the setup operator is not captured. Recommendation for future newly generated bootstrap events: use an explicit label such as `system bootstrap` (or prompt for an operator label without treating it as an EMS user). Do not rewrite existing account-audit history or change Phase 1 behavior in this design-only task.

### 7. Weighted regional result calculation

Use only assessments whose `term_id` has an explicit mapping to the selected regional period and whose result batch is `published`. Unmapped terms do not contribute and are listed with exactly `not included: period not mapped`. Local date/name similarity never creates a mapping; differing school term dates are acceptable once a Director explicitly maps the term.

Proposed statistic: first aggregate each unique student and subject's published marks across the mapped local terms in the period (`sum marks_obtained / sum maximum_marks * 100`); then average those per-student percentages so each distinct student contributes one observation. The count is `COUNT(DISTINCT students.id)` with at least one published mark for that subject/period. Missing marks are not treated as zero; students with no published mark are excluded from that subject's denominator and the report should show the contributing student count. Group/aggregate student-level values in a subquery, then discard student identifiers before returning/exporting region aggregates. School drill-down uses the same process scoped to one school. A simple weighted mean of school means `(sum(school_mean * distinct_school_students) / sum(distinct_school_students))` is equivalent only when student sets do not overlap between schools.

Worked examples for one subject and one regional period:

- School A: 20 distinct students, mean 80%; School B: 10 students, mean 60%. Weighted mean = `(20×80 + 10×60) / 30 = 73.33%`.
- Add School C: 30 students, mean 90%. Weighted mean = `(20×80 + 10×60 + 30×90) / 60 = 81.67%`.
- If one student transferred and has published marks in two mapped schools, summing school counts would count them twice. The recommended region-level calculation deduplicates by student and computes that student's normalized result from all included marks once; school drill-down still reports each school's own distinct participation. Therefore regional distinct count may be lower than the sum of school counts. Confirm this transfer/overlap rule before implementation if supervisors expect a different official attribution model.

### 8. Focused test strategy

- Education Officer can create/edit only within authorized region; out-of-region access is denied and does not mutate rows.
- Director can map own school's term only; cannot map another school's term or use a period from another region; can view own mapping status and regional periods for that school's region.
- Record Officer, Teacher, Student, Parent, and System Admin cannot manage periods or mappings; System Admin remains blocked from reports/results/attendance.
- Duplicate mapping is rejected or idempotently updates the existing unique term mapping; verify exactly one row and an audit event for remap.
- Invalid start/end ranges are rejected; date boundaries and archival rules are tested.
- Unmapped terms contribute no marks and appear with exact reason text; matching labels do not include them.
- Weighted calculation tests use unequal school sizes, multiple assessments per student, missing marks, and a student with enrollment in two schools to prove distinct counting.
- Drill-down rejects a school outside the officer's region and accepts an authorized mapped school.
- Regional CSV contains aggregate columns only and excludes names, registration numbers, student/enrollment identifiers, and individual marks.
- Existing school class-results CSV remains authorized and returns the same scoped behavior.

### 9. Recommended implementation sequence

1. Resolve Angular version requirement and confirm the transfer-counting/statistic definition above.
2. Restore Docker access; inspect live schema and `ems_test_database` migration table read-only. No migration should be run based only on source filenames.
3. Confirm existing composite unique indexes, then present the exact additive schema and affected tables for approval.
4. Implement migration, models/relationships, and seed permissions additively; test FK/unique/check constraints on `ems_test_database` only.
5. Implement Education Officer period management and Director own-school mapping APIs/policies with audit events; test cross-boundary denies.
6. Implement explicitly mapped aggregate summary, unmapped-term listing, drill-down, and aggregate-only CSV; preserve school-level reports.
7. Add Angular period management, school-term mapping status/forms, and regional aggregate drill-down; retain role-based navigation and all loading/error/empty/success states.
8. Run focused tests, full feature suite, formatting, and Angular production build in existing containers; document observed outcomes.

### 10. Unresolved decisions for user confirmation

- Requirements discrepancy: should Angular remain at the currently checked-in 22.3.0, or is Angular 21 a binding compatibility requirement? Do not change dependencies until answered.
- Confirm the proposed official student-count rule for a student with published results at more than one school in the same shared reporting period due to transfer. Recommended: count that person once regionally, combine included marks for the subject before calculating their percentage, and retain per-school counts only for drill-down.
- Confirm the unmapped-term review list should show every unmapped term in the officer's accessible region (recommended, with no inferred period match), rather than date-overlap candidate terms. Date overlap must never auto-map.
- Confirm whether an Education Officer may archive a period only before it has mappings/results, or archive it afterward while retaining read-only historical reporting. Recommendation: archive after use, prohibit hard deletion, preserve historical reports.

### Verification and scope

No application code or migrations were changed; no tests, build, Pint, Artisan command, or database query ran. `docker compose config --services` succeeded from local Compose files. Docker engine checks failed at the named pipe as recorded in the preceding assessment. No tests or migration status are claimed. Stop here; Phase 2 implementation requires explicit authorization after review of this design and the unresolved decisions.

### Addendum — existing reporting relationships and source routes

There is no dedicated persisted `reports` table. Existing report data is derived from: `schools -> academic_years -> terms -> assessments -> assessment_result_batches`, with `assessments -> assessment_marks -> student_enrollments -> students` and `assessments -> subjects`. `AssessmentReportsController` filters to published batches for regional summaries and the school class-results export. `AssessmentPolicy::viewReports` is used for school report authorization; Education Officer regional reporting separately checks `education_officer`, `reports.view_region`, and the officer profile's accessible-school query.

Current routes are `/api/assessments/reports/class-results`, `/api/assessments/reports/regional-options`, and `/api/assessments/reports/regional-summary`. Regional options enumerate authorized schools' local academic years/terms. The interim regional summary accepts one local academic-year ID and optional term ID; it is not a shared-period report. Its CSV groups school/subject aggregates and does not include student names. Existing account audit is `account_audit_events`; assessment workflow history uses `assessment_workflow_events`. Neither is a general regional reporting configuration audit log.

Repository search found Angular 22.3.0 in package manifests/lock and the frontend README; it found no earlier repository statement specifying Angular 21. Thus this inspection confirms the package version discrepancy described in the recovery request, but cannot establish where the Angular 21 requirement originated or whether a requirements owner intended to supersede the checked-in version.

## Phase 2 implementation — regional reporting (2026-11-26; runtime checks pending)

Implemented in source under the approved Phase 2 responsibilities: Education Officers manage reporting periods within regional/global scopes, while Directors map terms only for schools where they have active membership. System Admin remains accounts-only; the role does not receive regional permissions, and all regional API routes retain the `system-admin.scope` middleware. Record Officers, Teachers, Students, and Parents are not granted the new management permissions.

### Backend and schema changes

- Added regional-period CRUD-by-create/update/archive, Director term mapping/remapping/removal, mapping status, unmapped-term listing, regional summary, school aggregate drill-down, and aggregate CSV routes/controller.
- Added a `RegionalReportingPeriodPolicy` and narrow permissions `regional_periods.manage` and `regional_periods.map_school_terms`. Period-management policy permits Education Officers with regional/global scope; school-scoped officers can only read periods/reports for their accessible school region. Director mapping checks active school membership and region.
- Added three additive tables in `2026_11_27_000000_create_regional_reporting_tables.php`: `regional_reporting_periods`, `school_term_reporting_periods`, and append-only `regional_reporting_audit_events`.
- The migration adds composite unique constraints to existing `academic_years (id, school_id)`, `terms (id, academic_year_id)`, and `schools (id, region_id)` to support composite foreign keys. The mapping table's composite references enforce term/year, year/school, school/region, and reporting-period/region consistency; `term_id` is unique. Periods enforce start date <= end date and unique region/label/date range.
- Periods are archived, not hard-deleted. Mapping removal is supported and audited. Creation, edits, archival, mapping, remapping, and unmapping record actor, action, old/new values, region/school/period/term references, and server timestamp. New bootstrap admin audit records now label their actor as `system bootstrap`; no existing account audit history was rewritten.
- The legacy `/api/assessments/reports/regional-options` and `/api/assessments/reports/regional-summary` endpoints now return HTTP 410 so regional results cannot bypass explicit period mappings. School-level class-results CSV remains available.

### Reporting and transfer rules implemented

- Academic result queries join only through explicit school-term mappings, the selected regional period, the matching mapped school/year/term, and published result batches. They do not rely on matching term/year labels and do not filter by mutable `students.school_id`; historical results stay with the school and term where they were earned.
- Student percentages are first aggregated by distinct student and subject from published marks across mapped terms, then averaged regionally so multiple subject-result rows or enrollment rows do not multiply a student's weight. School drill-down averages use each distinct student within that school. Students with no published mark for a subject are excluded from that subject's denominator; missing marks are not assumed to be zero.
- Enrollment statistics are separate from performance. They use enrollment start dates, academic-year date ranges, and approved mobility records' effective dates. The destination enrollment is inclusive on its effective date; an outgoing enrollment is excluded when its approved effective date is on or before the regional period end. Students are deduplicated and counted under their enrollment at the period end, including transfers into/out of scope. The code does not use the student's current school to reconstruct history.
- Unmapped terms are excluded and carry the exact reason `not included: period not mapped`. The CSV contains regional and school aggregate rows plus enrollment counts; it excludes student names, registration numbers, enrollment IDs, and individual marks.

### Frontend and documentation changes

- Added `frontend/src/app/features/reports/regional-reporting.service.ts` and `regional-reporting.component.ts` for Education Officer period management, summaries, school aggregates, unmapped terms, enrollment counts, and CSV export, plus Director term mapping/status. Added the role-protected `/regional-reporting` route and workspace navigation.
- Removed the old regional calendar selector and misleading matching-label copy from the assessment workspace. Existing school-level class-result export remains.
- Updated `Backend/ASSESSMENTS_API.md` with current routes, role boundaries, and calculation semantics.

### Changed files

Backend migration: `database/migrations/2026_11_27_000000_create_regional_reporting_tables.php`.

Backend models/relationships: `app/Models/RegionalReportingPeriod.php`, `SchoolTermReportingPeriod.php`, `RegionalReportingAuditEvent.php`, `Region.php`, `School.php`, `AcademicYear.php`, and `Term.php`.

Backend access and API: `app/Policies/RegionalReportingPeriodPolicy.php`, `app/Http/Controllers/Api/RegionalReportingController.php`, `app/Http/Controllers/Api/Assessments/AssessmentReportsController.php`, `routes/api.php`, `database/seeders/EmsAccessControlSeeder.php`, and `database/seeders/SystemAdminBootstrapSeeder.php`.

Tests/docs/frontend: `tests/Feature/RegionalReportingTest.php`, `tests/Feature/Assessments/AssessmentReportsTest.php`, `Backend/ASSESSMENTS_API.md`, `frontend/src/app/features/reports/regional-reporting.service.ts`, `regional-reporting.component.ts`, `frontend/src/app/app.routes.ts`, `frontend/src/app/features/workspace/workspace-page.component.ts`, and `frontend/src/app/features/assessments/assessment-workspace.component.ts` / `assessment-api.service.ts`.

### Verification status in this Codex session

- `php -l` passed on all 16 changed backend PHP files.
- Docker was not retried because prior access to the Docker Desktop named pipe was denied and this task says not to repeatedly retry. No migration status, database query, Artisan command, or backend test ran.
- The new migration has **not** been applied by this session. Its current status in `ems_test_database` is unknown. No application database or volume was touched.
- Pint 1.32.3 is present locally, but its formatting command failed with `Cannot write to file ... AssessmentReportsController.php as it is not writable`; no Pint pass is claimed.
- Local `Backend/vendor/autoload.php` and `frontend/node_modules/@angular/build` are absent. The full feature suite, focused regional/report tests, and Angular production build were not run.
- Phase 2 is **not complete or runtime-verified** until the migration status is checked and the focused/full tests and Angular build pass.

### Safe Windows PowerShell verification

First read migration status while explicitly selecting the test database. Do not apply the migration unless that output shows this migration is pending. The migration affects the three new tables and adds unique constraints to `academic_years`, `terms`, and `schools`, as detailed above. Do not run this against `ems_database`.

```powershell
Set-Location D:\EMS

docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan migrate:status --database=pgsql --no-ansi'
```

If `2026_11_27_000000_create_regional_reporting_tables` is pending, apply just that additive migration to the test database, then run the new focused tests and regression/full suite:

```powershell
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan migrate --database=pgsql --path=database/migrations/2026_11_27_000000_create_regional_reporting_tables.php --force'
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature/RegionalReportingTest.php'
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature/Assessments/AssessmentReportsTest.php'
docker compose exec backend sh -lc 'DB_CONNECTION=pgsql DB_DATABASE=ems_test_database DB_URL= php artisan test --compact tests/Feature'
docker compose exec backend sh -lc 'vendor/bin/pint --format agent app/Models/RegionalReportingPeriod.php app/Models/SchoolTermReportingPeriod.php app/Models/RegionalReportingAuditEvent.php app/Models/Region.php app/Models/School.php app/Models/AcademicYear.php app/Models/Term.php app/Policies/RegionalReportingPeriodPolicy.php app/Http/Controllers/Api/RegionalReportingController.php app/Http/Controllers/Api/Assessments/AssessmentReportsController.php database/migrations/2026_11_27_000000_create_regional_reporting_tables.php database/seeders/EmsAccessControlSeeder.php database/seeders/SystemAdminBootstrapSeeder.php routes/api.php tests/Feature/RegionalReportingTest.php tests/Feature/Assessments/AssessmentReportsTest.php'
docker compose exec frontend npm run build
```

If the migration status already shows it applied, skip the migration command and run the tests/build. Preserve the existing database/volume state; do not use reset or drop commands.

### Regional-report scope follow-up (2026-11-26)

A source review after the initial Phase 2 implementation found that a globally scoped Education Officer could select a school from another region when viewing one period, and the enrollment/unmapped-term sections did not consistently constrain results to the period's region. The report scope now intersects the officer's authorized schools with the selected period's `region_id`; a `school_id` filter outside that region returns 404. This applies to regional summary/export, enrollment totals, the report's unmapped-term list, and the standalone unmapped-term endpoint. Added a focused feature test covering a global officer, cross-region enrollment/unmapped exclusion, and rejection of another-region `school_id`.

Added factories for regional reporting periods, school-term mappings, audit events, and terms, and completed audit-event model relationships for academic year, school, term, region, period, and actor. No operational period seeder was added because reporting periods are explicitly managed by authorized Education Officers; seeding fictional calendar periods would create unapproved live data.

Verification performed in this session:

- PHP syntax check passed for all 20 regional-reporting PHP source, migration, model, policy, route, seeder, factory, and feature-test files.
- Pint 1.32.3 formatting check passed on temporary copies of those same 20 files; source files matched the formatted copies. Direct formatting against the project was not used because the source tree previously rejected Pint writes.
- The focused regional test, assessment report regression test, full feature suite, migration status/application, and Angular production build were not run. Docker Desktop named-pipe access is unavailable in this Codex execution environment, and local Laravel autoload/Angular build dependencies are absent. No database query, migration, container, or volume was changed. The migration's applied status in `ems_test_database` remains unverified.
- Read-only configuration inspection confirmed `Backend/phpunit.xml` defaults to SQLite `:memory:`. The documented manual test and migration-status commands explicitly override this with PostgreSQL `ems_test_database` and clear `DB_URL`; those are required to keep verification away from `ems_database`.

The migration remains additive and pending/unverified: it creates `regional_reporting_periods`, `school_term_reporting_periods`, and `regional_reporting_audit_events`, and adds unique constraints to `academic_years (id, school_id)`, `terms (id, academic_year_id)`, and `schools (id, region_id)`. Do not apply it to `ems_database`. First check migration status in the test database, then apply only this migration there if it is pending, and run focused/regression/full tests plus the frontend build using the PowerShell commands in the preceding section.


## Regional reporting test follow-up (2026-11-26; runtime verification blocked)

### Confirmed causes and source changes

- Cross-region term mapping is now modeled explicitly as an authorization denial: `RegionalReportingPeriodPolicy::mapSchoolTerms` accepts an optional target period and denies a period whose `region_id` differs from the director's school. `mapTerm` authorizes an existing target period before checking whether it is active. The test now expects HTTP 403 for an existing cross-region period. Missing/inactive IDs remain validation errors (422); a term outside the director's school remains 404. The school/region boundary is unchanged and enforced by the policy.
- The original weighted-report fixture created school-local subjects using `SubjectFactory`, which generates distinct subject records, names, and codes for each school. The regional query groups by persisted `subjects.id`, as required by the current schema and calculation definition. Thus the eligible results were one student at 80% for the first school's subject and three students at 60% for a different second school's subject. `student_count=1` on the first subject row was correct; the original expected count 4 and average 65 incorrectly merged distinct subject IDs. The test now checks both subject rows independently, confirms four subject-result observations in total, and confirms four students enrolled at the period end.
- Added a separate same-subject test with four eligible students: one at 80% (including two published assessment rows for that student) and three at 60%. It asserts one student contribution per distinct student, `student_count=4`, a student-weighted average of 65%, and period-end enrollment of four. No average calculation code was weakened or replaced.
- Updated `Backend/ASSESSMENTS_API.md` to document the cross-region status semantics and current school-local subject identity limitation. No migration or frontend source was changed.

### Verification

- PHP syntax checks passed for the changed policy, controller, and regional feature test.
- Pint formatting passed on temporary copies of those three files; source files matched the formatted copies.
- The user-reported pre-fix results were: regional tests **4 passed / 2 failed (44 assertions)**; assessment report tests **2 passed (5 assertions)**; full feature suite **56 passed / 2 failed (355 assertions)**; Angular production build succeeded. These are user-reported results from before these edits.
- I attempted the focused test once through the existing backend container with `ems_test_database` selected. Docker access failed before the container command ran: `permission denied while trying to connect to the docker API at npipe:////./pipe/dockerDesktopLinuxEngine`. I did not retry. The focused regional tests, assessment report tests, and full feature suite have not been rerun after the changes. The Angular sources were not changed, so the prior user-reported build result remains the latest build result.
- No migration, database query, database record, container, volume, or environment file was changed. Phase 2 remains unverified and is not marked complete.

Run these after Docker access is available; the migration is already reported applied, so these commands do not run migrations and explicitly target `ems_test_database`:

```powershell
Set-Location D:\EMS
docker compose exec -T -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact tests/Feature/RegionalReportingTest.php
docker compose exec -T -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact tests/Feature/Assessments/AssessmentReportsTest.php
docker compose exec -T -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact tests/Feature
```

The Angular production build can be rechecked with `docker compose exec frontend npm run build`; it is unchanged by this backend/test fix.

## Phase 2 acceptance audit and follow-up changes (2026-11-26)

### User-reported verification recorded (before this audit's edits)

- `RegionalReportingTest.php`: **7 passed, 62 assertions**.
- `AssessmentReportsTest.php`: **2 passed, 5 assertions**.
- Full feature suite: **59 passed, 373 assertions**.
- Angular production build succeeded before the latest backend-only changes; no frontend files changed afterward.

These results are user-reported baseline results and do not verify the source changes listed below.

### Audit findings by acceptance requirement

| Requirement | Source implementation | Meaningful test coverage and audit finding |
| --- | --- | --- |
| Enrollment at reporting-period end; transfers in/out; inclusive end-date transfer; no duplicate students | `RegionalReportingController::enrollmentCounts` uses dated enrollments plus approved mobility `effective_on`, removes the outgoing enrollment on its effective date, selects the latest surviving enrollment, then deduplicates `student_id`. | `test_period_end_enrollment_counts_transfers_once_and_uses_inclusive_destination_date` covers a regional A→B transfer exactly on period end, a B→outside transfer before end, an outside→A transfer before end, one-count-per-student, and per-school counts. |
| Historical result attribution and no duplicate inclusion | Regional aggregation joins marks through the mapped term/school/year and enrollment; it does not depend on mutable `students.school_id`. School-level export now also scopes through assessment school and academic-year school, without requiring current student school or active enrollment status. | Regional transfer test confirms old results remain at School A after the student's current school changes. Added `test_school_level_report_preserves_marks_from_a_transferred_enrollment` for the same historical behavior in the school-level export. Repeated published assessment rows for one student are covered by the weighted-result test; mappings are unique per term and the Director test verifies a remap does not create a second mapping. |
| Student-weighted average; incomplete/missing results | Regional query aggregates marks per student and persisted subject, normalizes by sum of maximum marks, then averages each student percentage. Only published batches enter the query; students with no published marks are omitted from the subject denominator. | Same-subject four-learner fixture expects 80%, 60%, 60%, 60% → **65%**, with a second published assessment for the first learner, a fifth enrolled learner with no marks, and a sixth with an approved-but-unpublished mark. Expected subject count remains 4 while period-end enrollment is 6. A separate cross-school fixture uses distinct school-owned subjects and asserts their 1×80% and 3×60% rows separately; it no longer incorrectly merges unrelated subject IDs. |
| Education Officer scope | `RegionalReportingPeriodPolicy` and controller use officer profile scope; report data intersects accessible schools with the selected period region. | Existing regional and global tests cover cross-region denials. Expanded regional test covers school-level view-only scope, one-school-only enrollment, other school in same region denied, and no period-management permission in school scope. |
| Director own-school mapping; cross-region prevention | `RegionalReportingPeriodPolicy::mapSchoolTerms` checks active school membership and optional target-period region. Controller denies an existing cross-region period with 403; invalid/inactive IDs remain 422. | Director test covers own-school mapping, remap uniqueness, other-school denial, cross-region period denial, and unmap. Added checks for mapping/unmapping audit snapshots. |
| Audit events | Regional controller records period create/archive and mapping/map/remap/unmap events transactionally, with actor, old/new values, references, and timestamp. | Expanded tests assert period create values/time, archive old/new status, mapping creation and remap values/time, and unmap actor/old snapshot/null new snapshot. |
| Unmapped-term exclusion | Summary and standalone unmapped endpoint restrict terms to authorized schools in the period's region and return exactly `not included: period not mapped`. | Officer test now calls the standalone endpoint and asserts the exact reason; regional summary test also checks it. |
| Aggregate-only CSV | Regional export emits region/school/subject/count/average/enrollment fields only. | Cross-school report test checks registration numbers and names for every fixture student are absent and asserts the aggregate header. |
| Authorized school drill-down | `viewSchoolReport` and scoped school query require the authorized period region and school. | Regional transfer test covers authorized source-school drill-down; global officer test denies cross-region school filters and drill-down. |
| System Admin restriction and school report regression | `system-admin.scope` blocks regional and school academic report routes for System Admin. Existing Record Officer policy continues to authorize school reports. | Regional role test checks System Admin cannot access period/summary or map; AssessmentReports test verifies Record Officer export works and System Admin export is forbidden. Added a transfer regression proving the source-school report retains published historical marks. |

### Additional code changes from this audit

- `Backend/app/Http/Controllers/Api/Assessments/AssessmentReportsController.php`: removed `students.school_id` and active-enrollment predicates from published school-level results. The query still constrains the requested school/year to the assessment and academic-year school, so historical marks remain attributed to where they were earned without broadening report authorization.
- `Backend/tests/Feature/RegionalReportingTest.php`: expanded missing/unpublished result, school/regional role scope, audit, unmapping, and aggregate CSV assertions.
- `Backend/tests/Feature/Assessments/AssessmentReportsTest.php`: added transfer-history report coverage and System Admin denial.
- `Backend/ASSESSMENTS_API.md`: documents historical school-report attribution.
- No migrations, database records, environment files, or frontend files changed.

### Remaining essential limitation: cross-school subject identity

The current schema makes `subjects` school-owned (`subjects.id`, with unique code/name only within each school). There is no approved shared subject catalog or mapping. The regional query therefore aggregates by persisted subject ID and cannot combine one student's same real-world subject marks across two schools after transfer unless both schools have a shared subject identity—which this schema cannot represent. Matching school-local names or codes would infer equivalence and could merge unrelated subjects. The role-authority decision covers period management and term mapping, but does not authorize a role to establish subject mappings. I left this boundary intact rather than invent a subject equivalence rule. Phase 2 remains incomplete for cross-school same-subject aggregation until the supervisor defines the shared subject identity and who may map it.

### Verification after these audit edits

- PHP syntax passed for the changed regional controller/policy and regional/report feature tests during the preceding fix pass; the latest changes in this audit also passed PHP syntax checks for `AssessmentReportsController.php`, `AssessmentReportsTest.php`, and `RegionalReportingTest.php`.
- Pint formatting passed on temporary copies of the changed PHP files, and source matched the formatted copies.
- I attempted the full feature suite once with `DB_DATABASE=ems_test_database`. Docker failed before the container command ran with `permission denied while trying to connect to the docker API at npipe:////./pipe/dockerDesktopLinuxEngine`. Thus none of the newly expanded tests or school-level historical-report change has been runtime-verified in this session.
- The Angular build result above remains user-reported and predates this backend-only work; no frontend code changed. No migration or database command was run.
- Phase 2 is **not complete**: backend runtime tests after these changes are still required, and cross-school subject equivalence remains an unresolved essential data-governance limitation.

Run the full suite from Windows PowerShell when the existing Docker engine is available. These commands do not migrate/reset the database and explicitly select `ems_test_database`:

```powershell
Set-Location D:\EMS
docker compose exec -T -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact tests/Feature/RegionalReportingTest.php
docker compose exec -T -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact tests/Feature/Assessments/AssessmentReportsTest.php
docker compose exec -T -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact tests/Feature
```


## Cross-session reconciliation and change audit (2026-11-26)

This section reconciles the current checked-in source with prior user-reported results. It supplements the earlier design and implementation history above; it does not replace or erase prior assessments.

### Scope and verification boundary

- Read the current Phase 2 progress history, `Backend/AGENTS.md`, the regional migration/controller/policy/models/routes, `AssessmentReportsController.php`, both reporting feature tests, `Backend/ASSESSMENTS_API.md`, and the Angular regional reporting route/component/service.
- Docker was not attempted in this audit, as instructed. The previously documented Docker Desktop named-pipe access limitation remains the last direct environment result; no current Docker availability or migration status was checked.
- No application source, tests, migration, environment file, database, container, or volume was changed. This reconciliation entry is the only file change in this audit.
- No test, build, migration, or database query was run in this audit.

### Historical results (before the latest backend-only audit changes)

The following were reported by the user and are retained as historical results:

- `RegionalReportingTest.php`: 7 passed, 62 assertions.
- `AssessmentReportsTest.php`: 2 passed, 5 assertions.
- Full backend feature suite: 59 passed, 373 assertions.
- Angular production build succeeded before the latest backend-only changes.

These results do not verify the later changes described in the preceding progress section, including the added historical school-report regression test and expanded regional assertions. The Angular source was not changed by those later backend edits, but its reported build remains historical rather than a build run in this reconciliation.

### Current source findings

- The regional routes are under `auth:sanctum`, `password.setup`, and `system-admin.scope`. The regional UI route permits only Education Officer and Director roles. The System Admin academic-data exclusion remains enforced by middleware and is covered in the test suite according to current source.
- `RegionalReportingPeriodPolicy` checks officer role, permission, profile, and access level against the selected period's region. Director mapping requires `regional_periods.map_school_terms`, active membership in the mapped school, and a target period with the same region.
- Regional summary and export reject a supplied school ID unless it is both within the officer's accessible school scope and in the selected period region. School drill-down checks period-region equality and officer school access. Regional academic aggregation joins explicit term mappings and published batches, and does not filter by the student's mutable current `school_id` or current enrollment status. Enrollment-at-period-end is calculated separately using dated enrollment and approved transfer effective dates, and deduplicates students.
- The regional CSV writes aggregate region/school/subject/count/average/enrollment fields. It does not select or serialize student names, registration numbers, enrollment IDs, or individual marks.
- The school-level class-results export remains a student-level export for authorized school users; its query scopes to the selected assessment school and academic year and published batch, not the student's current school or enrollment status. Education Officers are explicitly denied this individual export. The source-school historical attribution change is present in the current query.
- Unmapped terms are excluded from results and receive the exact exclusion reason `not included: period not mapped`.
- The Angular regional service response shapes correspond to the controller's period, summary, mapping-options, and mapping-status data in the inspected code. The reporting component renders regional aggregates and school aggregates, and offers period management to Education Officers and school-term mapping to Directors.
- Current regional subject grouping is by persisted `subject_id`, consistent with the current school-owned subject data model. The code does not equate subjects across schools based on similar names or codes.

### Test coverage review and potential regression observations

The current regional tests include period management and scope, Director own-school mapping, region mismatch rejection, audit data, weighted same-subject aggregation, missing/unpublished result handling, period-end transfers, historical result attribution, unmapped-term exclusion, CSV identifier omission, school drill-down, and System Admin restrictions. The current assessment report test file contains a historical transferred-student report regression in addition to the legacy route and authorization checks. These are source-level coverage observations only; the suite was not executed here.

Two review observations need cleanup or confirmation in a later authorized implementation pass:

1. `RegionalReportingTest.php` repeats the same successful unmap request and the same “mapping absent / unmap audit snapshot” assertions twice in the Director mapping test. This appears redundant and does not add independent coverage; it is not evidence of an application defect.
2. The Angular regional subject table tracks rows by `subject_name`, while the backend intentionally returns separate rows for different school-owned `subject_id` values. If two distinct local subject records have the same display name, Angular receives duplicate tracking keys. The service response currently omits `subject_id`, so the UI cannot use the stable identity already used by the backend. This is a potential rendering inconsistency; it was not runtime-tested in this audit and was not changed due to the read-only application-code restriction.

No source evidence in this review establishes a regression in the reviewed authorization, attribution, missing-result, audit, or CSV paths. Runtime behavior remains unverified after the latest edits because tests/build were not run.

### Migration review (not run)

`2026_11_27_000000_create_regional_reporting_tables.php` is additive in `up()`:

- Creates `regional_reporting_periods` with a region FK (`RESTRICT`), creator-user FK (`RESTRICT`), unique `(region_id, label, starts_on, ends_on)`, unique `(id, region_id)`, index `(region_id, status, starts_on, ends_on)`, and check `starts_on <= ends_on`.
- Creates `school_term_reporting_periods` with a unique `term_id`, indexes `(regional_reporting_period_id, school_id)` and `(region_id, school_id, term_id)`, mapped-by user FK (`RESTRICT`), and composite FKs: `(term_id, academic_year_id) -> terms(id, academic_year_id)`, `(academic_year_id, school_id) -> academic_years(id, school_id)`, `(school_id, region_id) -> schools(id, region_id)`, `(regional_reporting_period_id, region_id) -> regional_reporting_periods(id, region_id)`, all using restricted deletes.
- Creates `regional_reporting_audit_events` with nullable actor-user FK (`SET NULL`), required region FK (`RESTRICT`), nullable school/year/term/period FKs (`RESTRICT`), JSON old/new snapshots, timestamp, and indexes `(region_id, created_at)`, `(school_id, created_at)`, `(regional_reporting_period_id, created_at)`.
- Adds composite unique constraints to existing `academic_years(id, school_id)`, `terms(id, academic_year_id)`, and `schools(id, region_id)` to serve as referenced keys. It does not otherwise alter columns or migrate existing rows.

`down()` drops the three newly created tables, then drops those three unique constraints. Although rollback does not drop existing application tables, it deletes regional periods, mappings, and regional audit history created in these tables. It could also prevent later composite FKs from being valid if other migrations had begun depending on these composite keys. Do not roll it back after data is recorded without an explicit data-retention decision.

The referenced pairs include each table's primary key plus its owning FK; the foundation migration source declares the ID primary keys, so duplicate pairs are structurally impossible where the live schema matches that source. This audit did not inspect the live schema or database migration ledger. The user previously reported that this migration was applied to `ems_test_database`; that remains a reported historical fact, not a database check performed here. On source review it is additive and appears structurally suitable for an isolated test database, but live index/FK compatibility and actual applied status are not confirmed here. No claim is made about `ems_database`.

### Outstanding architectural decisions and practical effect

- **Regional subject identity:** Subject rows are school-owned and no shared catalog or authorized subject-mapping role is defined. Regional summaries therefore report persisted local subject IDs separately. The project cannot safely combine equivalent subjects across schools, including a student's same real-world subject after a transfer, until the supervisor defines the shared identity model and who is authorized to map it. Matching labels/codes would be an unsafe inference.
- **Transfer-aware academic attribution:** Current implementation preserves marks under the school, term, and enrollment where they were recorded; regional enrollment at period end is calculated separately and transfer-aware. The unresolved subject-identity decision prevents cross-school same-subject aggregation for transferred students. The current behavior is conservative attribution, not a claim that this policy has been approved as the final regional academic attribution standard.
- **Calendar mapping authority:** Terms contribute only after an explicit Director mapping to a regional period; no label/date matching is used. This is the current explicit mapping workflow. No additional calendar-equivalence inference is present.
- No other unresolved regional authorization or audit decision was established by this source review. Runtime and live-schema checks remain outstanding.

### Recommended next steps

1. Preserve the migration and data as-is; do not roll back or rerun it. In an authorized verification session, read-only confirm `ems_test_database` migration status and composite index/FK presence before any migration action.
2. Rerun the regional and assessment report feature tests, then the full feature suite, explicitly against `ems_test_database`; rerun the Angular production build. Record fresh results separately from the historical results above.
3. Ask the requirements owner to decide the regional subject identity model and subject-mapping authority before changing regional grouping or transfer attribution.
4. In a separately authorized code change, replace the duplicate Angular display-name tracking key with a stable backend-provided subject identity and remove the duplicated unmap assertions while retaining one full audit assertion set.

Phase 2 is not declared complete by this reconciliation. The latest backend changes remain runtime-unverified, and cross-school subject identity remains unresolved. Stop here pending authorization for follow-up changes.

## Phase 2 — Regional subject catalog and explicit mappings (2026-11-26)

### Approved design

The user approved Option A: a region-owned subject catalog with explicit mappings from school-local subjects. This supersedes the earlier open question about cross-school subject identity; it does not change the historical design record above. No local subject is inferred equivalent by name, code, abbreviation, or similarity.

### Implementation

- Added region-owned `RegionalSubject` records with name, code, active/inactive status, creator, and timestamps. Name and code uniqueness is scoped to a region. Education Officers can manage catalog entries only within their authorized region. School-scoped Education Officers can manage the catalog only for the region containing their assigned school.
- Added one current school-local subject mapping per local subject. Directors can map only local subjects owned by an actively assigned school, and only to an active regional catalog entry from that school's region. A unique local-subject key prevents multiple current mappings. Database composite FKs enforce that the local subject belongs to the recorded school, the school belongs to the recorded region, and the regional catalog subject belongs to that same region.
- Catalog entries are inactivated rather than deleted. Mapping creation, remapping, removal, catalog edits, and activation/deactivation append actor, region, school where applicable, timestamp, action, and before/after snapshots to the existing `regional_reporting_audit_events` table. Removing or changing the current mapping does not delete prior audit snapshots.
- Regional results now include only results whose local subject has an explicit mapping to an active regional subject, in addition to the existing explicit period mapping and published-batch requirements. Student weighting is once per student and regional subject across mapped local subjects; school drill-down uses the same regional subject identity within each school. Historical marks and assessments keep their original local subject, enrollment, school, and term; the reporting code only reads current mappings and does not update those records.
- The regional response exposes unmapped local subjects with the exact reason `not included: subject not mapped to regional subject`. A local subject mapped to an inactive regional subject is excluded with `not included: regional subject inactive`. Unmapped terms continue to use the existing `not included: period not mapped` reason. Regional CSV exports still contain only aggregate values and no student identifiers. School-level report queries remain independent of regional subject mappings.
- Added the Education Officer catalog screens and Director school-subject mapping controls to the regional reporting workspace. The regional report now displays regional catalog labels/codes, stable IDs for row tracking, and excluded local subjects. Backend policies remain the authorization source of truth; System Admin academic-data restrictions remain in place.

### New migration proposal — not applied

Added `2026_11_27_010000_create_regional_subject_catalog_tables.php`. It is additive and would:

- Create `regional_subjects` with region and creator FKs (restricted deletes); unique `(region_id, name)`, `(region_id, code)`, and `(id, region_id)`; and index `(region_id, status, name)`.
- Create `school_subject_regional_subjects` with a unique `subject_id`; index `(region_id, school_id, regional_subject_id)`; mapped-by user FK; and composite FKs `(subject_id, school_id) -> subjects(id, school_id)`, `(school_id, region_id) -> schools(id, region_id)`, and `(regional_subject_id, region_id) -> regional_subjects(id, region_id)`, all restricted on delete.
- Add unique `(id, school_id)` to the existing `subjects` table, needed for the composite mapping FK. The subject `id` is already a primary key in the foundation migration, so this pair is structurally unique where the live schema matches source. The live schema was not inspected.

The migration does not rewrite existing subject, assessment, mark, or result rows. Existing local subjects start without regional mappings, so their results will be excluded from regional subject comparisons until authorized users create catalog entries and Directors map those subjects. This is intentional and avoids unsafe auto-matching. Rolling back would drop regional catalogs and mapping rows and remove the new subject composite unique constraint; do not roll back after catalog/mapping data is entered without a retention decision. No migration was run, and live migration status was not checked.

### Files changed

- Backend: `database/migrations/2026_11_27_010000_create_regional_subject_catalog_tables.php`, `database/factories/RegionalSubjectFactory.php`, `app/Models/RegionalSubject.php`, `app/Models/SchoolSubjectRegionalSubject.php`, `app/Models/Subject.php`, `app/Models/Region.php`, `app/Models/School.php`, `app/Policies/RegionalSubjectPolicy.php`, `app/Http/Controllers/Api/RegionalSubjectController.php`, `app/Http/Controllers/Api/RegionalReportingController.php`, `database/seeders/EmsAccessControlSeeder.php`, `routes/api.php`, and `tests/Feature/RegionalReportingTest.php`.
- Frontend: `src/app/features/reports/regional-reporting.service.ts`, `src/app/features/reports/regional-reporting.component.ts`, and `src/app/features/students/student-operations.component.scss`.
- API documentation: `Backend/ASSESSMENTS_API.md`.
- Progress history: this file.

### Verification performed on this source revision

- PHP syntax check: passed for all 13 changed backend PHP files listed in the verification command used for this pass.
- Pint formatting check: passed for those same backend PHP files. Pint could not write directly to the source tree, so the required formatting was corrected through source edits and the read-only Pint check then passed.
- Backend focused regional tests and full feature suite: not run. The migration is intentionally unapplied, the live test-database schema was not queried, and Docker was not retried after the previously documented Docker Desktop named-pipe denial. Local tests were not run because their effective database target could not be confirmed as `ems_test_database`.
- Angular production build: not run because `frontend/node_modules/@angular/build` is absent in the local environment. Docker was not retried.
- No database, migration, environment file, application encryption key, container, or volume was changed.

Prior user-reported Phase 2 results remain historical and predate this implementation: regional tests 7 passed / 62 assertions; school report tests 2 passed / 5 assertions; full backend suite 59 passed / 373 assertions; Angular build succeeded before the latest backend-only work. They do not verify this catalog/mapping change.

### Remaining verification and review

- Review the new additive migration and apply it only to `ems_test_database` after review/authorization; verify live unique-index and FK compatibility first. Do not apply it to `ems_database`.
- After the test database has the migration, run the new focused regional tests, `AssessmentReportsTest.php`, and the full feature suite with explicit `ems_test_database` connection overrides; then build Angular in the existing frontend container.
- The tests now cover regional catalog CRUD scope, school-level Officer region restriction, Director school/region mapping boundaries, role denials, before/after catalog and mapping audit snapshots, explicit cross-school same-subject aggregation, same-name/code unmapped exclusion, inactive-catalog exclusion, unchanged local assessment subject IDs, and aggregate-only export. Runtime outcomes are unverified.
- Phase 2 is not complete or runtime-verified until the migration is reviewed/applied to the isolated test DB and the focused/full backend tests and Angular build pass.

### Phase 2 catalog implementation review addendum

The mapping audit snapshots now include both local subject ID/name/code and regional subject ID/name/code, so a later catalog rename or mapping change does not erase the labels needed to interpret earlier audit events. Catalog activation and deactivation are separate event actions with status before/after values. The Director mapping UI refreshes both term and subject mapping data when switching schools, and the Education Officer catalog editor resets when switching regions. The PHP syntax and Pint checks were rerun after these edits and passed; runtime tests/build remain unrun for the reasons above.

## Regional subject migration static safety review (2026-11-26)

This is a source-only review of `Backend/database/migrations/2026_11_27_010000_create_regional_subject_catalog_tables.php`. No database was connected to or queried, no migration/test/Artisan command was run, no Docker command was attempted, and no source or migration was edited. Only this progress document was updated.

### Migration and exact schema effects

The migration first modifies the existing `subjects` table by adding one unique index:

- `subjects_id_school_unique` on exactly `(id, school_id)`.

It then creates two tables:

- `regional_subjects`: `id` primary key; `region_id`; `name`; `code`; `status` (20 characters, default `active`); `created_by`; `created_at`; `updated_at`. Unique indexes: `(region_id, name)`, `(region_id, code)`, and `(id, region_id)`. Non-unique index: `(region_id, status, name)`. Foreign keys: `region_id -> regions.id` and `created_by -> users.id`, both `RESTRICT ON DELETE`.
- `school_subject_regional_subjects`: `id` primary key; `subject_id`; `school_id`; `region_id`; `regional_subject_id`; `mapped_by`; `created_at`; `updated_at`. Unique index: `subject_id` (so one current mapping per local subject). Non-unique index: `(region_id, school_id, regional_subject_id)`. Composite FKs: `(subject_id, school_id) -> subjects(id, school_id)`, `(school_id, region_id) -> schools(id, region_id)`, and `(regional_subject_id, region_id) -> regional_subjects(id, region_id)`. `mapped_by -> users.id`. All four FKs use `RESTRICT ON DELETE`.

The migration does not alter or drop any existing columns, rows, or constraints. It does not modify `regional_reporting_audit_events`; mapping/catalog event snapshots use that existing audit table through application code.

### Composite unique on subjects

`subjects_id_school_unique` covers `subjects.id` first and `subjects.school_id` second. The foundation migration defines `subjects.id` as the table primary key, so two rows cannot share the same `id`; consequently two rows cannot duplicate the pair `(id, school_id)` if the live table matches the project schema. The index is structurally redundant for uniqueness, but PostgreSQL needs a unique key on the exact referenced column combination for the mapping FK `(subject_id, school_id) -> subjects(id, school_id)`. There is no source migration defining a conflicting key on this pair. This conclusion is from migration source only; the live database catalog was not inspected.

### Existing-data and sequencing compatibility

- The foundation migration creates `subjects` before this migration, with `id` as primary key, `school_id` as a foreign key to `schools.id`, and unique `(school_id, code)` and `(school_id, name)`. Those existing unique constraints do not conflict with the new `(id, school_id)` index.
- Existing local subject records remain intact. The migration creates no catalog or mapping rows and has no backfill. Therefore, existing subjects remain unmapped; their marks are excluded from regional subject comparisons until users explicitly create regional catalog entries and map local subjects. This is an expected functional consequence, not data loss.
- `school_subject_regional_subjects` references `(school_id, region_id)` on `schools`. That exact unique target is added by the preceding `2026_11_27_000000_create_regional_reporting_tables` migration as `schools_id_region_unique`. Thus the subject migration depends on the earlier regional reporting migration having run. Filename timestamps order `...000000...` before `...010000...`, so a normal full pending-migration run should apply the dependency first. A command that targets only the subject migration while the earlier migration is pending would fail. No migration ledger was read here; prior user history reports the earlier regional reporting migration was applied to `ems_test_database`, but that is not current database verification.
- `regional_subjects(id, region_id)` is created before the mapping table and its unique key exists before the mapping FK is added. The `subjects(id, school_id)` key is created before the mapping table. Subject, school, region, and user parent IDs are `id()`/`foreignId()` bigint keys in the foundation source; the composite child columns use `unsignedBigInteger()`. Laravel's PostgreSQL grammar stores these as compatible bigint types; PostgreSQL does not implement unsigned integer semantics.
- The composite FKs enforce that a mapping's local subject belongs to its stored school, that school belongs to its stored region, and the selected regional catalog entry belongs to the same region. The API also checks active school membership and role/scope. The catalog's region ownership is enforced by its direct region FK. Catalog rows cannot be deleted while mappings reference them; the application uses inactive status instead.
- Source migrations show no existing-data duplicate risk for `(id, school_id)` because `id` is a primary key. The two regional tables are new and empty at migration time. Other compatibility questions—actual primary-key/index definitions, schema drift, migration ledger/order, and any manually created constraints—cannot be established without live database inspection, which was prohibited.

### Foreign-key and index coverage review

The referenced sides have the needed unique keys in source: `subjects(id, school_id)` in this migration, `schools(id, region_id)` in the prior regional migration, and `regional_subjects(id, region_id)` in this migration. The child `subject_id` column is unique, which also supports lookups for the `(subject_id, school_id)` FK. Catalog `region_id` is the leading column of its status/name index, and mapping `region_id` is the leading column of its scope index.

PostgreSQL does not automatically index referencing (child) FK columns. The proposed migration has no child-side index beginning with `school_id` for `(school_id, region_id)`, no index beginning with `regional_subject_id` for `(regional_subject_id, region_id)`, and no indexes on `regional_subjects.created_by` or `school_subject_regional_subjects.mapped_by`. The current `(region_id, school_id, regional_subject_id)` index does not efficiently support checks keyed by the latter FK pairs because those pairs do not begin with `region_id` in the FK order. This does not make FK creation invalid, but deletes/updates of parent rows under `RESTRICT` can require scans as these tables grow. Before application, consider adding child-side indexes `(school_id, region_id)`, `(regional_subject_id, region_id)`, and single-column indexes on `created_by` and `mapped_by`; alternatively document why expected table sizes make the scans acceptable. No index changes were made in this review.

### Rollback behavior

`down()` drops only the newly introduced mapping table and regional catalog table, then drops `subjects_id_school_unique`. It does not drop existing subject records or the earlier regional-reporting tables/indexes. It will permanently remove every regional subject and current mapping stored in the two new tables. Mapping audit snapshots in the separate `regional_reporting_audit_events` table are not dropped by this migration, so rollback would leave audit events referring to IDs/snapshots whose catalog rows no longer exist. This is a notable audit-retention inconsistency if rollback is ever used; rollback should not be used after catalog/mapping activity without a deliberate retention plan. The FK restrictions prevent parent deletion from silently removing mapped records during ordinary operation.

### Static safety conclusion and remaining checks

Structurally, the table/column types, parent unique keys, foreign-key ownership checks, non-destructive `up()` behavior, and migration ordering appear compatible with the checked-in migration history, provided the preceding regional reporting migration is applied and the live schema matches source. The migration has not been run and is **not cleared for production application by this static review**. The missing child-side FK indexes are a recommended correction or documented trade-off before application; the audit-retention consequence of rollback should also be accepted explicitly.

Still unverified because live access was expressly forbidden: actual `ems_test_database` and `ems_database` schema/catalogs; whether the prior regional reporting migration is recorded/applied in either database; whether table definitions or indexes have drifted; current duplicate/constraint state (though source makes a duplicate `(id,school_id)` pair impossible if its PK is intact); PostgreSQL version/runtime behavior on the actual server; and whether any external objects depend on the new index. No recommendation to run a migration against either database is made.

## Regional subject indexes and migration-order review (2026-11-26)

This follow-up refines the earlier static index review using the current catalog, mapping, and reporting query patterns. It is source-only: no database connection, migration, test, or write command was used. No source or migration file was edited; only this progress document was updated.

### Foreign keys and child-side index coverage

| Table / FK | Referencing columns | Existing child-side index coverage in proposed migration | Finding |
| --- | --- | --- | --- |
| `regional_subjects.region_id -> regions.id` (`RESTRICT`) | `region_id` | Leading column of `(region_id, status, name)`; also leading in region/name and region/code unique indexes | Covered for region scope and FK checks. |
| `regional_subjects.created_by -> users.id` (`RESTRICT`) | `created_by` | None | No inspected application query filters by creator, and current account routes do not provide hard deletion. A creator index is optional if user deletion/creator lookup becomes operationally frequent; it is not part of the minimum needed for current queries. |
| `school_subject_regional_subjects.mapped_by -> users.id` (`RESTRICT`) | `mapped_by` | None | No inspected application query filters by mapper, and user deletion is not an exposed workflow. Optional if mapper-based audit/report queries or hard account deletion are added. |
| `school_subject_regional_subjects.(subject_id, school_id) -> subjects.(id, school_id)` (`RESTRICT`) | `subject_id, school_id` | Unique index on `subject_id` | Covered. Since `subject_id` is unique and is the leftmost/only indexed column, it locates the sole mapping row for both the direct local-subject lookup and the composite FK check. The FK still verifies both values. |
| `school_subject_regional_subjects.(school_id, region_id) -> schools.(id, region_id)` (`RESTRICT`) | `school_id, region_id` | `(region_id, school_id, regional_subject_id)` | Covered for the pair lookup: both FK columns are constrained, and the current index begins with those same two columns (in reverse order), followed by the catalog ID. It also covers the report query's region+school scope. A separate `(school_id, region_id)` index would duplicate the same two-column lookup and is not recommended from current query evidence. |
| `school_subject_regional_subjects.(regional_subject_id, region_id) -> regional_subjects.(id, region_id)` (`RESTRICT`) | `regional_subject_id, region_id` | No index begins with `regional_subject_id`; the existing scope index has it third | Missing for the catalog relation count and for parent catalog delete/restrict checks. Recommend one composite index `(regional_subject_id, region_id)`, which also serves a lookup by `regional_subject_id` alone. |

The principal query-sensitive gap is therefore a single index on the mapping table: `(regional_subject_id, region_id)`. The broad `created_by` and `mapped_by` indexes proposed in the prior review are not necessary for the currently inspected workload; consider them only if deletion or filtering by those user references is introduced. The reverse school/region index is likewise not recommended because the existing scope index covers equality lookups on both columns and is used by regional scope access.

### Query patterns checked

- Catalog listing filters by authorized `region_id`, optionally one region, and orders by region/name. Existing unique `(region_id, name)` supports that order; `(region_id, status, name)` supports active/status-filtered regional catalog scans.
- Catalog uniqueness validation filters by `(region_id, name)` and `(region_id, code)`, both covered by unique indexes.
- Director mapping options read local `subjects` by `school_id`; existing `(school_id, code)` and `(school_id, name)` indexes start with `school_id`. The local mapping relation is fetched by unique `subject_id`, and the catalog is fetched by its primary key.
- Mapping create/remap/remove lookups filter by `subject_id` (and optionally `school_id`), covered by the unique subject mapping index.
- `RegionalSubject::schoolMappings()->withCount()` filters the mapping table by `regional_subject_id`. This is the direct query requiring the recommended `(regional_subject_id, region_id)` index; the current scope index cannot efficiently use its third column without its leading region/school columns.
- Regional result aggregation joins mappings from `subjects.id` through `subject_mappings.subject_id` (unique), then constrains the mapping's school and region to the assessment/period. The existing region/school index supports that scope; no additional subject join index is needed.
- Audit writes insert into `regional_reporting_audit_events`; the new regional subject controller does not query that table. The earlier regional migration already indexes audit lookups by region/time, school/time, and period/time. The reviewed catalog/mapping paths do not justify extra audit indexes.

### Composite keys, types, and exact order

- The new local-subject parent key is ordered exactly `(subjects.id, subjects.school_id)`; the mapping FK is ordered `(subject_id, school_id)`. These match exactly, including column order.
- Foundation source defines `subjects.id` with `$table->id()` and `school_id` with `$table->foreignId()`. The mapping columns use `unsignedBigInteger()` in that same order. On PostgreSQL, Laravel maps these to compatible `bigint` storage; PostgreSQL does not enforce unsigned semantics.
- The school/region parent key from the earlier migration is `(schools.id, schools.region_id)`. The child mapping FK is `(school_id, region_id)`, which matches its referenced order exactly.
- The new catalog parent key is `(regional_subjects.id, regional_subjects.region_id)`. The child FK is `(regional_subject_id, region_id)`, also in exact matching order. The regional catalog has its own `id()` and `foreignId('region_id')`.
- A unique `(id, school_id)` index on `subjects` is required as a PostgreSQL referenced key for the composite FK even though `id` alone is already a primary key. The primary key makes duplicate `(id, school_id)` pairs impossible if the live schema retains that key. The composite unique does not resolve or create duplicate subject names/codes; those existing keys remain `(school_id, code)` and `(school_id, name)`.

### Migration ordering

The files are named `2026_11_27_000000_create_regional_reporting_tables.php` and `2026_11_27_010000_create_regional_subject_catalog_tables.php`. Normal Laravel migration ordering runs the reporting migration first. That earlier migration creates the unique parent key `schools_id_region_unique` on `(id, region_id)` required by the subject mapping FK. If the subject migration is explicitly run before that key exists, PostgreSQL will reject creation of `school_regional_subject_school_region_fk` because `schools(id, region_id)` is not yet a qualifying unique referenced key. Targeting only the subject migration before the earlier migration is recorded/applied is therefore unsafe. The full application also relies on the earlier migration's `regional_reporting_audit_events` table for subject audit writes, though the new migration itself has no FK to that table.

### Refined recommendation and verification boundary

Before migration review is closed, add or otherwise approve only the missing `(regional_subject_id, region_id)` index in the new migration; do not add redundant `(school_id, region_id)`, `created_by`, or `mapped_by` indexes without a demonstrated query/deletion need. This is a recommendation only; the migration remains unchanged.

These are confirmed source definitions and query shapes. Live index existence, schema drift, migration ledger/order in either database, actual PostgreSQL planner choices, and whether hard deletion is enabled outside the inspected routes remain unverified. No assertion is made that either database is migration-ready.

## Regional subject migration index correction (2026-11-26)

Before editing, verified by source inspection that `2026_11_27_010000_create_regional_subject_catalog_tables.php` is the new regional-subject migration, distinct from the earlier `2026_11_27_000000_create_regional_reporting_tables.php`. The new migration did not already define an index beginning with `regional_subject_id`; its existing scope index is ordered `(region_id, school_id, regional_subject_id)`. The new FK and catalog mapping-count query use `regional_subject_id`, so the approved composite order is `(regional_subject_id, region_id)`.

Added the non-unique index `school_subject_regional_catalog_region_index` on `school_subject_regional_subjects(regional_subject_id, region_id)` in the new migration. It supports lookups/counts by regional catalog subject and lookup for the composite catalog-region FK. It is distinct from the region/school scope index and avoids adding the previously considered unnecessary user-reference or reverse school/region indexes.

No explicit index drop was added to `down()`: rollback drops the entire `school_subject_regional_subjects` table, which removes this index with the table. The existing rollback still removes `regional_subjects` and the `subjects_id_school_unique` constraint after dropping the mapping table.

Migration dependency remains unchanged: `2026_11_27_000000_create_regional_reporting_tables.php` must precede the regional subject migration because it adds the referenced unique key `schools(id, region_id)`. A normal ordered migration run follows the filenames; running only the new migration before that prerequisite exists would fail creating the school-region composite FK.

Files changed for this correction: `Backend/database/migrations/2026_11_27_010000_create_regional_subject_catalog_tables.php` and this progress document. No migration, test, database, Docker, environment file, key, or application code was changed or run. Live schema compatibility and migration-ledger status remain unverified.

## Final end-to-end source assessment (2026-11-26)

This is the current-session reconciliation against the final completion assignment. It combines source inspection with commands actually run here; it does not treat historical test/build reports as verification of the current revision.

### Confirmed architecture and implementation present in source

- The project is the existing `D:\EMS` workspace: Laravel 13 under `Backend`, Angular 22.3 under `frontend`, Sanctum authentication, and a Docker Compose setup with backend, frontend, and PostgreSQL services. The backend `composer.json` requires PHP `^8.3`; this session has PHP 8.5.3 available locally.
- The source contains account/profile/password reset and first-login flows; System Admin staff-account and access management; audit events; student registration/enrollment and mobility; attendance; assessments, grading, review and publication; school and regional reports; timetables; assignments; communication and notifications; private student records/ID cards; and transcript UI/API code.
- The source exposes routes and role guards for the seven approved roles. The account-only System Admin route group and `RestrictSystemAdminToAccountAccess` middleware are present. The unified Angular workspace loads role-scoped summaries from existing APIs; System Admin is excluded from academic dashboard requests. Regional reporting uses explicit period and subject mappings, with aggregate export and school drill-down routes in the source.
- The bootstrap seeder currently labels the initial account audit actor `system bootstrap`, rather than labeling the newly created admin as the actor. This corrects the attribution concern recorded in an earlier assessment; this finding is source inspection only.
- Feature-test files exist for account workflows, student operations/mobility/records, attendance, assessments/reports, regional reporting, assignments, communication, and timetables. Their presence is not proof that the current source passes them.

### Current-session verification actually performed

- `docker version` showed Docker CLI 29.6.1, then failed to connect to the Docker Desktop named pipe with `permission denied` for `npipe:////./pipe/dockerDesktopLinuxEngine`. Per instruction, Docker was not retried. No containers or databases were queried or changed.
- PHP 8.5.3 is available. `vendor/autoload.php` is absent under `Backend/vendor`, so Laravel Artisan and PHPUnit cannot bootstrap locally.
- PHP syntax validation passed for 186 PHP files under `app`, `bootstrap`, `config`, `database`, `routes`, and `tests`.
- `composer validate --no-check-publish` reported `composer.json is valid`; this does not install or verify runtime dependencies.
- `npm --prefix D:\EMS\frontend run build` failed because the configured `@angular/build:application` package is missing from the local frontend dependencies.
- No feature tests, database queries, migrations, seeders, or formatting tools were run in this session. The test database name and current migration ledger therefore remain unverified.

### Requirements status from source inspection

| Area | Current source finding | Current-session status |
| --- | --- | --- |
| Seven roles, account provisioning, first-login password setup, profile/reset, audit and System Admin isolation | Controllers, middleware, seeder, routes, account UI, and focused feature tests are present. | Implemented in source; not runtime-verified here. |
| Registration, enrollment, promotion, transfers, and school boundaries | Student and mobility controllers, screens, migrations, and feature tests are present. | Implemented in source; migration/database state and runtime behavior not verified here. |
| Attendance entry, approval, teacher attendance, and student visibility | Session/teacher/student controllers and role-oriented UI/tests are present. | Implemented in source; not runtime-verified here. |
| Assessment entry, approval, publication, grading, transcripts, and school reports | Assessment APIs/services/workspace/report screen and tests are present. Historical result attribution is implemented in report query source. | Implemented in source; not runtime-verified here. |
| Regional periods and school-term mappings | Explicit mapping APIs, authorization, audit, report, export, drill-down, UI, and test cases are present. | Implemented in source; cross-session behavior not verified here. |
| Regional subject catalog/mapping | Explicit region catalog and school-local mapping APIs, policies, reporting joins, UI, and test cases are present. The new subject migration depends on the prior regional reporting migration. | Source present; current database application/order is unverified. |
| Dashboards and navigation | Role-specific metrics are composed from authorized APIs, and navigation is role-filtered. | Source present; build and runtime behavior not verified here. |
| Timetables, assignments, communication, notifications | APIs, screens, scoped controllers, and feature tests exist. | Source present; not runtime-verified here. |
| Private student documents, IDs and transcripts | Protected document routes, records UI, and transcript API/print UI exist. | Source present; runtime authorization and build not verified here. |

### Documentation correction

Updated `D:\EMS\README.md` to remove the unsafe `docker compose down -v` reset recipe. The database guidance now distinguishes `ems_database` from `ems_test_database`, notes PHPUnit's in-memory SQLite default, and gives explicit PostgreSQL test-database environment overrides plus a read-only query to verify the actual target before testing. This is documentation only; no database command was executed.

### Historical results — not current-session verification

- Previously user-reported: `RegionalReportingTest.php` 7 passed / 62 assertions; `AssessmentReportsTest.php` 2 passed / 5 assertions; full backend feature suite 59 passed / 373 assertions.
- Previously user-reported: account workflow suite 8 passed / 53 assertions and full feature suite 46 passed / 265 assertions at an earlier checkpoint.
- Previously user-reported: Angular production build succeeded before the latest backend-only regional-subject changes.
- These results are historical and do not verify the current source revision. Earlier result sets came from different checkpoints and should not be combined.

### Remaining blockers and next safe steps

1. Use the existing Windows/Docker-enabled session to inspect the running services without recreating them. In that same accessible environment, confirm the active Laravel PostgreSQL database name is exactly `ems_test_database` before running any database-writing command.
2. Inspect the current migration ledger and existing test database schema. The checked-in history orders `2026_11_27_000000_create_regional_reporting_tables` before `2026_11_27_010000_create_regional_subject_catalog_tables`; the later migration remains pending according to the latest static project record, but its actual live status is unknown.
3. If the test-only migration is pending, first verify/backup the isolated test database if safely possible, review the migration effects, then apply only to `ems_test_database` and confirm tables, indexes, and constraints. Do not run resets or touch `ems_database`.
4. Run focused backend suites and the full feature suite against the positively identified test database, then the Angular production build in the existing frontend container. Fix any failures without weakening authorization or replacing assertions with looser expectations.
5. Record the actual test/build counts and current schema/migration state after those checks. Until then, the project is **not verified complete**; no feature suite, migration application, or current Angular build is claimed as passing in this session.

### Demonstration path for the six school/regional roles and System Admin

- **Teacher:** sign in; review assigned classes/subjects; enter and submit assessment marks and attendance; manage assignments; inspect timetable and messages.
- **Record Officer:** register a student and parent, enroll the student, upload/review allowed records, manage school rosters, and prepare school reports.
- **Director:** review attendance and result submissions, publish approved results, review transfer requests, manage timetable approvals, map school terms/subjects, and view school/regional reports within authorization.
- **Student:** sign in and change an initial password if required; view published results/transcript, attendance, approved timetable, assignments, communications, own documents and ID card.
- **Parent:** view only linked children’s published results, attendance, schedules, assignments, documents, announcements, and messages.
- **Education Officer:** manage reporting periods and regional subject catalog only in assigned region scope; review aggregate regional reports, unmapped exclusions, school drill-down and aggregate-only CSV.
- **System Admin:** create staff accounts, assign role/school/region access, inspect account audit history, and manage own profile/password. Academic routes and metrics should be denied/absent.

This is a source-guided demonstration outline, not an end-to-end runtime verification. Account bootstrap is available through the interactive seed workflow; no hard-coded administrator password is used.

## Non-Docker completion and local verification (2026-11-26)

### Local tool inventory

- PHP CLI 8.5.3 and Composer 2.11.2 are available.
- Node.js 24.14.1 and npm 11.11.0 are available.
- PostgreSQL 18.4 `psql.exe` and `postgres.exe` are installed. No local `postgres` process was visible. Querying Windows services was denied by Service Control Manager permissions. No local database connection was attempted because connection details and the target database could not be independently established.
- Laravel packages are partially present under `Backend/vendor`, including Pint and PHPUnit entry points, but the required `Backend/vendor/autoload.php` is missing. PHPUnit fails immediately while requiring this autoloader, before the tests can start.
- The Angular dependencies are incomplete: `frontend/node_modules/@angular/build` and the local Angular CLI executable are absent. The production build cannot start.

### Confirmed historical-results defect and source fix

Source inspection found that `AssessmentResultCalculator::forStudent()` selected marks only when the assessment's school equaled the student's current `school_id`. A successful transfer updates that current school, so the student's published results attached to an earlier enrollment could disappear from `/api/results/me` and the transcript. This contradicted the approved rule that results stay attributed to where they were earned.

Updated the calculator to select marks through the student's own enrollment, require the assessment's academic year, class, and section to match that enrollment, and verify that the assessment's school matches its academic year. The query no longer uses the student's current school to hide historical marks. Result rows now include their source school name, and the Angular results/transcript tables display that school. Grades and term grades now use the active grading scale from each result's source school. An overall percentage remains available across schools, but an overall letter grade and single scale label are omitted when results span multiple schools because no shared grading scale is defined. The Angular result interfaces were tightened to describe these fields and the template no longer needs an unsafe `$any` for assessment subjects.

Added a regression assertion to `AssessmentResultsWorkflowTest` that moves a student to a different school with a new active enrollment after a result is published, publishes a result at the destination school, and checks that both results remain visible with their respective school labels and grading rules. It also checks that the system does not present a single grading-scale label or overall letter grade across multiple schools. This test has not been run in this environment.

Files changed in this continuation:

- `Backend/app/Services/Assessments/AssessmentResultCalculator.php`
- `Backend/tests/Feature/Assessments/AssessmentResultsWorkflowTest.php`
- `frontend/src/app/features/assessments/assessment.models.ts`
- `frontend/src/app/features/assessments/assessment-workspace.component.ts`
- `EMS_MASTER_PROGRESS.md`

### Checks actually run after the source fix

- PHP syntax check passed for all 186 files under backend `app`, `bootstrap`, `config`, `database`, `routes`, and `tests`, including the final edited files.
- Pint 1.32.3 passed on temporary copies of both changed PHP files. Hash comparison confirmed the copies were byte-identical to the project files and Pint made no changes; the project files themselves were therefore Pint-clean. This temporary-copy check was used because Pint could not write directly to the feature-test path from this execution environment.
- `composer validate --no-check-publish` reported `composer.json is valid`.
- PHPUnit could not start because `Backend/vendor/autoload.php` is missing. No Laravel tests were executed.
- `npm run build` in `D:\EMS\frontend` failed because the configured `@angular/build:application` package is missing. No frontend tests were run because the Angular CLI/dependencies are absent.
- The current database name, PostgreSQL service state, and migration ledger were not established. No migrations, seeders, tests, or database writes were run. Docker was not used.

### Remaining status

- Historical results are corrected in source and covered by a new regression assertion, but not runtime-verified.
- No new migration was created or applied. The current ledger for both regional migrations remains unknown; the latest project record says the regional subject migration had not been applied at that earlier static-review point. Confirm the present status only from a session that can safely query the intended database.
- Backend feature tests, PostgreSQL integration behavior, Angular type checking/production build, and browser-level workflows remain outstanding. Do not treat the historical user-reported test/build results as verification of this continuation.
- The current source has not received a complete runtime acceptance pass and is not ready to be called fully verified or production-ready.

## Current release verification update (2026-11-26)

This final update supersedes earlier environment and build statements in the historical entries above.

- Locked backend packages were restored successfully; `composer validate --no-check-publish`, platform checks, and Laravel version detection passed.
- Locked frontend packages were restored. The local Node 24.14.1 is below Angular 22's declared engine floor; the production build passed using a temporary Node 24.15.0 runtime. The generated production bundle is at `frontend/dist/ems`. This verifies compilation only, not browser/runtime behavior.
- PHP syntax passed across 142 application, migration, seeder, route, and test files; the changed assessment regression test also passed PHP lint and Pint.
- PHPUnit discovery listed 63 tests across 15 feature files and one unit-test file. **Zero tests ran and zero assertions ran**: the live PostgreSQL connection probe failed authentication before its database name could be read. The assessment regression added in this pass checks historical transcript attribution and source-specific grades after transfer; it remains unexecuted.
- The PostgreSQL 18 Windows service is running and local listener readiness checks succeeded. `ems_test_database` identity and migration ledger remain unverified. No migration, database-backed test, seed, or data write was performed.
- Source review confirms the assessment calculator associates marks through the assessment's enrollment and the regional report source requires explicit term/subject mappings, excludes unpublished results, deduplicates period-end enrollment, and emits aggregate regional CSV fields. These are source-level findings, not runtime verification.
- No complete frontend browser/integration check or full authorization runtime verification was possible. The application is **not release-ready / not fully verified** until a valid private PostgreSQL connection to `ems_test_database` is supplied and the migration ledger, pending additive migrations, focused suites, and full test suite are safely checked.
- Files changed in this pass: `README.md` (safe local development and database guidance), `Backend/database/EMS_SCHEMA.md` (correct role count, test DB rules, and current module list), `Backend/tests/Feature/Assessments/AssessmentResultsWorkflowTest.php` (post-transfer transcript regression), and this progress record.

## Initial System Admin bootstrap attempt (2026-11-26)

- Inspected the existing `SystemAdminBootstrapSeeder`, access-control seeder, `User` password hashing, first-login password-change middleware, account-management permission assignment, and System Admin route restriction.
- Attempted a read-only Laravel connection probe with `DB_CONNECTION=pgsql`, `DB_DATABASE=ems_database`, `DB_URL` cleared, and local PostgreSQL host/port explicitly selected. PostgreSQL rejected authentication for the configured application user before returning `current_database()`.
- **No account was created and no database write was attempted.** No seeder, migration, test, or account-existence query ran because the target database identity could not be verified. No password was generated or recorded.
- Required next action: configure valid existing private PostgreSQL credentials for the intended `ems_database` without changing committed or private project configuration through this process. Then repeat the live identity check and inspect whether `admin@ems.local` exists before running only the approved bootstrap seeder. Never proceed if the query does not return exactly `ems_database`.

## PostgreSQL authentication follow-up (2026-11-26)

- Confirmed the Windows PostgreSQL 18 service is running as `NT AUTHORITY\NetworkService`; local PostgreSQL listens on port 5432. Port 5433 is owned by Docker Desktop forwarding and was not accessed.
- The private EMS environment files configure PostgreSQL role name `ems` and database `ems_database`; password values were not displayed. No PostgreSQL password-helper/service file or `PGPASSWORD` environment override is configured.
- Read-only Laravel identity check to `127.0.0.1:5432/ems_database` failed with password authentication rejected for role `ems`. A non-prompting `psql` role-list query also failed because no password was available. Therefore the existence/configuration of database role `ems`, current database identity, and `admin@ems.local` cannot be verified.
- No `.env`, `.env.docker`, PostgreSQL role, password, `pg_hba.conf`, or service configuration was changed. No role was created/reset; no Docker command, migration, seeder, account query, or database write was run.
- **Initial System Admin account creation remains blocked.** Required local action: have the PostgreSQL administrator provide the already-valid credentials for the configured `ems` role through an approved private runtime secret mechanism (do not send the password in chat). Do not reset the role or alter authentication settings. Once available, verify through Laravel that `current_database()` is exactly `ems_database`; then check the target email and run only `SystemAdminBootstrapSeeder` if it is absent.

## EMS database location investigation (2026-11-26)

- The user reported that a successful local PostgreSQL connection as `postgres` listed only `perntodo`, `postgres`, `template0`, `template1`, and `todo`; `ems_database` was absent. This is user-reported output, not a query performed by this session.
- Inspected the checked-in EMS configuration without reading or printing password values: both `Backend/.env` and `Backend/.env.docker` specify database `ems_database`, role `ems`, host `postgres`, and port `5432`.
- `docker-compose.yml` defines a PostgreSQL 18 service named `postgres`, initializes `ems_database` with role `ems`, and stores its data in the named volume `postgres_data`. It publishes container port 5432 as host port 5433. Thus the intended EMS database is the Compose service/volume, not the separate local PostgreSQL service on host port 5432. The repository configuration does not prove that the Compose service or volume currently exists or contains EMS data.
- Confirmed port 5432 is owned by the local `postgres` process and port 5433 is owned by Docker forwarding (`com.docker.backend`/`wslrelay`). The Docker listener was not accessed.
- No account was created; no migration, seeder, Docker command, or database write was run. No config, database role, password, or service setting was changed.
- Next step requires the user's decision on an authorized way to access/provision the intended EMS database. The current restriction forbids accessing Docker's host port 5433, while the separate local PostgreSQL server does not contain `ems_database`. Do not proceed with account setup until the exact target is available and Laravel verifies `current_database() = ems_database`.

## Existing EMS database access restored (2026-11-26)

- Used read-only Docker inspection after the user requested recovery. The existing PostgreSQL container `ems-postgres-1` was running and healthy; its actual mounted volume was `ems_postgres_data` at `/var/lib/postgresql`. No container or volume was started, recreated, or modified, and host port 5433 was not accessed.
- A read-only query inside that existing container returned `ems_database` and PostgreSQL role `ems`. A Laravel query from the existing `ems-backend-1` container independently returned `ems_database` and `ems`; the application connection target is verified.
- A read-only account query found zero rows for `admin@ems.local`. The `users` and `roles` tables exist, but the System Admin role and `accounts.manage` permission are not yet seeded. `users.must_change_password` and `account_audit_events` are absent.
- Read-only migration status showed `2026_11_26_000000_add_account_access_auditing` pending, along with unrelated module migrations. Reviewed the account migration: it adds indexed `users.must_change_password` with default false and creates `account_audit_events` with nullable actor/subject references and indexes.
- Asked for permission to apply only the required account-audit migration. The user declined. Therefore no migration, seeder, account creation, temporary-password generation, role/permission write, or other database write was performed. No credentials/configuration were changed.
- Account setup remains blocked until the user approves that specific additive migration. After approval, re-verify the target email and active database, apply only the approved migration, then run only `SystemAdminBootstrapSeeder` and verify its account/audit/password properties before returning the generated temporary password.

## Approved account-audit migration applied (2026-11-26)

- After the user explicitly approved only `2026_11_26_000000_add_account_access_auditing.php`, rechecked Laravel identity (`ems_database`, role `ems`) and confirmed that exact migration was still pending.
- Applied only `2026_11_26_000000_add_account_access_auditing.php` to the verified `ems_database`; Artisan reported success and migration batch 4. No other pending migrations were run.
- Read-only verification confirmed the migration ledger marks it Ran, `users.must_change_password` and `account_audit_events` are present, and Laravel still connects to `ems_database` as `ems`. The existing Docker PostgreSQL volume `ems_postgres_data` remains mounted at `/var/lib/postgresql`.
- A post-migration read-only check confirmed zero `admin@ems.local` rows and that `system_admin` role and `accounts.manage` permission records remain absent. No seeder, account creation, temporary-password generation, or PostgreSQL role/configuration change occurred, as instructed.
- Account setup remains incomplete until separately authorized to run the existing bootstrap seeder. The seeder calls `EmsAccessControlSeeder`, which creates/updates EMS application role and permission records before creating the first System Admin; no such records have yet been written.

## Initial System Admin account created and verified (2026-11-26)

- Reconfirmed via Laravel immediately before seeding that the active connection was `ems_database` as PostgreSQL role `ems`, the required account schema was present, and `admin@ems.local` had zero existing rows.
- Ran only `SystemAdminBootstrapSeeder`; its nested `EmsAccessControlSeeder` populated the required EMS roles and permissions. No other seeder or migration was run, and no PostgreSQL role, application configuration, or academic data was changed.
- Created exactly one account: `EMS System Administrator`, email `admin@ems.local`, active, with the `system_admin` role and `accounts.manage` permission; no school or regional scope. The account has `must_change_password=true`.
- Verified the `account.created` audit event, exact user count of one, and Laravel `Hash::check` acceptance for the generated temporary password. The stored password is hashed (bcrypt); the plaintext password is intentionally not recorded here.
- Account setup completed successfully. The temporary password was returned to the user after verification and must be changed at first login.

## EMS login failure diagnosed and repaired (2026-11-26)

### Root causes

- The reported `127.0.0.1:8001` request came from an old, separate temporary frontend/backend pair, not the current Compose app. Its frontend environment explicitly targeted port 8001, and its host-run Laravel process used Docker-only database host `postgres`, which is not a valid host-side database address.
- The repository frontend already targets `http://localhost:8000/api`; Compose publishes the backend on port 8000. The stale host frontend at port 4201 was not built from that current environment file.
- For the Compose login, Laravel's `artisan serve` child process did not inherit the Compose `SANCTUM_STATEFUL_DOMAINS` override. It loaded the default Sanctum domains, did not recognize `localhost:4200` as stateful, and skipped session middleware. Credential verification succeeded, but `AuthController` then failed at session regeneration with `Session store not set on request`.
- The backend container's runtime database-password override did not match the existing database role credential. Verified the existing credential from `Backend/.env.docker` against the preserved database and recreated only the backend container with that existing value; no database password or encryption key was changed.
- The Compose frontend's earlier log contained a stale Angular TS2774 compilation failure. The current source compiled successfully and the frontend served after restarting only that container.

### Fixes and files

- Added `SANCTUM_STATEFUL_DOMAINS=localhost:4200,127.0.0.1:4200` to local `Backend/.env` and the backend `.env.example` / `.env.docker` configuration. No secret values were added or changed.
- Updated the login page to distinguish invalid credentials, network failures, rate limits, and other HTTP failures; server failures now display their HTTP status instead of the misleading generic availability message.
- Added a Laravel regression test for first-party login session persistence and the mandatory first-login password-change flag.
- Recreated/restarted only the backend and frontend application containers. PostgreSQL container and volume `ems_postgres_data` were not recreated, reset, or modified. Stopped only the identified stale host development processes on ports 4201 and 8001.

### Verification

- `docker compose exec -T frontend npm run build` — passed Angular production build.
- An initial auth-suite invocation inherited the Compose local environment and the added stateful-login test returned 419. `AuthAccountWorkflowTest` uses `DatabaseTransactions`; no migration or destructive command was run. Re-ran the suite with explicit `APP_ENV=testing`, `DB_CONNECTION=pgsql`, and `DB_DATABASE=ems_test_database` after confirming the isolated test database and auth tables existed — 13 tests passed, 96 assertions.
- Live Laravel status returned HTTP 200 and confirmed `ems_database`, PostgreSQL 18.7. Read-only Laravel verification confirmed exactly one active `admin@ems.local` System Admin remains, with `must_change_password=true`.
- Browser at `http://localhost:4200/login`: CSRF-cookie request returned 204; login POST to `http://localhost:8000/api/auth/login` returned 200; reloading the first-login page fetched `/api/auth/me` successfully with HTTP 200.
- Verified the `/workspace` route redirects to the required first-login password page while `must_change_password=true`. No live password was changed or reset.
- `git diff --check` passed. No post-fix session-store errors were logged.

### Remaining

- The account is authenticated, but the dashboard is intentionally gated until the account owner completes the first-login password change. The live password was left untouched under the instruction not to reset it; the isolated feature test verifies the password-change workflow.

## Complete requirements audit and project status (2026-11-28)

A read-only audit was completed against the complete requirements prompt, current source/routes/policies/migrations/tests/Angular routes, and existing progress history. The full 153-row atomic traceability matrix, evidence, findings, security/database review and roadmap are in [EMS_REQUIREMENTS_AUDIT.md](EMS_REQUIREMENTS_AUDIT.md).

- Source confirms implementation for authentication/account lifecycle, student registration/enrollment/mobility, attendance, assessment/results, timetables, assignments, communication, student documents/individual ID cards, dashboards/navigation, and explicit regional reporting/subject mapping.
- Matrix status counts: 21 A (historical requirement-specific passing evidence), 0 B (confirmed broken), 19 C (partial), 7 D (not started), 106 E (implemented but current/adequate verification missing), 153 total. Equal-weight evidence estimate: 19.9%; this is not a release-readiness score.
- Essential gaps include ranking, exam timetables, bulk ID printing, official transcript/roster/verification output, Education Officer attendance analytics, complete school attendance/statistical reports, richer grade comparisons/progress, and SMS/homeroom workflows.
- Historical RegionalReportingTest (7/62), AssessmentReportsTest (2/5), full feature suite (59/373), auth tests and Angular builds/live login are prior results only. They were not rerun and do not verify the latest source.
- No current Docker command, test, build, migration, database query, or source/config change was performed. Current DB identity, migration ledger/schema, runtime health and latest historical-result regression remain unverified. Git status access was denied, so worktree state is unknown.
- No current runtime defect was confirmed. Two source-level policy questions are documented: transfer requesters must be members of the destination school; account management allows an existing System Admin to create another System Admin.
- No database or volume was accessed. No application implementation was changed. This documentation entry and EMS_REQUIREMENTS_AUDIT.md are the only intended file changes.

Recommended next phase: from an authorized existing runtime, first prove the Laravel connection is exactly ems_test_database and inspect migration status without applying anything. Run current historical-transfer/reporting and all-role authorization tests. Resolve the two access-policy questions before changing access behavior. Then complete missing reports/documents/rank/exam requirements, followed by communication delivery and role-by-role browser verification.


---

## Five-Phase Execution — Phase 1: Foundation, security, and data integrity (2026-11-28)

- **Start date:** 2026-11-28
- **Target verification DB:** Confirmed `current_database() = ems_test_database` (`ems` on PostgreSQL 18.7). Main database `ems_database` was left untouched.
- **Migration applied to `ems_test_database` only:** `2026_11_27_010000_create_regional_subject_catalog_tables.php` (was pending on `ems_test_database`; not applied to `ems_database`).
- **Completed tasks:**
  - Verified Docker Compose services (`ems-backend-1` on port 8000, `ems-frontend-1` on port 4200, `ems-postgres-1` healthy on port 5433), live `/api/status` (HTTP 200), frontend (HTTP 200), CORS, and Sanctum stateful auth.
  - Fixed `AssessmentResultCalculator::forStudent()` (`Call to a member function getKey() on int` when collecting `school_id` values on an Eloquent collection).
  - Fixed `RegionalSubjectController::mappingSnapshot()` to reload `subject` and `regionalSubject` relations so remap audit events record the new `regional_subject_code` accurately.
  - Fixed `phpunit.xml` (`APP_ENV=testing` with `force="true"`) and `Tests\TestCase::setUp()` (`putenv('APP_ENV=testing')` before `parent::setUp()`) so PHPUnit inside Docker runs in `testing` environment rather than inheriting `APP_ENV=local`.
  - Fixed `CreateAssessmentRequest::authorize()` to reject non-teacher or missing `assessments.manage` requests with HTTP 403 before validation runs.
  - Fixed `RegionalReportingTest.php` stale duplicate unmap assertion and `actingAs` ordering bug in `test_regional_subject_catalog_and_mapping_authorization_and_auditing`, and `AssessmentResultsWorkflowTest.php` stale `$studentUser` relation cache after transfer.
  - Completed Phase 1.3 account activation/deactivation (`PUT /api/admin/accounts/{user}/status` with self/last-active-admin protection, `remember_token` rotation, `account.activated`/`account.deactivated` audit logging, inactive-account middleware enforcement in `RequireFirstLoginPasswordChange`, and Angular Account Management UI controls).
  - Isolated peer `system_admin` creation conservatively behind `config('services.ems.allow_peer_system_admin_creation', false)` (disabled by default; requires supervisor policy confirmation).
  - Added `RoleAuthorizationMatrixTest` covering all 7 roles, school/region/child/self boundaries, and System Admin academic denial.
- **Files created or changed:**
  - `Backend/phpunit.xml`
  - `Backend/config/services.php`
  - `Backend/routes/api.php`
  - `Backend/app/Services/Assessments/AssessmentResultCalculator.php`
  - `Backend/app/Http/Controllers/Api/RegionalSubjectController.php`
  - `Backend/app/Http/Controllers/Api/AccountManagementController.php`
  - `Backend/app/Http/Middleware/RequireFirstLoginPasswordChange.php`
  - `Backend/app/Http/Requests/Assessments/CreateAssessmentRequest.php`
  - `Backend/database/factories/UserFactory.php`
  - `Backend/tests/TestCase.php`
  - `Backend/tests/Feature/Auth/AuthAccountWorkflowTest.php`
  - `Backend/tests/Feature/Auth/RoleAuthorizationMatrixTest.php`
  - `Backend/tests/Feature/RegionalReportingTest.php`
  - `Backend/tests/Feature/Assessments/AssessmentResultsWorkflowTest.php`
  - `frontend/src/app/features/admin/account-management.service.ts`
  - `frontend/src/app/features/admin/account-management.component.ts`
- **Tests run:** `php artisan test --compact` against `ems_test_database` -> **66 passed (585 assertions)**; `vendor/bin/pint --test` -> **PASS (13 files)**; `ng build` -> **PASS**.
- **Decisions still requiring supervisor confirmation:**
  - Whether existing System Admins should be permitted to create peer System Admin accounts (`EMS_ALLOW_PEER_SYSTEM_ADMIN_CREATION` defaults to `false`).
  - Whether a source-school Record Officer may initiate a transfer without active membership in the destination school (current conservative boundary retained).
- **Completion status:** **Complete** (verified against `ems_test_database`).

## Five-phase continuation and current verification (2026-11-28)

This entry continues the prior Phase 1 record. Earlier verification counts remain historical and are not represented as rerun in this continuation.

### Baseline confirmed

- `D:\EMS` is the existing project. Git reports branch `main` and a dirty worktree with existing account, regional reporting, assessment, student ranking, exam-schedule, Angular, and progress changes. All were preserved; no reset/cleanup command was used.
- Source and project instructions describe Angular 22.3, Laravel 13, PHP 8.5, PostgreSQL 18, Sanctum and Compose services `backend`, `frontend`, and `postgres`. This confirms repository architecture, not current live-container versions or health.
- `Backend/vendor/autoload.php` exists locally. PHP 8.5.3, Composer 2.11.2, Node 24.14.1, npm 11.11.0 and PostgreSQL client 18.4 are available.
- The exact Antigravity Phase 1 report was not found in project documents or file-name search. Its claim is recorded in prior progress only. The prior Phase 1 entry records test DB identity, regional subject migration, 66 tests/585 assertions, Pint, and Angular build as passed at that time; those results were not independently rerun here.

### Source work completed in this continuation

- Connected the existing exam-schedule source to the API and Angular navigation/workspace. The workflow source supports Record Officer draft/edit/submit, Director review, and authorized read-only schedules for teachers, students, parents, and Education Officers. It limits teacher visibility to their approved assignments and student/parent visibility to approved schedules matching active enrollment.
- Strengthened schedule validation: the class must belong to the selected academic year and school; the selected teacher must have the exact section-subject assignment; term, section, subject, and teacher must match the same school/year context.
- Connected the existing ranking API/service to guarded routes and Record Officer/Director workspaces. Source behavior is currently a **preview only**: the institution has not defined cohort, ties, absence, incomplete/missing-result, or publication rules. The API marks its policy metadata provisional and the UI prominently warns against official use.
- Fixed the whole-school policy-warning condition: the controller sends `scope=school`, while the prior service checked `overall`; the warning is now attached to `school` scope. Added a focused regression assertion for the provisional response metadata.
- Reviewed the exam migration: `2026_11_28_000000_create_exam_schedules_table.php` creates only the new `exam_schedules` table, with school/year/term/class/section/subject/teacher and reviewer/creator foreign keys plus date/schedule indexes. It was not applied here. The test-database ledger and schema remain unverified in this continuation.

### Files in the continuation worktree

- Backend exam schedule: `Backend/app/Http/Controllers/Api/Timetables/ExamScheduleController.php`, `Backend/app/Http/Resources/Timetables/ExamScheduleResource.php`, `Backend/app/Models/ExamSchedule.php`, `Backend/database/migrations/2026_11_28_000000_create_exam_schedules_table.php`, `Backend/routes/api.php`, `Backend/tests/Feature/Timetables/ExamScheduleWorkflowTest.php`.
- Backend ranking and role restriction coverage: `Backend/app/Http/Controllers/Api/Assessments/StudentRankingController.php`, `Backend/app/Services/Assessments/StudentRankingService.php`, `Backend/tests/Feature/Assessments/StudentRankingTest.php`, `Backend/tests/Feature/Auth/RoleAuthorizationMatrixTest.php`.
- Angular: `frontend/src/app/app.routes.ts`, `frontend/src/app/features/assessments/ranking-api.service.ts`, `frontend/src/app/features/assessments/ranking-workspace.component.ts`, `frontend/src/app/features/timetables/exam-schedule-api.service.ts`, `frontend/src/app/features/timetables/exam-schedule-workspace.component.ts`, `frontend/src/app/features/workspace/workspace-page.component.ts`.
- Audit and handover: `EMS_REQUIREMENTS_AUDIT.md`, this progress file, and the new `EMS_FINAL_COMPLETION_REPORT.md`.

### Checks actually run in this continuation

- `php -l` passed across 195 PHP files under `Backend/app`, `bootstrap`, `config`, `database`, `routes`, and `tests` before the final small ranking metadata/test edit. The final changed PHP files passed Pint parsing/format checks afterward.
- `composer validate --no-check-publish` passed; `composer check-platform-reqs` passed on local PHP 8.5.3.
- `vendor/bin/pint --test --format agent` passed for the changed backend PHP files. A direct Pint write was refused by the environment as “not writable”; source was not force-written by Pint.
- Angular TypeScript `tsc --noEmit` and Angular compiler `ngc --noEmit` passed before the final ranking warning template edit. They must be rerun after that template edit.
- `npm run build` was attempted and failed before compilation because local Node v24.14.1 is below Angular CLI's minimum v24.15.0 (also accepts v22.22.3 or v26.0.0). No package installation or Node version change was made.
- No Laravel test ran. Docker engine access was previously denied for `npipe:////./pipe/dockerDesktopLinuxEngine`; that persistent failure was not retried. The database target could not be independently checked as `ems_test_database`; therefore no database-dependent test, migration, seeder, query, or write was run.
- No database, container, volume, `.env`, `.env.docker`, encryption key or credentials were changed.

### Phase and acceptance status

- Phase 1: prior progress records 66 tests/585 assertions on `ems_test_database` and the explicit regional subject mapping migration applied there. These are prior-session results; no fresh Phase 1 runtime verification was possible.
- Phase 2: assessment, attendance, school/regional reports and normal timetables are present per source audit/history. Exam schedule source was added/connected in this continuation. Ranking preview exists but is not an approved official workflow. Education Officer attendance analytics and complete school attendance/statistical exports remain missing or partial per the source audit.
- Phase 3: registration, enrollment, promotion/transfer, protected student records, ID issuance and unofficial transcript/print exist per source audit/history. Official transcript/roster/verification issuance and bulk ID printing remain incomplete; format/signature/numbering policy is unresolved.
- Phase 4: messaging, announcements and in-app notifications are present in source. Teacher announcement/homeroom authority and notification completeness need policy/coverage; no configured SMS provider was established.
- Phase 5: route/source compilation checks passed as recorded above, but production build, backend suite, DB integration, service health, login/browser workflow and role-by-role end-to-end verification were not completed in this continuation.

### Safe verification commands for a Docker-enabled Windows PowerShell

From `D:\EMS`, first prove the active Laravel connection points at the isolated test database. Stop if the output is not exactly `ems_test_database`:

```powershell
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan tinker --execute 'dump(DB::selectOne("select current_database() as database_name")->database_name);'
```

Only after the exact identity is confirmed, inspect migration status. The only migration added by this continuation creates `exam_schedules`; inspect the output and schema before applying any pending migration. Then run focused tests and the full suite with explicit test DB environment overrides, followed by the frontend build:

```powershell
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan migrate:status --database=pgsql
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact tests/Feature/Timetables/ExamScheduleWorkflowTest.php tests/Feature/Assessments/StudentRankingTest.php tests/Feature/Auth/RoleAuthorizationMatrixTest.php
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact
docker compose exec frontend npm run build
```

The test-only exam migration is not applied by these commands. If it is pending, review its one-table effect and apply it only to a positively identified `ems_test_database` before executing its feature test.

### Verification follow-up

After the ranking warning template edit above, the following were rerun and passed: `tsc --project tsconfig.app.json --noEmit`, Angular `ngc -p tsconfig.app.json --noEmit`, `php -l` for the final changed ranking service and test, and Pint `--test` for those PHP files. This supersedes the preceding note that those final checks were still outstanding. The Angular production build, Laravel feature tests, database identity/ledger and runtime workflows remain unverified/blocked as stated.

### Remaining decisions and blockers

- Confirm ranking cohort, tie, absence, incomplete/missing-result and publication rules before treating preview ranks as official.
- Confirm official transcript/roster/verification formats, signatures, numbering and issuance audit requirements before implementing official documents.
- Confirm teacher announcement and homeroom communication authority/content, and select an approved SMS provider before claiming external delivery.
- Preserve the existing conservative transfer destination-membership check until its policy is confirmed.
- Fresh PostgreSQL migration ledger, schema, full backend feature run, test DB identity, Angular production build and browser workflows require a session with Docker engine access and a supported Node version. Do not call this project complete or release-ready until those and remaining essential workflows are verified.

## Continued completion pass — regional attendance summary and ID card printing (2026-11-28)

This entry records source changes and checks performed after the previous continuation report. The earlier Node-related build failure is superseded by the successful production build below. Database-backed tests remain unrun in this pass.

### Node/runtime and Angular

- PowerShell resolved `node` to the Codex bundled Node runtime, version **v24.22.3**. `npm` is not on this session's PATH; no package manager or Node installation was changed.
- Invoked the existing installed Angular CLI directly with Node: `& $node .\node_modules\@angular\cli\bin\ng.js build` from `D:\EMS\frontend`.
- The first build exposed a missing `</article>` in the new bulk ID-card print template. Added the closing tag and reran the same build. **Result: PASS**, “Application bundle generation complete,” output `D:\EMS\frontend\dist\ems` (2026-11-28 09:16 UTC).
- This confirms the installed Angular CLI/dependencies build under the Node executable available in this Codex session. It does not verify which Node version the user's regular PowerShell or Docker frontend container uses. A Node upgrade alone does not alter EMS source or database state; dependency/runtime compatibility is verified here by the actual successful build.
- Angular unit tests remain unavailable in this checkout: `angular.json` has no test target and no `*.spec.ts`/`*.test.ts` sources were found. `npm` is not on this session's PATH.

### Source additions in this pass

- Added regional attendance summary for Education Officers. It is scoped to the selected reporting period's region, includes approved attendance sessions within the period, validates school/year/section/class/grade ownership in its query, and returns only aggregate per-school and regional counts grouped by attendance status. The UI labels these as attendance-record counts, not distinct student counts or attendance rates, and supports aggregate CSV download. No table or migration was added.
- Added a focused regional attendance feature test for approved-only/date-period aggregation, omission of identifiers, and region/school boundary denial. It was not run because Docker is unavailable and active database identity cannot be checked.
- Added Record Officer-only bulk ID-card printing for the officer's active school. Backend returns only active, unexpired cards for students currently at that school, paginated; an out-of-scope school is denied. Angular prints the current page of already-issued cards. It does not issue or replace cards. Focused backend coverage was added but not run.
- Bulk ID-card generation remains unimplemented pending an explicit issuance/expiration/reissue/audit policy; printing and issuance are separate operations.

### Files changed in this pass

- Backend: `Backend/app/Services/Attendance/RegionalAttendanceReportService.php` (new), `Backend/app/Http/Controllers/Api/RegionalReportingController.php`, `Backend/app/Http/Controllers/Api/Students/StudentRecordsController.php`, `Backend/app/Policies/StudentPolicy.php`, `Backend/routes/api.php`, `Backend/tests/Feature/RegionalAttendanceReportTest.php` (new), `Backend/tests/Feature/Students/StudentRecordsTest.php`.
- Angular: `frontend/src/app/features/reports/regional-reporting.service.ts`, `frontend/src/app/features/reports/regional-reporting.component.ts`, `frontend/src/app/features/students/student-records-api.service.ts`, `frontend/src/app/features/students/student-records.component.ts`, `frontend/src/app/features/students/student-operations.component.scss`, `frontend/src/styles.scss`.
- Documentation: this file, `EMS_REQUIREMENTS_AUDIT.md`, and `EMS_FINAL_COMPLETION_REPORT.md`.
- No migration was added in this pass. No database, container, volume, environment file, encryption key, or credential was changed.

### Checks actually run

- Angular production build through local installed CLI and available Node v24.22.3: **PASS** after fixing the missing HTML closing tag.
- `php -l` on the seven changed backend implementation/test/route files: **PASS**.
- Pint style check on those same seven PHP files: first run flagged formatting in `StudentRecordsController.php`; corrected it manually and reran `php vendor/bin/pint --test --format agent ...`: **PASS**. Direct Pint write was refused as non-writable.
- Laravel focused tests and full feature suite: **NOT RUN**. Docker remains unavailable via the existing named-pipe access restriction. The session did not retry Docker and did not run PHP tests because it cannot independently verify that Laravel targets `ems_test_database`.
- Database identity, migration ledger, regional subject migration status, exam schedule migration status, and runtime API responses: **NOT VERIFIED**.
- Angular test suite: no configured Angular test target or spec files found; therefore **NOT RUN**.

### Requirement audit update and remaining gaps

- `EMS_REQUIREMENTS_AUDIT.md` marks regional attendance analytics and active issued-card printing as implemented but unverified. It includes a separate not-started requirement for bulk card issuance because generating/replacing cards requires policy decisions not established by source.
- Regional attendance here is limited to approved-session record counts; it does not claim student population, attendance rate, enrollment denominator, or school attendance statistics. Those reporting requirements remain open.
- Current major unresolved items remain: official transcript/roster/verification artifacts and issuance rules; bulk ID generation rules; official ranking policy; complete school attendance/enrollment statistics and exports; communication/homeroom authority and external notification provider; pending migration/schema status; and fresh database-backed/full-suite plus six-role browser verification.
- Historical test results recorded earlier remain historical and are not evidence for this source state. The project is not complete or release-ready.

### Safe manual verification (PowerShell)

From `D:\EMS`, first verify Laravel's exact database identity; stop unless output is exactly `ems_test_database`:

```powershell
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan tinker --execute 'dump(DB::selectOne("select current_database() as database_name")->database_name);'
```

Only after the identity check succeeds, run the focused tests and full suite. Build the frontend in the existing container:

```powershell
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact tests/Feature/RegionalAttendanceReportTest.php tests/Feature/Students/StudentRecordsTest.php
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact
docker compose exec frontend npm run build
```

No migration is required for these additions. Do not treat these commands as evidence until actually run and reported.

## Continuation update — authorized student roster export (2026-11-28)

- Added `GET /api/schools/{school}/students/roster/export` for Records Officers and Directors with `students.view` and `reports.view_school`, and active membership in the requested school. School access is checked before academic-year filters. The export is restricted to an active current academic year at that school; optional section IDs are checked against that same school/year.
- Export rows contain registration number, student names, grade, class, section, and academic year only. Inactive students/enrollments and cross-school or inconsistent relationships are excluded. Birth dates and unrelated sensitive fields are not exported. User-controlled CSV values are prefixed safely to prevent spreadsheet formula execution.
- Added a download action to the existing student roster UI; it is disabled unless the selected year is the school's active current year. Added focused tests for authorized export and cross-school denial, but they were not run.
- Changed files: `Backend/app/Policies/StudentPolicy.php`, `Backend/app/Http/Controllers/Api/Students/StudentController.php`, `Backend/routes/api.php`, `Backend/tests/Feature/Students/StudentOperationsTest.php`, `frontend/src/app/features/students/student-api.service.ts`, `frontend/src/app/features/students/student-operations.component.ts`, `EMS_REQUIREMENTS_AUDIT.md`.
- No migrations or database/configuration changes.
- Verification after this source change: PHP syntax and Pint passed for the changed backend files; `php artisan route:list --path=students/roster` resolved the export route; Angular production build passed to a fresh temporary output directory. Feature tests remain blocked because neither Docker nor a local PostgreSQL server is available to confirm `ems_test_database`.
- The requirements matrix now records 154 items: 21 with historical pass evidence, 114 implemented but currently unverified, 18 partial, and 1 not started. This count is source-evidence only; the 21 historical passes were not rerun.

## Continuation update — school attendance and enrollment reports (2026-11-28)

This advances the open reporting work while preserving the existing modules. The authoritative current done/left matrix is updated in `EMS_REQUIREMENTS_AUDIT.md`.

### Completed in source

- Added `GET /api/attendance/reports/school-summary` and `/export`. Both authorize through the existing `AssessmentPolicy::viewReports`, which requires `reports.view_school` for active Record Officer/Director school membership and applies Education Officer scope rules.
- The report counts approved attendance sessions and status records over a required date range, grouped by grade/class/section and session type. The query cross-checks school, year, class, section, and enrollment keys to avoid counting inconsistent cross-school data. The CSV is aggregate and contains no student names or identifiers.
- Added a separately labeled current enrollment snapshot: distinct active students with active enrollment in an active current academic year at the selected school, grouped by grade/class/section and constrained through school/year/class/section ownership joins. It is not presented as the attendance denominator or as a historical as-of population.
- Added a school report panel to the attendance workspace for Directors and Record Officers, with school/date filters, validation, loading/error/empty states and aggregate CSV download.
- Added four feature tests covering aggregate counts, cross-school 404, teacher 403, and CSV exclusion of student names/registration numbers. They are not executed yet.

### Files changed

- Backend: `Backend/app/Services/Attendance/SchoolAttendanceReportService.php` (new), `Backend/app/Http/Controllers/Api/Attendance/SchoolAttendanceReportController.php` (new), `Backend/routes/api.php`, `Backend/tests/Feature/Attendance/SchoolAttendanceReportTest.php` (new).
- Frontend: `frontend/src/app/features/attendance/attendance-workspace.component.ts`.
- Requirements/status: `EMS_REQUIREMENTS_AUDIT.md`.
- No schema or migration changes were needed; no database or environment files were touched.

### Verification actually run

- PHP syntax (`php -l`) for the new service/controller/test and changed routes: **PASS**.
- Pint `--test --format agent` for those PHP files: **PASS**.
- `php artisan route:list --path=attendance/reports --except-vendor`: **PASS**, both summary and export routes resolve.
- `composer validate --no-check-publish`: **PASS**, `composer.json` valid.
- `composer check-platform-reqs`: **PASS** on local PHP 8.5.3.
- Angular production build using local installed Angular CLI through Node v24.22.3 with a unique temporary output path: **PASS**, application bundle generation complete (2026-11-28 09:50 UTC). The normal `frontend/dist` output path separately reported EPERM while unlinking an existing `3rdpartylicenses.txt`; using a fresh temp directory avoids that existing artifact lock.
- Database availability: local `psql.exe` v18 is installed, but localhost port 5432 did not respond; querying Windows service status was denied by the host. Docker was not retried. No direct DB connection or test was made.
- Targeted tests and full feature suite: **NOT RUN** because this session could not verify a connection to exactly `ems_test_database`. Historical test counts are not current verification.
- `git diff --check` could not run because Git reports this checkout is not a work tree in the current execution context.

### Current completion and remaining work

- `EMS_REQUIREMENTS_AUDIT.md` now records 154 atomic requirements: 21 with historical requirement-specific pass evidence, 114 implemented but not currently verified, 18 partial, and 1 not started. The 21 passing-evidence items are historical, not claims for this current source.
- School-level attendance summaries and current enrollment snapshot/export moved from partial to implemented-but-unverified. Broader student demographics/statistics and attendance rates with a defensible as-of enrollment denominator remain partial.
- Student roster CSV generation is now implemented for authorized Record Officers and Directors at an active school/current year; source has focused tests but no runtime verification.
- Still unresolved by policy: official ranking cohort/ties/missing results; official transcript/roster/verification formats and signing; bulk ID issuance/reissue/expiry/audit; teacher announcements and homeroom scope; SMS/email provider/consent/retries; source-school transfer initiation authority; regional missing/unpublished-result denominator.
- Still needs runtime verification: `ems_test_database` identity and migration ledger, pending `exam_schedules` status, all changed feature tests, full backend feature suite, current integration flows and role walkthroughs. No migration should be applied until its target and effect are reviewed.

### Safe PowerShell verification after database access is available

From `D:\EMS`, first run the database identity check already documented above and stop unless it prints exactly `ems_test_database`. Then run:

```powershell
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact tests/Feature/Attendance/SchoolAttendanceReportTest.php tests/Feature/RegionalAttendanceReportTest.php tests/Feature/Students/StudentRecordsTest.php tests/Feature/Students/StudentOperationsTest.php
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact
docker compose exec frontend npm run build
```

## Continuation update — fixing reported regional attendance and exam-schedule checks (2026-11-28)

### Confirmed findings from the supplied Windows PowerShell output

- The Laravel identity query returned exactly `ems_test_database`; this is user-run output, not a command run by this Codex session.
- `2026_11_28_000000_create_exam_schedules_table` is still Pending in that database. The exam workflow test then failed because PostgreSQL reported that `exam_schedules` does not exist. This requires that additive migration to be applied to the verified test database before that workflow can pass; no migration was applied here.
- The regional attendance service selected `sessions.school_id` but grouped by unqualified `school_id` after joining other tables with a `school_id` column. PostgreSQL raised `SQLSTATE[42702] Ambiguous column`; this caused the 500 response.
- A separate exam workflow test created an additional academic year for the same school using the factory's default current-year name. The existing unique key `(school_id, name)` correctly rejected that duplicate. This is a fixture defect, not a data/schema defect.
- User-run checks before this fix: targeted report set had 15 passed and 1 failed (95 assertions); full suite had 77 passed and 3 failed (654 assertions). The three full-suite failures were the regional attendance ambiguous-column exception, the exam workflow's pending-table exception, and the exam test's duplicate academic-year fixture. The Angular production build succeeded in the supplied output.

### Changes made in source

- `Backend/app/Services/Attendance/RegionalAttendanceReportService.php`: qualified the grouping key as `sessions.school_id`, matching the selected column and removing ambiguity without changing scope or aggregate semantics. The existing regional report feature test exercises this query and checks region isolation and aggregate counts.
- `Backend/tests/Feature/Timetables/ExamScheduleWorkflowTest.php`: made the deliberately different academic year use the next calendar year and matching start/end dates, so the test satisfies the existing per-school unique constraint while still testing class/year mismatch.
- No migration, database, container, volume, environment file, credential, or application key was changed.

### Verification after source edits

- `php -l` for both changed PHP files: **PASS**.
- Pint `--test --format agent` for both changed PHP files: **PASS**.
- Regional attendance and exam feature tests: **NOT RERUN** in this session. Prior environment constraints prohibit retrying Docker here; moreover the user-run migration ledger shows the exam schedule migration remains Pending, so the exam API test cannot pass until that migration is separately reviewed and applied to `ems_test_database`.
- Full feature suite: **NOT RERUN** after edits.
- Angular production build: no frontend source changed; the supplied pre-edit build succeeded. No new build was run.

### Remaining verification action

After reviewing and applying only `2026_11_28_000000_create_exam_schedules_table` to the already-confirmed isolated `ems_test_database` (it creates `exam_schedules` with foreign keys and indexes), rerun the focused regional attendance and exam schedule tests, then the full backend feature suite. Recheck the database identity immediately before any migration or test command. Do not reset the database or volumes.

## User-reported verification update — exam schedule migration and full suite (2026-11-28)

The user supplied Windows PowerShell output confirming the exact Laravel database identity as `ems_test_database`, then applied the single pending additive migration `2026_11_28_000000_create_exam_schedules_table` to that database. Artisan reported the migration `DONE`. The migration creates the `exam_schedules` table; the main `ems_database`, project files, Docker volumes, and application key were not reported changed.

User-run verification after the migration and source fixes:

- Focused regional attendance and exam schedule tests: **4 passed, 28 assertions**.
- Full backend feature suite against `ems_test_database`: **80 passed, 676 assertions**.
- Angular production build: the last user-reported build succeeded before the latest backend-only verification; the subsequent bulk-ID frontend change has now also built successfully in this session, as recorded below.

These are user-run results supplied in chat. I did not rerun Docker, the tests, or the frontend build in this session. They supersede the immediately preceding addendum that said the exam migration was pending and the tests had not been rerun. PHP syntax and Pint were run here on the two PHP source/test files changed in the prior pass and both passed.

### Remaining work from the acceptance audit

The passing suite and build establish a strong verified checkpoint, not completion of every business requirement. The audit still lists open items requiring explicit business decisions (ranking cohort/ties/missing marks, official transcript and document formats/signing, bulk ID issuance/replacement/expiry, teacher announcement/homeroom authority, external notification provider/consent/retries, source-school transfer initiation rules, and regional missing-result denominators). These cannot be completed safely by choosing policy on the user's behalf. Broader school statistical reports and longitudinal parent progress also need a precise metric definition and focused acceptance criteria before implementation. Current browser walkthroughs and production database/service verification remain outstanding; this update does not establish production readiness.

## Continuation — bulk ID issuance workflow (2026-11-28)

Completed the only item previously classified as not started, using the existing individual card issuance rules and current Record Officer authorization rather than introducing new replacement policy.

- Added an authorized bulk endpoint for explicitly selected 1–100 students in one school. It returns 404 for mixed/foreign-school selections before writing; card creation is transactional and student rows are locked in stable ID order. The actor must have the existing ID-card permission and active school membership. New cards preserve issuer, issue date and optional expiry; prior active cards are revoked and retained as historical records, matching single-student replacement behavior.
- Added a Record Officer screen to select students from the current search results, set issuance dates, confirm the impact of replacements, and receive loading, validation, success and error states. No new tables or migrations were required.
- Added focused tests covering successful batch issuance and replacement, cross-school all-or-nothing behavior, Director denial, and invalid expiry/no write.
- Files changed: backend controller/policy/routes/StudentRecords feature test; frontend student-records API service/component and shared student-operation SCSS; this document and `EMS_REQUIREMENTS_AUDIT.md`.

### Verification in this continuation

- PHP `-l` on changed controller, policy, routes and feature test: **PASS**.
- Pint formatter on the same files: **PASS**.
- Angular production build using Node v24.22.3 and existing installed Angular CLI: **PASS**, application bundle generation complete (2026-11-28 11:41 UTC); output went to a new temporary folder.
- `php artisan route:list --path=id-cards/bulk --except-vendor`: **PASS**, GET list and POST issuance endpoints registered.
- New backend feature tests: **NOT RUN**. The session did not access Docker; the prior 80-test/676-assertion run predates this change. Run `StudentRecordsTest.php` and then the full suite against `ems_test_database` after verifying database identity.
- No migrations, database writes, environment changes, encryption-key changes, or volume operations were performed.

Bulk issuance is now implemented but not runtime-verified. Remaining business decisions and incomplete workflows are listed in `EMS_REQUIREMENTS_AUDIT.md`; this project should not be called complete until those are resolved and the new backend tests plus role walkthroughs pass.

## Owner-decision implementation continuation (2026-11-29)

### Owner responses reconciled

The owner response is recorded in `EMS_REQUIREMENTS_DECISIONS.md`; the original question history remains intact. D1, D2, D3, D5, D6, D7, D10, and D11 are recorded as approved requirements or approved interim handling. D4, D8, and D9 have approved safe interim behavior, with official ranking rules, regional denominator/coverage thresholds, and exact-period-end transfer attribution still open. No unapproved role, transfer, notification, or document authority was added.

### Confirmed defects and source changes

- `Backend/app/Services/Assessments/StudentRankingService.php`: students are now excluded from the provisional score list if they lack marks for any assessment in the selected section set with a submitted, approved, or published batch. Draft/rejected assessments do not define the current result set. Published marks remain the only score inputs. Numeric rank and tie-policy output were removed; the endpoint retains a provisional score-ordered list and explains the existing total-marks/total-maximum score formula.
- `frontend/src/app/features/assessments/ranking-workspace.component.ts` and `ranking-api.service.ts`: removed rank/tie presentation; the preview explains incomplete-result exclusion, the provisional score method, and the unresolved institutional policy.
- `Backend/app/Http/Controllers/Api/RegionalReportingController.php`: period-end enrollment now excludes and counts students when an approved transfer is effective exactly on period end, has no effective date, or a transferred enrollment has no corresponding approved transfer record. Exact-end transfer records in the scoped region are flagged even if their school-year records do not cover that date. The report labels this as unresolved instead of assigning the student to either school. Regional subject summaries now report represented school counts and a coverage explanation; the aggregate CSV labels represented counts and remains identifier-free.
- `Backend/app/Http/Controllers/Api/RegionalReportingController.php` and `RegionalSubjectController.php`: archived reporting periods can no longer be edited. A term mapped to an archived period cannot be moved or unmapped; subject mappings for schools with archived regional reports cannot be changed; catalog values used by archived reporting schools cannot be changed. This broader school-level lock also keeps the archived report's unmapped-subject list stable. The Angular regional reporting screen marks archived period/term mappings read-only. No recalculation mechanism was introduced.
- `frontend/src/app/features/reports/regional-reporting.service.ts` and `regional-reporting.component.ts`: added the coverage/count fields and displays for represented schools, the separate enrollment snapshot, and unresolved transfer exclusions.
- Focused regression tests were added/updated in `Backend/tests/Feature/Assessments/StudentRankingTest.php`, `Backend/tests/Feature/Assessments/AssessmentResultsWorkflowTest.php`, `Backend/tests/Feature/RegionalReportingTest.php`, and `Backend/tests/Feature/Communication/CommunicationWorkflowTest.php`. They cover incomplete marks, absence of formal tie ranks, parent linked-child/published-only results, period-end and undated transfers, regional coverage counts, archived report immutability, and the continued teacher announcement prohibition.
- No migration or database table change was made. Historical result rows continue to be attributed by their enrollment and assessment school/year/term keys. Existing promotion and transfer permissions were inspected and preserved; no source-school initiation bypass was introduced.

### Verification performed in this continuation

- PHP syntax checks on all seven changed backend source/test files: **PASS**.
- Pint formatting on those same files: **PASS**.
- Local Laravel database identity check: **BLOCKED**. The app's configured PostgreSQL host `postgres` does not resolve from the Windows execution environment. The Tinker identity command could not complete; a read-only `db:show --database=pgsql` attempt confirmed the host-resolution error but could not establish the connected database name. No database-backed test was run, and tests were not attempted against an unverified target. Docker was not retried.
- Angular `npm run build`: compilation and bundle generation succeeded, but the default output cleanup failed with Windows `EPERM` trying to unlink the existing `frontend/dist/ems/3rdpartylicenses.txt`. A second build directed to `C:\Users\dawit\Documents\Codex\ems-build-verify` completed with exit code 0 and “Application bundle generation complete.” The normal project `dist` output was not cleaned or claimed as successfully rebuilt.
- No migrations, database writes, environment/key edits, container operations, or volume operations were performed.

### Still outstanding

- Run the focused ranking, assessment-results, regional-reporting, communication, and Student Records tests, then the complete feature suite, only after a safe local/approved execution path confirms the active database is exactly `ems_test_database`. The existing `postgres` hostname is Docker-network-only from this Windows session. User-reported historical results (80 tests / 676 assertions and prior Angular build) predate this continuation and do not verify these changes.
- Official ranking cohort, score weighting, absence/exemption, tie, correction, and publication rules remain open. Current output is deliberately an unofficial staff preview without formal rank numbers.
- Regional average denominator/coverage thresholds remain open. Current response provides represented counts and explicit exclusions, not an “all enrolled” claim or a coverage rate.
- Transfers exactly on the reporting-period end are now safely excluded and flagged, but final source/destination ownership at that boundary still requires policy.
- Archived report inputs are now guarded against forward mapping edits. No immutable report snapshot/recalculation workflow exists, and the school-subject/catalog lock is intentionally broad once a school has a term mapped to an archived period. Historical outputs affected by mapping changes made before this guard cannot be restored from current mappings alone; review the existing audit snapshots before any future recalculation.
- Official transcript/roster certification, teacher announcement authority, external notification providers, deployment recovery procedure for an inaccessible existing System Admin, production database/service verification, and six-role browser walkthroughs remain open or unverified. No module is declared finished solely from these source checks.

## Test-output correction and handover refresh (2026-11-29)

### User-run database verification and test results

The user supplied a PowerShell output showing `current_database()` returned exactly `ems_test_database` before running tests. This is user-run evidence; Codex did not rerun Docker or the database tests.

- Focused regression command (ranking, assessment results, regional reports, communication, Student Records): **27 passed, 3 failed, 337 assertions**.
- Full backend feature suite: **86 passed, 3 failed, 727 assertions** (89 tests).
- The same three failing tests appeared in both runs. Therefore, the latest full suite is **not passing**. The older 80/676 result is historical and superseded by this newer pre-fix result.

### Confirmed failure causes and test corrections

1. Regional CSV test expected the old header. The endpoint now outputs the represented-student and represented-school columns. Updated the test expectation to the actual six-column export contract; identifier exclusion checks are preserved.
2. Archived-report test supplied 80 marks against a maximum of 20 and expected 80%. The endpoint correctly returned 400%; the fixture was invalid. Changed its mark to 16/20 to test the intended 80% archival immutability behavior.
3. Teacher announcement test called `User::givePermissionTo()`, which does not exist in this application's custom Role/Permission model. Changed the test to assign the permission using the teacher role's `permissions()` relationship and assert `hasPermissionTo()` before verifying that role gating still denies publishing.

No application behavior was weakened. The three changes are in tests only; no schema, migration, database, environment, key, container, or volume was changed.

### Verification after these test fixes

- PHP syntax checks for the two changed test files: **PASS**.
- Pint formatting for both changed test files: **PASS**.
- Backend tests after corrections: **NOT RERUN**. Do not claim the fixes or full suite pass until the focused command and full feature suite succeed against `ems_test_database`.
- Frontend source was not changed in this correction pass. The preceding Angular build succeeded with output directed to `C:\Users\dawit\Documents\Codex\ems-build-verify`; the default project-output build had failed only during Windows cleanup with `EPERM` on the existing `dist/ems/3rdpartylicenses.txt`.

### Files changed and handover pointer

- `Backend/tests/Feature/RegionalReportingTest.php`: current CSV header expectation and valid archived-report marks.
- `Backend/tests/Feature/Communication/CommunicationWorkflowTest.php`: permission assignment changed to this app's role/permission relationship.
- `EMS_REQUIREMENTS_AUDIT.md`: added the current detailed done/partial/not-started matrix, exact user-run verification, failure causes, current owner decisions, remaining policy gaps, and next commands. The older audit matrix/history is retained and explicitly marked historical where superseded.
- Run commands and accepted rules remain documented in `EMS_REQUIREMENTS_DECISIONS.md`; the master status and audit do not authorize a production database operation.

Next step: from Windows PowerShell at `D:\EMS`, confirm the identity is still exactly `ems_test_database`, rerun the focused command and full suite shown in `EMS_REQUIREMENTS_AUDIT.md`, then update this file with those actual results. The project remains incomplete until that rerun passes and the listed policy/production-readiness gaps are resolved or explicitly accepted.

## Frontend landing page and role navigation refresh (2026-11-29)

### Completed

- Added a public EMS landing page at `/home` with a clear hero, system capabilities, user groups, responsive layouts, and prominent sign-in calls to `/login`. The root URL now opens the landing page; the authenticated `/workspace` route remains intact. Sign-in links back to the public home page.
- Reworked the authenticated workspace into a branded dashboard with a role-filtered menu, account controls, live role dashboard metrics, recent authorized announcements, and a separate System Admin account-management notice.
- Moved the role-filtered menu into the root app shell so it remains visible while navigating between authorized workspaces; the selected route receives a persistent active highlight. On small screens the menu remains sticky and horizontally scrollable instead of disappearing after navigation.
- Menu routes match the existing role route guards for Teacher, Record Officer, Director, Student, Parent, Education Officer, and System Admin. System Admin is shown account/access administration and profile only; no academic navigation was added.
- Refreshed shared operational page cards, form controls, buttons, tables, focus states, background, and sign-in styling without changing API calls or feature behavior.
- Raised Angular's per-component style budget from 4/8 KB to 12/16 KB to accommodate the responsive landing/workspace styles. This changes only build-size thresholds; TypeScript strictness and route authorization are unchanged.

### Files changed in this increment

- `frontend/src/app/app.routes.ts`
- `frontend/src/app/features/home/landing-page.component.ts`
- `frontend/src/app/features/home/landing-page.component.scss`
- `frontend/src/app/features/workspace/workspace-page.component.ts`
- `frontend/src/app/features/workspace/workspace-page.component.scss`
- `frontend/src/app/features/auth/login-page.component.ts`
- `frontend/src/app/features/auth/login-page.component.scss`
- `frontend/src/app/features/students/student-operations.component.scss`
- `frontend/src/styles.scss`
- `frontend/angular.json`

No backend code, migration, database, credentials, or environment files were changed.

### Verification

- `npm run build -- --output-path .angular/ui-redesign-build` in `D:\EMS\frontend`: **PASS**, application bundle generation completed on the first rerun after correcting the `DecimalPipe` import and adjusting the component-style budget.
- Persistent navigation follow-up: role menu is now owned by `app-root`, so it remains in view across module navigation; active links are highlighted. It is hidden during public auth screens and required first-login password change. The final build against this exact source, `npm run build -- --output-path 'C:\Users\dawit\Documents\Codex\ems-ui-redesign-final-v2-20261129'` from `D:\EMS\frontend`, completed with exit code 0 on 2026-11-29. Earlier attempts to write outputs beneath `frontend\.angular` compiled but then hit Windows `EPERM` during final filesystem operations; the successful build wrote to the existing Codex output area and left `frontend\dist` untouched.
- A prior build attempt exposed the incorrect `NumberPipe` import and then the original 8 KB component-style error budget. Both were corrected; the successful rerun produced no build errors or style-budget warnings.
- Backend tests were not run because this was a frontend-only UI change. No browser-based manual walkthrough was performed.

### Remaining UI verification

- Manually inspect responsive layout and every role's filtered menu in a browser using authorized test accounts. Confirm actual links remain usable and server-side guards deny direct URL access for unauthorized roles.
- Current backend test rerun after the previously recorded three test-only corrections remains outstanding; see the verification limitations above. This UI change does not resolve or assert those backend failures.
## Requirements decision register

Created [EMS_REQUIREMENTS_DECISIONS.md](D:/EMS/EMS_REQUIREMENTS_DECISIONS.md) to collect unresolved policy choices, proposed defaults (not approved), settled design decisions, and operational acceptance checks. No business rule or application behavior was changed by creating the register.

## Account audit display correction (2026-11-29)

- Replaced the account audit's raw JSON disclosure with human-readable, read-only change summaries for account creation, role changes, school/region scope changes, and activation status changes.
- Audit entries now identify the affected person by display name when available, retain the email as a fallback, show the acting administrator, and resolve school/region names from account options where available.
- Renamed the disclosure to “View recorded changes” and added explicit copy that audit history is read-only and cannot be edited. The admin UI exposes no audit mutation action. Source route inspection confirmed `/admin/accounts/audit` is GET-only; the available POST/PUT endpoints create accounts or update access/status, not audit entries.
- Changed: `frontend/src/app/features/admin/account-management.component.ts`, `frontend/src/app/features/students/student-operations.component.scss`.
- Verification: `npm run build -- --output-path 'C:\Users\dawit\Documents\Codex\ems-admin-audit-final-v2-20261129'` from `D:\EMS\frontend` **PASS**, exit code 0. No backend tests were run because no backend behavior changed. No database, migration, or environment file was changed.
- No explicit second issue followed the user's phrase “another thing”; it remains unspecified.

## Internship project report (2026-11-30)

- Created `EMS_INTERNSHIP_REPORT.md`, a detailed plain-English internship report covering the project purpose/scope, all seven roles and boundaries, inter-role workflows, conceptual data relationships, Angular/Laravel/PostgreSQL architecture, declared technologies/tools, Sanctum session-cookie and CSRF login flow, security principles, suggested demonstration, glossary, and known limitations.
- The report distinguishes source implementation from production verification. It records the latest documented backend checkpoint (86 passed, 3 failed before test-only corrections were rerun) and the most recent documented frontend build pass without presenting the backend suite as green.
- Source inspected includes README, role guide, decision register, progress/audit docs, API routes, frontend auth service/interceptor/routes, Laravel bootstrap/auth middleware/controllers/models, access-control seeder, migrations list, Composer and npm manifests, and Compose configuration.
- Documentation-only change. No database access, migrations, tests, or application builds were performed for this report.

## Staff-facing role guide (2026-11-29)

- Created `EMS_ROLE_GUIDE.md` in plain English. It explains who each of the seven roles is, why the role exists, common EMS tasks, key access limits, how work passes between roles, and everyday terms such as promotion, transfer, published result, scope, audit event, and regional mapping.
- The guide reflects current role permissions, route access, and approved decisions; it explicitly warns that navigation is not an authorization boundary and that not every workflow is production-verified.
- Source documents checked: `Backend/database/seeders/EmsAccessControlSeeder.php`, `frontend/src/app/app.routes.ts`, `EMS_REQUIREMENTS_DECISIONS.md`, `EMS_REQUIREMENTS_AUDIT.md`, and this progress file.
- Documentation-only change; no application code, database, migration, or configuration changed. No build or tests were needed or run for the new Markdown file.

## Record Officer school scope, teacher accounts, and initial password delivery — 2026-12-01

- Enforced exactly one active school membership for Record Officers in API middleware. The server uses the assignment for school-scoped operations, rejects another requested `school_id`, and rejects Record Officer school filtering on student lists. Student registration derives school server-side and rejects client role/scope assignments.
- Historical role-policy implementation at the 2026-12-01 checkpoint (superseded by the user's 2026-12-02 decision): System Admin teacher creation was disabled, while Record Officer teacher creation was added. Current approved policy allows System Admins to create/manage teachers as staff and also allows Record Officers to manage teachers within their assigned school.
- Generated first-login passwords are emailed to the new account holder. Responses and staff account listings do not return passwords, and generated values are not stored in `temporary_password`. Delivery refuses log/array mailers outside tests. Account audit and forced first-login password change behavior remain.
- Removed temporary-password display/copy from the admin UI, added Record Officer teacher creation, and replaced ordinary Record Officer school selectors with a fixed assigned-school label across school-facing workspaces.
- No migration or environment/key change was made. `EmsAccessControlSeeder` now adds `teachers.create` for Record Officers but was not applied to a database in this pass. No schema tables are affected.
- **Boundary exception:** Existing transfer-specific endpoints still reveal destination-school names and academic structure to Record Officers so they can file the established transfer request for Director review. Destination student/teacher records remain unavailable. If the rule means no view of any other-school metadata, transfer flow needs separate requirements and design.

### Changed files

- Backend: account, auth, student, mobility, academic-structure controllers; new teacher-account controller; new role-scope middleware; initial-password service/Mailable/email view; bootstrap route aliases; API routes; access-control seeder.
- Tests: account workflow, student operations, and student mobility feature tests.
- Frontend: admin account-management component/service; student API service and operations/mobility/records screens; attendance, assessment/ranking, communication, timetable, and exam-schedule screens.
- `EMS_REQUIREMENTS_AUDIT.md` includes the detailed acceptance audit and transfer-boundary note.

### Verification and outstanding

- PHP syntax checks (`php -l`) for 15 changed PHP files: **PASS**.
- Angular production build from `D:\EMS\frontend`, `npm run build -- --output-path 'C:\Users\dawit\Documents\Codex\ems-account-scope-build'`: **PASS**, application bundle generation complete, exit code 0.
- Backend feature tests: **NOT RUN**. Test database identity could not be confirmed in this local execution environment; Docker was not retried. Direct Pint formatting could not write source files in this sandbox. Pint ran against temporary copies of all 15 changed PHP files; after applying its indicated formatting changes, the final comparison found no formatting differences. No test pass is claimed.
- Before live use: configure a real email delivery transport; apply `EmsAccessControlSeeder` only after confirming the intended database; run `AuthAccountWorkflowTest.php`, `StudentOperationsTest.php`, `StudentMobilityTest.php`, then the full feature suite against `ems_test_database`. No migration is needed for this increment.

## Record Officer school label and missing application tables — 2026-12-01

- Updated school labels to render as static assigned-school text whenever an account has a single active school, as well as for Record Officers. Added the assigned school name to the Record Officer dashboard welcome area and identified it in the student-records dashboard metric.
- Traced the UI SQL errors to existing additive migrations missing from the application's `ems_database`: `2026_11_25_000001_create_student_mobility_requests_table.php` creates `student_mobility_requests`; `2026_11_25_000005_create_student_records_tables.php` creates `student_documents` and `student_id_cards`. These migrations already exist. The exception text confirms the two queried tables are absent in the connected database; migration-ledger status was not inspected in this environment. No migration was run and no database was changed.
- The migration is the actual fix for the missing relations. Do not mask the missing schema with placeholder counts. Run migration status against the intended application database, then apply only the pending additive migrations after confirming the database identity. The mobility migration precedes the student-records migration by timestamp.
- Angular production build from `D:\EMS\frontend`, `npm run build -- --output-path 'C:\Users\dawit\Documents\Codex\ems-recordofficer-labels-build-final'`: **PASS**, application bundle generation complete, exit code 0 after the final template and initialization changes. Backend tests were not run; no database connection or migration command was attempted. Docker was not retried.

### User-reported database resolution — 2026-12-01

- The user updated PostgreSQL role `ems` to match Compose's existing credential. No environment files, volumes, or data were changed.
- User-run checks confirmed Laravel connects to `ems_database` as `ems`; the `student_mobility_requests` migration ran in batch 7 and `student_records_tables` ran in batch 8. A read-only schema check confirmed `student_mobility_requests`, `student_documents`, and `student_id_cards` exist.
- The user reports two separate regional reporting migrations remain pending. Their exact names/status details were not included in this update. No recommendation or application of those unrelated migrations is recorded here.
- These are user-reported results, not verified by this Codex session. A fresh `docker version` attempt here still returns `permission denied` for `npipe:////./pipe/dockerDesktopLinuxEngine`; therefore this session did not inspect the database or rerun backend tests. No data reset or additional migration was performed by this session.

## Pending regional migration review — 2026-12-01

- Static source review identifies the two user-reported Pending migrations as `2026_11_27_000000_create_regional_reporting_tables.php` followed by `2026_11_27_010000_create_regional_subject_catalog_tables.php`. The prerequisite order is required because the subject mapping migration references the `(id, region_id)` unique key on `schools` introduced by the reporting migration.
- The first migration adds composite unique keys to existing `academic_years(id, school_id)`, `terms(id, academic_year_id)`, and `schools(id, region_id)`, and creates `regional_reporting_periods`, `school_term_reporting_periods`, and `regional_reporting_audit_events`. The second adds `subjects(id, school_id)` uniqueness and creates `regional_subjects` and `school_subject_regional_subjects`; it also defines the reviewed regional catalog-region lookup index. Existing subject rows are not updated or mapped by either migration.
- From source, the new composite unique keys start with existing primary-key `id` columns, so duplicate pairs cannot arise while those columns remain primary keys. This is static reasoning only; the application's live schema, constraints, and migration ledger were not inspected by this session.
- Rollback drops the new regional tables and their contents and removes the added composite unique keys. Do not roll back after regional data has been entered without an explicit data-retention plan.
- Both migrations are still Pending according to the user's report for `ems_database`. This session did not apply or independently verify them: Docker access remains denied at the Windows named pipe. No test or database write was run.

## User-reported regional migration application — 2026-12-01

- The user ran `2026_11_27_000000_create_regional_reporting_tables.php` and `2026_11_27_010000_create_regional_subject_catalog_tables.php` against `ems_database`; both Artisan commands returned `DONE`.
- This supersedes the earlier user-reported Pending status for those two regional migrations. They were applied to the application database, not `ems_test_database`.
- This Codex session did not execute or independently verify either migration because Docker's Windows named pipe remains inaccessible here. No tests were run after the reported migration application, and no further migration or database command was run by this session.

## User-reported regional and full-suite verification — 2026-12-01

- On `ems_test_database`, the user reports `RegionalReportingTest.php` plus `AssessmentReportsTest.php`: **14 passed, 204 assertions**, 7.84 seconds.
- On `ems_test_database`, the user reports the full backend feature suite: **94 passed, 789 assertions**, 32.75 seconds.
- Commands used were `php artisan test --compact tests/Feature/RegionalReportingTest.php tests/Feature/Assessments/AssessmentReportsTest.php` and `php artisan test --compact`, each run in the existing backend container with `DB_CONNECTION=pgsql`, `DB_DATABASE=ems_test_database`, and empty `DB_URL` overrides.
- These are user-run results and are not independently rerun in this Codex session. They verify the isolated test database; they do not verify the application database migrations reported above. No frontend source changed since the last recorded Angular production build pass.

## Login HTTP 500 investigation — 2026-12-01

- A read-only GET to `http://localhost:8000/api/status` from this session returned HTTP 500. The response confirmed the live backend web process is failing PostgreSQL authentication for user `ems` against `ems_database`; this is below the login controller and explains the reported `/api/auth/login` 500.
- Earlier user-reported fresh Artisan commands and migrations succeeded after the PostgreSQL role password update, while this long-running HTTP server still fails. This is consistent with the backend service retaining stale database connection/configuration state. Restarting only the existing backend service is the safest first step; it does not recreate the container or volume and does not change credentials or data.
- No source, environment, or database changes were made in this investigation. Docker restart is not available from this Codex execution session because access to `npipe:////./pipe/dockerDesktopLinuxEngine` is denied. After restart, verify `/api/status` returns HTTP 200 and `database_name` is `ems_database`, then retry sign-in. If it still fails, inspect the running backend's effective credential source without printing secrets.
- The browser/Codex message `Can't add file system: <illegal path>` is separate from the HTTP database-authentication failure and was not traced to EMS source code.

### User-reported backend restart did not resolve it — 2026-12-01

- The user restarted `backend` and then requested `GET /api/status`; it still returned HTTP 500 with PostgreSQL rejecting the `ems` password for `ems_database`.
- Compose `restart` keeps the existing container's environment. If `ems-backend-1` was created with a credential different from the current resolved Compose `DB_PASSWORD`, restart alone cannot update it. This is the leading explanation, not yet confirmed by a redacted comparison of running-container and resolved-Compose values.
- The targeted next step is to recreate only the stateless backend service with `docker compose up -d --no-deps --force-recreate backend`, then verify `/api/status`. The `--no-deps` flag leaves PostgreSQL untouched; the backend's named vendor volume and source bind mount remain. This Codex session did not execute that command because its Docker named-pipe access is denied.

## Separate student and parent registration workflows — 2026-12-02

- Separated the Record Officer student form from parent-account creation. Student registration now submits student/enrollment details only; parent fields and relationship payloads are prohibited by the API. Record Officer school scope is derived from the authenticated user's active assignment, not a browser-supplied school ID.
- Added a dedicated Record Officer parent-registration route and page. Its student options endpoint returns only active students at the officer's assigned school; parent registration accepts an existing student route ID and rejects inactive/cross-school students. The page handles loading, empty, request-error/retry, invalid selection, success, and duplicate-email states without displaying credentials.
- Parent creation assigns the parent role on the server, links the account to the selected existing student through the existing `parent_student` relation, records the account audit event, and uses the existing first-login password delivery. Parents remain limited to linked children; tests verify the first-login lock and linked-child-only access.
- The existing `parents` and `parent_student` schema supports this workflow. No migration, environment/key edit, or application database change was made.

### Changed files for this workflow

- Backend: `Backend/app/Http/Controllers/Api/Students/StudentController.php`, `Backend/app/Http/Middleware/EnforceRoleDataScope.php`, `Backend/routes/api.php`, and `Backend/tests/Feature/Students/StudentOperationsTest.php`.
- Frontend: `frontend/src/app/features/students/student-api.service.ts`, `student-operations.component.ts`, the new `student-parent-registration.component.ts` and `.scss`, the new `student-registration-workflows.spec.ts`, `frontend/src/app/app.routes.ts`, `frontend/src/app/app.ts`, `frontend/angular.json`, `frontend/package.json`, and `frontend/package-lock.json`.

### Verification

- Backend `StudentOperationsTest.php` against the existing test database: **15 tests, 109 assertions passed**.
- Angular workflow tests via `npm --prefix frontend test -- --watch=false`: **5 tests passed**.
- Angular production build via `npm --prefix frontend run build`: **passed**.
- Targeted Pint formatting for the changed backend controller, middleware, routes, and feature test: **passed**. `pint --dirty` could not run because the backend container does not contain Git metadata; targeted Pint was run instead.
- `git diff --check`: **passed**.

### Remaining verification limits

- Tests fake initial-password email delivery; this change does not independently verify live SMTP delivery.
- No migration or database data change was needed or made. A live browser flow was not run; the new Angular component states are covered by unit tests and the production build.

## Scoped account management and confirmed deletion — 2026-12-02

- Added Record Officer list/edit/delete controls for students, teachers, and parents, with all backend operations constrained to the officer's active assigned school. Parent management is limited to parent accounts whose linked students are all in that school.
- Student deletion archives via the existing soft-delete mechanism, disables a student login, audits the action, and retains enrollment and academic history. Teacher and parent account deletion is audited and blocked when existing history prevents safe deletion; teacher assignment, attendance, and assessment history are checked explicitly so cascading assignment deletes cannot silently erase records.
- Added System Admin staff account deletion and teacher-account creation while retaining the existing Deactivate/Activate controls. Self-deletion and deletion of the last System Admin are rejected. The UI requires explicit confirmation before deletion for both Record Officers and System Admins.
- Profile edits and student edits are audited. Admin audit history now labels and displays profile/student changes.
- No migration, environment/credential edit, production database operation, or registered-student data deletion was performed.

### Changed files for this increment

- Backend: `Backend/app/Services/UserDeletionService.php`, `Backend/app/Http/Controllers/Api/AccountManagementController.php`, `Backend/app/Http/Controllers/Api/Students/StudentController.php`, `Backend/app/Http/Controllers/Api/Teachers/TeacherAccountController.php`, `Backend/app/Http/Middleware/EnforceRoleDataScope.php`, `Backend/database/seeders/EmsAccessControlSeeder.php`, `Backend/routes/api.php`, `Backend/tests/Feature/Auth/AuthAccountWorkflowTest.php`, and `Backend/tests/Feature/Students/StudentOperationsTest.php`.
- Frontend: `frontend/src/app/features/admin/account-management.component.ts`, `frontend/src/app/features/admin/account-management.service.ts`, `frontend/src/app/features/students/student-api.service.ts`, `frontend/src/app/features/students/student-operations.component.ts`, `frontend/src/app/features/students/student-parent-registration.component.ts`, and `frontend/src/app/features/students/student-registration-workflows.spec.ts`.

### Verification performed

- `StudentOperationsTest.php`: **19 tests, 146 assertions passed**.
- `AuthAccountWorkflowTest.php`: **18 tests, 144 assertions passed**.
- Angular workflow tests: **6 tests passed**.
- Angular production build: **passed**.
- Pint check: **9 changed PHP files passed**. `git diff --check`: **passed**.
- The authentication workflow suite initially attempted the configured SMTP transport and failed authentication; it was rerun successfully with the test-only `MAIL_MAILER=array` override. This confirms application behavior without verifying live SMTP delivery.

### Remaining deployment check

- The Record Officer `teachers.manage` permission is included in `EmsAccessControlSeeder` and is seeded by the feature tests. The seeder was not run against the active application database; apply it to the intended database before using the new teacher-management endpoints there. Existing record data and the active database were not modified in this work.

## Historical account and parent-link decision update — superseded by the later 2026-12-02 correction

This earlier section is retained for history. Its statement allowing System Admin teacher management was corrected later on 2026-12-02 and is not current policy.

- System Admin teacher-account management was stated here historically; the latest approved policy explicitly prohibits it. Record Officers manage teacher accounts in their own school. System Admin remains excluded from academic records, results, attendance, and approvals.
- Student registration and parent registration are separate forms and workflows. Student registration collects student/enrollment data only and creates no parent account or relationship.
- At parent registration, a Record Officer may select one or more existing students from the officer's assigned school who have no linked parent account. One parent may link to multiple students; each student may have at most one linked parent.
- The backend must enforce school scope and the one-parent-per-student rule independently of the UI, including against concurrent registration/link requests. Adding students to an existing parent preserves that parent's existing links. A linked student must not be offered for another parent.
- At the time of this historical note, the route mismatch and source behavior were not yet checked. The latest implementation and reconciliation are recorded in the section below.

## Latest account-management correction and implementation — 2026-12-02

This section is authoritative over earlier notes in this history that said System Admin could manage teachers.

- System Admin accounts are limited to authorized non-teacher staff account and access management. They cannot create, edit, deactivate, or delete teacher, student, or parent accounts. Existing System Admin academic-data restrictions remain.
- Record Officers can manage students, parents, and teachers in their single active assigned school. The UI shows their assigned school as a label; controller operations use the authenticated assignment and prohibit client-supplied school, role, and regional scope fields.
- Parent registration is a separate form and endpoint from student registration. It offers only active, unlinked students at the assigned school, accepts multiple selected students for a single parent account, and rejects an already-linked or out-of-school student. Selected student rows are locked during registration. A new additive migration preflights for existing duplicate student links and adds `parent_student_student_id_unique` on `parent_student.student_id` to enforce one parent per student while retaining the existing `(parent_id, student_id)` key that supports multiple students per parent.
- The migration changes only the existing `parent_student` table by adding that unique index; rollback drops only the new index. Existing duplicate links must be reviewed before applying the migration.
- Angular parent registration posts to `/api/students/parents`. For compatibility with the older `/api/schools/{id}/parents` request reported by the user, added authorized GET and POST aliases. Both verify that the path school equals the authenticated Record Officer's one assigned school; parent creation still derives the school and student scope server-side. Cross-school requests return 404.
- Added page shortcuts for student registration, teacher account creation, and the separate Parent accounts page. Student registration remains visible while school options load or fail and offers a retry. The teacher submit button now clearly stays disabled until its required fields are valid.
- The screenshot's menu hint differs from the current source hint, indicating the browser may still be serving an older frontend view. A hard refresh/restart of only the existing frontend service may be needed after these source changes.
- Teacher account creation requires `teachers.create`; teacher listing/edit/delete require `teachers.manage`. `EmsAccessControlSeeder` defines and grants both to Record Officers. Whether those grants are present in the running `ems_database` was not verified; an API 403 on teacher requests means this seeder must be applied after confirming the live database identity.

### Files changed in this increment

- Backend: `Backend/app/Http/Controllers/Api/AccountManagementController.php`, `Backend/app/Http/Controllers/Api/Students/StudentController.php`, `Backend/routes/api.php`, `Backend/database/migrations/2026_12_02_000001_limit_parent_student_to_one_parent.php`, `Backend/tests/Feature/Auth/AuthAccountWorkflowTest.php`, and `Backend/tests/Feature/Students/StudentOperationsTest.php`.
- Frontend: `frontend/src/app/app.ts`, `frontend/src/app/features/admin/account-management.component.ts`, `frontend/src/app/features/admin/account-management.service.ts`, `frontend/src/app/features/students/student-api.service.ts`, `frontend/src/app/features/students/student-parent-registration.component.ts`, and `frontend/src/app/features/students/student-registration-workflows.spec.ts`.
- Documentation: `EMS_REQUIREMENTS_DECISIONS.md`, `EMS_REQUIREMENTS_AUDIT.md`, `EMS_ROLE_GUIDE.md`, `EMS_INTERNSHIP_REPORT.md`, `EMS_FINAL_COMPLETION_REPORT.md`, and this progress file. Earlier contradictory statements are marked as historical/superseded where applicable.

### Verification status

- Docker CLI is installed, but this Codex session still receives `permission denied` for `npipe:////./pipe/dockerDesktopLinuxEngine`; backend runtime tests and test-database identity/schema checks could not run.
- Local PHP 8.5, Pint, Node.js 26, npm, and Angular CLI are available. PHP syntax checks passed for the six changed backend PHP files; Pint passed for the selected changed PHP files; `git diff --check` passed (Git emitted only line-ending conversion warnings).
- Angular workflow tests passed: **1 test file, 6 tests**. Angular production build passed: **application bundle generation complete**, output at `frontend/dist/ems`.
- Local read-only Laravel route listings confirmed `POST api/students/parents` and the compatibility `GET|POST api/schools/{school}/parents` routes. Backend feature tests still require the Docker test database and could not run.
- Backend feature tests were not run because they must target `ems_test_database` and this session cannot reach the existing Docker/PostgreSQL environment. No migration or database operation was run.
- Do not apply the new migration to `ems_database`. Before applying it to `ems_test_database`, verify that database identity and review duplicates with `SELECT student_id, COUNT(*) FROM parent_student GROUP BY student_id HAVING COUNT(*) > 1;`.

### Safe verification commands for the existing Docker session

From PowerShell at `D:\EMS`, verify the exact database identity before applying the migration or running backend tests:

```powershell
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan tinker --execute "dump(DB::selectOne('select current_database() as database_name')->database_name);"
```

Proceed only if that prints exactly `ems_test_database`. Check for pre-existing multi-parent student links with this read-only query:

```powershell
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan tinker --execute "dump(DB::select('select student_id, count(*) as parent_count from parent_student group by student_id having count(*) > 1'));"
```

If any duplicate rows are returned, stop and review the links before attempting the migration. If none exist and migration status is appropriate, apply only the additive migration to the confirmed test database:

```powershell
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan migrate --database=pgsql --path=database/migrations/2026_12_02_000001_limit_parent_student_to_one_parent.php --force
```

Then run focused and full backend verification against the test database:

```powershell
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact tests/Feature/Auth/AuthAccountWorkflowTest.php tests/Feature/Students/StudentOperationsTest.php
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact
```

The teacher permission seeder is for the running application database, so confirm its identity separately before applying it. Only proceed if it prints exactly `ems_database`:

```powershell
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_database -e DB_URL= backend php artisan tinker --execute "dump(DB::selectOne('select current_database() as database_name')->database_name);"
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_database -e DB_URL= backend php artisan db:seed --class=EmsAccessControlSeeder --force
```

After the frontend source is visible, reload the browser with `Ctrl+F5`. If its navigation still shows the older hint, restart only the frontend service from `D:\EMS` with `docker compose restart frontend`; this does not recreate containers or volumes.


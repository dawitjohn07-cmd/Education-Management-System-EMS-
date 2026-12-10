# EMS Master Progress and Handover

Updated: 2026-12-03
Project: D:\EMS

## Purpose and source of truth

This is the current handover for the existing Education Management System. It replaces older, conflicting progress snapshots. Application source, migrations, tests, and the latest approved owner decisions determine current behavior. Historical test results below are labeled by who reported them and when; they are not proof that the newest source revision passes.

Read this file first, then EMS_REQUIREMENTS_DECISIONS.md, EMS_REQUIREMENTS_AUDIT.md, Backend/AGENTS.md, and the relevant code/tests. Do not recreate the project or repeat completed setup.

## Confirmed architecture from source

- Frontend: Angular 22.3, TypeScript 6, RxJS, in frontend/.
- API: Laravel 13, Sanctum, PHP requirement 8.3+ (project target PHP 8.5), in Backend/.
- Database: PostgreSQL 18 in the existing Compose service.
- Compose services: backend, frontend, postgres, and mailpit. Persistent volumes hold PostgreSQL data, backend Composer dependencies, frontend Node dependencies, and Mailpit data.
- Compose maps backend API to port 8000, frontend development server to 4200, PostgreSQL to host port 5433, and Mailpit to 8025.
- Authentication uses Laravel Sanctum stateful SPA authentication. Public self-registration is not an approved workflow. Login, logout, current-user, profile/password, password reset, and first-login setup routes exist in source.
- Compose's app database is ems_database. Automated PostgreSQL tests must use ems_test_database. Verify the live database identity before any database-writing command.

## Current role and account rules

There are seven roles: Teacher, Record Officer, Director, Student, Parent, Education Officer, and System Admin.

- System Admin manages authorized non-teacher staff accounts and role/scope assignments. It cannot create, edit, deactivate, or delete Teacher, Student, or Parent accounts. It cannot access attendance, results, academic records, school approvals, or regional academic reports. Self role/scope changes are denied. The initial System Admin uses the interactive bootstrap seeder; there is no separate owner account or reusable hard-coded password.
- A Record Officer is assigned exactly one school. The server derives that school from the authenticated user's active membership. The UI shows its name as a read-only label, not a selector. Record Officers cannot grant roles or scopes. They manage Student, Parent, and Teacher accounts only within that school.
- Student and Parent registrations are separate. Student registration accepts no parent fields and creates no parent link. During Parent registration, the Record Officer selects existing eligible students in the same school. One Parent may link to multiple Students; each Student may link to at most one Parent. The UI filters eligible students; API validation and a database unique index enforce the rule.
- New account holders receive the initial password directly by email and must change it at first sign-in. The creator must not see or copy the password. Live external email delivery is not verified by tests that fake mail.
- Account creation, role/scope changes, activation/deactivation, profile changes, and deletion are audited. Audit history is read-only in the account UI. Current approved deletion behavior permanently removes the selected account and its FK-linked records; an anonymized final purge event remains. Student deletion removes the student profile and linked records. Parent deletion removes parent links but leaves student profiles/accounts.

## Implemented source areas

Source and feature tests exist for:

- Authentication, account/profile workflows, password reset, first-login password change, role/scope administration, account audit, and role authorization.
- School structure, students, enrollment, same-school promotion, transfer requests/review, parent links, and Teacher account management by Record Officers.
- Daily/periodic/homeroom attendance, teacher attendance, submission/review, student history, school reports, and regional attendance summaries.
- Assessment setup, grading, mark entry, review, correction history, publication, student/parent results, unofficial transcripts, school and regional reporting, and staff-only provisional ranking preview.
- Timetables and exam schedules; assignments/submissions; announcements, direct messages, and in-app notifications.
- Protected student documents, review/download, ID card issuance/replacement and bulk issuance; dashboards and role-based navigation.
- Explicit regional reporting-period and subject catalogs/mappings, scoped aggregates, authorized school drill-down, aggregate-only regional CSV, and audit history.

“Implemented in source” means code is present; it does not mean the latest source revision has passed runtime tests or a complete browser walkthrough.

## Account/registration source checkpoint

Source inspected for this handover confirms:

- AccountManagementController filters admin account lists and blocks Teacher, Student, and Parent targets. New initial passwords are generated server-side and passed to the email delivery service, not returned in the response.
- TeacherAccountController requires Record Officer role plus teachers.create or teachers.manage; school scope comes from the officer's active assignment.
- StudentController has separate Student and Parent creation flows, prohibits client-supplied school/role/parent fields, filters parent-registration choices, and rejects linked or out-of-school students.
- Backend/routes/api.php contains canonical /api/students/parents and compatibility GET/POST /api/schools/{school}/parents routes. The compatibility route must enforce the caller's assigned school.
- Migration 2026_12_02_000001_limit_parent_student_to_one_parent.php adds a unique constraint on parent_student.student_id after duplicate-link preflight. It changes only parent_student. The migration ledger and actual database schema were not verified in this turn. Do not assume it has been applied.
- Record Officer screen source has registration shortcuts and an assigned-school label. If the running UI still shows a school dropdown or sends /api/students?school_id=..., verify the served frontend bundle and current role; do not weaken server validation to silence a 422.

## User-reported runtime issues still needing confirmation

The user previously reported that POST /api/auth/login continued returning HTTP 500 after PostgreSQL credentials were corrected and Laravel config was cleared. No exception identifying the current cause, nor a later confirmation that sign-in works, is recorded here. Inspect the current backend exception log and request before changing auth or database configuration.

The user also reported a missing /api/schools/5/parents route, Record Officer student requests containing school_id that the backend prohibits, a school dropdown that appeared selectable, and a Communication Angular iterable error. Current source contains the parent compatibility routes and is intended to omit the school selector/client scope, but the served browser version and communication response shape have not been confirmed. Verify the actual network response and loaded bundle before changing API security.

## Regional reporting rules and limits

- Regional periods and subjects use explicit shared catalogs and mappings. Never infer equivalence from names, codes, or term labels.
- Regional summaries use published results and mapped periods/subjects only. Student-weighted summaries deduplicate each student. Missing, incomplete, and unpublished results are excluded, not zero; represented-student/school counts and exclusions communicate coverage.
- Enrollment is a separate period-end snapshot. Transfer ownership uses recorded effective dates; exact-end-date or unresolved attribution is flagged/excluded rather than guessed.
- Historical marks stay attributed to their original school, term, enrollment, and subject. Current school/enrollment must not rewrite historical attribution.
- Regional CSV is aggregate-only and omits student identifiers. Education Officers are region-scoped; Directors map only their own school. System Admin has no academic reporting access.
- Final denominator/coverage threshold, subject equivalence beyond explicit mapping, exact-boundary transfer attribution, immutable report snapshots/recalculation governance, official ranking rules, and official transcript/certification are not established. See EMS_REQUIREMENTS_DECISIONS.md.

## Migration and database state

Migration files cover foundation, attendance, assessments/results, mobility, timetables, assignments, communications, student records, audit, regional reporting, regional subject catalog, exam schedules, temporary password, and parent-student uniqueness. Source order places regional reporting before the regional subject catalog.

User-reported history says mobility, student-record, regional-reporting, regional-subject, and exam-schedule migrations were applied at different times to ems_database and/or ems_test_database. Those reports do not verify the current live ledger. The parent-student uniqueness migration was added later; its applied status is unknown. Check each target independently. The database contains user data and must not be reset.

## Verification record and confidence

### User-reported previous results

- Regional focused tests: 14 passed, 204 assertions; reported 2026-12-01 after regional migration work.
- Full backend suite: 94 passed, 789 assertions; reported 2026-12-01, before the latest separate-registration/account-management corrections.
- Earlier regional run: 7 tests/62 assertions; school report run: 2 tests/5 assertions; backend run: 59 tests/373 assertions. These are historical.
- Earlier progress notes recorded account and student workflow runs (18 account tests/144 assertions and 19 student-operation tests/146 assertions). They predate the latest route/migration integration and must be rerun.

### Prior Codex source checks recorded in handover

- PHP lint and Pint passed for selected changed files; local route listing showed /api/students/parents and the school-parent compatibility routes.
- Angular workflow tests passed (latest recorded account/student workflow run: 6 tests) and production build completed after the then-current UI change.
- These checks belong to an earlier continuation, not this documentation-only turn. No backend tests, frontend build, route listing, or database command was run for this rewrite.

### Current execution limitation

The previous continuation reported Docker CLI calls failed with permission denied for npipe:////./pipe/dockerDesktopLinuxEngine. This turn did not retry Docker. Live database identity, migration status, seeded application permissions, external email delivery, and the current browser bundle remain unverified until confirmed in the authorized Windows environment.

## Immediate next-agent task

1. Preserve the project and inspect account registration UI/API against EMS_REQUIREMENTS_AUDIT.md and EMS_REQUIREMENTS_DECISIONS.md.
2. Verify the Record Officer view has no school selector, displays the assigned school, exposes distinct Student/Parent/Teacher actions, and calls supported routes. Reproduce and fix the reported parent-route 404 only if current source/runtime still demonstrates it.
3. Before database tests or migrations, confirm the connection is exactly ems_test_database; inspect migration status and duplicate parent_student.student_id values before considering the new unique migration.
4. Run focused account/student tests, the full backend suite, and frontend tests/build; record exact actual output.
5. Do not start regional redesign or invent unresolved policies. Do not apply a production migration without a reviewed plan and explicit authorization.

## Safety invariants

Never run migrate:fresh, db:wipe, database drops, volume deletion/pruning, or reset commands. Do not change .env, .env.docker, database credentials, or the running app's encryption key. Do not reinstall dependencies or recreate containers unnecessarily. Never report historical/user-run checks as checks performed by the current agent.


## Record Officer UI audit and fixes — 2026-12-02

### Confirmed source gaps and fixes

- Attendance roster loading called `StudentApiService.list()` with `school_id` for every non-teacher, including Record Officers. The backend intentionally prohibits `school_id` on the Record Officer student-list route and derives school scope from active membership, so this caused HTTP 422. The Attendance workspace now sends only `section_id` and `per_page` for Record Officers; teachers/directors retain their authorized school filter.
- Teacher recipient roster loading in Communication also sent `school_id` for Record Officers and could trigger the same validation failure. It now omits `school_id` for Record Officers while preserving it for teachers; assignment/section filtering remains.
- The backend exposed GET/POST `/api/attendance/teachers` and `TeacherAttendanceRecordPolicy` allowed Record Officers to list and record teacher attendance only within active school membership, but the Attendance UI had no teacher-attendance form/list. The Record Officer Attendance page now loads school-scoped teacher attendance, lets the officer choose an active teacher from assigned-school academic options, record date/status, and see existing records. The POST contains teacher/date/status only; school is enforced by server scope and the teacher's school. No approval action was added because the API does not provide one.

### Scope comparison completed

Inspected `Backend/routes/api.php`, the role/scope middleware, access-control seeder, account/student/teacher/academic/attendance/assessment/report/mobility/timetable/exam/assignment/communication/student-record controllers and policies, Angular app routes/navigation, and corresponding Record Officer workspace templates and API services. Existing Record Officer routes/navigation cover student/class operations, separate parent accounts, teacher accounts, mobility, documents/IDs, attendance and school attendance reports, school assessment reports, class setup, timetables/exams, assignment visibility, and communication. Regional reporting setup is intentionally unavailable to Record Officers; the backend permits regional mapping/reporting only for Directors/Education Officers with the corresponding scope. No role assignment, school switching, result publication, or cross-school controls were added.

The assigned school remains a read-only label in the reviewed Record Officer forms. The backend derives school scope from the authenticated membership. Attendance teacher recording uses no school selector or client `school_id`.

### Verification performed in this update

- Focused Angular workflow test file `student-registration-workflows.spec.ts`: **9 tests passed**. It now checks Record Officer attendance roster filters, absence of school selectors, no client `school_id` on teacher attendance writes, and no `school_id` on communication roster requests.
- `npm run build` from `D:\EMSrontend`: **passed**, application bundle generation complete; output `frontend/dist/ems`.
- No backend files, migrations, environment files, database, containers, or volumes were changed. Backend feature tests were not run because this update changed frontend code only and the previous Docker named-pipe limitation remains recorded; the UI tests use mocked APIs and do not establish live endpoint behavior.

### Remaining verification

- Verify the Record Officer flows in the running browser and test database after confirming the current account's active school assignment and permissions.
- Run focused backend attendance/communication/student tests and the full suite against verified `ems_test_database` when Docker access is available. These UI-only fixes do not replace server-side scope tests.
- Confirm the served frontend bundle is current; a stale browser/container bundle can continue showing old requests after source changes.


## Record Officer student and parent registration layout — 2026-12-02

### Implemented

- Renamed the Students page heading to “Students, classes & accounts” and added a short description covering enrollment, class setup, and school accounts. The sidebar uses a matching title and concise hint.
- Kept the Student registration form fields and submit behavior unchanged; it remains independent of parent data.
- Embedded the existing parent registration workflow beside the Student form on wide screens and stacked the forms on narrower screens. It uses the existing eligible-student API, accepts one or more currently eligible students, and keeps parent submission disabled until at least one student is selected. The client also checks selected IDs against the eligible list, and the existing backend remains responsible for enforcing school scope and one-parent-per-student constraints.
- The inline form omits the separate page header and parent-account management list. The existing Parent accounts route remains available for managing existing parent accounts.

### Files changed in this increment

- `frontend/src/app/app.ts` — navigation title and hint.
- `frontend/src/app/features/students/student-operations.component.ts` and `.scss` — page title/description and two-column registration layout.
- `frontend/src/app/features/students/student-parent-registration.component.ts` and `.scss` — reusable inline presentation while preserving the standalone parent-registration page and management list.
- `frontend/src/app/features/students/student-registration-workflows.spec.ts` — checks that the Student form stays parent-free, both forms appear together, and the parent selection is required/disabled until selected.

### Verification performed for this increment

- Focused Angular workflow test: `npm run test -- --watch=false --include=src/app/features/students/student-registration-workflows.spec.ts` — **passed, 9 tests**.
- Angular production build: `npm run build` — **passed**, application bundle generation complete; output `frontend/dist/ems`.
- No backend files, migrations, databases, environment files, containers, or volumes were changed. Backend checks were not needed for this frontend-only change.


## Runtime discrepancy follow-up — 2026-12-02

The user supplied a screenshot after the registration UI update showing the prior combined Student/Parent form, including “Link existing parent (optional)” and “Register a new parent (optional)”. This is direct evidence that the user's displayed page had not reflected the updated source at screenshot time. Current host source and local `frontend/dist/ems/browser` output contain the new two-form layout and no longer contain those old combined-form labels. The focused Angular tests and local production build passed, but they do not prove that the running Compose frontend serves this build.

Runtime inspection remains blocked in this Codex session: `docker compose ps` and `docker compose exec frontend ...` fail with `permission denied` for `npipe:////./pipe/dockerDesktopLinuxEngine`; a direct request to `http://localhost:4200` is also blocked by the execution environment. Therefore the served bundle, its mounted project path, and whether the screenshot came from a stale browser/server or another project copy remain unverified. Do not mark the visible runtime issue resolved based only on the local source/build. Next check from Windows PowerShell in `D:\EMS`: inspect `/app/src/app/features/students/student-operations.component.ts` in the frontend container for `registration-pair` and check that the old “Link existing parent (optional)” text is absent; then hard-refresh the browser. If the container source is old, verify the Compose project path/bind mount before restarting anything.


## Record Officer CRUD confirmation and delete behavior — 2026-12-02 (historical; deletion behavior superseded)

### Implemented and inspected

- Replaced native `window.confirm` prompts for Student, Parent, and Teacher account deletion with an in-page accessible confirmation dialog (`role=alertdialog`, `aria-modal=true`) and a required action dropdown. The destructive button remains disabled until the user explicitly chooses the delete action. Backend errors remain visible and keep the dialog open for resolution/retry.
- Student, Teacher, and Parent edit forms are now brought into view when their list Edit action is selected; this addressed the Student editor being rendered above the roster and appearing to do nothing when the user was scrolled to the row. Existing PUT routes and backend validation are retained.
- At the time of this entry, Student removal preserved academic history and Parent/Teacher removal could be blocked by restrictive references. The owner superseded that behavior on 2026-12-02 with a request for permanent deletion of the selected account and all FK-linked records. See the current entry below.

### Files changed in this increment

- `frontend/src/app/features/students/student-operations.component.ts` and `.scss` — custom Student/Teacher delete dialogs and editor navigation.
- `frontend/src/app/features/students/student-parent-registration.component.ts` and `.scss` — custom Parent delete dialog and editor navigation.
- `frontend/src/app/features/students/student-registration-workflows.spec.ts` — checks edit submission and that Student deletion needs an explicit dialog selection.
- `Backend/app/Http/Controllers/Api/Students/StudentController.php` — hard-delete eligible Student login while soft-deleting the academic profile through the existing audited deletion service.
- `Backend/tests/Feature/Students/StudentOperationsTest.php` — verifies permanent login deletion with academic-history retention and blocks deletion when message history references the account.

### Verification performed

- Angular focused workflow tests: **11 passed** (`student-registration-workflows.spec.ts`).
- Full available Angular test command: **1 test file, 11 tests passed**.
- Angular production build: **passed**, application bundle generation complete.
- PHP syntax checks: **passed** for the changed controller and feature test.
- Pint style check: **passed** for the changed PHP files.
- Backend feature tests were **not run**. The safe test-database identity check could not be executed because this Codex shell was denied access to `npipe:////./pipe/dockerDesktopLinuxEngine`. No database, migrations, or volumes were modified.

### Backend verification still required

From Windows PowerShell in `D:\EMS`, first confirm the test target and then run the focused feature file only if it prints exactly `ems_test_database`:

```powershell
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend sh -lc 'cd /var/www/html && php artisan tinker --execute "dump(DB::selectOne(''select current_database() as database_name'')->database_name);"'
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend sh -lc 'cd /var/www/html && php artisan test --compact tests/Feature/Students/StudentOperationsTest.php
```

The actual browser-served Angular bundle still needs a hard refresh to show the current confirmation dialogs; local source tests/build do not prove the running browser has loaded this UI.

## Permanent account and linked-record purge — 2026-12-02

- Owner instruction: deleting a Student or another authorized account permanently removes its login email/password account and database records linked through declared foreign keys. Parent deletion removes the parent profile, account, links, and parent-linked rows but leaves linked Student profiles/accounts. Student deletion removes the student profile/account and student-linked rows. Final audit rows are anonymized (`subject_user_id = null`, subject email replaced with `[permanently deleted]`); prior audit rows referencing the deleted account are removed with its linked records.
- `Backend/app/Services/UserDeletionService.php` now performs a transactional recursive purge of PostgreSQL FK dependents, authentication artifacts (sessions, password reset tokens, Sanctum tokens, notifications), private student document files after commit, then writes a minimal anonymized purge event. Existing controller-level role, school, single-role, self-delete, and last-System-Admin checks remain in place.
- System Admin confirmation now uses an in-page required dropdown. Student/Parent/Teacher confirmations describe permanent deletion. Focused tests now expect student, parent, teacher, and staff linked data to be purged.
- No migrations or live database changes were made. PHP syntax checks passed for all six changed backend/test PHP files; Pint passed for those files. The full Angular test command passed (1 file, 11 tests), and `npm run build` completed successfully. Backend feature tests were not run because `docker version` returned `permission denied` for `npipe:////./pipe/dockerDesktopLinuxEngine`.
- **Data impact:** the recursive purge follows every declared foreign key. A dependent row may represent shared academic data, so deleting a staff profile can remove student results attached to a teacher-owned assessment. Review this consequence before using delete on populated production data.
### Backend verification command for this purge change

Run in Windows PowerShell at `D:\EMS`. Continue only if the first command returns exactly `ems_test_database`:

```powershell
docker compose exec -w /var/www/html -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan tinker --execute "dump(DB::selectOne('select current_database() as database_name')->database_name);"
docker compose exec -w /var/www/html -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact tests/Feature/Students/StudentOperationsTest.php tests/Feature/Auth/AuthAccountWorkflowTest.php
```
## Form navigation and always-visible parent registration — 2026-12-03

- Replaced the Record Officer quick-action hash links with buttons that scroll to and focus the exact Student, Teacher, or Parent form. This avoids a full-page/hash navigation from the authenticated workspace.
- The Parent form now always renders its student selector, parent fields, and submit button while students load, when none are eligible, or when the list request fails. Submission remains disabled until one eligible student is selected and the backend-facing method validates the selection again.
- Corrected the backend test instructions: Compose starts the service in `/var/www/html/public`, but Laravel's `artisan` file is at `/var/www/html/artisan`; commands now `cd /var/www/html` inside the container before calling Artisan.
- Added/updated frontend workflow assertions for form visibility, disabled submit, and button-based navigation. `npm run test -- --watch=false` passed: 1 test file, 11 tests. The production build was rerun after the final style adjustment and completed successfully.

## Backend test follow-up from user output — 2026-12-03

The pasted command output reported 4 failures, 35 passes, and 292 assertions. The database identity command failed before printing an identity because nested quotes were interpreted by the shell; do not count that test run as identity-verified.

Confirmed source causes and corrections:

- `EnforceRoleDataScope` was injecting trusted `school_id` into `schools.parents.store`, while the parent registration request correctly prohibits client-supplied school scope. The middleware now exempts this route; its controller still verifies the route school matches the Record Officer's assigned school.
- `storeParentAccount` created `$studentIds` inside its transaction closure but used it in the JSON response afterward. It is now normalized before the closure and captured by it.
- `User` does not use Sanctum's personal-token creation trait. The deletion regression test now inserts a Sanctum token row directly rather than calling unsupported `User::createToken()`; production authentication behavior is unchanged.
- A System Admin deletion test targeted a Teacher, which the approved role rules forbid. The test now targets a Director and verifies removal of user-referenced audit history. System Admin's Teacher restriction is unchanged.

Latest corrected source has not yet had backend tests rerun. Use the `-w /var/www/html` commands above. Run the test command only after the identity command prints exactly `ems_test_database`.
Static checks for the follow-up fixes: PHP syntax passed for the middleware, StudentController, and both changed feature-test files; Pint passed for those files. A fresh `docker version` attempt in Codex still failed with `permission denied` for `npipe:////./pipe/dockerDesktopLinuxEngine`, so no backend tests or database identity checks were run by Codex. No Docker data, databases, migrations, or environment files were changed. Frontend code did not change in this follow-up, so the prior Angular test/build results still apply to the frontend source.
## Optional Sanctum token table in test schema — 2026-12-03

The user confirmed the test database identity as `ems_test_database`, then reported the focused run at **38 passed, 1 failed (327 assertions)**. The sole failure was the student purge test inserting into `personal_access_tokens`, a table absent from this database schema. This EMS uses Sanctum stateful SPA authentication; there is no project migration creating personal access tokens. The regression fixture and assertion now run only when that optional table exists. The service already checks `Schema::hasTable()` before deleting such tokens. No token-table migration or database change is needed.

The Codex shell remains unable to access the Docker Desktop named pipe, so this latest test-only change has not been runtime-verified here. PHP syntax and Pint were run after the conditional fixture change. Rerun the focused suite in PowerShell at `D:\EMS` against the already-confirmed test database:

```powershell
docker compose exec -w /var/www/html -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact tests/Feature/Students/StudentOperationsTest.php tests/Feature/Auth/AuthAccountWorkflowTest.php
```
## Parent child-results ordering assertion — 2026-12-03

The user-reported rerun passed **38 tests and failed 1 (336 assertions)**. Both linked students were returned by `/api/results/children`, but the endpoint returned the second student first; the test incorrectly assumed `data[0]` was a specific student even though response ordering is not part of the asserted contract. The assertion now compares the exact two expected student IDs without requiring order, while retaining the exact count and cross-school denial checks. This test-only correction has not been runtime-rerun in this Codex session because Docker named-pipe access is unavailable.
## Verify Record Officer quick actions and Parent form visibility — 2026-12-03

The user said the two frontend behaviors were still missing. Source inspection confirmed the quick actions are `type="button"` controls with no `href`/router navigation; each scrolls to and focuses the corresponding Student, Teacher, or Parent form. The Parent form renders unconditionally in its details panel, including the student selector, all parent fields, and submit button when the eligible-student list is empty or unavailable. Submit is disabled until a student is selected, and the submit handler independently validates selected IDs.

Strengthened the Angular workflow test to click all three quick-action buttons, assert each target scrolls and focuses, and verify the URL fragment is unchanged. The zero-student case checks that the full Parent form stays visible and submit is disabled. Verification: `npm run test -- --watch=false` passed (**1 file, 11 tests**); `npm run build` completed successfully. The running Compose frontend/browser was not inspected from this Codex session, so the served instance may still need its frontend process restarted to load the host source.

## Teacher account email failure and account-list request — 2026-12-03

- Source inspection confirmed the Record Officer teacher form posts to `POST /api/teachers`; the backend checks the Record Officer role/permission, derives the one active school from membership, validates the teacher details, creates the account, and sends the initial password through the shared `InitialAccountPasswordDelivery` service inside a database transaction. The existing feature test covers successful creation and cross-school/requested-scope rejection, but this session could not run it.
- The host Laravel log contains an SMTP authentication rejection (`535-5.7.8`) on calls to the shared initial-password mail delivery service. The logged stack traces identify other account-creation routes, not a specific teacher request, so this is confirmed as a real shared mail configuration fault and a likely teacher-create blocker, but the exact user's failed teacher request is not independently present in the log. The configured SMTP account/app password must be corrected privately in the local runtime configuration; no credentials were requested, exposed, or changed here.
- `Backend/app/Services/InitialAccountPasswordDelivery.php` now catches Symfony mail transport failures and returns a safe HTTP 503 message explaining that initial-password delivery failed and the account was not created. The underlying transaction still rolls back, so no account is created without successful initial-password delivery. Provider details and credentials are not returned to the UI.
- Added `Backend/tests/Unit/InitialAccountPasswordDeliveryTest.php` to check that transport failures produce the safe error. PHP syntax checks passed for both changed PHP files and Pint passed. PHPUnit could not run in this host session: it reports `Cannot open bootstrap script` because PHP's `is_readable()` returns false for the host-mounted `D:\EMS\Backend\vendor\autoload.php`, even though PowerShell can read it and PHP `require` succeeds. Docker backend tests were not attempted because named-pipe access is a known limitation. The unit test and existing teacher feature test remain unverified at runtime.
- At the time of the account-list troubleshooting, this session had not obtained the live user/email list because Docker named-pipe access was unavailable. The later one-time purge entry below records a subsequent direct, read-only identity/count check and the authorized deletion. To print every current account's ID, name, and email from `ems_database` without modifying data, run this read-only command in Windows PowerShell at `D:\EMS` and paste the output:

  ```powershell
  docker compose exec -w /var/www/html -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_database -e DB_URL= backend php artisan tinker --execute "dump(DB::table('users')->select('id', 'name', 'email')->orderBy('id')->get()->toArray());"
  ```

## One-time student and teacher account purge — 2026-12-03

- The owner explicitly requested a one-time complete deletion of all Student and Teacher data/accounts to free their email addresses. This was a data operation only; no permanent bulk-delete feature or role permission was added.
- Before deletion, a read-only connection identity check returned `ems_database` as database and `ems` as database user. The target scope was 2 Student profiles (1 with a login account) and 3 Teacher profiles/accounts, all in school ID 5. No target account had additional roles. An active Record Officer assigned only to school 5 was available and had `students.manage`; the live role did not have `teachers.manage`, so the protected HTTP delete endpoint could not be used for teachers. Following the owner's explicit one-time instruction, the existing `UserDeletionService` was invoked directly in a single transaction with school/profile/role guards; the role permissions were not changed.
- The purge removed 2 Student profiles, 1 Student login, 3 Teacher profiles, and 3 Teacher logins. The service recursively removed FK-linked records and associated private Student document files after commit; this includes linked assessment/result records where those FKs point to the deleted Student or Teacher. Parent accounts were not deleted; Student-parent links attached to purged Students were removed through their FK relationship. Purge audit events were retained in anonymized form. Because the existing service requires a `User` actor, those events use the active Record Officer context; this is the service's recorded actor, not a claim that the person personally initiated the owner-requested operation.
- Post-operation verification ran against the same database and returned zero for remaining Student profiles, Student-role accounts, Teacher profiles, and Teacher-role accounts. No environment files, migrations, encryption keys, containers, or volumes were changed. Emails belonging to the deleted login accounts are now available for reuse.
- No backend feature suite was run after the purge. The transaction committed successfully and its in-transaction checks verified the database identity and zero remaining target rows; this was a live data cleanup, not a test run. The Codex session reached the local PostgreSQL port directly using the configured process environment without printing credentials.

## One-time Parent account purge — 2026-12-03

- The owner then requested removal of both Parent accounts listed after the Student/Teacher purge. Read-only preconditions verified exactly 2 Parent-role accounts, each with a Parent profile and no additional role, in `ems_database`.
- Used the existing `UserDeletionService` in one transaction, with the same school-assigned Record Officer audit context. Verification after commit found 0 Parent-role accounts and 0 Parent profiles. The Parent accounts and their linked dependent records were permanently purged; no other role accounts or databases were targeted.
- No source code, permissions, environment files, migrations, containers, or volumes were changed. No tests were run; this was a direct live-data operation.

## Parent student searchable combo and eligibility refresh — 2026-12-03

- Kept the Student registration form unchanged. Replaced the Parent form's large native multi-select with a searchable multi-select combo control: search by student name/registration number, select multiple eligible students using checkboxes, review/remove selected student chips, and retain the existing disabled-submit rule until at least one eligible student is selected. The Parent form stays visible when there are no eligible students or the list request fails.
- Confirmed the backend options query already scopes to the Record Officer's assigned school, active Student profiles, and students with no parent link. The stale-list cause was frontend lifecycle: the Parent component fetched eligibility on initialization only, while the sibling Student registration form never refreshed it. After successful Student registration, the parent workspace now calls the Parent component's existing refresh method. The backend feature test now verifies a newly registered Student appears in the options endpoint.
- Files changed: `frontend/src/app/features/students/student-parent-registration.component.ts`, `student-parent-registration.component.scss`, `student-operations.component.ts`, `student-registration-workflows.spec.ts`, and `Backend/tests/Feature/Students/StudentOperationsTest.php`. No migration or backend application code change was needed.
- Verification: focused Angular workflow tests passed (**1 file, 11 tests**). Angular production build passed to a separate temporary output directory. The default build compiled but then hit Windows `EPERM` removing an existing `frontend/dist/ems/3rdpartylicenses.txt` artifact; the temporary-output build completed successfully. The Student Operations backend feature test passed against identity-verified `ems_test_database` (**21 tests, 175 assertions**). PHP syntax and Pint passed for the changed backend test. No live application database data was changed.

## Record Officer teacher creation and separate parent registration — 2026-12-03

- Removed the embedded Parent registration component from the Student Operations screen. Student registration now contains only student fields; the Student form's registration payload and behavior were left intact. The “Register parent” quick action is a RouterLink to the existing Record Officer-only `/parent-registration` route instead of a scroll target on the Student page.
- The dedicated Parent page still owns the searchable multi-select student combo, shows the full form even when there are no eligible students, and disables/rejects submission unless at least one eligible student is selected. The dedicated page loads its eligible students and parent account list when opened. Removed the old inline-mode template branch and layout styles.
- Teacher form/source review: the form posts the expected name, email, first/last name, employee number, and optional phone to `POST /api/teachers`; it does not send `school_id` or a role. The backend derives school scope from the authenticated Record Officer's active school membership and requires `teachers.create`; list, edit, and delete are scoped and require `teachers.manage`. The frontend refreshes the Teacher list after a successful create. Added a focused frontend regression test for the scope-free payload and immediate list refresh.
- Confirmed live runtime authorization mismatch by inspecting `ems_database` as `ems`: `teachers.create` and `teachers.manage` permission rows/grants were missing for `record_officer`, despite the existing source seeder assigning both. In a transaction guarded to require the exact identity `ems_database|ems`, inserted only these two permission definitions if absent and granted only these two permissions to the `record_officer` role. Verified afterward that both grants exist. Affected existing tables: `permissions` and `permission_role`; no migration/schema changes, other role grants, or account data changed. The source `EmsAccessControlSeeder` already contains these grants, so no seeder code change was needed.
- Remaining runtime blocker: initial-password email delivery must succeed before a Teacher account is committed. The existing delivery service correctly rolls back account creation and returns a safe 503 if SMTP fails. The existing Laravel log contains a Gmail SMTP `535-5.7.8` authentication rejection (including a placeholder Gmail username); therefore a real Teacher account creation cannot yet be confirmed end to end. No email credentials or environment files were changed. A valid private SMTP configuration is still required; do not bypass password delivery or display the temporary password to the Record Officer.
- Files changed: `frontend/src/app/features/students/student-operations.component.ts`, `student-operations.component.scss`, `student-parent-registration.component.ts`, `student-parent-registration.component.scss`, and `student-registration-workflows.spec.ts`.
- Verification actually run: focused Angular workflow tests passed (**1 test file, 12 tests**). Angular production build succeeded using an isolated temporary output directory (`%TEMP%\ems-record-officer-parent-fix-build`) to avoid the running app's locked default dist artifacts. The database permission transaction and post-write grant query succeeded against `ems_database` as `ems`. No Laravel feature tests were run in this increment; the Teacher endpoint remains unverified end to end until SMTP is corrected.

## Dedicated Record Officer Teacher management page — 2026-12-03

- Added the `/teachers` Angular route, restricted by the existing authenticated + `record_officer` role guard. Added the **Teachers** sidebar item immediately after **Parent accounts**. Updated the Students menu label and hint to cover only student enrollment and class setup.
- Moved Teacher account creation, validation, list, edit, and deletion UI out of Student Operations into `TeacherManagementComponent`. Removed Teacher creation from the Student page. The dedicated page displays the Record Officer's assigned school as a read-only label; it has no school selector and does not send school or role fields. It calls the same `StudentApiService` Teacher endpoints and refreshes the list after create/edit/delete. Teacher form values and payload semantics were preserved from the previous implementation.
- The preceding record documents that the live `record_officer` role was granted only `teachers.create` and `teachers.manage` in `permissions` / `permission_role`. The remaining end-to-end dependency is successful initial-password email delivery: the existing log has a Gmail SMTP 535 authentication rejection. This UI move does not change that delivery behavior or bypass the server's safe failure response.
- Files changed: `frontend/src/app/app.ts`, `frontend/src/app/app.routes.ts`, `frontend/src/app/features/students/student-operations.component.ts`, `student-registration-workflows.spec.ts`, plus new `teacher-management.component.ts` and `teacher-management.component.scss`.
- Verification: focused Angular workflow tests passed (**1 file, 12 tests**). Angular production build passed using a temporary output directory (`%TEMP%\ems-teacher-dedicated-page-build`). No Laravel tests were run in this frontend-only page move. No schema, database rows, environment files, or Docker resources were changed as part of this page move.

## Non-admin account credential welcome email — 2026-12-03

- Audit of account creation found that Student (when a login email is provided), Parent, Teacher, and staff account workflows already called the shared `InitialAccountPasswordDelivery`; the missing piece was a role-aware, complete welcome message and explicit exclusion of System Admin. Updated that shared path so all six non-admin roles receive the same formal welcome email with the recipient's full name, role label, login email, initial password, password-change recommendation, and EMS Administration Team sign-off. Subject: **Welcome to EMS – Your Account Credentials**.
- Updated the mailable and Blade template. Delivery success/failure now logs the user ID and role only (never email/password in the new status log); transport failure remains a safe HTTP 503 and rolls back account creation. The helper rejects `system_admin` requests explicitly. `SystemAdminBootstrapSeeder` continues to set the initial admin password interactively and does not call the email helper.
- Normalized Student account display names from nonempty first/middle/last parts. The registration with no middle name previously introduced a doubled space into the full name used for the greeting.
- The shared call sites now pass the canonical role: Student, Parent, Teacher, and staff roles (`record_officer`, `director`, `education_officer`). Focused tests verify role-specific recipients/content data for Student, Parent, Teacher, Record Officer, Director, Education Officer; the helper rejects System Admin; and SMTP transport failure raises the safe error. No schema or migration changes.
- Files changed: `Backend/app/Mail/InitialAccountPassword.php`, `Backend/app/Services/InitialAccountPasswordDelivery.php`, `Backend/resources/views/emails/initial-account-password.blade.php`, `Backend/app/Http/Controllers/Api/AccountManagementController.php`, `Backend/app/Http/Controllers/Api/Students/StudentController.php`, `Backend/app/Http/Controllers/Api/Teachers/TeacherAccountController.php`, `Backend/tests/Unit/InitialAccountPasswordDeliveryTest.php`, `Backend/tests/Feature/Auth/AuthAccountWorkflowTest.php`, and `Backend/tests/Feature/Students/StudentOperationsTest.php`.
- Verification: PHP syntax checks passed for all changed PHP files; Pint passed. On a Laravel bootstrap with process-only overrides, the database identity was confirmed as `ems_test_database|ems`. Focused backend suite passed (**43 tests, 358 assertions**) across the unit delivery test, authentication/account workflow tests, and student operations tests. The updated delivery unit test was rerun afterward and passed (**3 tests, 16 assertions**). Host test execution used temporary PHPUnit bootstrap and compiled-view directories because the sandbox cannot write PHPUnit cache, Laravel logs, or compiled Blade files under the project; no migrations were run.
- External SMTP delivery was not tested by sending real credentials. Existing application logs had recorded a Gmail SMTP `535-5.7.8` authentication rejection; tests use the mail fake. The configured external mail credentials still need to be valid before live welcome messages can be delivered. No environment or credential files were changed.

## Dedicated Classes and sections page — 2026-12-03

- Added the Record Officer **Classes** navigation item directly after the Students, Parent accounts, and Teachers items in the Students menu group. Added `/classes` with the existing authentication/role guard for Record Officers and Directors. The Director role remains included because the previous shared Students page allowed Directors to manage academic setup; their prior school selector remains on Classes. Record Officers see their assigned school as a read-only label.
- Moved class creation, section creation, and subject-to-section assignment forms out of Student Operations into the dedicated Classes page. Preserved the existing `StudentApiService` methods, endpoint paths, form fields, and request values. Successful changes reload academic options so class/section listings refresh. Added a class/section overview based on the existing academic-options response.
- Changed the Student page heading to **Students** and the description to student registration, enrollment, and roster. Removed the class/section management forms and their draft state/methods from that page. Existing student registration, enrollment, roster, filtering, and authorized student actions remain there.
- Files changed: `frontend/src/app/app.ts`, `frontend/src/app/app.routes.ts`, `frontend/src/app/features/students/student-operations.component.ts`, `student-registration-workflows.spec.ts`, plus new `class-management.component.ts` and `class-management.component.scss`.
- Verification: focused Angular registration/management workflow test file passed (**1 file, 13 tests**). Angular production build succeeded to `%TEMP%\ems-classes-dedicated-page-build-final`. No backend code, database schema, data, environment files, or Docker resources changed; no backend tests were needed for this frontend-only change.

## Parent/student deletion and relinking — 2026-12-03

- Confirmed the existing `parent_student` foreign keys use cascade deletion for either referenced row. A read-only PostgreSQL catalog query against `ems_test_database` as `ems` verified `parent_student.parent_id -> parents.id ON DELETE CASCADE` and `parent_student.student_id -> students.id ON DELETE CASCADE`. Parent deletion removes the parent profile and pivot rows while preserving Student rows; Student deletion removes that Student's pivot rows while preserving the Parent profile and any other child pivots. No migration was needed.
- Fixed the missing zero-child-parent workflow. On Student deletion, if the deleted Student was the Parent's last child, the Parent account remains active and receives an active `school_user` membership for that Student's school when none exists. An existing membership's active/inactive status is preserved. Parent account creation also records its creation-school membership. This gives the Record Officer a server-verifiable school scope after the last pivot is gone without reactivating revoked access.
- Parent listing, editing, deletion, and student relinking remain scoped to the Record Officer's one active school. A Parent linked to Students or active school memberships outside that school is excluded/404. Added `POST /api/students/school-parents/{parent}/students`, which locks the Parent and selected active Student, verifies assigned-school scope, rejects an already-linked Student, writes an audit event, then attaches the new pivot. The existing unique `parent_student.student_id` constraint remains the database-level one-parent-per-student guard.
- The new route is excluded from `EnforceRoleDataScope`'s automatic `school_id` request merge. The controller derives scope from the logged-in Record Officer; the submitted request cannot set scope. Without this exclusion, the first focused runtime test received 422 because the middleware injected the very field the endpoint correctly prohibits.
- The Parent page now offers a **Link student** action for active parent accounts, including accounts with no linked Students. It uses the existing eligible-student endpoint/selector, refreshes the eligible list and parent list after linking, and reloads eligible Students immediately after a Parent account deletion so Students removed from that deleted Parent's account become selectable again.
- Files changed: `Backend/app/Http/Controllers/Api/Students/StudentController.php`, `Backend/app/Http/Middleware/EnforceRoleDataScope.php`, `Backend/app/Services/UserDeletionService.php`, `Backend/routes/api.php`, `Backend/tests/Feature/Students/StudentOperationsTest.php`, `frontend/src/app/features/students/student-api.service.ts`, `student-parent-registration.component.ts`, and `student-registration-workflows.spec.ts`.
- Database effects: no schema changes or migrations. Test coverage uses the existing `parents`, `students`, `parent_student`, `school_user`, and `account_audit_events` tables. Application logic adds or retains a scoped `school_user` membership only when a Parent's last linked Student is deleted; new Parent accounts receive their creation-school membership. Automated tests ran against the verified identity `ems_test_database|ems`, not `ems_database`.
- Verification: PHP syntax checks passed for all changed PHP files. Laravel Pint passed on the changed application/controller/middleware/service/route PHP files. Focused `StudentOperationsTest.php` passed (**22 tests, 208 assertions**). Full Laravel feature suite passed (**110 tests, 981 assertions**). Focused Angular workflow tests passed (**1 file, 14 tests**). Angular production build completed successfully to a temporary output directory. The first full-suite attempt had one unrelated StudentRecords fake-upload permission failure in the test storage directory; after granting access to that temporary test-only directory, the full rerun passed. Docker named-pipe access remained denied in this Codex session; backend checks used host PHP/PHPUnit and local PostgreSQL after a read-only database identity check. No migrations or environment-file changes were made.

## Student and Parent attendance history access — 2026-12-03

- Confirmed the UI error source: `AttendanceWorkspaceComponent` called `GET /api/attendance/sessions?per_page=50` unconditionally during initialization and on Refresh. The endpoint is intentionally staff-only (`AttendanceSessionPolicy::viewAny` excludes Student and Parent), so the request returned 403 even though the history endpoint is authorized. That failure populated the page-level error for both roles.
- Changed the Attendance workspace so Student and Parent refreshes load only attendance history. Students resolve their own profile ID through the authenticated `/api/results/me` response; Parents load the authorized `/api/results/children` list and default to an existing linked child. Parent history selection is checked against that loaded child list before a request is sent. The records request remains `GET /api/attendance/students/{student}/records`, with no `school_id` or other scope parameter. Staff session and report workflows continue using their existing routes.
- Backend authorization required no change: `StudentAttendanceController` delegates to `StudentPolicy::view`, which permits a Student only for their own profile and a Parent only for a linked child. Existing attendance feature tests already cover those cases and block an unlinked child.
- Files changed: `frontend/src/app/features/attendance/attendance-workspace.component.ts` and `frontend/src/app/features/students/student-registration-workflows.spec.ts`.
- Verification: focused Angular workflow tests passed (**1 file, 16 tests**); Angular production build completed successfully to a temporary output directory. Read-only connection identity was confirmed as `ems_test_database|ems`; `ReadStudentAttendanceTest.php` passed (**3 tests, 9 assertions**) for linked Parent access, unlinked Parent denial, and Student self-access. Docker named-pipe access remained unavailable in this session, so backend tests used host PHPUnit and local PostgreSQL. No backend application code, migrations, environment files, or database schema were changed.

## Angular visual redesign foundation — 2026-12-03

- Added a centralized EMS design system in `frontend/src/styles.scss`: cool slate canvas, white surfaces, navy/royal-blue brand colors, semantic status colors, consistent type scale, focus rings, form controls, button hierarchy, cards, table treatment, badges, alerts, and print-safe ID-card rules. Applied common styling across all authenticated role workspaces without changing their API calls, validation, or authorization behavior.
- Refined the app shell in `frontend/src/app/app.scss` and `frontend/src/app/app.html`: consistent desktop navigation, persistent active-state menu, mobile collapsible navigation that stays open after selecting a route, sticky page context header, user/role identity, and a read-only assigned-school badge for Record Officers. Page context derives from the existing route list; the menu remains role-filtered. Existing sign-out remains available in the account area.
- Updated `frontend/src/app/app.ts` with page-title and mobile-menu presentation state only. Removed the duplicate inner dashboard top bar from `frontend/src/app/features/workspace/workspace-page.component.ts`; dashboard data/API behavior was not changed. Landing and sign-in screens now use the shared palette through global presentation overrides.
- Files changed: `frontend/src/styles.scss`, `frontend/src/app/app.scss`, `frontend/src/app/app.html`, `frontend/src/app/app.ts`, and `frontend/src/app/features/workspace/workspace-page.component.ts`. No backend code, database schema/data, environment files, APIs, routes, or role guards changed.
- Verification run in the local frontend project using Node **v26.13.1** and npm **11.20.0**: `npm run build -- --output-path "$env:TEMP\ems-ui-redesign-build"` succeeded (Angular production bundle generated). `npm test -- --watch=false` succeeded (**1 test file, 16 tests**). The frontend contains one `*.spec.ts` file. No backend tests were needed or run. Browser-based visual review across all role accounts was not available in this pass, so spacing, mobile appearance, and per-role rendered states still need a manual visual walkthrough in the running app.

## Record Officer Class result export filters — 2026-12-04

- Updated the Record Officer **Class result export** form in `frontend/src/app/features/assessments/assessment-workspace.component.ts` (`.scss`) and `assessment-api.service.ts` to add **Grade level** (`All grade levels`) and **Section** (`All sections`) combo-boxes alongside **Academic year** in a 3-column responsive grid (`.report-filters-row`), populated from school-scoped `academicOptions` with cascading section filtering.
- Kept the assigned school read-only for Record Officers with no school selector and no client-supplied `school_id` sent on export; added loading, empty, retryable options-error, and `Blob` export-error states.
- Updated `Backend/app/Http/Controllers/Api/Assessments/AssessmentReportsController.php` (`classResults`) to derive the Record Officer's active school membership server-side when `school_id` is omitted, validate `academic_year_id`, `term_id`, `grade_level_id`, and `section_id` within that school (and section-to-grade-level consistency), filter published results (`assessment_result_batches.status = 'published'`), and preserve existing CSV columns and grading scale evaluation.
- Verification: `vendor/bin/pint --test` passed on `AssessmentReportsController.php` and `AssessmentReportsTest.php`; PHPUnit passed on `AssessmentReportsTest.php`, `RoleAuthorizationMatrixTest.php`, and `StudentRankingTest.php` against `ems_test_database` (**10 passed, 119 assertions**). Frontend `npm test` (**19 passed**, including `assessment-workspace-export.spec.ts`) and `npm run build` passed.

## Remove Attendance access from Record Officer role — 2026-12-04

- Removed **Attendance** from the Record Officer navigation menu in `frontend/src/app/app.ts` and removed `'record_officer'` from the `/attendance` route `data.roles` in `frontend/src/app/app.routes.ts` so `roleGuard` redirects Record Officers away from `/attendance` to `/workspace`.
- Removed Record Officer attendance UI sections (session recording, school attendance report, and teacher daily attendance) and API requests from `frontend/src/app/features/attendance/attendance-workspace.component.ts` while keeping existing views and workflows intact for Teachers, Directors, Students, Parents, and Education Officers.
- Removed `'attendance.manage'` from `'record_officer'` in `Backend/database/seeders/EmsAccessControlSeeder.php` and detached `attendance.manage` / `attendance.review` from `record_officer` on seed without modifying unrelated roles or permissions.
- Enforced Record Officer denial (HTTP 403) across all backend attendance endpoints, models, requests, and policies without deleting attendance data or altering other roles' authorization:
  - `Backend/app/Policies/AttendanceSessionPolicy.php` & `Backend/app/Models/AttendanceSession.php` (`scopeVisibleTo`)
  - `Backend/app/Http/Requests/Attendance/RecordAttendanceRequest.php`
  - `Backend/app/Http/Controllers/Api/Attendance/StudentAttendanceController.php`
  - `Backend/app/Http/Controllers/Api/Attendance/SchoolAttendanceReportController.php`
  - `Backend/app/Policies/TeacherAttendanceRecordPolicy.php`, `Backend/app/Models/TeacherAttendanceRecord.php` (`scopeVisibleTo`), and `Backend/app/Http/Requests/Attendance/RecordTeacherAttendanceRequest.php`
- Updated and added tests in `Backend/tests/Feature/Attendance/RecordAttendanceTest.php`, `Backend/tests/Feature/Attendance/TeacherAttendanceTest.php`, and `frontend/src/app/features/students/student-registration-workflows.spec.ts`.
- Verification:
  - Backend Pint (`vendor/bin/pint --test` across all 11 changed PHP files in `ems-backend-1`): **PASS**.
  - Backend PHPUnit against `ems_test_database` (`tests/Feature/Attendance`, `tests/Feature/RegionalAttendanceReportTest.php`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`): **24 passed (203 assertions)**.
  - Frontend Vitest (`npm test`): **2 test files, 19 passed (19)**.
  - Angular production build (`npm run build`): **passed** (`D:\EMS\frontend\dist\ems`).
  - No databases/volumes were reset, no attendance records were deleted, and no environment files were changed.

## Remove Assignments access from Record Officer role — 2026-12-04

- Removed **Assignments** from the Record Officer navigation menu in `frontend/src/app/app.ts` and removed `'record_officer'` from `/assignments` route `data.roles` in `frontend/src/app/app.routes.ts` so `roleGuard` redirects Record Officers away from `/assignments` to `/workspace`.
- Added a defensive Record Officer guard in `frontend/src/app/features/assignments/assignment-workspace.component.ts` so it does not trigger assignment API requests if instantiated directly for a Record Officer-only user, while keeping Teacher, Director, Student, and Parent workflows untouched.
- Removed `'assignments.view_school'` from `'record_officer'` in `Backend/database/seeders/EmsAccessControlSeeder.php` and detached `assignments.view_school` / `assignments.manage` from `record_officer` on seed while preserving `assignments.manage` on `teacher`, `assignments.view_school` on `director`, and all unrelated Record Officer permissions.
- Enforced Record Officer denial (`403`) in `Backend/app/Http/Controllers/Api/Assignments/AssignmentController.php` (`index`, `store`, `update`, `destroy`, `publish`, `submissions`, `grade`, plus existing `403` on `submit`) and removed `'record_officer'` from `visibleTo()`.
- Added focused tests in `Backend/tests/Feature/Assignments/AssignmentWorkflowTest.php` and `frontend/src/app/features/students/student-registration-workflows.spec.ts`.
- Verification:
  - Backend Pint (`vendor/bin/pint --test` on `EmsAccessControlSeeder.php`, `AssignmentController.php`, and `AssignmentWorkflowTest.php`): **PASS**.
  - Backend PHPUnit against `ems_test_database` (`tests/Feature/Assignments/AssignmentWorkflowTest.php`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`): **4 passed (99 assertions)**.
  - Frontend Vitest (`npm test`): **2 test files, 20 passed (20)**.
  - Angular production build (`npm run build`): **passed** (`D:\EMS\frontend\dist\ems`, initial total `314.32 kB`).
  - No databases/volumes were reset, no assignment/submission records were deleted, and no environment files were changed.

## Timetable options loading, school-scope derivation, and Sunday removal — 2026-12-04

- **Causes found**:
  - `TimetableWorkspaceComponent` previously initialized `draft.academic_year_id` to `null` (`Choose year`) without auto-selecting the current academic year, leaving dependent `Term`, `Class, section and subject`, and `Assigned teacher` selectors empty until manually changed; `Refresh` did not reload school options; options loading had no dedicated loading, empty, or retryable error states (errors could be overwritten by concurrent `load()`); dependent selectors relied on non-signal object properties under Zoneless Angular; and the Record Officer UI sent client-supplied `school_id` on options, list, create, and update requests.
  - Read-only inspection of `ems_database` (`Menelik`, school `5`) also confirmed `academic_years` (`2026-2027`), 13 `school_classes`, 37 `sections`, and 1 active `teacher` exist, while `subjects`, `class_subjects`, `teacher_assignments`, and `terms` currently have `0` rows—making clear empty-state messages necessary when no subject/teacher assignments exist yet.
  - Both frontend weekday selectors (`WEEKDAYS`) and backend `TimetableController::validateSchedule` (`between:1,7`) previously allowed Sunday (`7`).
- **Backend changes**:
  - Extracted shared `Backend/app/Services/Academics/AcademicOptionsService.php` (reused by `AcademicStructureController::options` and new `TimetableController::options` at `GET /api/timetables/options`).
  - Updated `Backend/app/Http/Controllers/Api/Timetables/TimetableController.php` and `Backend/routes/api.php` so Record Officers' school scope is derived server-side from their single active school membership on `options`, `index`, `store`, and `update` (omitting requirement for client `school_id` and rejecting mismatched `school_id` with `404`), while preserving existing Director/Teacher/Student/Parent/Education Officer behavior.
  - Updated `TimetableController::validateSchedule` weekday rule from `between:1,7` to `between:1,6` to reject Sunday (`7`) on create and update while keeping existing timetable rows intact.
- **Frontend changes**:
  - Updated `frontend/src/app/features/timetables/timetable-api.service.ts` (`options()` endpoint, optional `school_id` on `TimetablePayload`) and `timetable-workspace.component.ts` to load Record Officer options via `GET /api/timetables/options` and list/create/update without sending `school_id`, auto-select the active/current academic year, refresh dependent selectors reactively with signals (`draftRevision` + `computed`), display explicit loading/empty/retryable error states, reload options on Refresh, and remove Sunday (`7`) from both Weekday filter (keeping `All days`) and form Weekday selector (preserving `'Sunday'` display text if historical rows exist).
- **Tests & verification**:
  - Added backend tests in `Backend/tests/Feature/Timetables/TimetableWorkflowTest.php` and frontend Vitest tests in `frontend/src/app/features/timetables/timetable-workspace.spec.ts`.
  - Backend Pint (`vendor/bin/pint --test` on `AcademicOptionsService.php`, `AcademicStructureController.php`, `TimetableController.php`, `routes/api.php`, `TimetableWorkflowTest.php`): **PASS** (5 files).
  - Backend PHPUnit against `ems_test_database` (`tests/Feature/Timetables`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`): **7 passed (109 assertions)**.
  - Frontend Vitest (`npm test`): **3 test files, 22 passed (22)**.
  - Angular production build (`npm run build`): **passed** (`D:\EMS\frontend\dist\ems`, initial total `314.32 kB`).

## Record Officer persistent demo dataset — 2026-12-04

- **Files added**:
  - `Backend/database/seeders/RecordOfficerDemoDatasetSeeder.php`: Idempotent, transaction-wrapped seeder targeting only `ems_database` (or `ems_test_database` under `testing`), using `Mail::fake()` so no real emails or Mailpit messages are sent, and creating synthetic `@ems-demo.test` records inside the active Record Officer's assigned school (`Menelik`, `school_id = 5`) without altering existing users or records.
  - `Backend/tests/Feature/RecordOfficerDemoDatasetSeederTest.php`: Verifies idempotent double-seeding, zero sent emails, `.test` domain accounts, and Record Officer API endpoints on `ems_test_database`.
- **Demo dataset populated in `ems_database` (`Menelik`, school `5`)**:
  - **Academic years & terms**: Kept existing `2026-2027` (`id: 53`, current active) and added `2025-2026` (`closed`) + `2027-2028` (`active`, non-current), plus 3 terms (`2025-2026 Term 1` closed; `2026-2027 Term 1` and `Term 2` active).
  - **Subjects, teachers & assignments**: 5 subjects (`DEMO-MATH`, `DEMO-ENG`, `DEMO-BIO`, `DEMO-CHEM`, `DEMO-HIST`), 5 teacher accounts (`DEMO-T-001`..`DEMO-T-005`), 15 `ClassSubject` links, and 15 `TeacherAssignment` records across `Class 7 / A`, `Class 8 / A`, and `Class 9 / A`.
  - **Students & enrollments**: 30 synthetic students (`DEMO-ST-001`..`DEMO-ST-030`), 10 per section (`Class 7 / A`, `Class 8 / A`, `Class 9 / A`), with 30 active `2026-2027` enrollments (`24` with `.test` user accounts, `6` without user accounts) and 3 completed `2025-2026` `Class 6 / A` enrollments (`DEMO-ST-001`..`DEMO-ST-003`).
  - **Parents**: 10 synthetic parent accounts (`demo.parent.01..10@ems-demo.test`) linked to 15 eligible students (5 multi-child parents with 2 students each, 5 single-child parents), leaving 15 demo students unlinked for Parent registration testing.
  - **Same-school promotions**: 3 approved promotion records (`DEMO-ST-001`..`DEMO-ST-003` from `2025-2026` Grade 6 to `2026-2027` Grade 7).
  - **Grading scale, assessments, marks & rankings**: 1 active `Menelik Standard Scale` (A–F), 6 Term 1 published assessments with result batches and marks across all 3 cohorts (including tied top scores on `DEMO-ST-021`/`DEMO-ST-022`, incomplete marks on `DEMO-ST-010`, and no marks on `DEMO-ST-020`), 3 Term 2 draft assessments, and 2 historical Grade 6 assessments (`1 approved` batch, `1 submitted` batch) so full-year and Term 1 rankings consistently return 28 ranked demo students and 2 unranked demo students (+1 pre-existing unranked student).
  - **Documents & ID cards**: 8 student documents (`3 verified`, `3 pending`, `2 rejected` with valid placeholder PDFs on `local` private disk) and 17 ID cards (`15 active` for `DEMO-ST-001`..`DEMO-ST-015`, `2 revoked` historical cards; `DEMO-ST-016`..`DEMO-ST-030` left unissued).
  - **Timetables, exam schedules & announcements**: 12 conflict-free timetable entries across Monday–Saturday (`weekday 1..6`, no Sunday: `6 approved`, `2 pending`, `2 draft`, `2 rejected`), 8 exam schedules (`3 approved`, `2 pending`, `2 draft`, `1 rejected`), and 3 school announcements.
- **Omitted workflows**:
  - Cross-school transfers (the live database has only one school, `Menelik`, and the Record Officer must remain single-school scoped).
  - Attendance, Assignments, and Regional Reporting records (`0` rows created; Record Officer is unauthorized for these modules).
- **Verification**:
  - Connected DB verified as `ems_database` via `php artisan db:show --counts` before seeding; seeder ran twice cleanly (`1,593 ms` then `968 ms`) with identical pre/post-run-2 row counts and `0` emails in Mailpit (`http://localhost:8025/api/v1/messages`).
  - Live read-only HTTP kernel checks as Record Officer user `101` against `ems_database` returned `200` for `/api/auth/me`, `/api/students`, `/api/students/parent-registration-options`, `/api/students/school-parents`, `/api/teachers`, `/api/schools/5/academic-options`, `/api/timetables/options`, `/api/timetables`, `/api/exam-schedules`, `/api/student-mobility`, `/api/schools/5/id-cards/bulk`, `/api/rankings`, `/api/assessments/reports/class-results`, `/api/communication/announcements`, `/api/grading-scales`, `/api/schools/5/students/roster/export`, `/api/students/{id}/documents`, and `/api/student-documents/{id}/download`, and `403` for `/api/attendance/sessions` and `/api/assignments`.
  - Backend Pint (`vendor/bin/pint --test` on `RecordOfficerDemoDatasetSeeder.php` and `RecordOfficerDemoDatasetSeederTest.php`): **PASS** (2 files).
  - Full Backend PHPUnit suite against `ems_test_database`: **118 passed (1,114 assertions)**.
  - Frontend Vitest (`npm test`): **3 test files, 22 passed (22)**.
  - Angular production build (`npm run build`): **passed** (`D:\EMS\frontend\dist\ems`, initial total `314.32 kB`).

## Complete connected multi-role demo dataset — 2026-12-04

- **Files added / fixed**:
  - `Backend/database/seeders/FullEmsDemoDatasetSeeder.php`: Idempotent seeder targeting `ems_database` (`ems_test_database` under `testing`), calling `RecordOfficerDemoDatasetSeeder` first and adding connected Attendance, Assessment workflow history, Assignments & submissions, student-scoped Messages & database Notifications, and Regional Reporting data using `Mail::fake()` (zero real emails sent, existing users untouched).
  - `Backend/tests/Feature/FullEmsDemoDatasetSeederTest.php`: Verifies idempotent double-seeding, `Mail::assertNothingSent()`, and authorized + unauthorized (`403`) endpoints across Director, Teacher, Student, Parent, Record Officer, Education Officer, and System Admin on `ems_test_database`.
  - `Backend/app/Http/Controllers/Api/Assessments/AssessmentOptionsController.php`: Fixed `TypeError` (`HasMany` vs `Builder` type-hint on eager-load closure for `academicYear.terms`) that previously caused HTTP `500` on `GET /api/assessments/options` for Teachers.
- **Additional connected records populated in `ems_database` (preserving existing 30 demo students, 5 demo teachers, 10 demo parents, and all 7 non-demo accounts)**:
  - **Attendance (`attendance_sessions`: 6, `attendance_records`: 60)**: 3 `approved` sessions (`2026-11-30`, `2026-12-01`, `2026-12-02` across `daily`/`periodic`), 1 `submitted` session awaiting Director review, 1 `draft` session, and 1 `rejected` session with review note; 10 student marks (`present`, `absent`, `late`, `excused`) per session.
  - **Assessment workflow events (`assessment_workflow_events`: 21)**: `submitted`, `approved`, and `published` audit trail entries for the seeded DEMO result batches.
  - **Assignments & submissions (`assignments`: 6, `assignment_submissions`: 9)**: 4 `published` assignments across `Class 7/A`, `Class 8/A`, and `Class 9/A` + 2 `draft` assignments; 5 `graded` submissions (scores + feedback) and 4 `submitted` submissions awaiting grading.
  - **Messages & notifications (`messages`: 7, `notifications`: 42 -> 49)**: Student-scoped `Teacher <-> Parent` and `Teacher <-> Student` conversations (read & unread) plus 7 `EmsMessageNotification` database notifications.
  - **Regional reporting (`regional_reporting_periods`: 3, `regional_subjects`: 5, `school_term_reporting_periods`: 1, `school_subject_regional_subjects`: 4, `regional_reporting_audit_events`: 1)**: `2026-2027 Term 1` & `Term 2` (`active`) + `2025-2026 Term 3` (`archived`) in `Addis Ababa`; 4 active regional subjects mapped (`DEMO-MATH`, `DEMO-ENG`, `DEMO-BIO`, `DEMO-CHEM`) + 1 `inactive` regional subject (`REG-CIV`); `2026-2027 Term 1` mapped while `Term 2` and `DEMO-HIST` remain unmapped to demonstrate exclusion transparency.
- **Role visibility & authorization boundaries verified on `ems_database`**:
  - **System Admin (`admin@ems.local`)**: `200` on `/api/admin/accounts` & `/api/admin/accounts/audit`; `403` on `/api/students`, `/api/communication/announcements`, `/api/regional-reporting/periods`.
  - **Record Officer (`dawitjohn07@gmail.com`)**: `200` on Students, Teachers, Timetables, Exam schedules; `403` on `/api/attendance/sessions` and `/api/assignments`.
  - **Director (`dawityohans2026@gmail.com`)**: `200` on `/api/attendance/sessions` (`6`), `/api/attendance/reports/school-summary`, `/api/assessments/review?status=submitted` (`1`), `/api/assessments/review?status=approved` (`1`), and `/api/regional-reporting/schools/5/term-mappings`.
  - **Education Officer (`dawit.-4173-16@aau.edu.et`)**: `200` on `/api/regional-reporting/periods`, `summary`, `attendance-summary`, and `/api/communication/announcements`; `403` on `/api/students`.
  - **Teacher (`demo.teacher.math@ems-demo.test`)**: `200` on `/api/assessments/options` (`3` assignments), `/api/attendance/sessions` (`6`), `/api/assignments` (`2`), `/api/communication/messages` (`3`), `/api/communication/announcements` (`3`).
  - **Student (`demo.student.001@ems-demo.test`)**: `200` on `/api/results/me`, `/api/assignments` (`2`), `/api/timetables` (`2`), `/api/exam-schedules` (`1`), `/api/communication/announcements` (`2`), `/api/communication/messages` (`1`).
  - **Parent (`demo.parent.01@ems-demo.test`)**: `200` on `/api/results/children` (`2`), `/api/assignments` (`2`), `/api/timetables` (`2`), `/api/communication/announcements` (`2`), `/api/communication/messages` (`3`).
- **Omitted / incomplete workflows**:
  - Cross-school transfers remain `0` because `ems_database` contains one school (`Menelik`).
  - `teacher_attendance_records`, `assessment_mark_corrections`, and `assessment_mark_changes` remain `0` (unused / optional post-publish correction workflow).
  - Live Chrome visual UI inspection was not run (Chrome remote debugging unavailable).
- **Verification**:
  - `FullEmsDemoDatasetSeeder` ran twice against `ems_database` (`1,285 ms` then `1,365 ms`) with identical table counts and `0` emails in Mailpit (`http://localhost:8025/api/v1/messages`).
  - Backend Pint (`vendor/bin/pint --test` on `AssessmentOptionsController.php`, `FullEmsDemoDatasetSeeder.php`, `FullEmsDemoDatasetSeederTest.php`): **PASS** (3 files).
  - Full Backend PHPUnit suite against `ems_test_database`: **119 passed (1,144 assertions)**.
  - Frontend Angular production build (`npm run build`): **PASS** (`319.76 kB` initial total).
  - Frontend Vitest (`npm test -- --watch=false`): **3 test files, 22 passed (22)**.


## Cross-user workflow audit and confirmed defect fixes — 2026-12-04

- **Scope**: End-to-end audit of all 12 existing cross-user workflows (`UI -> API service -> routes -> controller/request/policy -> DB/notifications -> recipient UI/API + unauthorized denials`). No new features, workflows, roles, permissions, or delivery channels were added.
- **Confirmed defects fixed**:
  1. **`Backend/app/Http/Controllers/Api/Assessments/AssessmentMarksController.php` (`roster()`)**: Replaced invalid `where('school_id', $assessment->school_id)` on `student_enrollments` with `whereHas('student', fn ($query) => $query->where('school_id', $assessment->school_id))` to eliminate the HTTP 500 PostgreSQL `Undefined column` crash when Teachers click **Enter marks**.
  2. **`Backend/app/Http/Controllers/Api/Assignments/AssignmentController.php`, `Backend/app/Http/Resources/Assignments/AssignmentResource.php`, and new `Backend/app/Http/Resources/Assignments/AssignmentSubmissionResource.php`**: Shaped `submit()`, `submissions()`, and `grade()` responses to return `{ id, student_enrollment_id, student: { id, registration_number, name }, answer, status, submitted_at, score, feedback, graded_at }` matching Angular `AssignmentWorkspaceComponent` (`submission.student.name`), fixing the Teacher submission grading crash while preserving `'9.00'` score formatting.
  3. **`Backend/app/Http/Controllers/Api/Assessments/AssessmentReviewController.php` (`index()`)**: Added `'marks.studentEnrollment.student'` to eager loading so the Director review queue displays actual submitted mark counts instead of `0 student marks`.
  4. **`Backend/app/Http/Controllers/Api/CommunicationController.php` (`announcements()`, `accessibleSchoolIds()`, `notifySchoolAudience()`)**: Included `created_by = $user->id` within the caller's active school scope on `announcements()` so publishing Directors/Record Officers see their own announcements; restricted `school_user` announcement scoping to staff roles (`teacher`, `record_officer`, `director`) and matched `notifySchoolAudience()` by role so Parents only see and receive notifications for schools with their currently linked children (preventing old-school leakage after transfers).
  5. **`frontend/src/app/features/communication/communication-api.service.ts`**: Normalized raw Laravel paginator payloads (`total`, `current_page`, `last_page`) into `meta` in `announcements()` and `messages()`, preventing `TypeError` on `data.announcements.meta.total` on the Education Officer dashboard (`WorkspacePageComponent`).
  6. **`frontend/src/app/features/students/student-mobility.component.ts`**: Added `canReviewTransfer(item)` so Approve/Reject transfer buttons render only for source-school Directors (`from_school_id`), hiding dead 404 buttons from destination-school Directors.
  7. **`frontend/src/app/features/attendance/attendance-workspace.component.ts`**: Added `sectionEnrollments(student)` filtering `enrollments` to `section_id === this.sectionId` across template rendering, `loadRoster()`, and `createSession()`, preventing duplicate rows and HTTP 422 errors for students with multiple active enrollments.
- **Tests added**:
  - `Backend/tests/Feature/CrossUserWorkflowsAuditTest.php`
  - `frontend/src/app/features/communication/cross-user-workflows.spec.ts`
- **Verification**:
  - Verified test DB identity: `ems_test_database`. `ems_database` and Docker volumes were not altered or reset.
  - Backend Pint (`vendor/bin/pint --test` on all 7 modified/added PHP files): **PASS (7 files)**.
  - Backend `CrossUserWorkflowsAuditTest` on `ems_test_database`: **4 passed (130 assertions)**.
  - Full Backend PHPUnit suite on `ems_test_database`: **118 passed, 5 failed (1,221 assertions)** — all 5 failures are in `Tests\Feature\Auth\AuthAccountWorkflowTest` due to pre-existing uncommitted local modifications in `Backend/app/Http/Controllers/Api/AccountManagementController.php` (timestamped `2026-12-04 14:49:35`, outside audit scope and left untouched pending user confirmation).
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **4 test files, 25 passed (25)**.
  - Frontend production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (`319.76 kB` initial total).
- **Unverified**: Live interactive browser walkthrough across all 7 roles and live external SMTP delivery.


## Timetable visibility, Student/Parent weekly planner, and Dawit Yohans demo section — 2026-12-04

- **Root causes found**:
  - **Student/Parent/Teacher identity & data gap in `ems_database`**: Confirmed a single match for **Dawit Yohans Gebre** (`students.id = 257`, `UGR/4343/19`, `users.id = 528`, `dawityohansgebre@gmail.com`, `Menelik` `school_id = 5`, active enrollment `id = 261` in `Grade 6 / Class 6 / Section B` `section_id = 71`, `2026-2027` `academic_year_id = 53`), linked exclusively to Parent **john Gebre** (`parents.id = 28`, `users.id = 531`, `dawityohansg@gmail.com`). Prior demo seeders populated only `Class 7 / A`, `Class 8 / A`, and `Class 9 / A` (`DEMO-T-001..005`), leaving `section_id = 71` and existing `Teacher physics` (`teachers.id = 260`, `ydawit147@gmail.com`) with `0` `class_subjects`, `0` `teacher_assignments`, `0` `timetables`, `0` `assignments`, `0` `assessments`, and `0` `attendance_sessions`.
  - **Timetable visibility & pagination**: `TimetableController::visibleTo()` previously required `academics.manage` for both Record Officer and Director list queries even though `options()`, `authorizeManage()`, and `authorizeReview()` accept `timetables.manage` / `timetables.review`. `TimetableWorkspaceComponent::load()` also omitted `per_page: 100` (defaulting to 50) and rendered a flat staff table for Students and Parents.
  - **Parent results UX**: `AssessmentWorkspaceComponent::refresh()` did not auto-select the first linked child on initial load (unlike `AttendanceWorkspaceComponent`), leaving Parent results empty until manually picked in the dropdown.
- **Code changes**:
  - `Backend/app/Http/Controllers/Api/Timetables/TimetableController.php`: aligned `visibleTo()` so Record Officers with `timetables.manage || academics.manage` and Directors with `timetables.review || academics.manage` list their active school's timetables while preserving all Teacher, Student, Parent, and Education Officer approval/scope restrictions and Mon–Sat validation.
  - `frontend/src/app/features/timetables/timetable-workspace.component.ts` and new `frontend/src/app/features/timetables/timetable-workspace.component.scss`: added `per_page: 100` on `load()`, added a concise manager note clarifying that entries appear to Teachers/Students/Parents after Director approval, and upgraded the Student and Parent view into a responsive Mon–Sat weekly planner with work days across the top, times along the right side of the grid, light distinct accessible subject color tones with consistent subject-to-color mapping and legend, readable cards (subject, start–end time, class/section, teacher), and a mobile day-by-day agenda view (Sunday excluded).
  - `frontend/src/app/features/assessments/assessment-workspace.component.ts`: auto-selected and loaded the first linked child's published results when a Parent opens `/assessments`.
- **Clearly identifiable local demo data added to `ems_database` (preserving all existing records)**:
  - Added idempotent seeder `Backend/database/seeders/DawitYohansDemoSectionSeeder.php` (verified `current_database() === 'ems_database'`, `Mail::fake()`, zero edits to existing user/student/parent/enrollment rows, verified identical counts across two consecutive runs):
    - `5` `class_subjects` & `5` `teacher_assignments` in `Grade 6 / Class 6 / B` (`section_id = 71`), including `Physics` (`DEMO-PHY`) assigned to `Teacher physics` (`teacher_id = 260`) plus `Mathematics`, `English`, `Biology`, and `History`.
    - `15` conflict-free Mon–Sat timetables (`14` `approved` + `1` `pending`, `0` Sunday).
    - `4` `[Demo]` assignments (`3` `published` + `1` `draft`) and `2` submissions (`1` `graded`, `1` `submitted`).
    - `4` `[Demo]` Term 1 assessments (`3` `published` with `87%` overall across Physics/Mathematics/English + `1` `submitted` awaiting publication) with workflow history and `Demo sample:` mark feedback.
    - `6` `[Demo]` attendance sessions & records (`4` `approved`, `1` `submitted`, `1` `draft`).
- **Tests & verification**:
  - Added `Backend/tests/Feature/TimetableAndStudentScopeVisibilityTest.php` and expanded `frontend/src/app/features/timetables/timetable-workspace.spec.ts` and `frontend/src/app/features/communication/cross-user-workflows.spec.ts`.
  - Backend Pint (`vendor/bin/pint --test` on `TimetableController.php`, `DawitYohansDemoSectionSeeder.php`, `TimetableAndStudentScopeVisibilityTest.php`): **PASS (3 files)**.
  - Backend PHPUnit against verified `ems_test_database` (`TimetableAndStudentScopeVisibilityTest.php`, `Timetables`, `CrossUserWorkflowsAuditTest.php`, `Assignments`, `Assessments`, `Attendance`): **50 passed (538 assertions)**.
  - Live read-only API role check against `ems_database`:
    - `dawitjohn07@gmail.com` (`record_officer`): `27` timetables (`200`), `403` on assignments/attendance.
    - `dawityohans2026@gmail.com` (`director`): `27` timetables, `10` assignments, `12` attendance sessions, `5` attendance records for Dawit.
    - `ydawit147@gmail.com` (`teacher` — Teacher physics): `4` approved timetables, `2` assignments, `1` teaching assignment, `6` attendance sessions.
    - `dawityohansgebre@gmail.com` (`student` — Dawit Yohans Gebre): `14` approved Mon–Sat timetables, `3` published assignments, `3` published assessments/subjects (`87%` overall) on results & transcript, `5` submitted/approved attendance records.
    - `dawityohansg@gmail.com` (`parent` — john Gebre): `14` approved timetables, `3` published assignments, `1` linked child (`257`), `3` published assessments/subjects (`87%` overall) on results & transcript, `5` attendance records.
    - `dawit.-4173-16@aau.edu.et` (`education_officer`): `20` approved timetables.
    - Unrelated `demo.student.001@ems-demo.test` and `demo.parent.01@ems-demo.test`: `404` on `/api/results/students/257`, `/api/results/students/257/transcript`, and `/api/attendance/students/257/records`, and `0` visibility into `section_id = 71` timetables/assignments.
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **4 test files, 27 passed (27)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (`320.02 kB` initial total).
- **Not tested**: Live interactive browser walkthrough across logged-in role sessions (automated Vitest DOM/component assertions and live backend kernel API checks were run instead).


## Exam Schedules, Student Documents, ID Card redesign, and visible Demo label cleanup — 2026-12-04

- **Persisted records added to `ems_database` (verified `current_database() === 'ems_database'`, `MAIL_MAILER=array`, zero duplicates across two consecutive runs)**:
  - Updated `Backend/database/seeders/DawitYohansDemoSectionSeeder.php`:
    - **Exam Schedules** for `Grade 6 / Class 6 / Section B` (`section_id = 71`, `Menelik` `school_id = 5`, `2026-2027` `academic_year_id = 53`): added `6` conflict-free schedules (`3` `approved` — Physics with `Teacher physics`, Mathematics, English; `1` `pending` Biology; `1` `draft` History; `1` `rejected` Mathematics with review note). Total in `ems_database`: `14` (`6 approved`, `4 pending`, `2 draft`, `2 rejected`).
    - **Student Documents** for Dawit Yohans Gebre (`students.id = 257`, `UGR/4343/19`): added `3` private PDF documents stored on `Storage::disk('local')` (`verified` birth certificate, `pending` previous transcript, `rejected` medical record with review note; non-official sample text retained inside synthetic PDFs). Total in `ems_database`: `11` (`4 verified`, `4 pending`, `3 rejected`), all `11` backing files verified present on disk.
    - **Student ID Cards**: added replacement history (`EMS-5-UGR434319-R1` `revoked`) and active card (`EMS-5-UGR434319-01` `active`) for Dawit (`257`), plus `5` bulk-issued active cards (`EMS-5-BULK-016..020`) for `DEMO-ST-016..020` (leaving `DEMO-ST-021..030` unissued for live bulk UI testing). Total in `ems_database`: `24` (`21 active`, `3 revoked`).
- **Safe visible `"Demo"` / `"Mock"` wording cleanup**:
  - Updated `Backend/database/seeders/RecordOfficerDemoDatasetSeeder.php`, `Backend/database/seeders/FullEmsDemoDatasetSeeder.php`, and `Backend/database/seeders/DawitYohansDemoSectionSeeder.php` to strip `"DEMO "` / `"[Demo] "` / `"Demo sample"` prefixes from visible seeded titles, feedback, notes, document display filenames (`demo-st-*` -> `student-*`), and ID card numbers (`EMS-5-DEMO-*` -> `EMS-5-2026-*`), renaming existing seeded rows in place without duplicating records.
  - Preserved internal traceability keys (`DEMO-ST-001..030`, `DEMO-T-001..005`, `DEMO-MATH..HIST`, `@ems-demo.test`), non-official sample disclosure comments inside synthetic PDFs, and all real user records (including `announcements.id = 4` `"Testing"` and `messages.id = 1` containing `"demonstrated"`).
- **Student ID Card redesign & authorized enrollment context (screen + print)**:
  - `Backend/app/Http/Controllers/Api/Students/StudentRecordsController.php` and `Backend/app/Http/Resources/Students/StudentIdCardResource.php`: eager-loaded the student's active enrollment (`academicYear`, `schoolClass.gradeLevel`, `section`) on single and bulk ID card responses so authorized viewers receive `student.academic_year`, `student.grade`, `student.school_class`, and `student.section` without expanding permissions.
  - `frontend/src/app/features/students/student-records-api.service.ts`, `frontend/src/app/features/students/student-records.component.ts`, new `frontend/src/app/features/students/student-records.component.scss`, and `frontend/src/styles.scss`:
    - Redesigned single and bulk `.school-id-card` cards with an evergreen header, gold accent bar, neutral school monogram emblem, validity status badge (`Active` / `Expired` / `Revoked`), neutral portrait photo placeholder with student initials, student full name, grade/section & academic year pills (avoiding duplicate `"Section Section"` prefixes), registration number, card number, issued/expiry dates, and issuer footer — using only existing authorized data (no unsupported identity fields, no QR verification feature).
    - Fixed `@media print` under `body.ems-id-card-printing` so card headers and badges print crisply in a 2-column layout without hiding school names.
    - Auto-selected and loaded the first linked child's documents and ID card when a Parent opens `/student-records`.
- **Tests & verification**:
  - Expanded `Backend/tests/Feature/TimetableAndStudentScopeVisibilityTest.php` and added `frontend/src/app/features/students/student-records.component.spec.ts`.
  - Backend Pint (`vendor/bin/pint --test`, 6 files): **PASS (6 files)**.
  - Backend PHPUnit on `ems_test_database` (`TimetableAndStudentScopeVisibilityTest`, `StudentRecordsTest`, `ExamScheduleWorkflowTest`, `RecordOfficerDemoDatasetSeederTest`, `FullEmsDemoDatasetSeederTest`, `CrossUserWorkflowsAuditTest`): **19 passed (390 assertions)**.
  - Live read-only role access matrix against `ems_database`:
    - `record_officer` (`dawitjohn07@gmail.com`): `14` exam schedules (all 4 statuses), `3` Dawit docs + PDF download (`storage_path` hidden), Dawit active ID card with `2026-2027` / `Grade 6` / `B`, `21` bulk active ID cards.
    - `director` (`dawityohans2026@gmail.com`): `14` exam schedules, `3` Dawit docs + PDF download, Dawit active ID card; `403` on bulk ID cards endpoint.
    - `teacher` (`ydawit147@gmail.com`): `1` approved Physics exam schedule for assigned section `71`; `404` on Dawit docs/download/ID card, `403` on bulk ID cards.
    - `student` (`dawityohansgebre@gmail.com`) and linked `parent` (`dawityohansg@gmail.com`): `3` approved exams for section `71`, `3` Dawit docs + PDF download, Dawit active ID card (`EMS-5-UGR434319-01`); `404` on other student's doc download; `403` on bulk ID cards.
    - `education_officer` (`dawit.-4173-16@aau.edu.et`): `6` approved exam schedules across school; `404` on student docs/ID cards; `403` on bulk ID cards.
    - Unrelated `demo.student.001@ems-demo.test` and `demo.parent.01@ems-demo.test`: `1` approved Grade 7 exam only; `404` on Dawit docs/download/ID card; `403` on bulk ID cards.
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **5 test files, 29 passed (29)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (`320.19 kB` initial total).
- **Not tested**: Live interactive browser click-through and physical print preview across logged-in sessions (verified via Vitest DOM assertions, production build, PHPUnit, and live backend kernel role checks instead).


## Exam Schedule learner table, Record Officer forms/CSV export, timetable conflicts, Students card order, and localized feedback — 2026-12-05

- **Confirmed causes diagnosed from code and `ems_database`**:
  - **Exam Schedule learner view**: `ExamScheduleWorkspaceComponent` rendered staff-only `Status` and `Actions` columns for Students and Parents with plain monochrome table rows.
  - **Empty Assessment Results CSV exports**: `ems_database` contains `60` published marks in `2026-2027` (`academic_year_id = 53`, `Term 1`, Grades 6B/7A/8A/9A), `0` published marks in `2027-2028` (`id = 242`), and `0` published marks in `2025-2026` (`id = 241`, where historical batches are `approved`/`submitted`, not `published`). `AcademicOptionsService` sorts years descending so `2027-2028` appeared first, while `AssessmentWorkspaceComponent` left `report.academic_year_id = null` with no `(current)` marker and silently downloaded a header-only CSV claiming success when 0 rows matched. `AssessmentReportsController::classResults` also lacked `whereNull('students.deleted_at')` and a row-count header.
  - **Record Officer Timetable & Exam Schedule selectors**: `ExamScheduleWorkspaceComponent` started with `draft.academic_year_id = null` (so both `Class / section / subject` and `Assigned teacher` were empty on load), had no loading/error/empty states, and relied on `studentsApi.academicOptions(schoolId)` instead of `/api/timetables/options`. Both `TimetableWorkspaceComponent` and `ExamScheduleWorkspaceComponent` benefited from explicit `[ngModel]` / `(ngModelChange)` `$event` wiring, `(current)` year labeling, and auto-selecting the current active academic year.
  - **Timetable conflict enforcement**: `TimetableController::assertNoConflicts()` returned a generic message without identifying the conflicting subject/teacher/time, and `TimetableController::submit()` did not re-check conflicts when directly re-submitting a previously rejected entry. `TimetableWorkspaceComponent` had no client-side overlap check and surfaced errors in a distant page banner instead of inside `#timetable-entry-form`.
  - **Students page card order**: `StudentOperationsComponent` rendered the search/filter card above the student registration card instead of between registration and the authorized roster.
  - **Native browser dialogs & distant banners**: 7 Angular components used native `window.confirm` / `window.prompt` (including bulk/single ID card issuance and document rejection on `StudentRecordsComponent`) and showed form feedback in top-level page banners instead of beside the originating form/card.
- **Files added & changed**:
  - Backend:
    - `Backend/app/Http/Controllers/Api/Assessments/AssessmentReportsController.php`: added `whereNull('students.deleted_at')`, `X-Export-Row-Count`, and `Access-Control-Expose-Headers` on CSV exports.
    - `Backend/app/Http/Controllers/Api/Timetables/TimetableController.php`: enforced conflict validation on `submit()` as well as `store()`/`update()` and returned specific conflicting subject/teacher/day/time messages.
    - `Backend/tests/Feature/TimetableAndStudentScopeVisibilityTest.php`: added CSV export header/scope assertions and overlapping-subject + rejected-resubmission conflict tests.
  - Shared frontend helpers:
    - `frontend/src/app/shared/subject-tone.ts` (new): deterministic subject-to-tone mapping shared by Timetable and Exam Schedule.
    - `frontend/src/app/shared/confirm-dialog.component.ts` (new): reusable accessible modal confirmation & review-note dialog replacing all native browser `alert`/`confirm`/`prompt` calls.
  - Frontend workspaces & tests:
    - `frontend/src/app/features/timetables/exam-schedule-workspace.component.ts`, new `exam-schedule-workspace.component.scss`, new `exam-schedule-workspace.component.spec.ts`: removed `Status`/`Actions` columns for Students & Parents, styled desktop table & mobile cards with shared subject colors, fixed Record Officer selectors via `/api/timetables/options` with loading/error/empty states, replaced `window.prompt` with `<app-confirm-dialog>`, localized form/list feedback.
    - `frontend/src/app/features/timetables/timetable-workspace.component.ts` & `timetable-workspace.spec.ts`: shared `subjectToneFor()`, explicit `$event` select bindings, inline section/teacher overlap conflict detection and backend error display inside `#timetable-entry-form`, replaced native dialogs with `<app-confirm-dialog>`.
    - `frontend/src/app/features/assessments/assessment-workspace.component.ts` & `assessment-workspace-export.spec.ts`: auto-selected current active academic year with `(current)` label, parsed CSV row count to show populated count or clear inline empty-result notice inside `#class-result-export`, replaced all 4 native confirm/prompt dialogs with `<app-confirm-dialog>`, localized card feedback.
    - `frontend/src/app/features/students/student-operations.component.ts` & `student-registration-workflows.spec.ts`: reordered cards (`#student-registration` -> `#student-search-filters` -> `#student-roster-panel`) and localized feedback inside each card.
    - `frontend/src/app/features/students/student-records.component.ts` & `student-records.component.spec.ts`: replaced all 3 native confirm/prompt dialogs (including bulk ID card issuance) with `<app-confirm-dialog>` and localized feedback inside Documents, Single ID Card, and Bulk Issue cards.
    - `frontend/src/app/features/assignments/assignment-workspace.component.ts`, `frontend/src/app/features/attendance/attendance-workspace.component.ts`, `frontend/src/app/features/students/student-mobility.component.ts`, `frontend/src/app/features/students/class-management.component.ts`, `frontend/src/app/features/students/teacher-management.component.ts`, `frontend/src/app/features/communication/communication-workspace.component.ts`: replaced all remaining native browser dialogs with `<app-confirm-dialog>` and localized action feedback inside originating cards (`0` remaining `window.alert`/`confirm`/`prompt` calls in `frontend/src`).
- **Demo data added**: None needed — verified `ems_database` already had `60` published marks in `2026-2027` and `20` `class_subjects` with active teacher assignments for `Menelik` (`school_id = 5`).
- **Exact verification results**:
  - Laravel Pint (`vendor/bin/pint --test` on modified PHP files): **PASS (3 files)**.
  - Backend PHPUnit on `ems_test_database` (`TimetableAndStudentScopeVisibilityTest`, `Timetables`, `Assessments`, `Students`, `CrossUserWorkflowsAuditTest`, `RecordOfficerDemoDatasetSeederTest`, `FullEmsDemoDatasetSeederTest`): **61 passed (786 assertions)**.
  - Live read-only API check on `ems_database`: Record Officer CSV export `2026-2027` (`200`, `X-Export-Row-Count: 60`, `61` CSV lines), `2027-2028` (`200`, `X-Export-Row-Count: 0`, `1` line), `/api/timetables/options` (`200`, `20` `class_subjects` in `2026-2027`).
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **6 test files, 36 passed (36)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (`320.23 kB` initial total).
  - **Not tested**: Live authenticated browser viewport walkthrough of Student/Parent pages at desktop & mobile sizes (demo accounts use random 32-character hashes and real user passwords are not stored or altered; desktop table & mobile card layouts were verified via Vitest DOM assertions and responsive CSS `@media (max-width: 760px)`).


## Dashboard design-reference alignment and frontend watch diagnosis — 2026-12-07

- **Actual source and rendered-page comparison**:
  - Read `EMS-Interactive-Designwow.html` and inspected its workspace layout. The reference dashboard uses a prominent role-aware welcome hero, an approved timetable strip for Teacher/Student/Parent, role metrics, then a two-column work-links/announcement area.
  - Inspected the signed-in Student page at `http://localhost:4200/workspace`. It showed the earlier green hero, role metrics, and a full-width announcements card; there was no current-day timetable section or two-column lower layout. The hero existed in source above the screenshot’s scroll position, but its composition still differed from the reference.
  - Docker Desktop UI showed `ems-frontend-1` had been running for about 32 minutes and its last Angular bundle generation was at `2026-12-07T05:25:17Z`, before the dashboard edits. The screenshot after navigating to `/workspace` still rendered the previous page. This confirms the page currently served in this session did not include the new source changes.
- **Source changes made**:
  - `frontend/src/app/features/workspace/workspace-page.component.ts`: reshaped the welcome area, added a live “Today’s classes” section for Teachers, Students, and Parents, and added role-specific quick links that point to existing authorized routes. The timetable request asks for the current Monday–Saturday weekday only. Teacher and Student requests use authenticated identity scope; Parent requests use only student IDs returned by the authenticated parent’s linked-children endpoint, and backend authorization remains authoritative. No schedule rows or demo data are fabricated. The System Admin view remains limited to account/access management and receives no academic dashboard data.
  - `frontend/src/app/features/workspace/workspace-page.component.scss`: applied the reference’s purple/indigo workspace hero composition while retaining the EMS book illustration, readable role chips, responsive card layout, and the same six deterministic subject tones used in the timetable.
  - `docker-compose.yml`: added Angular dev-server polling (`--poll 1000`) so Windows-mounted source edits trigger rebuilds. The frontend dependency installation now runs only if the existing `node_modules/.bin/ng` is absent. This does not alter database services or volumes.
- **Timetable preservation**: `frontend/src/app/features/timetables/timetable-workspace.component.ts` and its subject color/card styling were not changed in this increment. The dashboard reuses the existing `subjectToneFor()` mapping.
- **Verification actually run**:
  - Local Angular development compilation (`npx ng build --configuration development --source-map=false`): **passed**, bundle generation complete.
  - Frontend Vitest (`npm test -- --watch=false`): **8 test files passed, 39 tests passed**.
  - Normal production build (`npm run build`): **not completed** because this environment could not resolve `fonts.googleapis.com` during Angular font inlining (`getaddrinfo ENOTFOUND fonts.googleapis.com`).
  - A diagnostic production compile with optimization disabled compiled Angular code but **failed the existing production budgets** (1.50 MB initial bundle vs 1 MB maximum, and workspace stylesheet 16.22 KB vs 16 KB maximum); it is not a passing production build.
  - `docker compose exec frontend npm run build`: **not run successfully**; this Codex shell was denied access to Docker Desktop’s named pipe (`permission denied: npipe:////./pipe/dockerDesktopLinuxEngine`). No container, database, or volume was changed by that attempt.
  - Browser reinspection confirmed the existing `localhost:4200` view remained stale. Therefore the new dashboard is source-implemented and locally compiled, but **not yet visually verified in the running Compose frontend**. The frontend-only Compose change also has not been applied to the running container from this session.
- **Next verification step**: From Windows PowerShell in `D:\EMS`, run `docker compose up -d --no-deps --force-recreate frontend`, then hard-refresh the Student dashboard (`Ctrl+Shift+R`). This recreates only the frontend service, reuses the existing `frontend_node_modules` volume, and does not touch PostgreSQL or application data. Confirm that the purple hero, book illustration, today’s approved subject cards, and two-column shortcuts/announcements render. Then run `docker compose exec frontend npm run build` and `docker compose exec frontend npm test -- --watch=false` if a production build remains desired after the browser check.
- **Remaining limitation**: This increment aligns the workspace dashboard composition. It does not establish a pixel-perfect visual audit of every feature page; the current frontend container must first rebuild from the updated source so those pages can be inspected accurately.

## Follow-up: refreshed dashboard and current verification — 2026-12-07

- Recreated only the Compose `frontend` service with `docker compose up -d --no-deps --force-recreate frontend` from the existing `D:\EMS` VS Code PowerShell terminal. Docker confirmed `Container ems-frontend-1 Started`; frontend logs showed `Application bundle generation complete` and the dev server listening on port 4200. PostgreSQL, backend, and volumes were not restarted or modified.
- Reloaded the already authenticated Student workspace in Chrome and visually confirmed the new purple/indigo hero, retained EMS book artwork, Monday class cards with Physics/Biology/Mathematics and their live timetable times, existing subject-color tones, metrics, role links, and announcements. The cards came from the authorized timetable API. This fixes the prior “no visible changes” issue: the Compose frontend had been serving an old bundle, and polling is now configured for Windows-mounted source changes.
- Current checks run against `D:\EMS\frontend`:
  - Focused workspace asset/dashboard test: **1 file passed, 2 tests passed**.
  - Full frontend Vitest suite: **7 files passed, 1 failed; 37 tests passed, 2 failed (39 total)**. Both failures are in the existing `assessment-workspace-export.spec.ts`: “handles loading, empty, and retryable error states clearly” observed a null error value, and the populated CSV export case observed no download click. These assessment export failures were not changed as part of the dashboard work and remain to be investigated separately.
  - Follow-up isolation check: the assessment export test file passed by itself (**4/4 tests**), then a clean full-suite rerun passed (**8 files, 39 tests passed**). The earlier two failures were transient under the first combined run; no assessment code was changed.
  - `npm run build`: **failed** while Angular attempted Google Fonts inlining because DNS lookup for `fonts.googleapis.com` returned `ENOTFOUND`. The build is not reported as passing.
- The browser check verified the Student workspace and Student timetable. The timetable showed all six weekdays, the right-side time column, and distinct subject-colored class cards without horizontal overflow at the observed desktop viewport (Chrome screenshot: 1272 × 675). Parent and Teacher dashboards and mobile layout were not visually rechecked during this follow-up. No backend checks were run; no backend source or database was changed.


## Email OTP Password Reset — 2026-12-07

- **Replaced reset-link password recovery with server-validated email OTP recovery** while preserving Sanctum authentication, `throttle:6,1` on public auth routes, existing mail configuration, environment files, encryption keys, and live database data (no migrations or destructive DB commands were run).
- **Backend changes**:
  - `Backend/app/Services/PasswordResetOtpService.php` (new): generates cryptographically secure 6-digit numeric OTPs (`random_int`), hashes codes with `Hash::make()` into existing `password_reset_tokens` (case-insensitive email lookup, normalized lowercase email key), enforces 10-minute expiration, replaces/invalidates prior codes on new requests, consumes valid codes atomically (`DB::transaction` + `lockForUpdate`) while clearing `temporary_password`, `must_change_password`, rotating `remember_token`, and invalidating existing `sessions`, enforces per-email (`3` / 10 min) and per-IP (`10` / 10 min) request rate limits plus per-email/IP verification rate limits (`5` / 15 min) and 5-strike code invalidation. Never exposes or logs OTPs.
  - `Backend/app/Mail/PasswordResetOtpMail.php` & `Backend/resources/views/emails/password-reset-otp.blade.php` (new): sends the time-limited, single-use 6-digit verification code via the existing Laravel mail configuration.
  - `Backend/app/Http/Controllers/Api/PasswordResetController.php` & `Backend/routes/api.php`: switched `POST /api/auth/password/forgot` to `sendCode` returning an identical generic `202` message for active, inactive, and unknown emails; switched `POST /api/auth/password/reset` to validate `email`, 6-digit `otp`, and confirmed `password` (`min:12`) on the server.
  - `Backend/app/Providers/AppServiceProvider.php`: removed obsolete `ResetPassword::createUrlUsing()` link builder; preserved `VerifyEmail::createUrlUsing()`.
  - `Backend/app/Services/UserDeletionService.php`: updated `password_reset_tokens` cleanup to match emails case-insensitively.
- **Frontend changes**:
  - `frontend/src/app/core/auth/auth.models.ts`: updated `PasswordResetSubmission` to send `otp` instead of `token`.
  - `frontend/src/app/features/auth/password-reset.component.ts` & `account-workflows.component.scss`: replaced reset-link screens with a two-step email OTP flow (`/forgot-password` requests a code and transitions to code entry; `/reset-password` opens directly to code entry), adding inline email/6-digit OTP/12-char password/mismatch validation, loading states (`Sending code…`, `Resending code…`, `Resetting password…`), resend button, generic success messages, sign-in link after completion, and clear 422/429 error alerts.
- **Tests & exact verification results**:
  - Updated `Backend/tests/Feature/Auth/AuthAccountWorkflowTest.php` with focused OTP tests covering generic non-enumerating responses, hashed storage, valid single-use reset, session invalidation, reused OTP rejection, invalid/cross-account/malformed OTP rejection, expired OTP rejection, old-code invalidation on re-request, and request/verification rate limiting (`429`).
  - Added `frontend/src/app/features/auth/password-reset.component.spec.ts` (2 tests covering request/loading/transition/validation/reset flow, invalid/expired 422 errors, resend, and 429 rate-limit feedback).
  - Laravel Pint (`vendor/bin/pint --test` on all 7 modified/added PHP files): **PASS (7 files)**.
  - Backend PHPUnit focused OTP + auth suite (`DB_CONNECTION=pgsql DB_DATABASE=ems_test_database php artisan test tests/Feature/Auth/AuthAccountWorkflowTest.php --filter='password_reset|public_auth_routes|user_changes_password|local_frontend_login'`): **7 passed (95 assertions)**.
  - Backend PHPUnit full `tests/Feature/Auth` on `ems_test_database`: **17 passed, 5 failed (242 assertions)** — all OTP, auth, rate-limit, and `RoleAuthorizationMatrixTest` checks passed; the 5 failures are pre-existing unrelated `AccountManagementController` issues (`destroy()` undefined, `teacher` present in `/api/admin/accounts/options`, `InitialAccountPassword` mail not sent on admin account creation), untouched in this change.
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **10 test files passed (10), 43 tests passed (43)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (exit code `0`, `0` errors, `0` warnings; initial total `327.53 kB` raw / `86.76 kB` transfer).


## Assignment Teacher File Uploads & Parent Read-Only Scoped Access — 2026-12-07

- **Extended the existing assignment workflow (no parallel workflow)** so assigned teachers can attach, replace, remove, and publish private assignment files for their assigned classes/subjects, students can view/download published assignment files and submit via the existing submission workflow, and parents have strictly read-only access to published assignments for their linked children with child identification and protected file downloads.
- **Database migrations (non-destructive, additive only)**:
  - `Backend/database/migrations/2026_12_07_000002_add_attachment_to_assignments_table.php` (new): added nullable `attachment_original_name`, `attachment_storage_path`, `attachment_mime_type`, and `attachment_size_bytes` columns to `assignments`.
  - Applied `2026_12_07_000002_add_attachment_to_assignments_table` to `ems_database` and `2026_12_07_000001` + `2026_12_07_000002` to `ems_test_database` without modifying or dropping existing data.
- **Backend changes**:
  - `Backend/app/Models/Assignment.php` & `Backend/app/Http/Resources/Assignments/AssignmentResource.php`: added attachment fields/cast and exposed safe `attachment` metadata (never exposing `attachment_storage_path` or public URLs) plus server-derived `linked_children` metadata for parent views.
  - `Backend/routes/api.php`: added `GET /api/assignments/{assignment}/attachment` (`assignments.attachment.download`).
  - `Backend/app/Http/Controllers/Api/Assignments/AssignmentController.php`:
    - Supported optional private `attachment` uploads (`local` disk under `assignments/{school_id}/{assignment_id}`, validated `pdf,doc,docx,txt,jpg,jpeg,png` up to 10 MB) in `store()` and `update()` (including `remove_attachment` and automatic cleanup of replaced/deleted draft files).
    - Enforced teacher-only write permissions (`403` for non-teachers; assigned class/subject/school ownership checked server-side; client-supplied `school_id`/`section_id`/`status` ignored).
    - Tightened student and parent visibility (`visibleTo`) with `students.school_id = assignments.school_id`, `students.deleted_at IS NULL`, `status = 'published'`, and server-derived `linked_children` plus optional `student_id` filtering strictly intersected with the authenticated parent's linked children (`403` on unlinked IDs).
    - Added `downloadAssignmentAttachment()` serving private `local` files with `X-Content-Type-Options: nosniff` only to the owning teacher (draft/published), same-school director, enrolled student (published only), or linked parent (published only); extended `canDownloadSubmissionAttachment()` so linked parents can read-only download their own child's submission attachment on a published assignment.
- **Frontend changes**:
  - `frontend/src/app/features/assignments/assignment-api.service.ts`: switched `create()` and `update()` (using `_method=PUT`) to multipart `FormData` with upload progress events, added `downloadAssignmentAttachment()`, and typed `attachment` and `linked_children` on `AssignmentView`.
  - `frontend/src/app/features/assignments/assignment-workspace.component.ts`: added teacher draft file picker with client-side extension/size validation, selected/existing file display, replace/remove controls, upload progress bar (`role="progressbar"`), protected `Download assignment file` button for all authorized roles, and parent `For child:` labels + read-only submission status/download without exposing any write controls.
- **Tests & exact verification results**:
  - Expanded `Backend/tests/Feature/Assignments/AssignmentWorkflowTest.php` (now 8 tests) and `frontend/src/app/features/assignments/assignment-workspace.component.spec.ts` (now 4 tests).
  - Laravel Pint (`vendor/bin/pint --test`, 6 modified/new PHP files): **PASS (6 files)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Assignments/AssignmentWorkflowTest.php` + `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`): **9 passed (219 assertions)**.
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **10 test files passed (10), 45 tests passed (45)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (exit code `0`, `0` errors, `0` warnings; initial total `327.53 kB` raw / `86.71 kB` transfer).


## Teacher Timetable Conflict Validation & Concurrency Protection — 2026-12-07

- **Hardened server-side and Record Officer form teacher-overlap validation** so the same teacher cannot be scheduled across any two classes/sections during overlapping time slots on the same academic day, while preserving valid non-overlapping times, different days, different terms, rejected-entry handling, school isolation, and existing timetable permissions (no migrations or destructive database commands were run).
- **Backend changes**:
  - `Backend/app/Http/Controllers/Api/Timetables/TimetableController.php`:
    - Added explicit `where('school_id', $data['school_id'])` scoping to both section and teacher conflict checks in `assertNoConflicts()`, checking all classes/sections for the same teacher in the same academic year/overlapping term/weekday with `status != 'rejected'` and excluding `$exceptId` on update/submit/review.
    - Returned field-level `422` validation errors on both `teacher_assignment_id` and `starts_at` naming the teacher, conflicting subject, conflicting class/section, weekday, and time window (`HH:MM–HH:MM`).
    - Unified deterministic transaction locking (`Teacher` row lock + `Section` row lock + PostgreSQL `pg_advisory_xact_lock` on teacher/section day keys) before `Timetable::lockForUpdate()` across `store()`, `update()`, `submit()`, and approval in `review()` so concurrent requests cannot create overlapping schedules or deadlock.
- **Frontend changes**:
  - `frontend/src/app/features/timetables/timetable-workspace.component.ts` & `timetable-workspace.component.scss`:
    - Added per-teacher cross-section conflict detection (`teacherConflictFor()`) across all known entries (merged on filtered loads and immediately updated on save), marking busy teachers directly in the Assigned teacher `<select>` (`Busy HH:MM–HH:MM · Grade · Class / Section`) and preferring an available teacher when switching subjects.
    - Added field-level `.field-error` alerts beside **Assigned teacher** and **Starts at** naming the conflicting day, time, subject, and class/section, instant revalidation on every teacher/day/time/term/period/subject change, self-exclusion during edit, and deduplicated server field error extraction.
- **Tests & exact verification results**:
  - Expanded `Backend/tests/Feature/Timetables/TimetableWorkflowTest.php` (now 6 tests covering exact/partial/contained/enclosing cross-class overlaps, whole-year vs. term overlap, back-to-back non-overlapping times, different days, different terms, rejected entries, self-exclusion on update, conflicting updates, and cross-school isolation) and `frontend/src/app/features/timetables/timetable-workspace.spec.ts` (now 5 tests).
  - Laravel Pint (`vendor/bin/pint --test` on `TimetableController.php` & `TimetableWorkflowTest.php`): **PASS (2 files)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Timetables/TimetableWorkflowTest.php` + `tests/Feature/TimetableAndStudentScopeVisibilityTest.php`): **11 passed (256 assertions)**.
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **10 test files passed (10), 46 tests passed (46)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (exit code `0`, `0` errors, `0` warnings; initial total `327.53 kB` raw / `86.73 kB` transfer).


## Student Results Table Styling, Teacher Attendance Usability & Assignment Workflow Verification — 2026-12-07

- **Student Results & Assessment Tables Styling**:
  - Updated `frontend/src/app/features/assessments/assessment-workspace.component.ts` & `assessment-workspace.component.scss` so the Student/Parent **Published results** and **Assessment marks** tables match the compact reference table styling (pale-green uppercase headers, rounded white outer container, subtle borders, pale-green school pills, pale-amber term pills, subject-color indicators via `subjectToneFor()`, percentage progress bars, and color-coded rounded-square grade badges) while keeping the **Overall published performance** summary card, columns, data, calculations, bindings, API calls, permissions, and unofficial transcript workflow unchanged.
- **Assignments (Teacher Files, Student Submissions, Parent Read-Only)**:
  - Verified the existing private-storage assignment workflow (`AssignmentController`, `AssignmentResource`, `AssignmentApiService`, `AssignmentWorkspaceComponent`, `AssignmentWorkflowTest`, `assignment-workspace.component.spec.ts`) across backend PHPUnit, frontend Vitest, and rendered Teacher & Parent views in headless Edge (`For child:` display, zero write forms for parents, private file picker and upload progress for teachers).
- **Attendance (Backend Metadata & Teacher Usability Overhaul)**:
  - `Backend/app/Http/Controllers/Api/Attendance/AttendanceSessionController.php`, `Backend/app/Http/Resources/Attendance/AttendanceSessionResource.php`, `Backend/app/Http/Requests/Attendance/RecordAttendanceRequest.php`:
    - Eager-loaded section/class/grade/academic-year relations and added non-breaking read-only fields (`section_label`, `section`, `summary` status counts, `is_future_dated`) to `AttendanceSessionResource`.
    - Added transactional `Section::lockForUpdate()` duplicate verification in `store()` and clear user-facing validation messages for duplicate sessions and future dates while keeping existing `AttendanceSessionPolicy` approval/edit rules intact.
  - `frontend/src/app/features/attendance/attendance-workspace.component.ts` & new `attendance-workspace.component.scss`:
    - Fixed the section-selection/student-loading UX bug (deduplicated assigned sections by `section_id` with academic year labels sorted newest-first, explicit `$event` selection handling, dedicated roster loading/error/retry states, and accurate empty-section messaging).
    - Added direct student roll-call controls (default `Present`, large tactile `Present`/`Absent`/`Late`/`Excused` toggle buttons, `Mark all present`/`Mark all absent`, live student search, optional per-student notes, live status count bar), local today default with future-date blocking, automatic duplicate-session detection offering draft editing only when `status === 'draft'`, confirmation dialogs before saving/submitting, success notices, and unsaved-changes warnings (in-page dialog + `beforeunload`).
    - Upgraded the Attendance sessions list with readable section names (replacing raw IDs), per-session `P/A/L/E` totals, `Future-dated` warning flags, section/status/type/date-range filters, newest-first ordering, and pagination controls.
- **Tests & exact verification results**:
  - Added backend test in `Backend/tests/Feature/Attendance/RecordAttendanceTest.php` and new frontend spec `frontend/src/app/features/attendance/attendance-workspace.component.spec.ts` (2 tests).
  - Laravel Pint (`vendor/bin/pint --test` on 4 Attendance PHP files): **PASS (4 files)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Attendance`, `tests/Feature/Assignments/AssignmentWorkflowTest.php`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`): **31 passed (365 assertions)**.
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **11 test files passed (11), 48 tests passed (48)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (exit code `0`, `0` errors, `0` warnings; initial total `327.59 kB` raw / `86.81 kB` transfer).
  - Headless Edge rendered UI verification (`http://localhost:4200`, desktop `1280×900` & mobile `390×844`): verified Student `/assessments` (desktop & mobile, unchanged `.summary` card, 2 styled `.results-table` tables, `docOverflow: false`), Teacher `/attendance` (desktop & mobile, 2 active students loaded directly with crisp emerald active `Present` / white inactive buttons, live counts, readable `Grade 9 · Class 9 / A` section name, `Future-dated` flag, `P/A/L/E` totals, `docOverflow: false`), Teacher `/assignments` (desktop), and Parent `/assignments` (desktop, `For child:` present, `0` write forms).


## Teacher Assessments & Results Workflow Upgrade — 2026-12-07

- **Scope & existing architecture preserved**: Upgraded the existing Teacher **Assessments & results** workflow while preserving its green/cream visual theme, serif headings, rounded cards, sidebar, header, Student/Parent results tables and `.summary` card, Director review/publication approval gates, and Record Officer class result export. Confirmed from existing routes/models that student text/file submissions live in the separate `assignments` module (`assignment_submissions`), so no duplicate submission tables or parallel APIs were created.
- **Backend changes**:
  - `Backend/database/migrations/2026_12_07_000003_add_attachment_to_assessments_table.php` (applied cleanly to `ems_database` and `ems_test_database`): added nullable `attachment_original_name`, `attachment_storage_path`, `attachment_mime_type`, and `attachment_size_bytes` columns on `assessments`.
  - `Backend/app/Models/Assessment.php`: added attachment attributes to `Fillable` and cast `attachment_size_bytes` to `integer`.
  - `Backend/app/Http/Requests/Assessments/CreateAssessmentRequest.php` & `UpdateAssessmentRequest.php`: validated optional `attachment` (`pdf,doc,docx,txt,jpg,jpeg,png`, max 10 MB) and `remove_attachment` on draft update while preserving server-side teacher section/subject authorization and score validation (`SaveAssessmentMarksRequest`).
  - `Backend/app/Services/Assessments/AssessmentWorkflowService.php`: added batched `attachProgress()` computing active-enrollment grading progress (`graded` vs `total`) without N+1 queries.
  - `Backend/app/Http/Controllers/Api/Assessments/AssessmentController.php` & `Backend/routes/api.php`: stored/replaced/removed private assessment attachments on `Storage::disk('local')` inside transactions with rollback and post-commit cleanup, added authorized `GET /api/assessments/{assessment}/attachment` download endpoint (`X-Content-Type-Options: nosniff`, enforcing assigned-teacher/school-staff view policy and blocking drafts/unlinked/cross-school users while allowing enrolled students and linked parents for non-draft/published assessments), and attached grading progress + `marks.corrections`.
  - `Backend/app/Http/Controllers/Api/Assessments/AssessmentMarksController.php`, `AssessmentReviewController.php`, `Backend/app/Http/Resources/Assessments/AssessmentResource.php`, and `Backend/app/Services/Assessments/AssessmentResultCalculator.php`: exposed safe `attachment` metadata (never `attachment_storage_path` or public URLs), `progress`, and `marks[].corrections`.
- **Frontend changes**:
  - `frontend/src/app/features/assessments/assessment.models.ts` & `assessment-api.service.ts`: added `AssessmentAttachment`, `AssessmentProgress`, `AssessmentMarkCorrection`, multipart `createWithProgress()` / `updateWithProgress()`, `update()`, `delete()`, `close()`, `downloadAttachment()`, and `requestCorrection()`.
  - `frontend/src/app/features/assessments/assessment-workspace.component.ts` & `assessment-workspace.component.scss`:
    - Added optional private resource file picker with allowed-type/size validation, live upload progress, replace/remove controls, and **Edit draft** mode on the Create assessment form.
    - Upgraded **My work / Assessments** with search and workflow status filters, readable `Grade · Class / Section · Subject · Term` labels, clear workflow badges (`Draft`, `Open`, `Submitted for review`, `Rejected` with visible Director rejection note, `Approved`, `Published`, `Closed`), grading progress bars (`X / Y students graded`), protected file downloads, and teacher-only actions (`Edit`, `Open for grading`, `Archive`, `Enter / edit / revise marks`, `View marks & history`, `Close` when eligible — never showing Approve or Publish to teachers).
    - Upgraded the teacher **Student marks** panel with live graded/remaining progress, student search, inline score validation (`0 <= score <= maximum_marks`), partial draft saving, unsaved-changes badge + confirmation dialog + `window:beforeunload` guard, read-only mark/change audit history, workflow history, and inline Director-reviewed **Request correction** submission for approved/published marks.
    - Preserved Director review/publish queues and Student/Parent published results tables + `.summary` card (adding a subtle protected resource download button inside the Assessment cell when an attachment exists).
- **Tests & exact verification results**:
  - Expanded `Backend/tests/Feature/Assessments/AssessmentResultsWorkflowTest.php` (+3 tests) and added `frontend/src/app/features/assessments/assessment-workspace-teacher.spec.ts` (3 tests).
  - Laravel Pint (`vendor/bin/pint --test` across all 12 modified/new PHP files): **PASS (12 files)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Assessments`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`): **17 passed (255 assertions)**.
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **12 test files passed (12), 51 tests passed (51)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (exit code `0`, `0` errors, `0` warnings; initial total `327.64 kB` raw / `86.83 kB` transfer).
  - Headless Edge rendered UI verification (`http://localhost:4200`, desktop `1280×900` & mobile `390×844`): verified Teacher `/assessments` (desktop, open marks & corrections panel, and mobile — file picker, side-by-side filters, `2 / 2 students graded` progress bar, readable `Grade 9 · Class 9 / A · Computer Science` scope, `Request correction` controls, `docOverflow: false`) and Student `/assessments` (unchanged `.summary` card and 2 `.results-table` tables, `docOverflow: false`).


## Teacher Attendance Student Roster Scoping & Loading Fix — 2026-12-07

- **Root causes traced (`GET /api/assessments/options` -> `GET /api/students?section_id=...`)**:
  - `Backend/app/Models/Student.php` (`scopeVisibleTo()`): teacher visibility matched across non-active (`completed`) enrollments and correlated `students.school_id` through a 4-level subquery instead of constraining `students.school_id = $teacher->school_id` and `enrollments.status = 'active'`.
  - `Backend/app/Http/Controllers/Api/Students/StudentController.php` (`index()`): did not verify that a teacher filtering by `section_id` is actually assigned to that section in their active school, relied on client-supplied `school_id`, and did not scope `section_id` enrollments to matching `(school_class_id, academic_year_id, status = 'active')` consistently with `RecordAttendanceRequest`.
  - `Backend/app/Http/Controllers/Api/Assessments/AssessmentOptionsController.php` & `frontend/src/app/features/attendance/attendance-workspace.component.ts`: assigned sections lacked `academic_year_is_current` and `active_student_count`, sorted non-current/empty sections ahead of populated current-year sections (e.g., `2027-2028` or completed-only `Grade 6 / B` ahead of `2026-2027` Grades `7A`/`8A`/`9A`), gated roster loading on client-side `schoolId` (sending `school_id` from the browser), and flashed an empty prompt while assigned sections were still loading.
- **Changes made**:
  - `Backend/app/Models/Student.php`: tightened teacher `scopeVisibleTo()` to active enrollments in assigned sections within the teacher's school (`students.school_id = $teacher->school_id`).
  - `Backend/app/Http/Controllers/Api/Students/StudentController.php`: enforced server-derived teacher school membership, verified active `teacher_assignments` ownership of any requested `section_id` (`404` on unassigned/cross-school sections or mismatched `school_id`), matched active enrollments to `(section_id, school_class_id, academic_year_id, status = 'active')`, and scoped eager-loaded enrollments to the requested section.
  - `Backend/app/Http/Controllers/Api/Assessments/AssessmentOptionsController.php`: added batched `active_student_count` and `academic_year_is_current` to teacher assignment options.
  - `frontend/src/app/features/assessments/assessment.models.ts` & `frontend/src/app/features/attendance/attendance-workspace.component.ts`: removed client-supplied `school_id` from teacher roster requests, prioritized populated current-year sections on auto-select, showed active student counts in section options, added `optionsLoading` / `optionsError` with Retry, kept empty/error states clear, and filtered mapped enrollments defensively to `status === 'active'` for the selected section.
- **Tests & exact verification results**:
  - Added backend test in `Backend/tests/Feature/Attendance/RecordAttendanceTest.php` and frontend test in `frontend/src/app/features/attendance/attendance-workspace.component.spec.ts`.
  - Laravel Pint (`vendor/bin/pint --test` on all 4 modified PHP files): **PASS (4 files)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Attendance`, `tests/Feature/Students`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`, `tests/Feature/CrossUserWorkflowsAuditTest.php`): **60 passed (620 assertions)**.
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **12 test files passed (12), 52 tests passed (52)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (`0` errors, `0` warnings; initial total `327.64 kB` raw / `86.83 kB` transfer).
  - Live verification: headless Edge on `http://localhost:4200/attendance` confirmed `GET /api/students?section_id=281&per_page=100` (`200`, no client `school_id`), dropdown `"Grade 9 · Class 9 / A (2027-2028) · Computer Science · 2 students"`, and both active students rendered; read-only kernel check on `ems_database` confirmed `demo.teacher.math@ems-demo.test` loads all seeded active students (`10` in 7A, `10` in 8A, `11` in 9A `2026-2027`, `2` in 9A `2027-2028`, `0` in completed-only 6B) and `ydawit147@gmail.com` receives `404` for unassigned section `79`.


## Assignment Submission, Review, and Grading Workflow Fix — 2026-12-08

- **Confirmed causes diagnosed across frontend & backend**:
  - **Teacher grading notice & submission refresh bugs (`frontend/src/app/features/assignments/assignment-workspace.component.ts`)**:
    - `grade()` called `this.loadSubmissions(item)` right after setting `this.gradingNotice.set('Feedback saved.')`, and `loadSubmissions()` immediately reset `gradingNotice` to `null`, wiping out confirmation of saved grades.
    - `load()` only reloaded the assignment list without refreshing an open `selectedForGrading()` submissions panel, while `loadSubmissions()` lacked a `submissionsLoading` state or clearing of stale rows when switching assignments.
    - Teacher assignment cards did not display submission/grading counts (`X submissions · Y graded, Z awaiting review`), and `<input type="number">` lacked `[max]="selected.maximum_score"` and client-side score/empty-payload validation.
    - Student assignment summary cards did not display their submitted `answer` text (and cleared `this.answers[item.id]` after submit) or show `submitted_at` / `graded_at` / `/ maximum_score` context.
  - **Backend submission serialization & grading guards (`Backend/app/Http/Controllers/Api/Assignments/AssignmentController.php`)**:
    - `index()` and `submissions()` eager-loaded `submissions.studentEnrollment.student` without guarding against soft-deleted students (which could raise a null property error in `AssignmentSubmissionResource`) or ordering submissions consistently.
    - `grade()` allowed an empty `{ score: null, feedback: null }` payload to mark a submission `'graded'` (locking out student resubmission) and did not check the student's school/deleted status on the target enrollment.
- **Changes made**:
  - `Backend/app/Http/Controllers/Api/Assignments/AssignmentController.php`: guarded `index()` and `submissions()` against soft-deleted students and ordered submissions newest-first; added school/non-deleted student verification and non-empty score/feedback validation in `grade()`.
  - `frontend/src/app/features/assignments/assignment-workspace.component.ts` & `frontend/src/app/features/students/student-operations.component.scss`: added submission summary counts and `View submissions (N)` on teacher assignment cards, dedicated `submissionsLoading` / `gradingSubmissionId` / `Refresh submissions` / `Close` controls on `#teacher-submissions-panel`, score bounds & empty-grade validation, preserved grading success notices after submission refresh, auto-refresh of open submissions panel on `load()` and `grade()`, and displayed students' submitted text answer, timestamps, and grade/feedback clearly (keeping Parents read-only).
- **Tests & exact verification results**:
  - Added backend test in `Backend/tests/Feature/Assignments/AssignmentWorkflowTest.php` and frontend spec in `frontend/src/app/features/assignments/assignment-workspace.component.spec.ts`.
  - Laravel Pint (`vendor/bin/pint --test` on `AssignmentController.php` & `AssignmentWorkflowTest.php`): **PASS (2 files)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Assignments/AssignmentWorkflowTest.php`, `tests/Feature/CrossUserWorkflowsAuditTest.php`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`): **14 passed (394 assertions)**.
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **12 test files passed (12), 53 tests passed (53)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (`0` errors, `0` warnings; initial total `327.64 kB` raw / `86.85 kB` transfer).
  - Headless Edge rendered UI check (`http://localhost:4200/assignments`): verified Teacher (`qa.teacher@ems-demo.test`) sees `"1 submission · 0 graded, 1 awaiting review"`, `"View submissions (1)"`, opens `#teacher-submissions-panel` showing `Dawit Gebre · UGR/4343/19`, attachment `AwraTaxi_Chapter_One_Reformatted 2 (1).pdf (193.8 KB)`, `Download attachment`, `Score (0–20.00)`, `Feedback`, and `Save grade & feedback` with zero console/page errors or overflow (`docOverflow: false`), and Student (`qa.student@ems-demo.test`) sees published assignments cleanly (`docOverflow: false`).


## Teacher Assessments & Results Page Workflow Update — 2026-12-08

- **Authoritative backend rules & specification discrepancies resolved**:
  - Kept backend status lifecycle `draft -> open -> submitted -> approved / rejected -> published -> closed` (`AssessmentPolicy`): teachers activate a draft (`"Open for mark entry"`) before entering/submitting marks; Director review (`Approve` / `Reject` / `Publish`) remains disabled and hidden on the Teacher view.
  - Kept `CreateAssessmentRequest` `term_id` and `assessment_date` nullable at the API boundary so existing API tests omitting them keep passing, while enforcing them as required in the Teacher Angular form.
  - Defaulted `AssessmentOptionsController::commonTypes()` to `['Quiz', 'Test', 'Exam']` (preserving any legacy custom type only when editing an existing draft).
  - Added compatible additive `is_absent` support (`2026_12_08_000001_add_is_absent_to_assessment_marks_table.php` applied to `ems_database` and `ems_test_database`) making `assessment_marks.marks_obtained`, `assessment_mark_changes.new_marks`, and `assessment_mark_corrections.previous_marks` nullable so `Absent` is distinct from `0` and blank/unentered and is excluded from averages/rankings (`AssessmentResultCalculator`, `AssessmentReportsController::classResults()`, `StudentRankingService::calculate()`).
- **Changes made**:
  - Backend: `Backend/database/migrations/2026_12_08_000001_add_is_absent_to_assessment_marks_table.php`, `Backend/app/Models/AssessmentMark.php`, `Backend/app/Http/Requests/Assessments/SaveAssessmentMarksRequest.php`, `Backend/app/Http/Controllers/Api/Assessments/AssessmentOptionsController.php`, `Backend/app/Http/Controllers/Api/Assessments/AssessmentMarksController.php`, `Backend/app/Http/Controllers/Api/Assessments/AssessmentReviewController.php`, `Backend/app/Http/Controllers/Api/Assessments/AssessmentReportsController.php`, `Backend/app/Http/Resources/Assessments/AssessmentResource.php`, `Backend/app/Services/Assessments/AssessmentWorkflowService.php`, `Backend/app/Services/Assessments/AssessmentResultCalculator.php`, `Backend/app/Services/Assessments/StudentRankingService.php`, and `Backend/tests/Feature/Assessments/AssessmentResultsWorkflowTest.php`.
  - Frontend: `frontend/src/app/features/assessments/assessment.models.ts`, `frontend/src/app/features/assessments/assessment-api.service.ts`, `frontend/src/app/features/assessments/assessment-workspace.component.ts`, `frontend/src/app/features/assessments/assessment-workspace.component.scss`, and `frontend/src/app/features/assessments/assessment-workspace-teacher.spec.ts`.
  - UI workflow order: `Assessments & results` title + `Refresh` button -> `"New assessment"` toggle button opening the create/edit draft form (`Assigned section and subject`, `Assessment title`, `Type` [`Quiz`, `Test`, `Exam`], `Maximum marks` default `100`, `Assessment date`, `Term`, and private `Resource file (optional)` upload; omits `Submission deadline` and `Instructions`) -> `"My assessments"` list with `section`, `status`, and search filters, review note callout (`review_note`), `"X of Y entered"` progress + absent badge, and teacher-only actions -> mark-entry table with automatic active section roster loading, Student Name, Student ID, Mark input (`0 <= score <= maximum_marks`), `Absent` checkbox, live `entered` / `absent` / `missing` counts, partial save, submission lock until complete & saved, unsaved-change guard, and audit history.
- **Tests & exact verification results**:
  - Laravel Pint (`vendor/bin/pint --test` on all 12 modified PHP files): **PASS (12 files)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Assessments`, `tests/Feature/CrossUserWorkflowsAuditTest.php`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`): **22 passed (415 assertions)**.
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **12 test files passed (12), 53 tests passed (53)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (`0` errors, `0` warnings; initial total `327.59 kB` raw / `86.80 kB` transfer).
  - Headless Edge rendered UI check (`http://localhost:4200/assessments`): verified Teacher (`qa.teacher@ems-demo.test`) desktop (`1280x900`) and mobile (`390x844`) views render `"Assessments & results"`, `Refresh`, toggled `"New assessment"` form (`hasFilePicker: true`, `hasDeadlineField: false`, `hasInstructionsField: false`, `Quiz`/`Test`/`Exam`), `"My assessments"` (`2 of 2 entered`), `"View marks & history"` read-only published roster (`#teacher-marks-panel`), zero horizontal overflow (`docOverflow: false`), and untouched Student results (`qa.student@ems-demo.test`, `resultsTables: 2`).


## Remove File-Upload Functionality from Assessments & Results — 2026-12-08

- **Pre-change inspection of affected tables & storage**:
  - Verified `assessments` held `16` total rows (including soft-deleted) in `ems_database` and `0` rows in `ems_test_database`, with `0` non-null values in `attachment_original_name`, `attachment_storage_path`, `attachment_mime_type`, or `attachment_size_bytes`, and `0` files under `Storage::disk('local')->allFiles('assessments')`.
- **Changes made**:
  - **Backend**:
    - `Backend/routes/api.php`: removed `GET /api/assessments/{assessment}/attachment` (`assessments.attachment`), leaving assignment upload/submission attachment routes intact.
    - `Backend/app/Http/Controllers/Api/Assessments/AssessmentController.php`: removed `ATTACHMENT_MAX_KB`, `ATTACHMENT_ALLOWED_MIMES`, upload storage/replacement/deletion handling, `downloadAttachment()`, and attachment authorization helpers (`canDownloadAttachment`, `studentCanAccessAttachment`, `studentsCanAccessAttachment`, `safeOriginalName`).
    - `Backend/app/Http/Requests/Assessments/CreateAssessmentRequest.php` & `UpdateAssessmentRequest.php`: removed `attachment` and `remove_attachment` rules and error messages.
    - `Backend/app/Models/Assessment.php`: removed the four `attachment_*` fields from `Fillable` and `attachment_size_bytes` cast.
    - `Backend/app/Http/Resources/Assessments/AssessmentResource.php` & `Backend/app/Services/Assessments/AssessmentResultCalculator.php`: stopped returning `attachment` metadata on assessment responses and published student assessment results.
    - `Backend/database/migrations/2026_12_08_000002_drop_attachment_columns_from_assessments_table.php`: safely dropped the four unused nullable `attachment_*` columns (applied cleanly to both `ems_database` and `ems_test_database`).
  - **Frontend**:
    - `frontend/src/app/features/assessments/assessment.models.ts` & `assessment-api.service.ts`: removed `AssessmentAttachment`, `attachment` properties, `createWithProgress()`, `updateWithProgress()`, and `downloadAttachment()`.
    - `frontend/src/app/features/assessments/assessment-workspace.component.ts` & `assessment-workspace.component.scss`: removed file input controls, upload progress indicators, attachment validation/FormData helpers, and assessment attachment download buttons across Teacher, Director, Student, and Parent views, plus unused attachment styles.
  - **Tests**:
    - Updated `Backend/tests/Feature/Assessments/AssessmentResultsWorkflowTest.php` and `frontend/src/app/features/assessments/assessment-workspace-teacher.spec.ts` to verify attachment upload/download routes/UI are removed while JSON assessment creation, draft editing, mark entry, review, approval, publication, and cross-school isolation remain enforced.
- **Tests & exact verification results**:
  - Laravel Pint (`vendor/bin/pint --test` on all 9 modified PHP files): **PASS (9 files)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Assessments`, `tests/Feature/Assignments`, `tests/Feature/CrossUserWorkflowsAuditTest.php`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`): **30 passed (587 assertions)**.
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **12 test files passed (12), 53 tests passed (53)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (`0` errors, `0` warnings; initial total `327.59 kB` raw / `86.65 kB` transfer).
  - Headless Edge rendered UI check (`http://localhost:4200/assessments`): verified Teacher (`qa.teacher@ems-demo.test`) form opens via `"New assessment"` with `hasFileInput: false`, `hasResourceText: false`, `Quiz`/`Test`/`Exam`, and zero horizontal overflow on desktop (`1280x900`) and mobile (`390x844`), while Student results (`qa.student@ems-demo.test`) remain intact (`resultsTables: 2`).


## System Admin Accounts & Access Filters and Restrictions — 2026-12-08

- **Changes made**:
  - **Backend (`Backend/app/Http/Controllers/Api/AccountManagementController.php`)**:
    - Restricted `manageableRoles()` to `['system_admin', 'record_officer', 'director', 'education_officer']` and `assignableRoles()` to `['record_officer', 'director', 'education_officer']` (plus `'system_admin'` only when `services.ems.allow_peer_system_admin_creation` is enabled), fixing duplicate keys in `options()` (`roles` + `create_roles`) and `validateAccountAccess()`.
    - Enforced `isManageableTarget()` and restricted role/profile exclusion (`whereDoesntHave('roles', ... ['student', 'teacher', 'parent'])` and no `teacherProfile`, `studentProfile`, or `parentProfile`) across `index()`, `updateAccess()`, `updateStatus()`, and `destroy()`, rejecting attempts to view, filter (`422`), create, edit, activate/deactivate, or delete Student, Teacher, or Parent accounts (including multi-role accounts).
    - Added combined server-side query filters on `GET /api/admin/accounts`: `school_id` (matching active `school_user` or school-level `education_officers.school_id`), `role`, and case-insensitive `search` on user name.
    - Restored `destroy()` delegating to `UserDeletionService::delete()` (preserving last-admin and self-deletion guards and `account.purged` audit logging) and updated `store()` to deliver initial passwords via `InitialAccountPasswordDelivery` without returning `temporary_password` in the response.
  - **Frontend**:
    - `frontend/src/app/app.ts` & `frontend/src/app/features/workspace/workspace-page.component.ts`: standardized the System Admin navigation menu and dashboard link label to **Accounts & Access** pointing to `/admin/accounts`.
    - `frontend/src/app/features/admin/account-management.service.ts`: added `AccountFilterParams` (`school_id`, `role`, `search`) passed as query parameters to `GET /api/admin/accounts`.
    - `frontend/src/app/features/admin/account-management.component.ts` & `account-management.component.scss`: placed the **Filter staff accounts** bar (`#accounts-filter-panel`) at the top of the page with **School**, **Role**, and **Name** search controls plus **Clear filters**, reactive combined backend querying, loading/empty/reset/error states, and readable school/region names in the **Scope** column.
- **Tests & exact verification results**:
  - Added backend test in `Backend/tests/Feature/Auth/AuthAccountWorkflowTest.php` (`test_system_admin_accounts_index_filters_by_school_role_and_name_and_excludes_student_teacher_parent`) and frontend spec in `frontend/src/app/features/admin/account-management.component.spec.ts`.
  - Laravel Pint (`vendor/bin/pint --test` on `AccountManagementController.php` & `AuthAccountWorkflowTest.php`): **PASS (2 files)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Students`, `tests/Feature/Auth/AuthAccountWorkflowTest.php`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`, `tests/Feature/CrossUserWorkflowsAuditTest.php`): **59 passed (732 assertions)**.
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **12 test files passed (12), 54 tests passed (54)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (`0` errors, `0` warnings; initial total `327.59 kB` raw / `86.66 kB` transfer).


## System Admin Dedicated Audit Log & Navigation Update — 2026-12-08

- **Changes made**:
  - **Backend**:
    - `Backend/routes/api.php`: added `->whereNumber('user')` to the `/{user}/access`, `/{user}/status`, and `/{user}` routes so `DELETE /api/admin/accounts/audit` returns `405 Method Not Allowed` cleanly rather than matching `/{user}`, keeping `GET /api/admin/accounts/audit` read-only with no create/edit/delete endpoints.
    - `Backend/app/Http/Controllers/Api/AccountManagementController.php`: upgraded `audit()` with `$this->authorizeAdmin()` enforcement (`system_admin` + `accounts.manage` + `system-admin.scope`), combined filters (`category`: `staff` default vs `all` vs `school_records`; `action`; `search` across actor/subject name & email; `date_from`/`date_to`), and human-readable event fields (`action_label`, `actor_name`, `subject_name`, `summary`, `details` resolving school/region/role names) while leaving all `account_audit_events` rows—including historical Student/Teacher/Parent `account.created` records—completely untouched.
  - **Frontend**:
    - `frontend/src/app/app.ts`, `frontend/src/app/app.routes.ts`, & `frontend/src/app/features/workspace/workspace-page.component.ts`: added dedicated **Audit Log** menu item (`/admin/audit-log`) and dashboard quick link restricted to `system_admin`.
    - `frontend/src/app/features/admin/account-audit-log.component.ts` & `account-management.service.ts`: built the dedicated immutable **Audit Log** page showing actor, affected account, action, timestamp, readable summary, expandable `<details>` changes (no raw JSON by default and no edit/delete controls), category/action/search/date filters, reset/clear, and loading/empty/error states.
    - `frontend/src/app/features/admin/account-management.component.ts`: removed the `"Recent account activity"` audit section, `auditEvents` signal, and `api.audit()` call from **Accounts & Access**.
- **Tests & exact verification results**:
  - Added backend test in `Backend/tests/Feature/Auth/AuthAccountWorkflowTest.php` (`test_system_admin_audit_log_enforces_authorization_immutability_filtering_and_readable_details`) and frontend specs in `frontend/src/app/features/admin/account-audit-log.component.spec.ts` and `account-management.component.spec.ts`.
  - Laravel Pint (`vendor/bin/pint --test` on `routes/api.php`, `AccountManagementController.php`, and `AuthAccountWorkflowTest.php`): **PASS (3 files)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Auth/AuthAccountWorkflowTest.php`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`, `tests/Feature/CrossUserWorkflowsAuditTest.php`, `tests/Feature/Students`): **60 passed (762 assertions)**.
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **13 test files passed (13), 56 tests passed (56)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (`0` errors, `0` warnings; initial total `327.75 kB` raw / `86.82 kB` transfer).


## Dedicated Create Account Page for System Admin — 2026-12-08

- **Changes made**:
  - `frontend/src/app/features/admin/account-create.component.ts`: created dedicated `CreateAccountComponent` (`/admin/accounts/create`) for authorized staff account creation, preserving `create_roles`, school/region/access-level/employee-number validation, email password delivery notices, and `account.created` audit logging via `POST /api/admin/accounts`.
  - `frontend/src/app/features/admin/account-management.service.ts`: extracted shared draft/role/error helpers (`emptyAccountDraft`, `applyAccountRoleChange`, `applyAccountAccessLevelChange`, `roleNeedsSchool`, `extractAccountErrorMessage`) reused by both `CreateAccountComponent` and `AccountManagementComponent`.
  - `frontend/src/app/features/admin/account-management.component.ts` & `account-management.component.scss`: removed the embedded account-creation form from **Accounts & Access**, kept the staff list, school/role/name filters, access update, status toggle, and delete dialog, and added a primary **Create Account** link (`#open-create-account-link` -> `/admin/accounts/create`) in the page header.
  - `frontend/src/app/app.ts`, `frontend/src/app/app.routes.ts`, & `frontend/src/app/features/workspace/workspace-page.component.ts`: added the authorized **Create Account** navigation item, route (`system_admin` role guard), and dashboard quick link.
  - `frontend/src/app/features/admin/account-create.component.spec.ts`, `account-management.component.spec.ts`, & `account-audit-log.component.spec.ts`: added/updated tests verifying **Create Account** form behavior/role gating, absence of the creation form and presence of the header link on **Accounts & Access**, and System Admin-only sidebar navigation.
- **Tests & exact verification results**:
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **14 test files passed (14), 57 tests passed (57)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (`0` errors, `0` warnings; initial total `328.08 kB` raw / `86.84 kB` transfer).
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Auth/AuthAccountWorkflowTest.php`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`): **24 passed (361 assertions)**.


## Director Review Marks Modal — 2026-12-08

- **Changes made**:
  - `frontend/src/app/features/assessments/assessment-workspace.component.ts` & `assessment-workspace.component.scss`: converted the inline Director `Review details` block into an accessible modal overlay (`#director-review-modal`, `role="dialog"`, `aria-modal="true"`, `z-index: 1100` beneath `<app-confirm-dialog>` at `1200`), displaying assessment and class details (`formatScope`, type, maximum marks, teacher, term, assessment date), submitted student marks (`Absent` badge or score) and feedback, workflow history, top/footer `Close` controls, and existing `Approve` / `Reject` actions with confirmation dialog, `Tab`/`Shift+Tab` focus wrapping, `Escape` handling, backdrop close, and focus restoration to `#director-review-btn-{id}`. Responsive mobile rules ensure single-column metadata and clean scrolling on small screens.
  - `frontend/src/app/features/assessments/assessment-workspace-director.spec.ts`: added test coverage verifying modal details, `Absent`/numeric marks + feedback, focus movement and restoration, layered `Escape` dismissal above confirmation dialogs, and unchanged `decide()` approval flow.
- **Tests & exact verification results**:
  - Frontend Vitest (`npm --prefix d:\EMS\frontend test -- --watch=false`): **15 test files passed (15), 58 tests passed (58)**.
  - Angular production build (`npm --prefix d:\EMS\frontend run build`): **PASS** (`0` errors, `0` warnings; initial total `328.10 kB` raw / `86.83 kB` transfer).
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Assessments`): **16 passed (193 assertions)**.


## Assessment Grading Design Audit & Decision Report — 2026-12-08

- **Inspected facts from source**:
  1. **Stored per mark**: `assessment_marks` (`2026_11_25_000000_create_assessment_and_results_tables.php`, `2026_12_08_000001_add_is_absent_to_assessment_marks_table.php`, `AssessmentMark.php`) stores `assessment_id`, `student_enrollment_id` (unique per assessment/enrollment), `entered_by`, `marks_obtained` (`decimal(10, 2)`, nullable, `0 <= marks_obtained <= assessment.maximum_marks`), `is_absent` (`boolean`, default `false`), and optional `feedback` (`text`). Pre-submission edits log to `assessment_mark_changes`, batch lifecycle (`draft -> submitted -> rejected -> approved -> published`) is tracked in `assessment_result_batches` and `assessment_workflow_events`, and post-approval/publication correction requests are stored in `assessment_mark_corrections`.
  2. **Percentages already calculated**: Percentages (`round((marks / maximum) * 100, 2)` or hundredths arithmetic) already exist in four backend paths and two frontend workspaces: `AssessmentResultCalculator::forStudent()` (`assessment_results[].percentage`, `subject_results[].percentage`, `term_summaries[].percentage`, `overall.percentage`), `AssessmentReportsController::classResults()` (`Percentage` CSV column), `StudentRankingService::calculate()` (provisional ranking preview percentage), `RegionalReportingController::reportData()` (student-weighted school & regional subject `average_percent`), and Angular views in `assessment-workspace.component.ts` (Student/Parent `Student results` and `Unofficial student transcript`) and `ranking-workspace.component.ts` (`Ranking preview`).
  3. **Combining into term results**: Whenever an assessment batch reaches `published`, `AssessmentResultCalculator::forStudent()` automatically sums raw `marks_obtained` and raw `maximum_marks` across all published non-absent marks grouped by `(school_id, academic_year_id, term_id, subject_id)` into `subject_results`, rolls those into `term_summaries` (`school_id, academic_year_id, term_id`) and `overall`. `AssessmentReportsController::classResults()` and `StudentRankingService::calculate()` also sum raw `marks_obtained` / `maximum_marks` over published assessments (optionally filtered by `term_id`). There is no separate term-result entity or separate term-publication step.
  4. **Letter grades, weights, pass marks, rounding rules**:
     - **Letter grades**: `grading_scales` and `grading_scale_items` (`GradingScale`, `GradingScaleItem`, `GradingScalesController` at `/api/grading-scales`) exist in backend schema/API (`director`/`record_officer` with `grading.manage`; no Angular management page). When an active school scale exists, `AssessmentResultCalculator` and `AssessmentReportsController::classResults()` map percentage ranges to letter `grade` and `grade_point` (otherwise `grade` is `null` / `"No grade configured"`).
     - **Weights**: None exist; assessments combine strictly by raw-point totals (`SUM(marks_obtained) / SUM(maximum_marks)`).
     - **Pass marks**: None exist in backend or frontend.
     - **Rounding**: Hardcoded `round(..., 2)` (PHP default `PHP_ROUND_HALF_UP`) across `AssessmentResultCalculator`, `AssessmentReportsController`, `StudentRankingService`, and `RegionalReportingController`; no configurable school/institutional rounding rule exists.
  5. **Absent, excused, and missing marks**:
     - **Absent**: `is_absent = true` with `marks_obtained = NULL`, distinct from `0.00`. Excluded from `AssessmentResultCalculator` subject/term/overall sums (`assessment_results` still shows `Absent`), excluded from `AssessmentReportsController::classResults()`, and excluded from `StudentRankingService::calculate()` ranked cohorts (students absent or missing any required assessment are placed in `unranked_students`). **Confirmed discrepancy in `RegionalReportingController::reportData()`**: `coverage.interpretation` states absent results are excluded rather than treated as zero, yet lines 293–321 omit `marks.is_absent = false` / `marks_obtained IS NOT NULL`, causing `SUM(assessments.maximum_marks)` to include absent assessments while `SUM(marks.marks_obtained)` ignores `NULL` (effectively counting absent as 0 in regional averages). Left unchanged pending explicit approval of absent/excused calculation rules.
     - **Excused**: No separate excused flag or status exists; teachers can only mark `Absent` and optionally note an excuse in `feedback`.
     - **Missing**: Absence of an `assessment_marks` row for an active enrollment (`AssessmentWorkflowService::attachProgress()` reports `missing`). Partial draft saves are allowed, while `POST /submit` rejects submission (`422`) when any active student is unrecorded.
  6. **Role capabilities**:
     - **Teacher** (`teacher` + `assessments.manage` + `results.manage` + active `TeacherAssignment` matching section/subject): creates/edits/activates/closes own assessments, saves/submits marks before `submitted` (and before `submission_deadline`), and can submit post-approval/publication numeric correction requests (`POST /api/assessments/{id}/corrections`). Cannot approve, reject, or publish (`403`). Note: `EmsAccessControlSeeder` grants `assessments.manage` to `director`, though `AssessmentPolicy` still restricts creation, editing, mark entry, and submission to assigned `teacher` users.
     - **Director** (`director` + active school membership): reviews submitted batches (`results.approve` -> approve/reject), publishes approved batches (`results.publish`), reviews numeric correction requests via API (`POST /api/assessment-corrections/{correction}/review` with `results.approve` + `results.correct`, though no Director correction-review UI exists in `assessment-workspace.component.ts`), views assessments/rankings/class CSV reports, and manages grading scales (`grading.manage`) and regional term/subject mappings.
     - **Record Officer** (`record_officer` + single active school): views school assessments (`results.view`), exports class results CSV (`GET /api/assessments/reports/class-results`), previews provisional rankings (`GET /api/rankings`), and holds `grading.manage` permission. Cannot create assessments, enter marks, approve/reject, or publish (`403`).
     - **Education Officer** (`education_officer`): read-only assessment visibility, regional reports, and provisional ranking preview within assigned region/school scope; blocked (`403`) from `class-results` CSV export.
     - **System Admin**: excluded from all assessment, result, ranking, and reporting routes (`403`).
  7. **Student and linked Parent visibility by workflow stage**:
     - Before `published` (`draft`, `open`, `submitted`, `rejected`, `approved`): Students and Parents see zero results (`GET /api/results/me`, `/api/results/students/{student}`, `/transcript` query only `resultBatch.status = 'published'`, and `GET /api/assessments*` returns `403`/`404`).
     - At `published`: Students see only their own (`student.user_id === user.id`) published assessment marks, subject/term rollups, overall summary, and printable unofficial transcript (`StudentPolicy::viewResults`). Parents see only explicitly linked children (`parent_student`) with the same published-only data (`404` for unlinked students). Neither role can access provisional rankings.
     - Assignments (`assignments`, `assignment_submissions`) are completely separate from assessment results and calculations.
- **Changes made (confirmed behavior only)**:
  - Preserved all confirmed raw-mark, approval/publication, school/student/parent access, and assignment-separation rules without introducing any unapproved grading policy behavior.
  - Added focused boundary test `test_confirmed_grading_boundaries_keep_assignments_separate_and_restrict_roles_before_publication` in `Backend/tests/Feature/Assessments/AssessmentResultsWorkflowTest.php` verifying that graded published assignments never appear in assessment results, Students/Parents cannot view assessments/rankings or unpublished marks, and Record Officers can view assessments/rankings while blocked from entering marks, reviewing, or publishing.
- **Decisions still needed before further grading changes**:
  1. **Percentage display & conversion** (raw marks only vs. showing percentages on Student/Parent UI, transcripts, class CSV, and rankings).
  2. **Term result aggregation & publication** (automatic raw-sum combination on individual assessment publication vs. separate term-result compilation/approval/publication step).
  3. **Assessment & term weights** (proportional-to-`maximum_marks` unweighted sums vs. category/type or assessment weights).
  4. **Letter grades, grading scales, pass marks, and UI** (keep active per-school `GradingScale` letter grades vs. hide until configured/approved; whether Record Officers/Directors should have a UI to manage scales; whether pass/fail marks apply).
  5. **Rounding rules** (keep `round(..., 2)` half-up vs. decimal places / integer rounding / truncation / configurable per institution).
  6. **Absent, excused, and missing marks policy** (keep excluding `is_absent` as ungraded vs. counting unexcused absent as `0` vs. adding a distinct `excused` state; also whether to fix the `RegionalReportingController::reportData()` SQL mismatch so absent marks are actually excluded as documented).
  7. **Post-publication mark corrections** (keep `assessment_mark_corrections` workflow and add Director UI + absent support vs. lock published marks or require unpublish/revision workflow).
  8. **Official vs. provisional ranking & Record Officer authority** (whether `Director` retains co-access to rankings/exports/grading scales or Record Officer owns them exclusively; formal tie-breaking, completeness, cohort rules, and publication eligibility).
- **Tests & exact verification results**:
  - Laravel Pint (`docker exec -w /var/www/html -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= ems-backend-1 ./vendor/bin/pint --test tests/Feature/Assessments/AssessmentResultsWorkflowTest.php`): **PASS (1 file)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Assessments`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`, `tests/Feature/CrossUserWorkflowsAuditTest.php`): **22 passed (403 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **15 test files passed (15), 60 tests passed (60)**.
  - Angular production build (`npx ng build`): **PASS** (`Application bundle generation complete`, output in `D:\EMS\frontend\dist\ems`, initial total `328.11 kB` raw / `86.89 kB` transfer).


## Approved Grading Rules Consistency & UI Alignment — 2026-12-08

- **Changes made in this pass**:
  - **Regional reporting absent exclusion & precision (`Backend/app/Http/Controllers/Api/RegionalReportingController.php`)**:
    - Excluded absent and null marks (`marks.is_absent = false`, `marks.marks_obtained IS NOT NULL`, `assessments.maximum_marks > 0`) in `reportData()` so absent assessments are excluded from both earned points and maximum points rather than adding maximum points as `0` earned.
    - Used explicit `PHP_ROUND_HALF_UP` 2-decimal rounding on final regional/school averages and `number_format(..., 2, '.', '')` in CSV exports.
  - **Consistent half-up 2-decimal percentage calculation across calculators & resources**:
    - [`AssessmentResultCalculator.php`](file:///d:/EMS/Backend/app/Services/Assessments/AssessmentResultCalculator.php), [`AssessmentReportsController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Assessments/AssessmentReportsController.php), and [`StudentRankingService.php`](file:///d:/EMS/Backend/app/Services/Assessments/StudentRankingService.php): made `PHP_ROUND_HALF_UP` explicit at final percentage rounding, avoided intermediate rounding on summed marks/maximums in `StudentRankingService`, and formatted CSV `Percentage` with two decimals (`number_format(..., 2, '.', '')`).
    - [`AssessmentResource.php`](file:///d:/EMS/Backend/app/Http/Resources/Assessments/AssessmentResource.php): included server-computed half-up 2-decimal `'percentage'` (`null` when `is_absent`) on each `marks[]` item.
  - **Consistent assessment & ranking UI presentation**:
    - [`assessment.models.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment.models.ts) & [`assessment-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace.component.ts):
      - Added exact `BigInt` half-up 2-decimal `Percentage` column to Teacher mark entry (live-updating per valid score, `—` when `Absent` or invalid), Teacher read-only marks & history view (plus `entered` / `absent` / `missing` progress chips), Director `#director-review-modal`, and Student/Parent `Assessment marks` table.
      - Formatted Student/Parent `overall`, `Published results`, `Assessment marks`, and `Unofficial student transcript` percentages to two decimals (rendering `—` without `%` when null), added overall `earned / maximum` summary alongside overall percentage, preserved `Absent` status without zero, and rendered the `Grade` column/label only when the school has an active configured grading scale / grade.
    - [`ranking-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/assessments/ranking-workspace.component.ts): formatted provisional ranking percentages consistently to two decimal places (`toFixed(2)`).
  - **Focused tests added/updated**:
    - [`RegionalReportingTest.php`](file:///d:/EMS/Backend/tests/Feature/RegionalReportingTest.php): `test_regional_reporting_excludes_absent_assessments_from_earned_and_maximum_totals`.
    - [`AssessmentResultsWorkflowTest.php`](file:///d:/EMS/Backend/tests/Feature/Assessments/AssessmentResultsWorkflowTest.php): `test_combined_published_assessments_use_unweighted_raw_totals_with_half_up_two_decimal_rounding`.
    - [`assessment-workspace-teacher.spec.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace-teacher.spec.ts) & [`assessment-workspace-director.spec.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace-director.spec.ts): verified live and read-only percentages + `entered`/`absent`/`missing` counts for Teachers, Director modal percentages, and Student published `earned / maximum`, `85.00%`, `Absent` status without `0`, and hidden unconfigured grade column.
- **Actual verification results**:
  - Laravel Pint (`--test` on all 7 modified PHP files): **PASS (7 files)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Assessments`, `tests/Feature/RegionalReportingTest.php`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`, `tests/Feature/CrossUserWorkflowsAuditTest.php`): **35 passed (636 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **15 test files passed (15), 61 tests passed (61)**.
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `328.11 kB` raw / `86.80 kB` transfer).
- **Remaining limitations**:
  - Grading scale management remains backend-API-only (`/api/grading-scales`, per rule not to add a grading-scale setup feature), and post-publication mark correction review (`POST /api/assessment-corrections/{correction}/review`) remains API-only without a dedicated Director UI panel.
  - Headless browser rendering of the updated Teacher/Director/Student percentage columns was not re-run in this pass (verified via Vitest + production build + restarted `ems-frontend-1`).


## Student ID-Card Photo Upload & Private Serving — 2026-12-08

- **Changes made**:
  - **Database & Model**:
    - [`2026_12_08_000003_add_photo_columns_to_students_table.php`](file:///d:/EMS/Backend/database/migrations/2026_12_08_000003_add_photo_columns_to_students_table.php): additive migration adding nullable `photo_storage_path`, `photo_mime_type`, and `photo_updated_at` columns to `students` (applied to both `ems_test_database` and `ems_database`).
    - [`Student.php`](file:///d:/EMS/Backend/app/Models/Student.php) & [`UserDeletionService.php`](file:///d:/EMS/Backend/app/Services/UserDeletionService.php): cast `photo_updated_at` (`photo_storage_path` stays non-fillable), and scheduled private photo deletion after commit when a student record is purged.
  - **Private API routes, authorization & storage**:
    - [`StudentPolicy.php`](file:///d:/EMS/Backend/app/Policies/StudentPolicy.php): added `uploadPhoto()` allowing only the owning student (`student` role and `student.user_id === user.id`), while `showPhoto()` reuses existing `viewIdCard()` authorization (owning student, linked parent, same-school Record Officer with `students.id_cards.manage`, or same-school Director with `students.documents.review`).
    - [`routes/api.php`](file:///d:/EMS/Backend/routes/api.php) & [`StudentRecordsController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Students/StudentRecordsController.php): added private `GET /api/students/{student}/photo` and `POST /api/students/{student}/photo`, validating real images (`image`, `mimes:jpg,jpeg,png,webp`, max `5120` KB), storing privately on `Storage::disk('local')` (`student-photos/{school_id}/{student_id}`), replacing/deleting previous photos after commit, and streaming with `X-Content-Type-Options: nosniff` and `Cache-Control: private, no-store, max-age=0`.
    - [`StudentIdCardResource.php`](file:///d:/EMS/Backend/app/Http/Resources/Students/StudentIdCardResource.php): added `has_photo` and `photo_updated_at` under `student` without exposing any storage path or public URL.
  - **Frontend ID-card upload & cropped preview**:
    - [`student-records-api.service.ts`](file:///d:/EMS/frontend/src/app/features/students/student-records-api.service.ts): added `studentPhoto()` (authenticated Blob download) and `uploadStudentPhoto()` (FormData with HTTP upload progress events).
    - [`student-records.component.ts`](file:///d:/EMS/frontend/src/app/features/students/student-records.component.ts) & [`student-records.component.scss`](file:///d:/EMS/frontend/src/app/features/students/student-records.component.scss): kept the existing ID-card layout unchanged, added the camera/upload icon button inside `.id-card-photo` exclusively for the owning student, displayed neatly cropped `object-fit: cover` previews inside the existing `76x92` frame for all authorized single-card and bulk-card viewers via private blob object URLs (revoked on clear/destroy and upload trigger hidden in `@media print`), and added client-side JPG/PNG/WEBP + 5 MB validation, upload percentage progress, and success/error feedback inside `#student-id-card-panel`.
  - **Focused tests added**:
    - [`StudentRecordsTest.php`](file:///d:/EMS/Backend/tests/Feature/Students/StudentRecordsTest.php): added `test_student_can_upload_and_replace_private_id_card_photo_visible_only_to_authorized_card_viewers` and `test_student_photo_upload_validates_file_type_size_and_enforces_student_ownership`.
    - [`student-records.component.spec.ts`](file:///d:/EMS/frontend/src/app/features/students/student-records.component.spec.ts): added tests verifying the owning student's camera trigger opens the file chooser, invalid type/size rejection, upload progress, cropped `<img>` preview, and authorized Parent display without upload controls.
- **Actual verification results**:
  - Laravel Pint (`--test` on all 8 modified/added PHP files): **PASS (8 files)**.
  - `StudentRecordsTest` on `ems_test_database`: **10 passed (88 assertions)**.
  - Broader PHPUnit on `ems_test_database` (`tests/Feature/Students`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`, `tests/Feature/CrossUserWorkflowsAuditTest.php`): **41 passed (537 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **15 test files passed (15), 63 tests passed (63)**.
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `328.11 kB` raw / `86.93 kB` transfer), and restarted `ems-frontend-1`.
  - **Photo upload button polish (2026-12-08)**: excluded `.id-card-photo-trigger` from the global primary-button rule in `frontend/src/styles.scss` (which previously forced `min-height: 42px` and button padding onto the corner button), wrapped the frame in `.id-card-photo-slot` (`student-records.component.ts` & `.scss`) so a crisp 28×28px circular green button with a centered white camera icon, white border + subtle shadow, hover/focus-visible/disabled states, and `"Upload student photo"` / `"Replace student photo"` `aria-label` sits cleanly at the lower-right corner; re-verified Vitest (`15` files, `63` tests passed) and `npx ng build` (`328.20 kB` raw / `86.88 kB` transfer), then restarted `ems-frontend-1`.


## Separated Messages & Notifications Navigation, Unread Badges, and Source Clarity — 2026-12-08

- **Changes made**:
  - **Backend API & Notification Payloads**:
    - [`routes/api.php`](file:///d:/EMS/Backend/routes/api.php): added `GET /api/communication/unread-counts` (`communication.unread-counts`) and `POST /api/notifications/read-all` (`notifications.read-all`) inside the existing `['auth:sanctum', 'password.setup', 'system-admin.scope']` middleware groups (`system_admin` remains blocked with `403`).
    - [`EmsMessageNotification.php`](file:///d:/EMS/Backend/app/Notifications/EmsMessageNotification.php): added optional `senderName` and `source` metadata stored when non-empty.
    - [`CommunicationController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/CommunicationController.php): added `unreadCounts()` (`unread_messages` for recipient-unread messages + `unread_notifications` for user unread database notifications), added `unread_count` to `messages()`, returned updated `unread_messages` from `markMessageRead()`, and passed sender name and source (`message` / `announcement`) when dispatching `EmsMessageNotification`.
    - [`AssessmentNotificationsController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Assessments/AssessmentNotificationsController.php): enriched `index()` with `source`, `source_label` (`Assignment`, `Assessment`, `Attendance`, `Announcement`, `Message`, `System`), and sender resolution (`sender_name` from payload or participant/school-scoped message sender, announcement author, or `Assignment::creator` for `assignment_published`/`assignment_graded`), added `source` & `unread_only` filtering and top-level `unread_count`, returned updated `unread_notifications` from `read()`, and added `markAllRead()`.
  - **Frontend Navigation, Unread Badges, and Dedicated Pages**:
    - [`communication-api.service.ts`](file:///d:/EMS/frontend/src/app/features/communication/communication-api.service.ts): added shared `unreadMessagesCount` and `unreadNotificationsCount` signals, `refreshUnreadCounts()`, `resetUnreadCounts()`, `markAllNotificationsRead()`, and notification filtering/metadata types, keeping unread counts synced on message/notification fetches and read updates.
    - [`app.ts`](file:///d:/EMS/frontend/src/app/app.ts), [`app.html`](file:///d:/EMS/frontend/src/app/app.html), [`app.scss`](file:///d:/EMS/frontend/src/app/app.scss), [`app.routes.ts`](file:///d:/EMS/frontend/src/app/app.routes.ts), and [`workspace-page.component.ts`](file:///d:/EMS/frontend/src/app/features/workspace/workspace-page.component.ts): renamed the communication nav item to **Messages** (`/communication`), added **Notifications** (`/notifications`) for all six non-admin roles (`teacher`, `record_officer`, `director`, `student`, `parent`, `education_officer`), styled `.nav-unread-badge` as a compact red pill with white text hidden when count is `0`, synced counts via `App`'s `effect()`, and updated workspace card links to **Messages**.
    - [`communication-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/communication/communication-workspace.component.ts): removed the notifications feed and read controls so `/communication` focuses solely on **Messages** and announcements.
    - [`notifications-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/communication/notifications-workspace.component.ts) & [`notifications-workspace.component.scss`](file:///d:/EMS/frontend/src/app/features/communication/notifications-workspace.component.scss): created dedicated **Notifications** page with source and unread/read filters, `Mark all as read`, `Refresh`, color-coded source pills with readable text labels (`Assignment`, `Assessment`, `Attendance`, `Announcement`, `Message`, `System`), sender metadata, `Unread`/`Read` indicator, and per-item `Mark as read` without duplicating sidebar count cards.
  - **Focused Tests**:
    - [`CommunicationWorkflowTest.php`](file:///d:/EMS/Backend/tests/Feature/Communication/CommunicationWorkflowTest.php): added `test_unread_counts_notification_sources_read_updates_and_role_boundaries`.
    - [`notifications-navigation.spec.ts`](file:///d:/EMS/frontend/src/app/features/communication/notifications-navigation.spec.ts): added Vitest coverage across all six authorized roles vs `system_admin`, sidebar badge show/hide/update behavior, separation of **Messages**, and **Notifications** source labels, sender metadata, and read-state syncing.
- **Actual verification results**:
  - Laravel Pint (`--test` on all 5 modified PHP files): **PASS (5 files)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Communication`, `tests/Feature/Assessments/AssessmentResultsWorkflowTest.php`, `tests/Feature/Assignments`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`, `tests/Feature/CrossUserWorkflowsAuditTest.php`, `tests/Feature/FullEmsDemoDatasetSeederTest.php`): **29 passed (655 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **16 test files passed (16), 66 tests passed (66)**.
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `332.90 kB` raw / `87.91 kB` transfer), and restarted `ems-frontend-1`.


## Student and Parent Messages to School Director — 2026-12-08

- **Changes made**:
  - **Backend Authorization, Scoping & Endpoints**:
    - [`CommunicationController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/CommunicationController.php):
      - Added `activeStudentAndEnrollment()`, `userHasActiveSchoolRole()`, `activeTeacherForEnrollment()`, `isStudentOrLinkedParent()`, `isStudentOrLinkedParentRecipient()`, and `studentAndParentRecipients()` to enforce student ownership, parent-child links, active student status, active school enrollment matching `students.school_id`, and active `school_user` / user `is_active` checks on the backend without trusting client `school_id`, `student_id`, or `recipient_id` values.
      - Updated `recipients()` to include active Director(s) of the student's active school (`role: 'director'`, with `school_id` and `school_name`) alongside assigned active teachers for Student and Parent callers, and allowed active school Directors to fetch student/parent recipients (`404` across schools).
      - Updated `assertParticipantsMayCommunicate()` to support Student/Parent ↔ active school Director messaging and Director replies to own-school linked students/parents, while preserving existing Teacher, Record Officer, Education Officer, and System Admin restrictions.
      - Scoped `messages()`, `unreadCounts()`, and `markMessageRead()` by `accessibleSchoolIds($user)` as well as participant identity (`sender_id`/`recipient_id`) so Directors and families cannot see or act on messages from other schools.
    - [`StudentResultsController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Assessments/StudentResultsController.php): included `students.school_id`, `students.status`, and `school:id,name` in `children()` so Parents distinguish children across different schools when composing messages.
  - **Frontend Compose & Reply UI**:
    - [`assessment-api.service.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-api.service.ts) & [`communication-api.service.ts`](file:///d:/EMS/frontend/src/app/features/communication/communication-api.service.ts): typed optional `school_id`, `status`, and `school` metadata on parent children, messages, and recipient responses.
    - [`communication-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/communication/communication-workspace.component.ts): enabled Director compose and inline **Reply** controls on received/thread messages, listed active school Directors alongside assigned Teachers for Students and Parents with explicit school labels, and made the active child and school unambiguous when a Parent selects among linked children attending different schools.
  - **Focused Tests**:
    - [`CommunicationWorkflowTest.php`](file:///d:/EMS/Backend/tests/Feature/Communication/CommunicationWorkflowTest.php): added `test_student_can_message_and_receive_replies_from_own_active_school_director_only` and `test_parent_with_children_in_different_schools_can_message_each_director_and_receive_replies`.
    - [`notifications-navigation.spec.ts`](file:///d:/EMS/frontend/src/app/features/communication/notifications-navigation.spec.ts): added Vitest coverage for Student → Director compose, multi-school Parent child/school clarity & recipient reloading, and Director inline reply submission.
- **Actual verification results**:
  - Laravel Pint (`--test` on all 3 modified PHP files): **PASS (3 files)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Communication`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`, `tests/Feature/CrossUserWorkflowsAuditTest.php`, `tests/Feature/FullEmsDemoDatasetSeederTest.php`, `tests/Feature/Assessments/AssessmentResultsWorkflowTest.php`, `tests/Feature/Students/StudentOperationsTest.php`): **46 passed (768 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **16 test files passed (16), 67 tests passed (67)**.
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `332.90 kB` raw / `87.89 kB` transfer), and restarted `ems-frontend-1`.


## Email-Style Conversation Threads on Messages Page — 2026-12-08

- **Changes made**:
  - **Grouped Email-Thread Layout & Styles**:
    - [`communication-workspace.component.scss`](file:///d:/EMS/frontend/src/app/features/communication/communication-workspace.component.scss): created responsive green/cream two-pane desktop thread layout (`.threads-layout`, `.conversation-list`, `.thread-view`, `.thread-messages`) stacking cleanly on mobile (`< 900px`), visually distinguishing sent (`border-right: 4px solid var(--brand)`, soft green tint) and received (`border-left: 4px solid var(--brand-2)`, crisp surface) messages alongside explicit text badges.
    - [`communication-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/communication/communication-workspace.component.ts): grouped messages by real `(school_id, student_id, sorted participant IDs)` conversations sorted by latest activity, ordered messages chronologically (`oldest -> newest`) inside the open thread, replaced per-message Reply buttons with a single open-thread reply form (`threadReplyBody` signal + **Send** button) keeping full history visible while replying, highlighted the active conversation with `aria-current="true"`, displayed sender/recipient names clearly on conversations and every message, and preserved `Unread`/`Read` badges + `Mark as read`.
  - **Focused Tests**:
    - [`notifications-navigation.spec.ts`](file:///d:/EMS/frontend/src/app/features/communication/notifications-navigation.spec.ts): updated Director reply verification to use the single open-thread reply form and added `'groups messages into chronological email-style threads with sent/received distinction, single reply box, and open-conversation state'` covering grouping, chronological order, sent/received markers, single reply `Send`, unread/read indicators, and conversation switching.
- **Actual verification results**:
  - Backend communication suite (`tests/Feature/Communication` on `ems_test_database`): **7 passed (124 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **16 test files passed (16), 68 tests passed (68)**.
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `332.90 kB` raw / `87.91 kB` transfer), and restarted `ems-frontend-1`.


## Compact Chat List & Foreground Chat Modal on Messages Page — 2026-12-08

- **Changes made**:
  - **Compact Chat List & Responsive Foreground Chat Modal**:
    - [`communication-workspace.component.scss`](file:///d:/EMS/frontend/src/app/features/communication/communication-workspace.component.scss): replaced the side-by-side inline split with compact single-column chat rows (`.conversation-row`, 42px `.chat-avatar`, single-line preview, time, and unread pill) plus a centered foreground modal (`.chat-modal-backdrop`, `.chat-modal` sizing to `92dvh` full-width sheet on `@media (max-width: 720px)`) with a sticky header, scrollable chronological `.chat-modal-messages` pane, and pinned compact `.chat-modal-reply` input/button bar.
    - [`communication-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/communication/communication-workspace.component.ts): kept `selectedConversationKey` closed (`null`) by default so only started conversations appear in the compact list sorted by latest activity, added a clear `"No conversations yet"` empty state with a **Start a message** focus button when no conversations exist, opened clicked conversations inside `#chat-thread-modal` (`role="dialog"`, `aria-modal="true"`) with chronological sent/received bubbles, persistent recipient name header, compact reply textarea + **Send** button, and accessible **Close** / backdrop click / **Escape** / `Tab` trapping that returns focus to the triggering card without losing the user's list state.
  - **Focused Tests**:
    - [`notifications-navigation.spec.ts`](file:///d:/EMS/frontend/src/app/features/communication/notifications-navigation.spec.ts): updated Messages page tests for compact started-only chat cards (verifying unmessaged recipients are excluded and empty state offers **Start a message**), opening `#chat-thread-modal` on click, marking messages read inside the modal, sending replies via `.chat-modal-reply`, and closing via Close / **Escape** back to the list.
- **Actual verification results**:
  - Backend communication suite (`tests/Feature/Communication` on `ems_test_database`): **7 passed (124 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **16 test files passed (16), 68 tests passed (68)**.
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `332.90 kB` raw / `87.80 kB` transfer), and restarted `ems-frontend-1`.


## Separated Announcements Navigation & Dedicated Page — 2026-12-09

- **Changes made**:
  - **Dedicated Announcements Page & Styles**:
    - [`announcements-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/communication/announcements-workspace.component.ts), [`announcements-workspace.component.scss`](file:///d:/EMS/frontend/src/app/features/communication/announcements-workspace.component.scss), and [`styles.scss`](file:///d:/EMS/frontend/src/styles.scss): built dedicated `/announcements` page reusing existing `CommunicationApiService.announcements()` and `publishAnnouncement()`, displaying responsive high-contrast EMS green/cream announcement cards (`.announcement-card`, `.featured` highlight on the latest notice) with explicit non-color-alone text pills (`Latest notice` / `Official notice`, `School: ...`, `Audience: ...`), author and timestamp footer, loading/empty/retryable-error states, and Director/Record Officer school-scoped publishing controls.
  - **Navigation, Routes & Separated Messages**:
    - [`app.ts`](file:///d:/EMS/frontend/src/app/app.ts), [`app.routes.ts`](file:///d:/EMS/frontend/src/app/app.routes.ts), and [`workspace-page.component.ts`](file:///d:/EMS/frontend/src/app/features/workspace/workspace-page.component.ts): added **Announcements** (`/announcements`) to the `Community` sidebar group and `roleGuard` for all six authorized roles (`teacher`, `record_officer`, `director`, `student`, `parent`, `education_officer`) while excluding `system_admin`, updated Messages nav hint to `Direct conversations`, and pointed the dashboard **Recent announcements** widget link to `/announcements` (`Open announcements →`).
    - [`communication-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/communication/communication-workspace.component.ts): removed all announcement state, publishing form, listing, and `/communication/announcements` API calls so `/communication` focuses strictly on **Send a message** and private conversations.
  - **Focused Tests**:
    - [`CommunicationWorkflowTest.php`](file:///d:/EMS/Backend/tests/Feature/Communication/CommunicationWorkflowTest.php): expanded announcement visibility assertions verifying non-targeted same-school roles are excluded while targeted roles and authors receive scoped announcements.
    - [`notifications-navigation.spec.ts`](file:///d:/EMS/frontend/src/app/features/communication/notifications-navigation.spec.ts): verified `/announcements` sidebar navigation and `roleGuard` across all 6 authorized roles vs `system_admin`, confirmed `CommunicationWorkspaceComponent` makes no `/communication/announcements` requests, and added dedicated tests for `AnnouncementsWorkspaceComponent` loading, error/retry, empty state, non-color-alone badges, and role-based publishing.
- **Actual verification results**:
  - Laravel Pint (`--test` on `tests/Feature/Communication/CommunicationWorkflowTest.php`): **PASS (1 file)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Communication`, `tests/Feature/CrossUserWorkflowsAuditTest.php`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`, `tests/Feature/FullEmsDemoDatasetSeederTest.php`): **13 passed (351 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **16 test files passed (16), 69 tests passed (69)**.
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `333.42 kB` raw / `87.99 kB` transfer), and restarted `ems-frontend-1`.


## Student Document Upload in Documents & ID Cards — 2026-12-09

- **School category storage gap & proposed solution**:
  - Inspected `schools`, `student_documents`, `School`, `StudentDocument`, `StudentPolicy`, and `StudentRecordsController`. EMS did not store per-school required/configured document categories (categories were previously hardcoded in `StudentRecordsController::uploadDocument()`).
  - Proposed smallest school-scoped solution (without adding unrequested setup UI or invented school requirements): an additive `school_document_categories` table scoped by `school_id` (`code`, `label`, `is_required`, `is_active`, unique `(school_id, code)`) merged with the confirmed base student categories.
- **Changes made**:
  - **Backend Authorization, Category Eligibility & Concurrency**:
    - [`StudentPolicy.php`](file:///d:/EMS/Backend/app/Policies/StudentPolicy.php): updated `manageDocuments()` to allow an owning active `student` in an active `school` to upload their own documents (`404` for cross-student, `403` when inactive or for non-upload roles like `parent`/`director`/`teacher`), preserving existing Record Officer `students.documents.manage` and Director `students.documents.review` boundaries.
    - [`StudentDocumentResource.php`](file:///d:/EMS/Backend/app/Http/Resources/Students/StudentDocumentResource.php): added human-readable `category_label` alongside `document_type`.
    - [`StudentRecordsController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Students/StudentRecordsController.php): updated `documents()` to return `can_upload` and dynamic school-scoped `eligible_categories` (`birth_certificate` → `Birth Certificate`, `medical_record` → `Medical Record`, `previous_transcript` → `Previous Transcript` for students, excluding categories that already have a `pending` or `verified` submission in `$student->school_id` while re-enabling `rejected` categories); updated `uploadDocument()` to enforce allowed category codes, PDF/JPG/PNG + 10 MB file validation, private `local` storage, server-forced `pending` status/null review fields, and `lockForUpdate()` inside `DB::transaction()` to prevent duplicate concurrent uploads (deleting temp storage on failure).
  - **Frontend Upload Form, Progress & History**:
    - [`student-records-api.service.ts`](file:///d:/EMS/frontend/src/app/features/students/student-records-api.service.ts) & [`student-records.component.ts`](file:///d:/EMS/frontend/src/app/features/students/student-records.component.ts): updated `#student-documents-panel` so owning students (and Record Officers) see the **Record category** combo box populated from eligible categories, separate PDF/JPG/PNG + 10 MB client validation, `Upload document` submit with upload percentage progress and double-submit protection, loading/empty/all-covered/error/success states, and preserved rejected document history + reviewer notes alongside `Download` and Director-only `Verify`/`Reject` actions.
  - **Focused Tests**:
    - [`StudentRecordsTest.php`](file:///d:/EMS/Backend/tests/Feature/Students/StudentRecordsTest.php): added `test_student_can_upload_eligible_record_categories_and_cannot_duplicate_pending_or_verified_documents` and `test_rejected_document_category_becomes_eligible_again_while_preserving_history_and_enforcing_boundaries`.
    - [`student-records.component.spec.ts`](file:///d:/EMS/frontend/src/app/features/students/student-records.component.spec.ts): added `'lets owning students upload eligible record categories with progress, blocks duplicates until rejected, and validates files separately'`.
- **Actual verification results**:
  - Laravel Pint (`--test` on all 4 modified PHP files): **PASS (4 files)**.
  - Backend PHPUnit on `ems_test_database` (`tests/Feature/Students`, `tests/Feature/TimetableAndStudentScopeVisibilityTest.php`, `tests/Feature/Auth/RoleAuthorizationMatrixTest.php`, `tests/Feature/CrossUserWorkflowsAuditTest.php`): **48 passed (776 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **16 test files passed (16), 70 tests passed (70)**.
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `333.42 kB` raw / `87.91 kB` transfer), and restarted `ems-frontend-1`.
  - **Spacing & visual polish (2026-12-09)**: grouped `#student-documents-panel` upload controls inside `.doc-upload-card` with clear vertical gaps above the document table (`margin-bottom: 1.5rem`), styled `.doc-count-pill` and `.doc-feedback-area`, kept `Category`, `Status`, `Uploaded`, and `Actions` aligned without awkward two-line wrapping, and added responsive `data-label` stacked card rows on narrow screens (`<= 760px`) in [`student-records.component.ts`](file:///d:/EMS/frontend/src/app/features/students/student-records.component.ts) & [`student-records.component.scss`](file:///d:/EMS/frontend/src/app/features/students/student-records.component.scss); re-verified [`StudentRecordsTest.php`](file:///d:/EMS/Backend/tests/Feature/Students/StudentRecordsTest.php) (**12 passed, 150 assertions**), Vitest (**16 test files, 70 tests passed**), `npx ng build` (**333.42 kB** raw / **88.02 kB** transfer), and restarted `ems-frontend-1`.

## Profile Email-Verification Prompt Removal — 2026-12-09

- **Backend / API Inspection**:
  - Confirmed email verification remains actively wired on the backend: [`User.php`](file:///d:/EMS/Backend/app/Models/User.php) implements `MustVerifyEmailContract`, [`AuthController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/AuthController.php) resets `email_verified_at` and dispatches `VerifyEmail` when email changes (`updateProfile`), serves `POST /api/auth/email/verification-notification` (`resendVerification`, named `auth.email.verification-notification` in [`api.php`](file:///d:/EMS/Backend/routes/api.php)), and includes `email_verified` in `userPayload()`.
  - Kept all backend verification routes, mailers, email-update flows, password reset, account creation, and [`AuthService`](file:///d:/EMS/frontend/src/app/core/auth/auth.service.ts) `resendEmailVerification()` intact.
- **Frontend UI & Spec**:
  - Updated [`profile-page.component.ts`](file:///d:/EMS/frontend/src/app/features/auth/profile-page.component.ts) to remove the email-verification notice block, `"Resend verification email"` button, verification UI signals (`resendingVerification`, `verificationNotice`, `verificationError`), and `resendVerification()` method while preserving `saveProfile()` and `changePassword()`.
  - Added [`profile-page.component.spec.ts`](file:///d:/EMS/frontend/src/app/features/auth/profile-page.component.spec.ts) confirming neither the verification status prompt nor `"Resend verification email"` button renders for unverified or verified users while profile and password updates continue working.
- **Verification**:
  - Frontend Vitest (`npx ng test --watch=false`): **17 test files passed (17), 71 tests passed (71)** (`profile-page.component.spec.ts`: **1 test passed**).
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `333.42 kB` raw / `87.95 kB` transfer), and restarted `ems-frontend-1`.

## Teacher Assignment Submissions List & Detail Modal — 2026-12-09

- **Backend Lateness, Protected Inline Open & Enrollment Scope**:
  - Updated [`AssignmentSubmissionResource.php`](file:///d:/EMS/Backend/app/Http/Resources/Assignments/AssignmentSubmissionResource.php) to include server-computed `is_late` comparing `submitted_at` against `assignment.due_at` (`submitted_at->gt(due_at)`), preserving late status even after grading updates `status` to `graded` while keeping on-time submissions unmarked.
  - Updated [`AssignmentController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Assignments/AssignmentController.php) to eager-load `assignment:id,due_at`, tighten `authorizeTeacherOwner()` and `isTeacherOwner()` to verify assignment school/section/academic-year alignment, enforce active section/school/academic-year student enrollment scoping via `applySubmissionAssignmentScope()` and `enrollmentMatchesAssignmentScope()` across `index()`, `submissions()`, `grade()`, and `canDownloadSubmissionAttachment()`, and support optional `?disposition=inline` on the protected `downloadAttachment` route for safe MIME types with `X-Content-Type-Options: nosniff`.
- **Frontend Submissions List & Detail Modal**:
  - Updated [`assignment-api.service.ts`](file:///d:/EMS/frontend/src/app/features/assignments/assignment-api.service.ts), [`assignment-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/assignments/assignment-workspace.component.ts), and [`assignment-workspace.component.scss`](file:///d:/EMS/frontend/src/app/features/assignments/assignment-workspace.component.scss) so clicking **View submissions** opens `#teacher-submissions-panel` with compact, keyboard-accessible student cards showing student name, registration number, submission timestamp, grading status (`Graded` + score or `Pending review`), prominent **Late** badge + subtle red card accent for late work, and empty state (`No submissions have been received for this assignment yet.`).
  - Clicking any student card opens `#submission-detail-modal` (`role="dialog"`, `aria-modal="true"`, Escape/backdrop/Close with focus return) displaying student name and ID, submission time, deadline & timeliness status, existing grade & feedback, submitted text answer (when present), uploaded file with authorized **Open** (`disposition=inline` + `window.open`) and **Download** actions (only when an attachment exists), and score/feedback grading form preserving all existing validation rules.
- **Focused Tests & Verification**:
  - [`AssignmentWorkflowTest.php`](file:///d:/EMS/Backend/tests/Feature/Assignments/AssignmentWorkflowTest.php): added `test_submissions_list_calculates_late_status_across_grading_supports_protected_inline_open_and_excludes_out_of_scope_enrollments` and `test_same_school_other_class_teacher_and_cross_school_teacher_are_denied_submission_list_files_and_grading`.
  - [`assignment-workspace.component.spec.ts`](file:///d:/EMS/frontend/src/app/features/assignments/assignment-workspace.component.spec.ts): updated attachment open/download and modal grading tests and added empty-state, compact-card late vs on-time display, and detail-modal tests.
  - Laravel Pint (`--test` on 3 PHP files): **PASS (3 files)**.
  - Backend PHPUnit on `ems_test_database` (`AssignmentWorkflowTest.php`, `AssessmentResultsWorkflowTest.php`, `RoleAuthorizationMatrixTest.php`, `CrossUserWorkflowsAuditTest.php`): **25 passed (615 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **17 test files passed (17), 72 tests passed (72)** (`assignment-workspace.component.spec.ts`: **6 tests passed**).
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `333.42 kB` raw / `87.98 kB` transfer), and restarted `ems-frontend-1`.

## Final Term Subject-Result Review & Publication — 2026-12-09

- **Additive Schema Changes ([`2026_12_09_000001_create_final_subject_results_tables.php`](file:///d:/EMS/Backend/database/migrations/2026_12_09_000001_create_final_subject_results_tables.php)) — Zero existing tables altered or dropped**:
  - `final_subject_results`: tracks one official final subject-result workflow per `(school_id, academic_year_id, term_id, section_id, subject_id)` (`final_subject_results_scope_unique`), storing `school_class_id`, `teacher_id`, `status` (`draft|submitted|rejected|approved|published`), `current_revision`, `published_revision`, `correction_reason`, `submitted_by`/`submitted_at`, `reviewed_by`/`reviewed_at`/`review_note`, `published_by`/`published_at`, `active_grading_scale_id`/`active_grading_scale_name`, and `source_summary` (`json`).
  - `final_subject_result_entries`: stores immutable per-revision student snapshots (`final_subject_result_id`, `revision`, `student_enrollment_id`, `student_id`, `earned_marks`, `maximum_marks`, `percentage`, `grade`, `grade_point`, `grading_scale_id`, `grading_scale_name`, `assessment_count`, `absent_assessment_count`, `assignment_count`, `has_no_graded_marks`, `breakdown`), preserving previously published revisions when source marks change until a revised batch is Director-approved and published.
  - `final_subject_result_events`: audit timeline (`final_subject_result_id`, `revision`, `actor_id`, `event`, `from_status`, `to_status`, `note`, `metadata`, `occurred_at`).
  - Applied safely via `php artisan migrate --path=database/migrations/2026_12_09_000001_create_final_subject_results_tables.php --force` on both `ems_test_database` and `ems_database`.
- **Backend Models, Calculator, API & Student Published Results**:
  - Added [`FinalSubjectResult.php`](file:///d:/EMS/Backend/app/Models/FinalSubjectResult.php), [`FinalSubjectResultEntry.php`](file:///d:/EMS/Backend/app/Models/FinalSubjectResultEntry.php), and [`FinalSubjectResultEvent.php`](file:///d:/EMS/Backend/app/Models/FinalSubjectResultEvent.php).
  - Created [`FinalSubjectResultCalculator.php`](file:///d:/EMS/Backend/app/Services/Assessments/FinalSubjectResultCalculator.php) combining same-school/year/term/section/subject assessments and published scored assignments (`sum earned / sum max * 100` unweighted, exact rational half-up 2dp rounding, `100%` cap on legacy/extra-credit totals without permitting invalid over-max input, `Absent` excluded from numerator & denominator, `"No graded marks"` when no numeric graded work exists, configured active school grading scale lookup only, blocking missing assessment marks and missing/ungraded assignment submissions, and live change detection against published revisions).
  - Added [`FinalSubjectResultController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Assessments/FinalSubjectResultController.php) and `/api/final-subject-results/*` routes in [`api.php`](file:///d:/EMS/Backend/routes/api.php) enforcing teacher section/subject/term authorization, whole-section locked submission, Director review (`approved`/`rejected` with required comment, no mark editing), publication, and post-publication revision workflow requiring a `correction_reason`, Director approval, audit history, and notifications to affected students and parents.
  - Updated [`AssessmentResultCalculator.php`](file:///d:/EMS/Backend/app/Services/Assessments/AssessmentResultCalculator.php) so student/parent `subject_results`, `term_summaries`, and `overall` read exclusively from Director-published `FinalSubjectResult` snapshots (`published_revision`), eliminating double counting while preserving individual published quizzes/tests/exams in `assessment_results`.
- **Frontend UI & Verification**:
  - Updated [`assessment.models.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment.models.ts), [`assessment-api.service.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-api.service.ts), [`assessment-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace.component.ts), and [`assessment-workspace.component.scss`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace.component.scss) with Teacher `#teacher-final-results-panel`, Director queues & `#director-final-review-modal`, and clearly labeled Student/Parent Published Final Subject Results vs Assessment Marks views.
  - Updated [`AssessmentResultsWorkflowTest.php`](file:///d:/EMS/Backend/tests/Feature/Assessments/AssessmentResultsWorkflowTest.php) and created [`FinalSubjectResultWorkflowTest.php`](file:///d:/EMS/Backend/tests/Feature/Assessments/FinalSubjectResultWorkflowTest.php) and [`assessment-workspace-final-results.spec.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace-final-results.spec.ts).
  - Laravel Pint (`--test` on all 11 PHP files): **PASS (11 files)**.
  - Backend PHPUnit on `ems_test_database` (`FinalSubjectResultWorkflowTest.php`, `AssessmentResultsWorkflowTest.php`, `AssessmentReportsTest.php`, `AssignmentWorkflowTest.php`, `RoleAuthorizationMatrixTest.php`, `CrossUserWorkflowsAuditTest.php`, `TimetableAndStudentScopeVisibilityTest.php`): **38 passed (968 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **18 test files passed (18), 75 tests passed (75)** (`assessment-workspace-final-results.spec.ts`: **3 tests passed**).
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `333.76 kB` raw / `88.05 kB` transfer; note `assessment-workspace.component.scss` emitted a budget warning at `13.21 kB` vs `12.00 kB`), and restarted `ems-frontend-1`.
  - **Final-Result Card Redesign & Live QA Workflow (2026-12-09)**:
    - Redesigned `#teacher-final-results-panel` in [`assessment-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace.component.ts) and [`assessment-workspace.component.scss`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace.component.scss): separated the header status/scale badges from a dedicated `.final-controls-bar` grid, removed duplicate scope text, replaced crowded count chips with a `.final-kpi-grid` completion strip, added `.final-blocker-card` + side-by-side `.final-sources-grid` cards with completion pills, and consolidated Student + Student ID cleanly in the breakdown table.
    - Re-verified Vitest (**18 test files, 75 tests passed**), `npx ng build` (**PASS**, initial total `333.42 kB` raw / `87.96 kB` transfer; `assessment-workspace.component.scss` budget warning `14.81 kB` vs `12.00 kB`), and restarted `ems-frontend-1`.
    - Live app API execution (`http://localhost:8000` via Sanctum session + CSRF): signed in as `qa.student@ems-demo.test`, submitted missing assignment `12` (*Grade 9 Computer Science — Algorithms Intro*, submission `id: 22`); signed in as `qa.teacher@ems-demo.test`, graded submission `22` (`18.00 / 20.00`); verified `/api/final-subject-results/preview` (`section_id=281&subject_id=239&term_id=18`) cleared `QA Student`'s incomplete marker (`106.00 / 120.00 = 88.33%`, `assignment_graded: 1`, `assignment_incomplete: 1`). Remaining blocker on section `281` submission/publication: real student `Dawit Gebre` (`UGR/4343/19`, `dawityohansgebre@gmail.com`) still has ungraded submission `id: 16` (intentionally untouched), and no `QA Director` account exists in `ems_database`.
  - **Incomplete Counted Assignment Handling (`I — Incomplete`, Provisional & Non-Blocking Submission — 2026-12-09)**:
    - Updated [`FinalSubjectResultCalculator.php`](file:///d:/EMS/Backend/app/Services/Assessments/FinalSubjectResultCalculator.php) so any student with `incomplete_assignment_count > 0` (`missing_submission` or `ungraded`) receives `grade: 'I'`, `grade_point: null`, `grade_label: 'I — Incomplete'`, `is_incomplete: true`, `is_provisional: true` (when graded marks exist), and `incomplete_assignments` listing affected assignments. Moved incomplete-assignment notices out of `blockers` into `incomplete_warnings` so missing assessment marks (`assessment_missing > 0`) still block submission (`blocked: true`) while sections containing `I — Incomplete` students remain submittable (`can_submit: true`).
    - Updated [`FinalSubjectResultController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Assessments/FinalSubjectResultController.php) and [`AssessmentResultCalculator.php`](file:///d:/EMS/Backend/app/Services/Assessments/AssessmentResultCalculator.php) so submitted/reviewed batches, published subject rows, term summaries, and overall totals preserve `grade: 'I'`, `is_incomplete`, `is_provisional`, `incomplete_assignments`, and `incomplete_student_count`, never presenting provisional totals as a completed final letter grade on term/overall summaries.
    - Updated [`assessment.models.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment.models.ts), [`assessment-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace.component.ts), and [`assessment-workspace.component.scss`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace.component.scss) to display `I — Incomplete` badges, `Provisional` percentage pills, amber `.final-warning-card` notices, and per-assignment incomplete breakdowns across Teacher preview, Director review queue/modal, Student/Parent Published results, and unofficial Transcript.
    - Updated [`FinalSubjectResultWorkflowTest.php`](file:///d:/EMS/Backend/tests/Feature/Assessments/FinalSubjectResultWorkflowTest.php) and [`assessment-workspace-final-results.spec.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace-final-results.spec.ts):
      - Laravel Pint (`--test` on 4 edited PHP files): **PASS (4 files)**.
      - Backend PHPUnit on `ems_test_database` (7 suites: `FinalSubjectResultWorkflowTest`, `AssessmentResultsWorkflowTest`, `AssessmentReportsTest`, `AssignmentWorkflowTest`, `RoleAuthorizationMatrixTest`, `CrossUserWorkflowsAuditTest`, `TimetableAndStudentScopeVisibilityTest`): **38 passed (1017 assertions)**.
      - Frontend Vitest (`npx ng test --watch=false`): **18 test files passed (18), 76 tests passed (76)** (`assessment-workspace-final-results.spec.ts`: **4 tests passed**).
      - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `333.42 kB` raw / `87.95 kB` transfer; `assessment-workspace.component.scss` budget warning `14.90 kB` vs `12.00 kB`), and restarted `ems-frontend-1`.
      - Live `/api/final-subject-results/preview?section_id=281&subject_id=239&term_id=18` check (`qa.teacher@ems-demo.test`): confirmed `can_submit: true`, `counts.blocked: false`, `incomplete_warnings` populated, `QA Student` (`QA/9001/19`) shows `106.00/120.00` (`88.33%`, Grade `B`), and untouched student `Dawit Gebre` (`UGR/4343/19`) shows `88.00/100.00` (`88%`, `Provisional`) with `I — Incomplete` citing `Grade 9 Computer Science — Algorithms Intro` (`ungraded`).

## Consistent Modal Closing, Error Retention & Focus Restoration — 2026-12-09

- Updated [`ConfirmDialogComponent`](file:///d:/EMS/frontend/src/app/shared/confirm-dialog.component.ts) to capture the opening trigger element, trap Tab focus, focus the dialog control with `{ preventScroll: true }`, support `@Input() error` + `(noteChanged)` inside `.confirmation-dialog`, and return focus with `{ preventScroll: true }` (supporting optional `fallbackFocusSelector`) only after the dialog closes cleanly.
- Updated [`AssessmentWorkspaceComponent`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace.component.ts): removed premature error-path `closeDialog()` calls on all teacher/Director confirmation dialogs so errors render inside the open dialog, ensured Director `Approve`/`Reject` closes both `app-confirm-dialog` and `#director-review-modal` / `#director-final-review-modal` ONLY after success, refreshes queues, preserves success notices, and restores focus cleanly to the review button or section heading (`#director-review-section` / `#director-final-review-queue`) with `{ preventScroll: true }`.
- Updated [`AssignmentWorkspaceComponent`](file:///d:/EMS/frontend/src/app/features/assignments/assignment-workspace.component.ts): auto-closes `#submission-detail-modal` after `grade()` succeeds, displays `gradingNotice` on `#teacher-submissions-panel`, restores focus to `#submission-card-{id}` with `{ preventScroll: true }`, traps Tab inside `#submission-detail-modal`, and keeps `#submission-detail-modal` / `app-confirm-dialog` (`publish`, `remove`) open with errors on validation or server failure.
- Updated [`AttendanceWorkspaceComponent`](file:///d:/EMS/frontend/src/app/features/attendance/attendance-workspace.component.ts) (fixed `requestSaveSession` closing the modal before `createSession`/`updateSession` succeeded, plus `review`/`submit` errors), [`StudentMobilityComponent`](file:///d:/EMS/frontend/src/app/features/students/student-mobility.component.ts), [`StudentRecordsComponent`](file:///d:/EMS/frontend/src/app/features/students/student-records.component.ts), [`ExamScheduleWorkspaceComponent`](file:///d:/EMS/frontend/src/app/features/timetables/exam-schedule-workspace.component.ts), [`TimetableWorkspaceComponent`](file:///d:/EMS/frontend/src/app/features/timetables/timetable-workspace.component.ts), [`CommunicationWorkspaceComponent`](file:///d:/EMS/frontend/src/app/features/communication/communication-workspace.component.ts) (`preventScroll: true` on `closeChatModal`), [`AccountManagementComponent`](file:///d:/EMS/frontend/src/app/features/admin/account-management.component.ts) (in-dialog `deleteError`, Escape, trigger focus return), [`StudentOperationsComponent`](file:///d:/EMS/frontend/src/app/features/students/student-operations.component.ts), [`StudentParentRegistrationComponent`](file:///d:/EMS/frontend/src/app/features/students/student-parent-registration.component.ts), and [`TeacherManagementComponent`](file:///d:/EMS/frontend/src/app/features/students/teacher-management.component.ts).
- Updated [`assessment-workspace-director.spec.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace-director.spec.ts), [`assignment-workspace.component.spec.ts`](file:///d:/EMS/frontend/src/app/features/assignments/assignment-workspace.component.spec.ts), [`attendance-workspace.component.spec.ts`](file:///d:/EMS/frontend/src/app/features/attendance/attendance-workspace.component.spec.ts), and [`student-registration-workflows.spec.ts`](file:///d:/EMS/frontend/src/app/features/students/student-registration-workflows.spec.ts).
- Verified with `npx ng test --watch=false` (**18 test files passed, 76 tests passed**) and `npx ng build` (**PASS**, initial total `333.42 kB` raw / `88.00 kB` transfer; `assessment-workspace.component.scss` budget warning `14.90 kB` vs `12.00 kB`), and restarted `ems-frontend-1`.

## Record Officer Timetable Filters Inside Weekly Entries Card — 2026-12-09

- Updated [`timetable-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/timetables/timetable-workspace.component.ts) and [`timetable-workspace.component.scss`](file:///d:/EMS/frontend/src/app/features/timetables/timetable-workspace.component.scss):
  - Removed the separate `<section class="panel filters">` card above **Add timetable entry**, moved the read-only `Assigned school` label cleanly into `<header>`, and placed the **Academic year** (`filterYear`) and **Weekday** (`filterDay`) filters inside `#authorized-schedule-panel` beside/wrapping below its **Authorized schedule / Weekly entries** heading (plus multi-school Director `School` selector when applicable), applying only to `load()` for the timetable list while leaving `#timetable-entry-form` completely intact.
  - Updated [`timetable-workspace.spec.ts`](file:///d:/EMS/frontend/src/app/features/timetables/timetable-workspace.spec.ts) to assert no separate `.panel.filters` card exists, filters live inside `#authorized-schedule-panel`, and filter changes only reload `api.index` without mutating `#timetable-entry-form` draft state.
  - Verified with `npx ng test --watch=false` (**18 test files passed, 76 tests passed**), `npx ng build` (**PASS**, initial total `333.42 kB` raw / `87.95 kB` transfer), and `docker restart ems-frontend-1`.

## Separate Class & Section and Subject Dropdowns in Record Officer Timetable Form — 2026-12-09

- Updated [`TimetableController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Timetables/TimetableController.php):
  - Refined `assertReferencesMatch()` to return clear, field-specific 422 validation errors enforcing school scope, academic year/term alignment, subject assignment to the selected section (`class_subjects.section_id`), and active teacher authorization on that `class_subject`.
  - Updated `assertNoConflicts()` and `conflictClassSectionLabel()` (`Grade · Class · Section X`) so both section and teacher overlap errors identify the actual conflicting teacher, section, subject, day, and time.
- Updated [`timetable-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/timetables/timetable-workspace.component.ts):
  - Replaced the combined **Class, section and subject** selector inside `#timetable-entry-form` with separate **Class and section** (`name="section"`, backed by `availableSections()` from `options.classes` + `sections` so classes/sections with no subjects assigned yet remain selectable without showing subject names) and **Subject** (`name="classSubject"`, dynamically filtered from `options.class_subjects` for the chosen section).
  - Deduplicated inline error and conflict alerts (`visibleFormError()`, `sectionConflictEntry()`, `teacherFieldError()`, `timeFieldError()`, `sectionFieldError()`, `subjectFieldError()`, `termFieldError()`) so stale/duplicate errors clear immediately on field selection changes and conflicting section/teacher messages appear once with teacher, section, day, and time details.
- Updated [`TimetableWorkflowTest.php`](file:///d:/EMS/Backend/tests/Feature/Timetables/TimetableWorkflowTest.php), [`TimetableAndStudentScopeVisibilityTest.php`](file:///d:/EMS/Backend/tests/Feature/TimetableAndStudentScopeVisibilityTest.php), and [`timetable-workspace.spec.ts`](file:///d:/EMS/frontend/src/app/features/timetables/timetable-workspace.spec.ts):
  - Laravel Pint (`--test` on 3 PHP files): **PASS (3 files)**.
  - Backend PHPUnit (`ems_test_database`: `TimetableWorkflowTest`, `TimetableAndStudentScopeVisibilityTest`, `RoleAuthorizationMatrixTest`, `CrossUserWorkflowsAuditTest`): **16 passed (463 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **18 test files passed (18), 76 tests passed (76)**.
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `333.42 kB` raw / `87.97 kB` transfer), and restarted `ems-frontend-1`.

## Accurate Time-Overlap & Status-Based Timetable Conflict Checking — 2026-12-09

- **Root Cause**: Both `TimetableController::assertNoConflicts()` and frontend `TimetableWorkspaceComponent::sectionConflictEntry()` previously matched `samePeriod` (`period_number === draft.period_number`) in an OR clause with time overlap, causing a non-overlapping selection like `Monday 02:00–04:45` (Period 1) to falsely conflict with a saved `Monday 08:00–08:45` (Period 1) entry; frontend conflict checks also ran before all form fields were selected/valid and used string comparison instead of integer minutes.
- Updated [`TimetableController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Timetables/TimetableController.php):
  - Removed the `period_number` OR shortcut from `assertNoConflicts()` so conflicts check only genuine overlapping time intervals (`normalizeDbTime($start) < existing.ends_at` and `normalizeDbTime($end) > existing.starts_at`).
  - Explicitly restricted reserving statuses to `whereIn('status', ['draft', 'pending', 'approved'])` (rejected/non-reserving records do not reserve slots).
- Updated [`timetable-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/timetables/timetable-workspace.component.ts):
  - Added `hasCompleteConflictSelection()`, `hasReadyConflictInputs()`, `timeOrderError()`, `parseMinutes()`, `formatClockTime()`, `matchesConflictScope()`, and `loadedUnfilteredConflictPool` tracking:
    - Does not evaluate or display conflicts until academic year, class/section, subject, teacher, weekday (1–6), start time, and valid end time (`ends_at > starts_at`) are selected.
    - Compares times numerically in integer minutes since midnight with zero `Date`/timezone conversion and normalizes `HH:MM:SS`/`HH:MM`.
    - Matches strictly against persisted entries sharing school scope, academic year, term overlap rules (`null` or matching term), weekday, and reserving status (`draft`/`pending`/`approved`), ignoring `rejected` and out-of-school records and keeping the unfiltered conflict pool synced when weekly-entry filters are active.
- Updated [`TimetableWorkflowTest.php`](file:///d:/EMS/Backend/tests/Feature/Timetables/TimetableWorkflowTest.php) (`test_non_overlapping_times_on_same_period_and_weekday_are_not_blocked_as_conflicts`) and [`timetable-workspace.spec.ts`](file:///d:/EMS/frontend/src/app/features/timetables/timetable-workspace.spec.ts):
  - Laravel Pint (`--test` on 2 edited PHP files): **PASS (2 files)**.
  - Backend PHPUnit (`ems_test_database`: `TimetableWorkflowTest`, `TimetableAndStudentScopeVisibilityTest`, `RoleAuthorizationMatrixTest`, `CrossUserWorkflowsAuditTest`): **17 passed (475 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **18 test files passed (18), 77 tests passed (77)** (`timetable-workspace.spec.ts`: **6 passed**).
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `333.42 kB` raw / `87.98 kB` transfer), and restarted `ems-frontend-1`.

## Cross-Role Timetable Visibility & Workflow Verification — 2026-12-09

- **End-to-End Trace & Live Read-Only Verification (`ems_database`)**:
  - Inspected live `ems_database` records via `TimetableController::index()` across real user accounts (`approved_total=36`, `anomalies=0` for School 5 `Menelik`):
    - `dawitjohn07@gmail.com` (`record_officer`) and `dawityohans2026@gmail.com` (`director`): **44** entries (`approved, draft, pending, rejected`, including approved ID `44` and draft ID `56`).
    - `qa.teacher@ems-demo.test` (`teacher`): **1** entry (`approved` ID `44` only; `draft 56` hidden).
    - `demo.teacher.history@ems-demo.test` (`teacher`): **5** entries (`approved` only; `draft 56` & `pending` hidden).
    - `qa.student@ems-demo.test` & `dawityohansgebre@gmail.com` (`student`, active section `281`): **16** entries (`approved` only, including `44`; `draft 56` hidden).
    - `dawit.ugr-4173-16@ems.et` (`student`, active section `79`): **2** entries (`approved` only; section `79` `draft 56` hidden).
    - `qa.parent@ems-demo.test` & `dawityohansg@gmail.com` (`parent` linked to active section `281` children): **16** entries (`approved` only, including `44`; `draft 56` hidden).
    - `dawit.-4173-16@aau.edu.et` (`education_officer`): **36** entries (`approved` only; `draft 56` hidden).
    - `admin@ems.local` (`system_admin`): **0** entries via controller (`403` at HTTP middleware route).
  - Verified frontend route/menu access ([`app.routes.ts`](file:///d:/EMS/frontend/src/app/app.routes.ts#L110-L115), [`app.ts`](file:///d:/EMS/frontend/src/app/app.ts#L34)), Today's Schedule widget ([`workspace-page.component.ts`](file:///d:/EMS/frontend/src/app/features/workspace/workspace-page.component.ts#L356-L387)), and [`TimetableWorkspaceComponent`](file:///d:/EMS/frontend/src/app/features/timetables/timetable-workspace.component.ts) refresh behavior across Record Officer submit, Director approval, Teacher/Education Officer read-only table, and Student/Parent Weekly Planner + child filtering (`?student_id=`). No API, permission, or scoping broadening was needed.
- **Focused Cross-Role Tests Added**:
  - Updated [`TimetableWorkflowTest.php`](file:///d:/EMS/Backend/tests/Feature/Timetables/TimetableWorkflowTest.php) with `test_saved_and_approved_timetable_reaches_every_authorized_role_and_stays_isolated`: exercises save (`draft`) -> submit (`pending`) -> reject (`rejected`) -> resubmit -> Director approve (`approved`) across `record_officer`, `director`, assigned `teacher`, active enrolled `student`, linked `parent` (with and without `?student_id=`), regional & school `education_officer`, plus isolation against same-school unassigned teachers, other-section students, transferred non-active students & their parents, unlinked parents, out-of-region education officers, other-school staff/learners, and `system_admin` (`403`).
  - Updated [`timetable-workspace.spec.ts`](file:///d:/EMS/frontend/src/app/features/timetables/timetable-workspace.spec.ts) to test Record Officer submit refresh, Director approval refresh, Teacher and Education Officer read-only views, and multi-child Parent child switching (`student_id`).
- **Verification Results (Post-Edit)**:
  - Laravel Pint (`--test` on [`TimetableWorkflowTest.php`](file:///d:/EMS/Backend/tests/Feature/Timetables/TimetableWorkflowTest.php)): **PASS (1 file)**.
  - Backend PHPUnit (`ems_test_database`: `TimetableWorkflowTest`, `TimetableAndStudentScopeVisibilityTest`, `CrossUserWorkflowsAuditTest`): **17 passed (533 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **18 test files passed (18), 78 tests passed (78)** (`timetable-workspace.spec.ts`: **7 passed**).
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`, initial total `333.42 kB` raw / `87.98 kB` transfer).

## Term 1, Grade 9, Section A Timetable Visibility Diagnosis & UX Clarity Fix — 2026-12-09

- **Confirmed Causes in Live Records (`ems_database`)**:
  1. **Draft Status**: The two newly saved entries for `Term 1, Grade 9 · Class 9 · Section A` (`id=228`, Chemistry, Tue `10:00–11:45`; `id=229`, English, Wed `09:55–10:45`, saved by `dawitjohn07@gmail.com`) are still in `status = 'draft'` (`submitted_at = null`, `reviewed_at = null`). No `POST /api/timetables/{id}/submit` or Director `POST /api/timetables/{id}/review` occurred before checking Student/Parent views, so `TimetableController::visibleTo()` keeps them hidden from Students, Parents, Teachers, and Education Officers.
  2. **Two `Grade 9 · Section A` Academic Years / Enrollments**: School 5 (`Menelik`) has both `2026-2027` (`academic_year_id=53`, `is_current=true`, `section_id=79`, 11 active students including `Helen Bekele` `demo.student.021@ems-demo.test` / parent `kassabekele@gmail.com` and `SABA Gebre` `dawit.ugr-4173-16@ems.et`) and `2027-2028` (`academic_year_id=242`, `is_current=false`, `section_id=281`, 2 active students: `Dawit Gebre` `UGR/4343/19` `dawityohansgebre@gmail.com` / parent `dawityohansg@gmail.com` and `QA Student` `qa.student@ems-demo.test` / parent `qa.parent@ems-demo.test`). Because `Add timetable entry` defaults to `2026-2027 (current)`, saving `Grade 9, Section A` there attaches entries to `section_id=79`, not `2027-2028` (`section_id=281`).
- **Fixes Applied**:
  - Updated [`TimetableController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Timetables/TimetableController.php) (`index()`) to add deterministic ordering (`weekday`, `period_number`, `starts_at`, `id`).
  - Updated [`AcademicOptionsService.php`](file:///d:/EMS/Backend/app/Services/Academics/AcademicOptionsService.php) and [`student-api.service.ts`](file:///d:/EMS/frontend/src/app/features/students/student-api.service.ts) to include `active_students_count` on each section in `/api/timetables/options`.
  - Updated [`timetable-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/timetables/timetable-workspace.component.ts):
    - Displays active student counts on each **Class and section** option so duplicate section names across academic years are clearly distinguishable.
    - Added a **Year / Term** column to `#authorized-schedule-panel` **Weekly entries** (`entry.academic_year / entry.term ?? 'Whole year'`).
    - Added `plannerScopeSummary()` (`academic_year · grade · school_class · Section`) and `entry.term` badges inside the Student and Parent **Weekly planner** cards.
    - Updated the draft-save success banner to explicitly guide the Record Officer to **Submit** from **Weekly entries** and have a **Director approve** it before teachers, students, and parents can see it.
  - Added regression tests in [`TimetableWorkflowTest.php`](file:///d:/EMS/Backend/tests/Feature/Timetables/TimetableWorkflowTest.php) (`test_term1_grade9_section_a_requires_approval_and_matches_active_enrollment_year_and_linked_parent`) and [`timetable-workspace.spec.ts`](file:///d:/EMS/frontend/src/app/features/timetables/timetable-workspace.spec.ts) (9 tests including Student and Parent full Weekly planner verification for `Term 1, Grade 9, Section A`).
- **Verification Results (Post-Edit)**:
  - Laravel Pint (`--test` on [`TimetableController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Timetables/TimetableController.php), [`AcademicOptionsService.php`](file:///d:/EMS/Backend/app/Services/Academics/AcademicOptionsService.php), and [`TimetableWorkflowTest.php`](file:///d:/EMS/Backend/tests/Feature/Timetables/TimetableWorkflowTest.php)): **PASS (3 files)**.
  - Backend PHPUnit (`ems_test_database`: `TimetableWorkflowTest`, `TimetableAndStudentScopeVisibilityTest`, `CrossUserWorkflowsAuditTest`): **18 passed (606 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **18 test files passed (18), 80 tests passed (80)** (`timetable-workspace.spec.ts`: **9 passed**).
  - Angular production build (`npx ng build`) & `docker restart ems-frontend-1`: **PASS** (`D:\EMS\frontend\dist\ems`).

## Director Regional Reporting & Provisional Rankings Audit & Fixes — 2026-12-09

- **Audit Findings**:
  1. **Regional reporting (`/regional-reporting`)**: Previously, [`RegionalReportingController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/RegionalReportingController.php) (`periods`, `summary`, `attendanceSummary`, `export`, `unmappedTerms`, `schoolSummary`) and [`RegionalReportingPeriodPolicy.php`](file:///d:/EMS/Backend/app/Policies/RegionalReportingPeriodPolicy.php) blocked Directors with `HTTP 403` via `authorizeOfficer(..., manage: false)`, and [`regional-reporting.component.ts`](file:///d:/EMS/frontend/src/app/features/reports/regional-reporting.component.ts) gated reporting periods, regional performance summaries, and regional attendance summaries behind `@if (isOfficer())`, leaving Directors with only school term/subject mapping controls.
  2. **Provisional rankings (`/rankings`)**: Already uses real published assessment marks via `GET /api/rankings` ([`StudentRankingController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Assessments/StudentRankingController.php), [`StudentRankingService.php`](file:///d:/EMS/Backend/app/Services/Assessments/StudentRankingService.php), [`ranking-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/assessments/ranking-workspace.component.ts)), displays provisional percentage/marks without official tie-broken ranks, excludes students missing marks from submitted/approved/published assessments, and enforces Director `results.view` + active school membership. Found two edge-case gaps: `StudentRankingService` did not filter `whereNull('students.deleted_at')`, and `RankingWorkspaceComponent::fail()` left stale results visible beneath an error notice.
- **Fixes Applied**:
  - Updated [`RegionalReportingPeriodPolicy.php`](file:///d:/EMS/Backend/app/Policies/RegionalReportingPeriodPolicy.php) (`viewAny`, `viewRegionalReport`) and [`RegionalReportingController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/RegionalReportingController.php) (`authorizeReportViewer`, `accessibleSchools`, `accessibleRegionIds`) to grant read-only access for active Directors (`reports.view_school` + active `school_user`) to aggregated regional periods, performance summaries, attendance summaries, school drill-downs, unmapped exclusions, and non-PII CSV exports strictly within their assigned schools' `region_id`, while keeping period creation/editing, regional subject catalog endpoints, cross-region queries (`403`/`404`), and unassigned-school mappings (`404`) denied.
  - Updated [`regional-reporting.component.ts`](file:///d:/EMS/frontend/src/app/features/reports/regional-reporting.component.ts) with `canViewRegionalReports` so Directors see the Period selector, Regional performance, School drill-down, Enrollment snapshot, and Regional attendance summary (while Officer-only period creation and catalog management stay hidden), and auto-refreshes the active summary when a Director maps/unmaps terms or subjects.
  - Updated [`StudentRankingService.php`](file:///d:/EMS/Backend/app/Services/Assessments/StudentRankingService.php) to exclude soft-deleted students (`whereNull('students.deleted_at')`) and [`ranking-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/assessments/ranking-workspace.component.ts) to clear stale results on error, indicate `(current)` years, and disable scope/term selectors until an academic year is selected.
- **Focused Tests & Verification (Post-Edit)**:
  - Added tests in [`RegionalReportingTest.php`](file:///d:/EMS/Backend/tests/Feature/RegionalReportingTest.php), [`StudentRankingTest.php`](file:///d:/EMS/Backend/tests/Feature/Assessments/StudentRankingTest.php), [`regional-reporting.component.spec.ts`](file:///d:/EMS/frontend/src/app/features/reports/regional-reporting.component.spec.ts), and [`ranking-workspace.component.spec.ts`](file:///d:/EMS/frontend/src/app/features/assessments/ranking-workspace.component.spec.ts).
  - Laravel Pint (`--test` on 5 PHP files): **PASS (5 files)**.
  - Backend PHPUnit (`ems_test_database`: `RegionalReportingTest`, `RegionalAttendanceReportTest`, `StudentRankingTest`, `RoleAuthorizationMatrixTest`, `CrossUserWorkflowsAuditTest`): **25 passed (483 assertions)**.
  - Live `ems_database` read-only HTTP kernel check (`dawityohans2026@gmail.com` Director): `GET /api/regional-reporting/periods` -> **200** (`periods=3, can_manage=false`), `GET /api/regional-reporting/periods/1/summary` -> **200** (`subjects=4, schools=1, enrollment=32`), `GET /api/regional-reporting/periods/1/attendance-summary` -> **200** (`sessions=7, records=34`), `GET /api/rankings` -> **200** (`status=provisional, ranked=10, unranked=1`), `POST /api/regional-reporting/periods` -> **403**.
  - Frontend Vitest (`npx ng test --watch=false`): **20 test files passed (20), 84 tests passed (84)**.
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`).

## Education Officer / Access-Level Statistical Dashboard, Analytics & Filtering — 2026-12-09

- **Backend & Scope Exposure**:
  - Updated [`AuthController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/AuthController.php) (`userPayload()`) and [`auth.models.ts`](file:///d:/EMS/frontend/src/app/core/auth/auth.models.ts) to expose `education_officer_scope` (`access_level`: `global` | `regional` | `school`, `region_id`, `region_name`, `school_id`, `school_name`).
  - Updated [`RegionalReportingController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/RegionalReportingController.php) (`periods()`) to return authorized `schools` and `access_level` alongside `periods`, `regions`, and `can_manage`.
  - Updated [`regional-reporting.service.ts`](file:///d:/EMS/frontend/src/app/features/reports/regional-reporting.service.ts) (`summary()`, `attendanceSummary()`, `export()`) to accept optional `schoolId` (`?school_id=...`).
- **Consistent UI Upgrades**:
  - **Statistical Dashboard** ([`workspace-page.component.ts`](file:///d:/EMS/frontend/src/app/features/workspace/workspace-page.component.ts), [`workspace-page.component.scss`](file:///d:/EMS/frontend/src/app/features/workspace/workspace-page.component.scss)): Added the Education Officer access-level badge in the welcome card, 4 statistical KPI cards (`Enrolled students`, `Authorized schools`, `Subject average %`, `Approved attendance`), and visual **Academic analytics** & **Attendance analytics** cards matching existing EMS green/cream cards.
  - **Analytics, Reporting & Exports** ([`regional-reporting.component.ts`](file:///d:/EMS/frontend/src/app/features/reports/regional-reporting.component.ts), [`regional-reporting.component.scss`](file:///d:/EMS/frontend/src/app/features/reports/regional-reporting.component.scss)): Added access-level header pill, Region and School access-level filters (locked for `school`-level officers), 4 statistical KPI cards (`Enrollment statistics`, `Academic analytics`, `School reporting coverage`, `Attendance sessions`), horizontal analytics bars for shared subjects and attendance statuses (`Present`, `Late`, `Excused`, `Absent`, `Other`), school performance/enrollment cards, and school-filtered CSV exports for both performance/enrollment and attendance.
- **Verification Results (Post-Edit)**:
  - Laravel Pint (`--test` on [`AuthController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/AuthController.php), [`RegionalReportingController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/RegionalReportingController.php), and [`RegionalReportingTest.php`](file:///d:/EMS/Backend/tests/Feature/RegionalReportingTest.php)): **PASS (3 files)**.
  - Backend PHPUnit (`ems_test_database`: `RegionalReportingTest`, `RegionalAttendanceReportTest`, `RoleAuthorizationMatrixTest`, `CrossUserWorkflowsAuditTest`): **21 passed (481 assertions)** including `test_education_officer_access_level_metadata_filtering_and_exports_enforce_scope`.
  - Frontend Vitest (`npx ng test --watch=false`): **20 test files passed (20), 86 tests passed (86)** ([regional-reporting.component.spec.ts](file:///d:/EMS/frontend/src/app/features/reports/regional-reporting.component.spec.ts): **3 passed**, [brand-and-dashboard-assets.spec.ts](file:///d:/EMS/frontend/src/app/features/workspace/brand-and-dashboard-assets.spec.ts): **3 passed**).
  - Angular production build (`npx ng build`) & `docker restart ems-frontend-1`: **PASS** (`D:\EMS\frontend\dist\ems`).

## Education Officer Navigation & Route Removal (`Assessments & results`, `Attendance`, `Timetable`) — 2026-12-09

- **Root Cause**: `education_officer` remained listed in `appMenuItems` ([`app.ts`](file:///d:/EMS/frontend/src/app/app.ts)), route guard `data.roles` ([`app.routes.ts`](file:///d:/EMS/frontend/src/app/app.routes.ts)), and `dashboardLinks` / `loadDashboard` (`timetableApi.index`) in [`workspace-page.component.ts`](file:///d:/EMS/frontend/src/app/features/workspace/workspace-page.component.ts).
- **Changes Applied (Education Officer only; other roles and backend/shared components preserved)**:
  - [`app.ts`](file:///d:/EMS/frontend/src/app/app.ts): Removed `'education_officer'` from `appMenuItems` for **Assessments & results** (`/assessments`), **Attendance** (`/attendance`), and **Timetable** (`/timetable`). Kept `Regional reporting`, `Messages`, `Announcements`, `Notifications`, and `My profile` for `education_officer`, and kept all authorized non-Education-Officer roles untouched.
  - [`app.routes.ts`](file:///d:/EMS/frontend/src/app/app.routes.ts): Removed `'education_officer'` from `data.roles` on `/assessments`, `/attendance`, and `/timetable` so `roleGuard` blocks direct URL access and redirects to `/workspace`. Kept all authorized non-Education-Officer roles untouched (`['teacher', 'director', 'record_officer', 'student', 'parent']`, `['teacher', 'director', 'student', 'parent']`, `['teacher', 'record_officer', 'director', 'student', 'parent']`).
  - [`workspace-page.component.ts`](file:///d:/EMS/frontend/src/app/features/workspace/workspace-page.component.ts): Updated `dashboardLinks` for `education_officer` to link to `/regional-reporting`, `/announcements`, `/communication`, and `/notifications`, and removed the `timetableApi.index` lookup from the Education Officer dashboard branch.
  - [`timetable-workspace.spec.ts`](file:///d:/EMS/frontend/src/app/features/timetables/timetable-workspace.spec.ts) & [`student-registration-workflows.spec.ts`](file:///d:/EMS/frontend/src/app/features/students/student-registration-workflows.spec.ts): Updated Education Officer timetable viewer assumptions and added focused tests verifying rendered `App` navigation links, `WorkspacePageComponent` dashboard shortcuts, `/assessments`, `/attendance`, and `/timetable` `roleGuard` redirects to `/workspace` for `education_officer`, plus retained menu and route access for authorized non-Education-Officer roles (`teacher`, `director`, `record_officer`, `student`, `parent`).
- **Verification Results**:
  - Frontend Vitest (`npx ng test --watch=false`): **20 test files passed (20), 87 tests passed (87)**.
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`).
  - Live `ems-frontend-1` (`http://localhost:4200`) check: Verified `main.js` and `chunk-6PPKF3YM.js` serve the updated menu, route `roles` arrays without `education_officer`, and updated `WorkspacePageComponent`; Headless Edge UI sign-in verified `qa.teacher@ems-demo.test` and `qa.student@ems-demo.test` still see all three links and can navigate directly to `/assessments`, `/attendance`, and `/timetable`. Live browser sign-in as an Education Officer was not executed because no Education Officer QA password exists in `ems_database` (`dawit.ugr-4173-16@aau.edu.et` credentials were not altered or bypassed).

## Education Officer Analytics & Reporting Workspace Completion — 2026-12-09

- **Backend Analytics, Filters, Trends & Aggregate Exports**:
  - Updated [`routes/api.php`](file:///d:/EMS/Backend/routes/api.php) to expose `GET /api/regional-reporting/trends` (`regional-reporting.trends`).
  - Updated [`RegionalReportingController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/RegionalReportingController.php):
    - Added `trends()` returning chronological multi-period points (`enrollment_total`, `unresolved_transfer_student_count`, `academic_average_percent`, `represented_student_count`, `mapped_term_school_count`, `schools_with_published_results`, `approved_session_count`, `attendance_record_count`, `present_share_percent`, `section_coverage_percent`, `records_by_status`) scoped strictly by officer access level and optional `region_id`, `school_id`, `grade`, and `regional_subject_id`.
    - Added uniform `404` filter scope resolution (`resolvePeriodFilters()`) across `summary()`, `attendanceSummary()`, `export()`, and `trends()` for `school_id`, `academic_year_id`, `term_id`, `grade`, and `regional_subject_id` without leaking out-of-scope record existence.
    - Extended `enrollmentCounts()` with `by_grade` and `school_grades` period-end snapshots, excluding soft-deleted students (`whereNull('students.deleted_at')`) and ignoring future-dated destination enrollments until transfer `effective_on <= period.ends_on`.
    - Extended `reportData()` with `school_comparison`, `filter_options` (`academic_years`, mapped `terms`, `grades`, active regional `subjects`), `applied_filters`, `scope_label`, and `generated_at` (excluding soft-deleted students).
    - Extended `export()` to support `report_type=summary|overview|enrollment|academic|attendance` with the exact active filters and metadata (`Access scope`, `Reporting period`, `Filters`, `Generated at`) while preserving the `summary` CSV line-1 header and excluding all personal identifiers.
  - Updated [`RegionalAttendanceReportService.php`](file:///d:/EMS/Backend/app/Services/Attendance/RegionalAttendanceReportService.php) (`summarize()`) to support `academic_year_id`, `term_id` (intersecting term dates with period dates), and `grade` filters; added `coverage` (`total_schools_in_scope`, `schools_with_approved_sessions`, `eligible_section_count`, `sections_with_approved_sessions`, `section_coverage_percent`, `non_approved_sessions` broken down by `draft`/`submitted`/`rejected`), per-school coverage fields, `by_grade`, and chronological `trend_by_date`.
  - Schema audit: confirmed EMS has no `zone` model or Education Officer zone assignment, so no zone filter was invented.
- **Frontend Dashboard & Analytics Workspace**:
  - Updated [`workspace-page.component.ts`](file:///d:/EMS/frontend/src/app/features/workspace/workspace-page.component.ts): added Education Officer coverage stats on the Overview dashboard, `'—'` display when no mapped published marks or periods exist (instead of misleading zeroes), direct section quick links (`/regional-reporting?section=enrollment|academic|attendance|reports`), and cleared stale metrics on API failure.
  - Updated [`regional-reporting.service.ts`](file:///d:/EMS/frontend/src/app/features/reports/regional-reporting.service.ts), [`regional-reporting.component.ts`](file:///d:/EMS/frontend/src/app/features/reports/regional-reporting.component.ts), and [`regional-reporting.component.scss`](file:///d:/EMS/frontend/src/app/features/reports/regional-reporting.component.scss): added section tabs (`All sections`, `Enrollment`, `Academic performance`, `Attendance analytics`, `Reports & exports`), real data-driven filters (`Region` for multi-region, `Period`, `School`, `Academic year`, `Mapped term`, `Grade`, `Shared subject`, `Clear filters`), bar charts + SVG multi-period & date trend charts with legends and exact tables, attendance coverage & unapproved exclusions, typed aggregate report preview & CSV export, no-access state, and stale-data clearing on API errors.
- **Verification Results (Post-Edit)**:
  - Laravel Pint (`--test` on [`RegionalReportingController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/RegionalReportingController.php), [`RegionalAttendanceReportService.php`](file:///d:/EMS/Backend/app/Services/Attendance/RegionalAttendanceReportService.php), [`api.php`](file:///d:/EMS/Backend/routes/api.php), [`RegionalReportingTest.php`](file:///d:/EMS/Backend/tests/Feature/RegionalReportingTest.php), [`RegionalAttendanceReportTest.php`](file:///d:/EMS/Backend/tests/Feature/RegionalAttendanceReportTest.php)): **PASS (5 files)**.
  - Backend PHPUnit (`ems_test_database`: `RegionalReportingTest`, `RegionalAttendanceReportTest`, `RoleAuthorizationMatrixTest`, `CrossUserWorkflowsAuditTest`): **23 passed (563 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **20 test files passed (20), 90 tests passed (90)**.
  - Angular production build (`npx ng build`) & `ems-frontend-1` live watch rebuild (`chunk-OJCAKBNE.js`): **PASS**.

## Education Officer Missing Analytics Data Investigation & Non-Destructive QA Seeder — 2026-12-09

- **Root Cause Diagnosis (Read-Only Inspection of `ems_database`)**:
  - Verified running backend database identity: **`ems_database`**.
  - Confirmed `regions` contains `1` active region (`id: 5`, `Addis Ababa`), `schools` contains `1` active school (`id: 5`, `Menelik`), and `education_officers` contains `1` officer (`user_id: 1330`, `dawit.ugr-4173-16@aau.edu.et`, `access_level: 'global'`).
  - `Menelik` already has `37` enrollments across `2025-2026`, `2026-2027`, and `2027-2028` (spanning Grades 6–9), `12` published assessments across `7` subjects, and `8` approved (+ `4` submitted, `1` draft, `1` rejected) attendance sessions across `2026-11-30..2027-10-18`.
  - **Cause of blank analytics**: `regional_reporting_periods`, `regional_subjects`, `school_term_reporting_periods`, and `school_subject_regional_subjects` each had **`0` rows**, so `GET /api/regional-reporting/periods` returned `periods: []` and neither `/workspace` nor `/regional-reporting` requested `summary()`, `attendanceSummary()`, or `trends()`.
  - **Limitation**: `Addis Ababa` (`region_id: 5`) currently has only one school (`Menelik`), so cross-school comparisons within the region are limited to that single existing school until another real school is registered in EMS.
- **Code Fixes & Seeder Created (Not yet executed on `ems_database` pending confirmation)**:
  - Created [`RegionalReportingAnalyticsQaSeeder.php`](file:///d:/EMS/Backend/database/seeders/RegionalReportingAnalyticsQaSeeder.php): safe, transaction-wrapped, `firstOrCreate`-based seeder that guards DB identity (`ems_database` or `ems_test_database`), reuses existing region/school/users/terms/subjects/published assessments/approved attendance, creates the missing `regional_reporting_periods`, `regional_subjects`, `school_term_reporting_periods` (Term 1 per year, leaving Term 2 unmapped), and `school_subject_regional_subjects` mappings with audit events, and adds fallback published assessment/approved attendance only when an existing school has enrollments/mappings but zero published marks or zero approved attendance.
  - Updated [`workspace-page.component.ts`](file:///d:/EMS/frontend/src/app/features/workspace/workspace-page.component.ts) and [`regional-reporting.component.ts`](file:///d:/EMS/frontend/src/app/features/reports/regional-reporting.component.ts) with `pickPreferredPeriod()` so dashboards default to the active period spanning today's calendar date (`2026-2027 · Term 1`) instead of a future-dated active period (`2027-2028 · Term 1`), and allowed approved attendance date trends and multi-period trends to render side by side.
  - Added [`RegionalReportingTest.php`](file:///d:/EMS/Backend/tests/Feature/RegionalReportingTest.php) (`test_regional_reporting_analytics_qa_seeder_is_idempotent_and_populates_real_analytics`) and updated specs in [`brand-and-dashboard-assets.spec.ts`](file:///d:/EMS/frontend/src/app/features/workspace/brand-and-dashboard-assets.spec.ts) and [`regional-reporting.component.spec.ts`](file:///d:/EMS/frontend/src/app/features/reports/regional-reporting.component.spec.ts).
- **Verification Results (Pre-`ems_database` Seeding Confirmation)**:
  - Laravel Pint (`--test` on `RegionalReportingAnalyticsQaSeeder.php`, `RegionalReportingTest.php`): **PASS (2 files)**.
  - Backend PHPUnit (`ems_test_database`: `RegionalReportingTest`, `RegionalAttendanceReportTest`, `RoleAuthorizationMatrixTest`, `CrossUserWorkflowsAuditTest`): **24 passed (582 assertions)** including idempotent two-run seeder verification and populated analytics checks.
  - Frontend Vitest (`npx ng test --watch=false`): **20 test files passed (20), 90 tests passed (90)**.
  - Angular production build (`npx ng build`): **PASS** (`D:\EMS\frontend\dist\ems`).
- **Live Execution on `ems_database` (Confirmed User Authorization) — 2026-12-09**:
  - Verified active backend database was `ems_database`, then executed `RegionalReportingAnalyticsQaSeeder` twice (`560 ms`), confirming zero modifications to existing rows (`users=52`, `regions=1`, `schools=1`, `students=33`, `enrollments=37`, `assessments=17`, `attendance_sessions=14`, `attendance_records=70`) and zero duplicates on rerun:
    - Added **3** `regional_reporting_periods` (`9`: `2025-2026 · Term 1`, `10`: `2026-2027 · Term 1`, `11`: `2027-2028 · Term 1`).
    - Added **7** `regional_subjects` (`REG-MATH`, `REG-ENG`, `REG-BIO`, `REG-CHEM`, `REG-HIST`, `REG-PHY`, `REG-CS`).
    - Added **3** `school_term_reporting_periods` mappings (terms `1`, `2`, `18`; Term 2 terms `3` and `19` preserved unmapped) and **7** `school_subject_regional_subjects` mappings (plus `20` `regional_reporting_audit_events`).
  - Verified real `ems_database` API responses for Education Officer (`dawit.ugr-4173-16@aau.edu.et`, user `1330`) after seeding:
    - `/api/regional-reporting/periods`: returns all `3` periods cleanly; frontend `pickPreferredPeriod()` defaults automatically to `2026-2027 · Term 1` (`id: 10`).
    - `/api/regional-reporting/periods/10/summary`: returns `enrollment.total = 32` across Grades 6–9 (`1`, `10`, `10`, `11`), `6` mapped regional subjects (`Mathematics 81.14%`, `English 82.2%`, `Physics 86%`, `Biology 82%`, `History 82%`, `Chemistry 80.8%`), school average `81.27%` (`Menelik`), and `2` explicit unmapped-term exclusions.
    - `/api/regional-reporting/periods/10/attendance-summary`: returns `7` approved sessions (`34` records: `23` present = `67.65%`, `4` late, `4` excused, `3` absent), coverage `3 / 38` eligible sections (`7.89%`) with `6` non-approved sessions excluded (`1` draft, `4` submitted, `1` rejected), `by_grade` (`Grade 6`–`Grade 8` active approved sessions), and `trend_by_date` across `2026-11-30..2026-12-03`.
    - `/api/regional-reporting/trends?region_id=5`: returns `3` chronological period points (`2025-2026 · Term 1`: enrollment `3`, academic `85%`; `2026-2027 · Term 1`: enrollment `32`, academic `81.6%`, `67.65%` present share; `2027-2028 · Term 1`: enrollment `2`, academic `85%`, `100%` present share).
    - `/api/regional-reporting/periods/10/export?report_type=overview|attendance`: returns aggregate-only CSVs with metadata (`Access scope`, `Reporting period`, `Filters`, `Generated at`) and verified zero student PII.
  - Polished [`regional-reporting.component.ts`](file:///d:/EMS/frontend/src/app/features/reports/regional-reporting.component.ts) with `visibleAttendanceGrades()` so **Attendance by grade** displays active grades with approved attendance clearly instead of empty 0% bars alongside a summary count of grades with `0` approved sessions.
  - Live interactive Education Officer browser inspection was **not executed** because no Education Officer QA password exists (`dawit.ugr-4173-16@aau.edu.et` credentials were preserved untouched and not bypassed) and Chrome is not installed for the `browser` subagent; real controller responses on `ems_database`, Vitest component rendering (`20` files / `90` tests), PHPUnit (`ems_test_database`: `24 passed, 582 assertions`), `npx ng build`, and `ems-frontend-1` live rebuild all passed after final edits.

## Education Officer Messaging, Announcements Removal & Analytics Audit — 2026-12-09

- **Education Officer <-> Director Messaging**:
  - Added additive nullable migration [`2026_12_09_000002_make_message_student_and_section_nullable.php`](file:///d:/EMS/Backend/database/migrations/2026_12_09_000002_make_message_student_and_section_nullable.php) making `messages.student_id` and `messages.section_id` nullable cleanly without altering existing rows (applied to both `ems_test_database` and `ems_database`).
  - Updated [`CommunicationController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/CommunicationController.php) (`recipients()`, `sendMessage()`, `assertOversightParticipantsMayCommunicate()`, `directorRecipientsForOfficer()`, `officerRecipientsForDirector()`): Education Officers can list active Directors within their `global`/`regional`/`school` scope and start oversight conversations (`school_id`, `recipient_id`, no `student_id`); Directors in that school can read, track unread counts, and reply on the same thread; out-of-scope schools, unrelated Directors, non-Director targets, and student-based messaging remain denied (`403`/`404`).
  - Updated [`communication-api.service.ts`](file:///d:/EMS/frontend/src/app/features/communication/communication-api.service.ts) and [`communication-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/communication/communication-workspace.component.ts) to let Education Officers select an authorized `(School, Director)` target, display oversight conversations (`Regional oversight`), and let Directors reply in the same modal thread (plus optional `Education Officer` compose toggle).
- **Announcements Removal (Education Officers only; other roles preserved)**:
  - Removed `'education_officer'` from `ROLES` and `announcements()` access in [`CommunicationController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/CommunicationController.php) (`403` Forbidden for Education Officer while preserving `teacher`, `record_officer`, `director`, `student`, `parent`).
  - Removed `'education_officer'` from sidebar nav in [`app.ts`](file:///d:/EMS/frontend/src/app/app.ts), `/announcements` route `data.roles` in [`app.routes.ts`](file:///d:/EMS/frontend/src/app/app.routes.ts), component load in [`announcements-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/communication/announcements-workspace.component.ts) (`isDeniedEducationOfficer`), and dashboard shortcuts / Recent announcements widget / `loadAnnouncements()` in [`workspace-page.component.ts`](file:///d:/EMS/frontend/src/app/features/workspace/workspace-page.component.ts).
- **Analytics Audit & Verification Results**:
  - Audited Overview (`/workspace`) and `/regional-reporting` against supervisor requirements: Statistical dashboard KPIs & charts, Global/Regional/School access-level reporting & filtering, Enrollment (school, grade, multi-period trends), Academic performance (mapped subjects, school comparison, multi-period trends), Attendance analytics (approved-session status distribution, coverage/unapproved exclusions, grade breakdown, date & multi-period trends), and aggregate-only typed CSV exports all align with real seeded records (`ems_database` contains `1` region `Addis Ababa` / `1` school `Menelik`, limiting multi-school comparison to that single school).
  - Laravel Pint (`--test` on `CommunicationController.php`, `2026_12_09_000002_make_message_student_and_section_nullable.php`, `CrossUserWorkflowsAuditTest.php`): **PASS (3 files)**.
  - Backend PHPUnit (`ems_test_database`: `CrossUserWorkflowsAuditTest`, `RegionalReportingTest`, `RegionalAttendanceReportTest`, `RoleAuthorizationMatrixTest`, `FullEmsDemoDatasetSeederTest`): **27 passed (647 assertions)**.
  - Frontend Vitest (`npx ng test --watch=false`): **20 test files passed (20), 91 tests passed (91)**.
  - Angular production build (`npx ng build`) & `ems-frontend-1` dev server rebuild: **PASS**; verified live served `main.js` excludes `education_officer` from Announcements nav/route, and verified on `ems_database` (user `1330`) that `GET /api/communication/recipients` returns authorized Director `Dave (Menelik)` while `GET /api/communication/announcements` returns HTTP `403`. Live browser sign-in inspection as Education Officer remains blocked because no QA Education Officer password exists (`dawit.ugr-4173-16@aau.edu.et` password untouched) and `chrome.exe` is not installed.

## Teacher Attendance Date-Timezone Fix & Assessments Mark-Entry Modal — 2026-12-10

- **Confirmed Root Cause (Teacher Attendance Today-Date Rejection)**:
  - [`Backend/config/app.php`](file:///d:/EMS/Backend/config/app.php) hardcoded `'timezone' => 'UTC'` instead of using `APP_TIMEZONE` / Ethiopia school timezone (`Africa/Addis_Ababa`, `UTC+3`).
  - Between `00:00` and `02:59` local time on `2026-12-10`, UTC was still `2026-12-09` (`21:00–23:59 UTC`). [`RecordAttendanceRequest.php`](file:///d:/EMS/Backend/app/Http/Requests/Attendance/RecordAttendanceRequest.php) validated `'attendance_date' => ['required', 'date', 'before_or_equal:today']`, which evaluated `today` in UTC (`2026-12-09`) and rejected `2026-12-10` with HTTP `422` (`"Attendance cannot be recorded for a future date."`). [`AttendanceSessionResource.php`](file:///d:/EMS/Backend/app/Http/Resources/Attendance/AttendanceSessionResource.php) (`is_future_dated`), [`RecordTeacherAttendanceRequest.php`](file:///d:/EMS/Backend/app/Http/Requests/Attendance/RecordTeacherAttendanceRequest.php), and [`SchoolAttendanceReportController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Attendance/SchoolAttendanceReportController.php) had the same UTC `today` dependency.
  - On the frontend, [`attendance-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/attendance/attendance-workspace.component.ts) froze `readonly todayDate = this.localToday()` once at component construction, which could also become stale if a tab stayed open across local midnight.
- **Changes Applied**:
  - Updated [`Backend/config/app.php`](file:///d:/EMS/Backend/config/app.php) to `'timezone' => env('APP_TIMEZONE', 'Africa/Addis_Ababa')`.
  - Updated [`RecordAttendanceRequest.php`](file:///d:/EMS/Backend/app/Http/Requests/Attendance/RecordAttendanceRequest.php), [`RecordTeacherAttendanceRequest.php`](file:///d:/EMS/Backend/app/Http/Requests/Attendance/RecordTeacherAttendanceRequest.php), [`AttendanceSessionResource.php`](file:///d:/EMS/Backend/app/Http/Resources/Attendance/AttendanceSessionResource.php), and [`SchoolAttendanceReportController.php`](file:///d:/EMS/Backend/app/Http/Controllers/Api/Attendance/SchoolAttendanceReportController.php) to enforce strict `date_format:Y-m-d` and date-only string comparisons against `CarbonImmutable::now(config('app.timezone'))->toDateString()` without UTC or timestamp conversion.
  - Updated [`attendance-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/attendance/attendance-workspace.component.ts) to compute `todayDate` dynamically via getter and compare normalized `YYYY-MM-DD` date-only strings.
  - Updated [`assessment-workspace.component.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace.component.ts) and [`assessment-workspace.component.scss`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace.component.scss) to open Teacher mark entry (`Enter marks` / `Edit marks` / `Revise marks` / `View marks & history`) in an accessible foreground modal (`#teacher-marks-panel`, `role="dialog"`, `aria-modal="true"`, backdrop, close button, Tab focus trapping, Escape/backdrop unsaved-changes guard, focus restoration to trigger, preserved draft-save notice, modal retained on save/submit error, auto-closed and assessment list refreshed on successful submission for review). Preserved Assessment form without submission deadline.
  - Added focused tests in [`RecordAttendanceTest.php`](file:///d:/EMS/Backend/tests/Feature/Attendance/RecordAttendanceTest.php), [`attendance-workspace.component.spec.ts`](file:///d:/EMS/frontend/src/app/features/attendance/attendance-workspace.component.spec.ts), and [`assessment-workspace-teacher.spec.ts`](file:///d:/EMS/frontend/src/app/features/assessments/assessment-workspace-teacher.spec.ts).
- **Verification Results (Post-Edit)**:
  - Laravel Pint (`--test` on `config/app.php`, `RecordAttendanceRequest.php`, `RecordTeacherAttendanceRequest.php`, `AttendanceSessionResource.php`, `SchoolAttendanceReportController.php`, `RecordAttendanceTest.php`): **PASS (6 files)**.
  - Backend PHPUnit (`ems_test_database`):
    - `tests/Feature/Attendance` + `tests/Feature/RegionalAttendanceReportTest.php`: **27 passed (202 assertions)**; re-run of `SchoolAttendanceReportTest` + `RecordAttendanceTest` after final import cleanup: **16 passed (132 assertions)** (including `test_attendance_date_validation_uses_school_timezone_accepts_yesterday_and_today_and_rejects_tomorrow` frozen at `2026-12-09 22:30 UTC` = `2026-12-10 01:30 Africa/Addis_Ababa`).
    - `tests/Feature/Assessments`: **22 passed (441 assertions)**.
  - Frontend Vitest (`docker compose exec -T frontend npx ng test --watch=false`): **20 test files passed (20), 94 tests passed (94)**.
  - Angular production build (`docker compose exec -T frontend npx ng build --configuration production`): **PASS (exit code 0)**.
  - Live headless Edge verification (`http://localhost:4200`, signed in as `qa.teacher@ems-demo.test`): confirmed `/attendance` selects `2026-12-10` with `max="2026-12-10"` and zero future-date errors, `/assessments` opens `#teacher-marks-panel` as a centered foreground dialog (`role="dialog"`, `aria-modal="true"`, focus on `#teacher-marks-close-btn`) with zero console errors, and live backend config reports `Africa/Addis_Ababa`.






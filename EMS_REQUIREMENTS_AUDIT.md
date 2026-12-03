# EMS Requirements-to-Implementation Audit

Updated: 2026-12-03

## How to read this audit

This is a current source-oriented acceptance checklist, not a claim that EMS is production-ready. “Implemented in source” means relevant code is present. “Runtime unverified” means the latest version was not rerun against its intended environment. Historical output is labeled separately in EMS_MASTER_PROGRESS.md.

### Status key

- **Implemented in source:** current source includes workflow, backend authorization, and/or UI.
- **Partially implemented:** an interim workflow exists, but an approved capability or policy remains open.
- **Runtime verification required:** code exists, but latest tests/build/live workflow were not confirmed after the last change.
- **Open decision:** requirements are insufficient to safely implement final behavior.

## Accounts and access

| Requirement | Current implementation from source | Evidence | Status |
|---|---|---|---|
| Sanctum login/logout/current user, profile, password reset/change | Authentication, profile and password routes; first-login password setup. | Backend/routes/api.php; AuthController; frontend auth feature | Runtime verification required |
| No public self-registration | Public signup is not an approved route/workflow. | api.php; AuthController; account tests | Implemented in source |
| System Admin staff/access management | Admin account list excludes Teacher, Student, Parent targets; access/self-change guards and audit events are present. | AccountManagementController; admin UI; AuthAccountWorkflowTest | Runtime verification required |
| System Admin academic denial | Middleware restricts System Admin to account access; academic routes are denied. | RestrictSystemAdminToAccountAccess; EnforceRoleDataScope; RoleAuthorizationMatrixTest | Runtime verification required |
| Record Officer one-school scope | Active school is derived server-side; student/parent/teacher operations reject client scope changes. | EnforceRoleDataScope; StudentController; TeacherAccountController | Runtime verification required |
| Record Officer manages Student, Parent, Teacher | Separate account flows and scoped edit/delete actions exist; delete permanently purges the target and FK-linked records, with parent deletion preserving linked student accounts/profiles. | StudentController; TeacherAccountController; UserDeletionService | Source implemented; backend runtime tests pending |
| Separate Student/Parent registration | Student registration has no parent link; parent workflow links existing eligible students. | StudentController; student feature components; StudentOperationsTest | Runtime verification required |
| One Parent to many Students; one Parent maximum per Student | API checks school/status/current links and locks selected students; additive unique index migration exists. | StudentController; migration 2026_12_02_000001_limit_parent_student_to_one_parent.php | Constraint application status unknown |
| Initial password privacy | Server generates password and invokes email service; creator response omits password; first-login change flag is set. | AccountManagementController; StudentController; InitialAccountPasswordDelivery | Source present; external mail unverified |
| Audit | Actor, subject, action, old/new values/time are stored; account UI endpoint is read-only. | AccountAuditEvent; AccountManagementController; UserDeletionService | Source present; direct database tamper resistance not claimed |

## Roles and their boundaries

| Role | Current responsibilities and limits | Status |
|---|---|---|
| Teacher | Assigned-section attendance, assessments/marks, assignments, timetable, permitted messaging; no cross-school assignment access, result publication, or school-wide announcement publishing. | Source present; role walkthrough unverified |
| Record Officer | Exactly one assigned school; student/enrollment, separate parent registration, teacher accounts, permitted documents/IDs, promotion, attendance, school operations/reports. Cannot grant role/scope or use another school. | Source present; current browser and live permission seed unverified |
| Director | Own-school review/approval/publication, transfer/document review, schedules/announcements/reports, own-school regional mappings. | Source present; role walkthrough unverified |
| Student | Own results after publication, permitted attendance/schedule/documents and assignments/submissions. | Source present; role walkthrough unverified |
| Parent | Linked children only; published results and authorized school information. | Source present; parent-link migration status unverified |
| Education Officer | Assigned-region reporting and regional setup where authorized; drill-down only within scope. | Source present; current scope regression run unverified |
| System Admin | Authorized non-teacher staff access only; no Teacher/Student/Parent management or academic data/approvals. | Source present; current negative-route suite unverified |

## Core workflows

| Area | Current source behavior and acceptance boundary | Status |
|---|---|---|
| Student registration/enrollment | School-scoped registration; student form creates no parent data/link. | Runtime verification required |
| Student promotion | Record Officer promotion inside same school; historical enrollment retained. Promotion is not transfer. | Implemented in source; approved |
| Student transfer | Existing destination-membership request flow and Director review; no source-only initiation or destination acceptance. | Implemented in source; exact period-boundary ownership remains open |
| Attendance | Daily/periodic/homeroom, teacher attendance, submit/review, student history and scoped reports. Unsubmitted sessions are not absences. | Runtime verification required; rate denominator open |
| Assessments/results | Entry, grading, review, corrections, publication, student/parent published-only access. | Runtime verification required |
| Ranking | Staff-only provisional preview; no formal rank/publication. | Partial; policy open |
| Timetables/exams | Schedule and exam workflows with scoped views/review. | Source present; current ledger/tests unverified |
| Assignments | Teacher publication, student submission, teacher review/grading within class scope. | Runtime verification required |
| Communication/notifications | Director/Record Officer announcements, permitted direct messaging, in-app notifications; Teacher announcement publishing denied. | Source present; external delivery unverified |
| Documents/IDs | Protected files, review/download, ID issue/replacement and bulk issuance. | Runtime verification required |
| Transcript/roster | Unofficial transcript/print and scoped roster/report outputs. No certification workflow. | Partial by approved interim rule |
| Dashboards/school reports | Role/school-scoped endpoints and Angular screens use system data where supported. | Source present; six-role browser acceptance unverified |
| Regional reporting | Explicit period/subject mappings, student-weighted results, transfer-aware enrollment snapshot, exclusions, aggregate CSV, scoped drill-down. | Source present; final denominator/boundary policy open; latest suite unrun |

## Current account UI/API issue to validate

Source contains canonical POST /api/students/parents and compatibility GET/POST /api/schools/{school}/parents routes. They must enforce the Record Officer's assigned school. The UI source is intended to show the assigned school as a label, not a selector, and distinct Student/Parent/Teacher actions. Previously reported 404/422/browser errors may reflect stale served frontend code. Confirm the loaded bundle and request payload before changing server validation. The API intentionally rejects client-supplied school_id where scope must be derived.

Other user-reported runtime issues are not confirmed resolved: POST /api/auth/login returned HTTP 500 after credential alignment/config clearing, and the Communication screen reported a non-iterable response error. A current server exception/response was not inspected for this documentation update. Verify live logs and response shape before changing authentication, permissions, or API contracts.

## Migrations and data status

Source contains additive migrations for core modules, regional reporting/subject mapping, exam schedules, temporary passwords, and parent-student uniqueness. User-reported history says regional reporting/subject migrations were applied to ems_database and test runs used ems_test_database. No current migration ledger was read for this audit. The parent uniqueness migration modifies only parent_student by adding a unique index on student_id; existing duplicates must be reviewed before application and its status is unknown.

Never use migrate:fresh, db:wipe, drops, or volume resets. Tests must use ems_test_database only after checking current_database().

## Verification snapshot

User-reported earlier results: regional focused suite 14 tests/204 assertions and full backend suite 94 tests/789 assertions, both before the newest account/route/migration changes. Previous Codex notes record selected PHP syntax/Pint checks, six Angular workflow tests, and a successful production build after then-current UI work. None were rerun by this documentation update. The newest source still requires focused account/student tests, the full backend suite, Angular test/build, migration-ledger review, and a seven-role browser acceptance pass.

## Required next verification

1. Confirm the live connection is exactly ems_test_database; inspect migration status and duplicate parent_student.student_id values before applying the uniqueness migration.
2. Run AuthAccountWorkflowTest, StudentOperationsTest, the role authorization matrix, then the full backend suite against ems_test_database.
3. Run Angular workflow tests and production build in the existing frontend environment.
4. Verify live account permissions/seeder state, email delivery, parent route, assigned-school label, and absence of a school_id selector/request in the Record Officer UI.
5. Walk all seven roles through allowed and denied school/region/assignment/parent-child cases.
6. Resolve policy items in EMS_REQUIREMENTS_DECISIONS.md before presenting provisional ranking, unofficial documents, attendance counts, or regional coverage as final institutional policy.


## Record Officer frontend/backend mapping update — 2026-12-02

Static route/controller/policy/navigation review found one unrendered authorized workflow: the backend exposed Record Officer teacher-attendance listing and recording, but the Attendance page had no corresponding UI. The page now provides the form and scoped list, without a school selector or client school field. Two existing roster-loading calls in Attendance and Communication sent `school_id` for Record Officers even though `/api/students` intentionally prohibits that field; both now use section/per-page filters and rely on backend school scope.

Focused Angular workflow tests passed **9/9**, and `npm run build` completed successfully. These are actual checks from this update. No backend tests or live API/browser calls were run, so server integration and the running UI remain unverified. Details and the wider role-route map are in `EMS_MASTER_PROGRESS.md`.


## Record Officer registration UI update — 2026-12-02

The `/students` page now presents the unchanged Student registration form beside the existing separate Parent registration form. Parent registration still requires selecting at least one eligible, unlinked student before submit; the frontend filters through the existing authorized API and server-side school/link restrictions remain in force. The page heading and sidebar now describe students, classes, and accounts. The standalone Parent accounts route remains the management screen for existing parent accounts.

Verified: focused Angular workflow tests **9 passed**; `npm run build` **passed**. This increment changed frontend source and tests only; no backend tests, database operations, migrations, or container operations were run.


## Runtime discrepancy follow-up — 2026-12-02

The user supplied a screenshot after the registration UI update showing the prior combined Student/Parent form, including “Link existing parent (optional)” and “Register a new parent (optional)”. This is direct evidence that the user's displayed page had not reflected the updated source at screenshot time. Current host source and local `frontend/dist/ems/browser` output contain the new two-form layout and no longer contain those old combined-form labels. The focused Angular tests and local production build passed, but they do not prove that the running Compose frontend serves this build.

Runtime inspection remains blocked in this Codex session: `docker compose ps` and `docker compose exec frontend ...` fail with `permission denied` for `npipe:////./pipe/dockerDesktopLinuxEngine`; a direct request to `http://localhost:4200` is also blocked by the execution environment. Therefore the served bundle, its mounted project path, and whether the screenshot came from a stale browser/server or another project copy remain unverified. Do not mark the visible runtime issue resolved based only on the local source/build. Next check from Windows PowerShell in `D:\EMS`: inspect `/app/src/app/features/students/student-operations.component.ts` in the frontend container for `registration-pair` and check that the old “Link existing parent (optional)” text is absent; then hard-refresh the browser. If the container source is old, verify the Compose project path/bind mount before restarting anything.


## Record Officer CRUD confirmation and delete behavior — 2026-12-02 (historical; deletion behavior superseded)

### Implemented and inspected

- Replaced native `window.confirm` prompts for Student, Parent, and Teacher account deletion with an in-page accessible confirmation dialog (`role=alertdialog`, `aria-modal=true`) and a required action dropdown. The destructive button remains disabled until the user explicitly chooses the delete action. Backend errors remain visible and keep the dialog open for resolution/retry.
- Student, Teacher, and Parent edit forms are now brought into view when their list Edit action is selected; this addressed the Student editor being rendered above the roster and appearing to do nothing when the user was scrolled to the row. Existing PUT routes and backend validation are retained.
- At the time of this entry, Student removal preserved academic history and Parent/Teacher removal could be blocked by restrictive references. The owner superseded this behavior on 2026-12-02 with a request for permanent deletion of the selected account and all FK-linked records. See the current audit section below.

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
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan tinker --execute "dump(DB::selectOne('select current_database() as database_name')->database_name);"
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact tests/Feature/Students/StudentOperationsTest.php
```

The actual browser-served Angular bundle also remains to be refreshed and checked; local source tests/build do not prove that the running browser has loaded this UI.

## Permanent account and linked-record purge — 2026-12-02

- Current approved rule: authorized account deletion removes credentials and linked records permanently. Student profile/account and student-linked rows are purged; Parent profile/account, links and parent-linked rows are purged while linked student profiles/accounts remain. The final account audit event is anonymized and read-only. Earlier audit entries referencing the deleted account are removed.
- System Admin account deletion now has an in-page confirmation dropdown. Student, Parent, and Teacher confirmation dialogs explain the applicable permanent deletion effect. Existing backend checks still scope Record Officer actions to the assigned school and protect self-deletion and the last System Admin.
- Changed files: `Backend/app/Services/UserDeletionService.php`; account/student/teacher controller response text; `Backend/tests/Feature/Auth/AuthAccountWorkflowTest.php`; `Backend/tests/Feature/Students/StudentOperationsTest.php`; `frontend/src/app/features/admin/account-management.component.ts`; Student/Parent components; progress and decision docs.
- Implementation walks PostgreSQL foreign-key dependents recursively, deletes authentication artifacts, schedules private student document-file cleanup after commit, and creates an anonymized purge event. No migration was introduced.
- Verification: PHP syntax and Pint passed for the changed PHP files; Angular tests passed (11/11) and the Angular production build succeeded. Backend feature tests were not run because Docker named-pipe access was denied. The backend rerun commands and database guard are in `EMS_MASTER_PROGRESS.md`.
- Data impact: rows reachable through foreign keys are removed. This can include shared academic objects and other students' results when they reference a purged staff profile or user. Review this impact before using permanent deletion on a populated production database.

## Parent registration visibility and Record Officer form actions — 2026-12-03

- Parent registration inputs and student selector remain visible with zero eligible students or a failed list request; submit is disabled until a student is selected. Student selection is validated again before the API call.
- Record Officer quick actions are buttons that scroll to and focus the corresponding form rather than hash links that may reload or alter the authenticated page state.
- Frontend verification on 2026-12-03: 1 workflow test file passed (11 tests) and the production build completed successfully. Backend runtime verification remains blocked by Codex Docker named-pipe permissions. The backend command path is corrected in `EMS_MASTER_PROGRESS.md`: use `sh -lc 'cd /var/www/html && php artisan …'` because Compose's backend working directory is `/var/www/html/public`.
## Record Officer form navigation and Parent form availability — 2026-12-03

- Quick-action controls are buttons, not links; the UI test clicks them and verifies each scrolls/focuses its exact form without changing the URL fragment.
- Parent registration always displays the student selector and parent fields. Empty/unavailable student lists do not hide the form; submit remains disabled until selection and the handler revalidates eligibility.
- Angular workflow tests: 1 file, 11 passed. Angular production build: successful. Live Compose/browser refresh remains unverified from Codex.
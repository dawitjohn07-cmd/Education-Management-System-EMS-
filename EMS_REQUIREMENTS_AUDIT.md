# EMS Requirements-to-Implementation Audit and Project Status Assessment

Original audit date: 2026-11-28 (Africa/Addis_Ababa). Account-management status was updated 2026-12-02; the remainder retains its dated checkpoints.

## Current handover snapshot — 2026-11-29

This section is the latest state for the next developer. It supersedes older “current status” and verification summaries later in this file where dates/results conflict. The original requirement matrix below is retained as traceability and historical evidence; its old status letters are not a substitute for the snapshot here.

### Latest verified execution checkpoint

The user’s supplied PowerShell output confirmed the connection returned exactly **`ems_test_database`** before test execution. Tests were run with explicit `DB_CONNECTION=pgsql`, `DB_DATABASE=ems_test_database`, and an empty `DB_URL`; no migration, database reset, volume operation, or production database command was shown.

- Targeted files (`StudentRankingTest.php`, `AssessmentResultsWorkflowTest.php`, `RegionalReportingTest.php`, `CommunicationWorkflowTest.php`, `StudentRecordsTest.php`): **27 passed, 3 failed, 337 assertions**.
- Full backend feature suite: **86 passed, 3 failed, 727 assertions** (89 tests total).
- The same three failures appear in both runs. The full suite is **not passing**.
- Angular build: the existing source compiled successfully in the preceding Codex continuation when directed to `C:\Users\dawit\Documents\Codex\ems-build-verify`. No frontend files changed after that build in the current correction pass.
- Corrections below were made after the supplied test run. They have only been syntax/Pint checked so far; none of the backend tests have been rerun after correction.

### The three reported failures and current correction status

| Failure | Confirmed cause | Correction made | Runtime status |
|---|---|---|---|
| CSV header assertion in `RegionalReportingTest::regional average weights unique students and csv excludes identifiers` | The test expected the old five-column CSV header. The report intentionally now emits represented-student and represented-school columns. | Updated the expected header to the current six-column contract. Aggregate-only behavior and identifier-exclusion assertions remain. | Not rerun after fix. |
| `RegionalReportingTest::archived regional report mappings and labels are immutable` expected 80, received 400 | The fixture stored 80 marks against an assessment maximum of 20. The report correctly calculated 80/20 = 400%; production validation prevents marks above the maximum. | Changed the fixture to 16/20 so the intended 80% archived-report regression is valid. | Not rerun after fix. |
| `CommunicationWorkflowTest::teacher cannot publish school announcements even if permission is granted` throws `BadMethodCallException` | This app uses its own `Role`/`Permission` relationship; `User::givePermissionTo()` does not exist. | Granted the permission through the teacher role’s `permissions()` relationship and asserted the user resolves it before checking the controller’s teacher-role denial. | Not rerun after fix. |

These are confirmed test defects, not evidence that those three application behaviors failed. The underlying owner-approved behavior still needs the focused tests to pass after the fixture changes.

### Implemented workflow status

“Implemented” below means source/API/UI and related tests exist. It does not imply every acceptance detail is finished or that the current suite passes.

| Area | Current source status | Current verification status / outstanding work |
|---|---|---|
| Authentication, profiles, password reset, first-login password change | Present: Sanctum login/logout/current user, ordinary profile and password workflows, first-login enforcement, no public self-registration. | Covered by account feature tests in the suite; latest full run had 86 passing tests overall. Run focused account tests after the current fixes as part of the final suite. Mail delivery is not established by test results. |
| System Admin account/access management | Present: System Admin has account-management permission only; staff create/access-change controls, audit events, self-change and last-active-admin guards. Bootstrap seeder accepts an interactive one-time password and forces first-login change; peer grants are disabled in the app. | Existing account and role-matrix tests are present. **Not started:** recovery of an inaccessible System Admin when a System Admin role assignment still exists; the bootstrap seeder refuses to create another while any assignment exists. Do not claim this recovery flow is supported. |
| Student registration and enrollment | Student registration collects student/enrollment data only. Parent creation is separate and links existing unlinked students; parent links follow the approved one-parent-per-student rule. | Latest source includes school-scoped `/api/schools/{school}/parents` compatibility routes; backend runtime tests remain pending. |
| Promotion and transfer | Present: same-school Record Officer promotion with preserved enrollment/history; transfer request and Director review with existing destination membership and school scope. | Owner approved current promotion and transfer behavior. Do not add source-only initiation or destination acceptance without a new decision. Existing tests are in the broad suite; rerun after current fixes. |
| Attendance | Present: daily/periodic/homeroom sessions, teacher/record workflows, approval, teacher attendance, scoped reports and count-based regional summaries. | Feature tests are present; current broad suite had only the three listed failures, none in attendance. Still rerun focused/full suite. No attendance-rate denominator is approved or implemented. |
| Assessments, grading, result review/publication, student results/transcripts | Present: assessment/mark entry, approval/publication, published-only student/parent results, historical school/year/term attribution, explicitly unofficial transcript. | Workflow, report, parent-access and ranking tests exist. The supplied targeted run’s other tests passed; post-fix focused/full rerun remains. Official transcript/certification is not implemented. |
| Ranking preview | Present: staff-only provisional score preview. It excludes students missing marks for assessments with submitted/approved/published batches, uses published marks only, and emits no formal rank/tie result. | Targeted ranking tests were among the 27 passes in the supplied focused run. Official cohort, score weighting, absence/exemption, ties, corrections, and publication policy remain open; no official ranking/export should be claimed. |
| Regional reporting and subject mapping | Present: explicit regional period/subject mappings, scoped reports/drilldown, aggregate-only CSV, weighted distinct-student subject averages, represented student/school coverage, transfer-aware enrollment snapshot and audit events. Archived periods and relevant mappings are locked against later edits. | Two regional failures were test expectation/fixture defects listed above. After fixes, regional tests must be rerun. There is no immutable report snapshot/recalculation workflow; pre-lock historical changes may require audit review. Exact-period-end transfers are flagged and excluded; final single-school attribution remains undecided. |
| Timetables and exam schedules | Present: draft/review/approval workflows and role-scoped schedule views. Exam schedule migration was previously reported applied to `ems_test_database`. | Tests exist. Latest broad output had no timetable-specific failures, but migration ledger was not included in the latest pasted result; do not reapply a migration based on this audit. |
| Assignments and submissions | Present: teacher publish/grading and student submissions with role/scope enforcement. | Feature tests exist; latest broad output shows no failure identified here. Current full suite still fails elsewhere and must be rerun. |
| Communication and notifications | Present: director/Record Officer school announcements; assignment/participant-scoped direct messages; in-app notifications and existing email hooks. Teacher announcement publishing remains explicitly denied. | The teacher-denial regression had a test-helper error, now fixed to use the app’s permission pivot. Email/SMS provider delivery is not verified; no SMS integration is started. No dedicated homeroom/welfare panel is implemented. |
| Student documents and ID cards | Present: protected uploads/review/download, individual issue/replacement, selected-student bulk issuance and bulk printing UI/API. | Student Records tests were included in the targeted command and were not among the listed failures. Still rerun focused and full suite after all fixes. No new migration was added for bulk issuance. |
| Dashboards and school reports | Present: role-scoped dashboard data and school academic/attendance report endpoints. | Existing focused tests and screens are present; current full suite is not green. Comprehensive statistical report definitions, rates/denominators, and some exports are not complete. |

### Not started versus partially complete

**No implementation found / not started:** an automated recovery workflow for an inaccessible existing System Admin; a regional immutable report snapshot and governed recalculation/versioning feature; an external SMS/provider integration; official transcript or certified roster signing/serial/QR verification; official rank publication; a dedicated homeroom communication/welfare feature; source-school-only transfer initiation or destination-school acceptance (explicitly deferred); attendance-rate and comprehensive statistical reports where no approved denominator exists; full six-role browser demonstration and production-readiness verification.

**Partially implemented or intentionally interim:** rankings are an unofficial preview only; regional averages show represented counts but have no approved all-enrolled denominator or coverage threshold; period-end enrollment excludes and flags ambiguous transfers but does not assign a school on the exact boundary; transcripts and rosters remain unofficial; in-app notifications exist but external delivery is unverified; archived mapping locks prevent future drift but cannot reconstruct historical reports already altered before the lock.

### Next actions for the next Codex or operator

1. In PowerShell at `D:\EMS`, verify the database identity immediately before running tests; continue only if it prints exactly `ems_test_database`:

   ```powershell
   docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan tinker --execute "dump(DB::selectOne('select current_database() as database_name')->database_name);"
   ```

2. Rerun the focused regression set and Student Records tests, then the complete suite:

   ```powershell
   docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact tests/Feature/Assessments/StudentRankingTest.php tests/Feature/Assessments/AssessmentResultsWorkflowTest.php tests/Feature/RegionalReportingTest.php tests/Feature/Communication/CommunicationWorkflowTest.php tests/Feature/Students/StudentRecordsTest.php
   docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact
   ```

3. If any fail, inspect the actual response/assertion and logs, fix the underlying defect, and rerun the affected test followed by the full suite. Do not report success from the pre-fix 86/3 run.
4. Frontend source was not changed in this test-correction pass. The last build succeeded to an external output directory to avoid Windows `EPERM` on the project `dist` directory. Rebuild after any frontend edit:

   ```powershell
   docker compose exec frontend npm run build
   ```

5. Preserve `ems_database`, all volumes, environment files and keys; do not reset data or run destructive migration commands. The current test fixes change no schema and need no migration.

## Executive status

This is a substantial but incomplete EMS source tree, not a production-verified release. User-supplied Windows PowerShell output on 2026-11-28 confirmed the isolated `ems_test_database`, applied the exam schedule migration there, and reported 80 backend tests / 676 assertions passing plus a successful Angular production build. Codex did not rerun those commands. Production database state and six-role browser walkthroughs remain unverified.

Architecture found in source/docs: Angular 22.3 frontend at D:\EMS\frontend; Laravel 13 API at D:\EMS\Backend; PHP 8.5/PostgreSQL 18 are the declared target; Sanctum stateful middleware is enabled; Compose defines postgres/backend/frontend. Runtime versions and service health were not rechecked. PHPUnit defaults to SQLite :memory:; historical tests reportedly used explicit PostgreSQL settings for ems_test_database. Actual DB identity/ledger is unknown.

### Status method
A = implementation has requirement-specific passing evidence (historical or user-reported current run, identified in evidence); B = confirmed broken. C = materially partial. D = no meaningful implementation found. E = implementation exists but current or sufficient verification is absent. The latest full suite is user-reported, not Codex-run. E is not a pass. Completeness estimate is equal-weight (A + 0.5*C) / total; it is an evidence estimate, not readiness.

## Complete requirements traceability matrix

Paths are relative to D:\EMS. Group evidence anchors: teacher features use frontend/src/app/features/{assessments,attendance,timetables,communication,assignments}; backend routes/controllers under Backend/routes/api.php and Backend/app/Http/Controllers/Api; tables are in Backend/database/migrations. “Tests” references tests under Backend/tests/Feature. Historical results are listed later and are not current-run evidence.

| ID | Requirement | Status | Evidence and gap |
|---|---|---|---|
| TEA-RES-001 | Enter results for assigned students | A | Assessment workspace; AssessmentMarksController; assessments/marks; AssessmentResultsWorkflowTest historically passed. |
| TEA-RES-002 | Edit marks and request correction after submission | E | Assessment marks/correction controllers and correction tables; current correction workflow not verified. |
| TEA-RES-003 | Submit results | A | Assessment workspace/API, result batches/events; workflow test historically passed. |
| TEA-RES-004 | View class performance summary | E | AssessmentReportsController class results; report test historical, current role/export unverified. |
| TEA-ATT-001 | Daily attendance entry | A | Attendance workspace/session API and policy; attendance tests historically passed. |
| TEA-ATT-002 | Periodic attendance tracking | A | Session type/period validation; RecordAttendanceTest covers periodic sessions historically. |
| TEA-ATT-003 | Homeroom attendance | A | Session workflow and policy; tests historically cover homeroom. |
| TEA-TIM-001 | View assigned timetable | E | Timetable workspace; visibleTo filters approved assigned schedules; test exists, not run now. |
| TEA-TIM-002 | View class schedule | E | Timetable API/workspace; current section-level role flow unverified. |
| TEA-TIM-003 | View exam schedule | A | Approved-only visibility for teachers/students/parents; focused ExamScheduleWorkflowTest and full suite passed in user-run verification (2026-11-28) after test DB migration. |
| TEA-COM-001 | Message parents | E | CommunicationController has linked-parent and teacher-assignment checks; tests do not demonstrate both directions. |
| TEA-COM-002 | Announce to students | E | Backend publishAnnouncement is limited to Director/Record Officer; teacher announcement requirement mismatch needs clarification. |
| TEA-COM-003 | Homeroom communication panel | C | General messages exist, no dedicated homeroom panel/endpoint identified. |
| TEA-COM-004 | View notifications | E | Database notifications and assessment notification API; cross-module delivery not verified. |
| TEA-ADM-001 | View assigned classes | E | Assignment-scoped student/assessment routes; no complete assigned-class verification. |
| TEA-ADM-002 | View assigned subjects | E | teacher_assignments/class_subjects; no dedicated roster test. |
| TEA-ADM-003 | Assignment and assessment management | E | Assignment/assessment workspaces/controllers/tables and workflow test files; current suite not run. |
| TEA-DEV-001 | Teacher dashboard | E | Workspace dashboard uses APIs; historical Angular build only. |
| TEA-DEV-002 | Result entry page | E | Assessment workspace/API; browser workflow not checked. |
| TEA-DEV-003 | Attendance entry form | E | Attendance workspace/API; current UI not checked. |
| TEA-DEV-004 | Timetable viewer | E | Timetable workspace/API; no current execution. |
| TEA-DEV-005 | Messaging page | E | Communication workspace/API; parent path needs evidence. |
| TEA-DEV-006 | Notification panel | E | Communication workspace/API; event/channel coverage incomplete. |
| TEA-DEV-007 | Teacher profile | E | Shared profile page/AuthController; historical account tests only. |
| REC-REG-001 | New student registration | A | StudentOperations workspace/StudentController; StudentOperationsTest historically passed. |
| REC-REG-002 | Create student account during registration | E | StudentController creates role, first-login flag and audit entry; verify private credential handoff. |
| REC-REG-003 | Create/link parent account | E | StudentController and parent_student link; cross-child isolation coverage incomplete. |
| REC-REG-004 | Annual student enrollment | E | enroll endpoint validates school/year/class/section and duplicates; current tests unavailable. |
| REC-REG-005 | Student promotion | E | StudentMobilityController creates enrollment/history; it immediately records approval by Record Officer, policy confirmation needed. |
| REC-REG-006 | Transfer processing | E | Request/review lifecycle and school checks; requester is required to belong to destination school, confirm intended policy. |
| REC-RANK-001 | Generate class rank | C | Ranking API/service/workspace and test exist, but output is explicitly provisional because cohort, tie, absence, incomplete-result and publication rules are unapproved; database tests not run. |
| REC-RANK-002 | Generate section rank | C | Ranking API/service/workspace and test exist, but output is explicitly provisional because cohort, tie, absence, incomplete-result and publication rules are unapproved; database tests not run. |
| REC-RANK-003 | Generate overall rank | C | Whole-school preview exists and now correctly signals cross-grade policy as pending; official cohort, weighting and tie/missing-result policies remain undecided. |
| REC-REP-001 | Student statistical reports | C | Student list/dashboard data exist; comprehensive school report/export not established. |
| REC-REP-002 | Enrollment reports | E | Regional period-end enrollment and school current-active enrollment snapshot/export source exist; current database-backed verification is pending. |
| REC-REP-003 | Academic performance reports | A | AssessmentReportsController/class CSV; tests historically 2 passed/5 assertions. |
| REC-DOC-001 | Transcript generation | C | Transcript screen/API is explicitly unofficial and print-oriented; official output absent. |
| REC-DOC-002 | Student roster generation | E | Record Officer/Director CSV for active students in an authorized school and active current academic year; focused authorization/export tests added, runtime pending. |
| REC-DOC-003 | Official document printing | C | Unofficial browser print exists; no official PDF/signature/verification flow found. |
| REC-DOC-004 | Verification document management | E | StudentRecordsController protected upload/review/download; historical test counts conflict (3/24 and 3/14); not rerun. |
| REC-ID-001 | Issue/replace student ID | E | StudentRecordsController individual issue/revocation; current workflow not run. |
| REC-ID-002 | Bulk ID printing | E | Record Officer-only, school-scoped, paginated endpoint and print screen list active unexpired issued cards; source added, runtime test not run. |
| REC-ID-003 | Bulk ID issuance | E | Record Officer can issue cards for explicitly selected students in one authorized school; existing active cards are revoked and retained as historical rows, matching the single-card replacement rules. Focused tests added; runtime pending. |
| REC-TIM-001 | Create timetable | E | TimetableController store + permission/school scope; test exists. |
| REC-TIM-002 | Update timetable | E | Draft/rejected-only update; current lifecycle unverified. |
| REC-TIM-003 | Assign teachers/classes | E | assertReferencesMatch validates school/year/section/subject/teacher; test exists, no current adversarial run. |
| REC-DEV-001 | Registration page | E | Student operations component/API; historical tests only. |
| REC-DEV-002 | Rank module | C | Angular ranking preview is wired to the API; not an approved official workflow until ranking policy decisions are made and runtime checks pass. |
| REC-DEV-003 | Report module | C | Academic/regional reports exist; enrollment/statistical/attendance coverage missing. |
| REC-DEV-004 | Transcript page | C | Unofficial print view exists; official workflow missing. |
| REC-DEV-005 | ID module | E | Individual issue/replacement, selected-student bulk issuance, and Record Officer bulk printing are present; the new bulk issuance tests need runtime verification. |
| REC-DEV-006 | Timetable management page | E | Screen/API/test exist; not currently verified. |
| DIR-ATT-001 | View teacher attendance | E | TeacherAttendanceController/policy; tests exist, Director scope not currently run. |
| DIR-ATT-002 | Monitor attendance summary | E | School attendance summary returns approved-session and record counts by section/session type; implementation and focused tests exist, but runtime verification is pending. |
| DIR-ATT-003 | Generate attendance reports | E | Director/Record Officer school-scoped aggregate CSV endpoint and Angular report panel added; runtime verification is pending. |
| DIR-TIM-001 | View school timetable | E | Timetable visibleTo scopes active school; tests exist. |
| DIR-TIM-002 | Approve/reject timetable update | E | Review API and workflow test covers approval; rejection/audit not fully established. |
| DIR-REP-001 | Academic reports | A | School assessment report API/export and historical focused test. |
| DIR-REP-002 | Attendance reports | E | School attendance report/export is school-scoped through the existing `viewReports` policy; focused tests added but not run. |
| DIR-REP-003 | School statistical reports | C | Dashboard metrics exist; full report catalog/export absent. |
| DIR-APP-001 | Approve/reject submitted results | A | AssessmentReviewController and workflow tests historically passed. |
| DIR-APP-002 | Review result modification request | E | Correction review/change audit tables and controller; current lifecycle unverified. |
| DIR-APP-003 | View audit history | E | Assessment workflow event API/UI; complete lifecycle not current-verified. |
| DIR-TRN-001 | Approve transfer | E | Mobility review restricted to Director/source school; tests exist. |
| DIR-TRN-002 | Reject transfer | E | Decision supported in review controller; current test absent. |
| DIR-TRN-003 | View transfer history | E | Mobility index scopes linked schools; current runtime absent. |
| DIR-MON-001 | Grade-level monitoring | C | Class results exist; dedicated grade-level aggregation absent/not evidenced. |
| DIR-MON-002 | Compare academic statistics | C | No comprehensive comparison workflow identified. |
| DIR-DEV-001 | Director dashboard | E | API-backed workspace dashboard; build history only. |
| DIR-DEV-002 | Teacher attendance page | E | Attendance workspace/API; current run absent. |
| DIR-DEV-003 | Approval workflow page | E | Assessment/timetable/mobility views exist; no complete role walk. |
| DIR-DEV-004 | Report viewing interface | E | School/regional report screens; attendance/statistics missing. |
| DIR-DEV-005 | Transfer approval module | E | Mobility screen/API/test files; not current verified. |
| STU-001 | View own published results | A | StudentResultsController mine endpoint uses published results; workflow test historical. |
| STU-002 | View own attendance | E | StudentAttendanceController self scope and UI; current tests not run. |
| STU-003 | View class timetable | E | Approved schedules scoped to active enrollments; current period semantics unverified. |
| STU-004 | Receive notifications | E | Database notification UI/API; delivery breadth unverified. |
| STU-005 | Communicate with teachers | E | Participant and assignment checks; student-originated negative cases need tests. |
| STU-DEV-001 | Student dashboard | E | Workspace dashboard backed by APIs; no current browser check. |
| STU-DEV-002 | Result viewing page | E | Assessment workspace/results API; historical workflow only. |
| STU-DEV-003 | Attendance viewer | E | Attendance workspace/API; no current run. |
| STU-DEV-004 | Communication page | E | Communication workspace/API; partial directional coverage. |
| STU-DEV-005 | Notification center | E | Notification APIs exist; SMS/email absent or incomplete. |
| PAR-001 | View linked-child results | E | Results controller checks parent-child relationship; cross-child/unpublished tests need coverage. |
| PAR-002 | View attendance per child | E | Attendance controller checks parent linkage; current tests unavailable. |
| PAR-003 | Receive school notifications | E | Announcements scoped through child school; parent audience test needed. |
| PAR-004 | Communicate with teachers | E | Linked parent/assigned teacher checks; both directions need tests. |
| PAR-005 | Monitor progress | C | Results/dashboard data exist; longitudinal progress workflow not confirmed. |
| PAR-DEV-001 | Parent dashboard | E | Workspace/dashboard APIs; child boundary not live tested. |
| PAR-DEV-002 | Child result page | E | Assessment workspace/results API; no current run. |
| PAR-DEV-003 | Attendance monitoring | E | Attendance workspace/API; no current run. |
| PAR-DEV-004 | Parent-teacher communication | E | Communication workspace/API; directional tests incomplete. |
| PAR-DEV-005 | Notification viewer | E | Notification API; delivery not verified. |
| EDU-001 | Statistics filtered by access level | C | Regional/dashboard screens; analytics limited and global access needs negative tests. |
| EDU-002 | Regional/school performance report | A | Explicit-period reporting and drilldown; RegionalReportingTest historical 7/62. |
| EDU-003 | Enrollment statistics | A | Period-end enrollment logic; historical regional tests include enrollment cases. |
| EDU-004 | Academic analytics | C | Weighted mapped results exist; missing-result denominator/comparability need policy and verification. |
| EDU-005 | Attendance analytics | A | Regional period attendance summary returns approved-session aggregate counts only; RegionalAttendanceReportTest passed in user-run focused verification (2026-11-28). |
| EDU-DEV-001 | Statistical dashboard | C | Limited operational metrics; attendance/richer analytics missing. |
| EDU-DEV-002 | Analytics/report screens | E | Regional reporting UI/API; current source unverified. |
| EDU-DEV-003 | Access-level filtering | E | Officer access profile/policies; current tests not run. |
| EDU-DEV-004 | Export functionality | A | Aggregate regional CSV; historical test checks identifiers excluded. |
| SYS-AUTH-001 | Login/logout | A | Sanctum/AuthController; auth suite and live browser login historically reported successful. |
| SYS-AUTH-002 | Role-based access | E | Role guards, permissions, policies; no complete current all-route test. |
| SYS-AUTH-003 | Password reset | A | Reset screens/controller/broker; auth tests historical. |
| SYS-AUTH-004 | User profile | A | Profile screen/current password validation; auth tests historical. |
| SYS-NOT-001 | In-app notifications | E | Notification UI/API/table; current read/unread flow unverified. |
| SYS-NOT-002 | SMS/email support | C | Password/verification emails exist; no SMS provider/job implementation found. |
| SYS-NOT-003 | Approval alerts | E | Assessment/communication notification events exist; timetable/mobility coverage unclear. |
| SYS-ROLE-001 | Seed seven roles consistently | E | EmsAccessControlSeeder and account UI; current permission/API parity not tested. |
| SYS-ROLE-002 | Teacher school scope | E | Profile, active membership and assignment checks; no full route boundary matrix. |
| SYS-ROLE-003 | Record Officer school scope | E | Membership checks; transfer destination membership policy to confirm. |
| SYS-ROLE-004 | Director school scope | E | Membership/permission checks; current adversarial suite absent. |
| SYS-ROLE-005 | Student self scope | E | Profile ownership checks; current tests not run. |
| SYS-ROLE-006 | Parent-child scope | E | parent_student link checks; cross-child negatives incomplete/unknown. |
| SYS-ROLE-007 | EO regional/school/global scope | E | Officer access profile checks; current runtime/global scope verification absent. |
| ACC-001 | No public self-registration | E | No public registration route found; explicitly scoped account endpoints; add rejection regression. |
| ACC-002 | Bootstrap initial admin without fixed password | A | Interactive SystemAdminBootstrapSeeder; live bootstrap historically reported, no secret included. |
| ACC-003 | System Admin manages authorized staff accounts excluding teachers, students, and parents, and assigns permitted roles/scope | E | Academic data/approval denial remains mandatory. Latest account workflows need fresh verification. |
| ACC-004 | Record Officer manages students, parents, and teachers within exactly one assigned school; parent registration is separate from student registration | E | Parent registration links existing unlinked students; one parent may link multiple students and each student may have at most one parent. Runtime coverage needs confirmation. |
| ACC-005 | First-login password change | A | must_change_password/password.setup and first-login route; historical tests/live redirect. |
| ACC-006 | Audit account create/role/scope with actor/old/new/time | E | AccountAuditEvent writes and timestamp table; field completeness not currently tested. |
| ACC-007 | Forbid own role/scope changes | E | updateAccess actor==subject rejection; historical account tests only. |
| ACC-008 | System Admin denied academic data/approvals | E | RestrictSystemAdminToAccountAccess allowlist; exhaustive route tests absent. |
| ACC-009 | No owner fallback/approval requirement for access changes | E | No fallback found; direct account update route; full route inventory test needed. |
| ACC-010 | Preserve profile/password-reset | A | Auth/profile/reset workflows and historical tests. |
| REG-001 | EO creates/updates shared regional periods | E | RegionalReportingController and regional_reporting_periods; current tests not run. |
| REG-002 | Director maps own local term | E | mapTerm membership/region checks; historical tests. |
| REG-003 | Aggregate explicit period mapping only, never labels | A | Report query joins mapping IDs; historical tests. |
| REG-004 | Exact unmapped-period reason | E | unmappedTerms endpoint/UI; exact current response not rechecked. |
| REG-005 | Audit mapping changes | E | regional audit events and removal path; snapshots not currently verified. |
| REG-006 | EO summary and authorized school drilldown | E | summary/schoolSummary APIs and scope checks; current run absent. |
| REG-007 | Aggregate-only CSV, no personal IDs | A | Export implementation and historical exclusion assertion. |
| REG-008 | Student-weighted average and missing results | E | Source groups represented students and published results; denominator policy needs confirmation/current tests. |
| REG-009 | End-period unique enrollment and transfer treatment | E | enrollmentCounts uses movement effective date/dedup; historical boundary tests, not run now. |
| REG-010 | Preserve historical school/term attribution | E | assessment-enrollment based calculator and new regression; latest regression not executed. |
| REG-011 | EO region boundary/out-of-region 404 | E | Period/school policy scope; historical tests, no current run. |
| REG-012 | Director can map only own-school term | E | Active membership/region checks; historical test only. |
| REG-013 | System Admin excluded from academic reports | E | Route guard and middleware; no exhaustive current denial suite. |
| SUB-001 | EO manages region-scoped subject catalog | E | RegionalSubjectController/regional_subjects; migration status unknown. |
| SUB-002 | Director explicitly maps school local subject | E | Mapping UI/controller validates ownership; current API flow unverified. |
| SUB-003 | Never infer by subject name; exact unmapped reason | E | Report uses explicit mappings; current query not run. |
| SUB-004 | One active local mapping; archive catalog subjects | E | Migration/model/controller support; live constraint/status not verified. |
| SUB-005 | Audit subject mapping changes | E | Regional audit writes; current assertions not run. |
| SUB-006 | Preserve existing local subjects unmapped | E | Additive migration intent; live data compatibility/duplicate check unknown. |
| HIST-001 | Resolve results by assessment enrollment, not current school | E | AssessmentResultCalculator source and regression test; not executed latest. |
| HIST-002 | Match assessment enrollment year/class/section/school | E | Calculator checks association; runtime pending. |
| HIST-003 | Use original school grading scale | E | Source-school scale query; regression assertion not run. |
| HIST-004 | Avoid invented common letter grade across scales | E | Calculator suppresses mixed-scale letter grade; runtime pending. |
| HIST-005 | Transfer does not change result ownership | E | Mobility updates current school but result query uses enrollment; regression pending. |
| SYS-INFRA-001 | Approved framework/database/auth/Compose architecture | E | package/config/migration source; actual versions not currently checked. |
| SYS-INFRA-002 | API URL/CORS/Sanctum/login integration | E | environment.ts localhost:8000, statefulApi/CORS; historical live login; not rechecked. |
| SYS-INFRA-003 | Tests use ems_test_database, protect main DB | E | PHPUnit defaults SQLite; historical explicit test-db overrides; current DB identity unknown. |
| SYS-INFRA-004 | Compose service health/status/startup | E | status API and Compose files; historical status success; no current Docker check. |

## Implemented feature inventory

| Feature | Roles | Source/API/schema | Evidence and limit |
|---|---|---|---|
| Login, profile, first login, reset/verification | ordinary roles; System Admin restricted | Auth and password controllers; users, sessions, reset tokens | Historical 13 auth tests/96 assertions and live login reported 2026-11-26. |
| Account and scope management | System Admin manages authorized staff excluding teachers, students, and parents; Record Officer manages students, parents, and teachers within assigned school | AccountManagementController, student/teacher controllers; roles, school_user, parent_student, audit events | Latest approved rules recorded 2026-12-02; frontend checks passed locally, backend runtime remains unverified. |
| Registration/enrollment/mobility | Record Officer, Director review | StudentController/StudentMobilityController; students, enrollments, mobility, parent_student | Prior focused suites reported; no current run. |
| Attendance | teacher/Record Officer entry, Director approval, scoped readers | attendance controllers/policies/tables | Historical attendance suite 18 passed. |
| Results and grading | Teacher entry, Director review/publish, student/parent published reads | assessment controllers/calculator/tables | Historical workflow tests; latest historical attribution code unverified. |
| Timetables/assignments | Record Officer manage, Director review, teacher/student/parent views | controllers/workspaces and tables | Tests exist; no current runtime. |
| Communication | participant messaging and school announcements | CommunicationController and message/announcement/notification tables | Source/test partial; parent and homeroom coverage incomplete. |
| Private documents/individual IDs | school staff and authorized student/parent | StudentRecordsController, protected storage | Individual issue/replacement and Record Officer school-scoped bulk printing are present; current focused tests are pending. |
| Regional reports/subject catalog | Education Officer/Director scoped access | Regional controllers/mappings/audit tables | Historical RegionalReportingTest 7/62; live migration ledger unknown. |
| Dashboards/navigation | all seven roles | Angular workspace, app routes, guards | historical builds only; no current browser walkthrough. |

## Implemented but broken / confirmed defects

No defect was reproduced by execution. The following are source-level observations/policy questions, not confirmed defects:

| ID | Observation | Evidence/severity | Recommended action |
|---|---|---|---|
| OBS-LOGIN-001 | Historical port 8001/login 500 is documented as repaired; current status unknown. | Progress says live port 8000 login returned 200; medium until rechecked. | In authorized runtime, read-only status/login verification; never change credentials/key. |
| OBS-TRANSFER-001 | Transfer requester must be active member of destination school before initiating. | StudentMobilityController::requestTransfer; medium policy issue. | Confirm source-only officer initiation model without loosening boundary checks. |
| OBS-ACCOUNT-001 | System Admin role is included in manageableRoles, permitting admin peer creation. | AccountManagementController; medium requirements ambiguity. | Confirm whether bootstrap is sole initial setup only or sole admin creation mechanism. |

## Partially implemented features

Partial: broader student demographics and enrollment/statistical reports beyond the current active-year snapshot; certified transcript/verification output and any required official roster certification; grade comparisons; richer Education Officer analytics; parent longitudinal progress; homeroom panel; SMS and complete external notifications; current transfer-aware historical results verification; first-party Angular tests/browser demonstration.

## Not-started features

No feature is currently classified as source-not-started in this matrix. Bulk ID issuance was added in this continuation; its backend and frontend implementation are present, but the new endpoint tests have not yet been executed. Exam timetables and regional attendance have user-reported passing focused tests. “Not found” applies only to this checkout.

## Security assessment

Positive source evidence: authenticated Sanctum route groups; mandatory first-login setup; System Admin route allowlist; account API role/permission check and self-change rejection; private document stream route authorization; parent-child and student ownership checks; teacher assignment and active-school checks; explicit regional scope checks. Risks: no current exhaustive route-by-role negative suite; authorization logic is distributed between roles/permissions; global Education Officer scope and admin peer creation require policy decisions; transfer destination membership constraint; audit coverage across every workflow needs tests. Temporary passwords are returned once by account creation APIs; verify authorized display, clearing and log redaction. No secret values were read. This is not a penetration test; no critical vulnerability was confirmed.

## Database and architecture

Migrations define users/roles/permissions, regions/schools/memberships, student/parent/teacher/officer profiles, years/terms/classes/sections/subjects/enrollments, attendance, assessments/results/grading/corrections/workflow events/notifications, mobility, timetables, assignments/submissions, announcements/messages, student records, account audit, regional periods/term mapping/audit, regional subject catalog/local mapping. Regional reporting migration timestamp 2026_11_27_000000 precedes regional subject migration 2026_11_27_010000. Source order is reporting then subject catalog. The live schema, migration ledger, duplicate compatibility, DB identity and FK/index catalog are unknown; no database was queried. Historical progress says account audit migration and System Admin bootstrap were applied to ems_database after user authorization; not independently verified. Regional subject rollback/data effects need review against live ledger before use. Explicit term and subject mappings are source design; cross-school subject equivalence remains governed by catalog/mappings. School academic CSV and regional aggregate CSV exist; attendance/statistical/roster/ranking exports are incomplete or absent. Notification code inspected is database/in-app; no SMS provider found.

## Testing and verification report

At the time of the initial read-only audit: review of the pasted prompt, progress, routes, selected controllers/policies/middleware, test inventory, migrations, Compose service declarations and frontend spec inventory. No Docker, tests, build, migration, database query, install or application write was performed at that audit point. Later source changes and checks are recorded in the continuation updates below.

Historical, not rerun: RegionalReportingTest 7/62; AssessmentReportsTest 2/5; full backend feature suite 59/373; AuthAccountWorkflowTest 13/96 against ems_test_database; successful Angular builds and a 2026-11-26 live login/status flow. Earlier progress also records different StudentRecordsTest checkpoints (3/24 and 3/14) and earlier missing local dependencies followed by later restoration. These are dated historical records, not current verification.

Latest user-reported verification: database identity checked as `ems_test_database`; the exam migration was reported applied; regional attendance/exam targeted suite 4/28 and full feature suite 80/676 passed; Angular production build succeeded. Not independently rerun by Codex. Still unverified: `ems_database`, six-role browser workflows, external email/SMS delivery, and production deployment. No frontend unit specs were found under frontend/src. Recheck the test DB identity before any future database-writing command.

## Prioritized roadmap

| Priority/task | Requirements | Work/dependencies | Acceptance / recommended tests |
|---|---|---|---|
| P0 AUD-001 | REG-008..011, HIST-001..005 | Verify isolated DB identity/ledger, then run transfer/history/regional suites; AssessmentResultCalculator and reporting tests. No migration without separate authorization. | End-date transfers, unique enrollment, source-school history/grading, missing/unpublished semantics, region boundary. |
| P0 SEC-001 | SYS-ROLE-001..007, ACC-003..009, PAR-001..004 | Route-by-role authorization tests across routes/policies/controllers. Resolve admin-peer and transfer initiation policy. | System Admin denied academic APIs; no cross-school/region/child access; account scope audit snapshots complete. |
| P1 DOC-001 | REC-DOC-001..004, REC-ID-001..002 | Official transcript/roster/verification and bulk ID only after format/authority decisions. | Protected storage, scoped downloads, audited documents/cards; focused tests. |
| P1 RPT-001 | REC-REP-001..003, DIR-ATT-001..003, DIR-REP-002..003, EDU-001..005 | School attendance summary/export and current enrollment snapshot now exist; broader student statistics, date-aligned attendance denominator, and regional analytics verification remain. | Real-data summaries reconcile to source; exports preserve school/region boundaries. |
| P1 RANK-001 | REC-RANK-001..003 | Define cohort/tie/missing-result policy, then service/API/UI/tests. | Deterministic class/section/overall rank with edge cases. |
| P1 EXAM-001 | TEA-TIM-003 | Define exam schedule data/approval, then API/UI/tests. | Assigned teachers and authorized students/parents view correct schedules. |
| P1 COMM-001 | TEA-COM-001..004, PAR-003..004, SYS-NOT-001..003 | Define teacher announcement/homeroom/SMS/email policies; add tests and delivery jobs as authorized. | Participant-only messaging and reliable notification states. |
| P1 REG-001 | REG-001..008, SUB-001..006 | Verify migrations and current regional tests on ems_test_database; migration application is separate approval. | Explicit mappings, exact exclusion reasons, weighted aggregates, boundary enrollment, audit, aggregate CSV. |
| P2 UX-001 | all UI tasks | Add Angular unit/API-contract tests and role walkthroughs. | Current production build and six/seven-role workflows with form/loading/error/empty states. |
| P2 INFRA-001 | SYS-INFRA-001..004 | Reconcile current Compose health/version/API/database identity without recreation. | Verified services and isolated database target, no secrets exposed. |
| P3 HARD-001 | cross-cutting | File validation, audit retention, notification retry, accessibility/performance | Security-hardening tests without access-control weakening. |

## Decisions requiring supervisor input

1. Is System Admin allowed to create additional System Admins? Current source gates peer creation behind `services.ems.allow_peer_system_admin_creation`, defaulting to false; the policy is still undecided.
2. Can a Record Officer at the source school initiate a transfer without membership in destination school? Current request endpoint requires destination membership.
3. Define rank “overall” cohort, ties, absent/missing results and publication rules.
4. Define official transcript/roster/verification formats, signatures, numbering and audit requirements.
5. Should teachers publish announcements? Define homeroom communication content.
6. Define SMS/email provider, consent, retries/failure behavior and events.
7. Define regional average denominator for missing/incomplete/unpublished results; do not infer missing as zero.
8. Confirm inclusive reporting-period end-date convention and handling when historical enrollment intervals are missing.
9. Read-only verify current ems_test_database migration ledger and subject compatibility before separately authorizing migrations.

## Latest continuation update — source work and open items (2026-11-28)

This update supersedes contradictory earlier statements in this audit's “Partially implemented”, “Not-started”, feature inventory and current-verification sections. Historical test results remain historical; no database-backed verification was run in this continuation.

### Done in source during the latest continuation

- Education Officer regional attendance summary: explicit reporting-period and region scope, approved sessions only, aggregate counts by status, and aggregate CSV support.
- Record Officer-only bulk printing of already-issued active, unexpired ID cards within the officer's active school. Printing does not issue or replace cards.
- Director and Record Officer school attendance summary: approved session/attendance-record counts by section and session type, constrained by school/class/section/year consistency; aggregate CSV contains no student names or identifiers. API uses the existing `AssessmentPolicy::viewReports` permission/school check. Angular attendance workspace includes date/school filters, loading, validation, error/empty, and download states.
- School current enrollment snapshot: distinct students with active enrollment in an active current academic year, scoped to the requested school and grouped by grade/class/section. This is clearly labeled as a current snapshot, separate from date-filtered attendance, and included in the aggregate CSV.
- Record Officer/Director roster export: active students/enrollments in one authorized school and its active current academic year, optionally narrowed to a validated section. It exports registration number, name, grade/class/section and year only; birth date and other unrelated student fields are excluded, and spreadsheet formula values are neutralized. Two focused tests were added for authorized export and cross-school denial; not run.

## Historical account and parent-link decision update — superseded by the later 2026-12-02 correction

This earlier update is retained as history. Its System Admin teacher-management direction was corrected later on 2026-12-02 and is not current policy.

- **System Admin (historical and superseded):** this earlier note said teacher accounts could be managed. The latest approved rule explicitly prohibits System Admin management of teacher accounts.
- **Record Officer:** may create, edit, and delete student, parent, and teacher accounts only within the single assigned school. School scope comes from the authenticated assignment, not a submitted school ID.
- **Separate workflows:** student registration collects student/enrollment data only and creates no parent account or parent-student link. Parent registration is a separate workflow.
- **Parent links:** parent registration selects one or more already registered, currently unlinked students in the Record Officer's school. One parent may have multiple linked students; one student may have at most one linked parent. The API must enforce this cardinality and reject a link if another request linked that student after the UI loaded its options.
- **Existing links:** adding eligible students to a parent preserves all existing parent-student links. Do not silently detach a student or replace the parent's other links.
- **Historical status:** the route was unresolved at this earlier checkpoint. See the latest 2026-12-02 implementation review for the scoped GET/POST compatibility routes and runtime verification limitation.
- The other rules in this historical update remain approved. Its implementation and verification statements are superseded by the latest assessment below.
- Focused backend tests were added for school-scoped counts, cross-school 404, teacher 403, and aggregate CSV privacy. Source-only and not run.
- Current frontend source builds with the installed Angular CLI invoked through Node v24.22.3. The standard output path encountered an EPERM when deleting a pre-existing dist license file; a clean temporary output path avoided it and the production bundle completed successfully.
- Current changed backend files pass `php -l` and Pint. No migration or environment/database change was made.

### Current requirements count

| Status | Count | Meaning |
|---|---:|---|
| A | 23 | Requirement-specific passing evidence; includes two latest user-reported passes, not independently rerun. |
| B | 0 | No newly reproduced defect. |
| C | 18 | Materially partial or awaiting a business decision. |
| D | 0 | No source-not-started requirement remains in this matrix. |
| E | 113 | Source implementation exists, but current adequate verification is missing. |
| Total | 154 | Equal-weight estimate (A + half C): 20.8%; not a completion or readiness score. |

### Still left

- **Needs a policy decision:** official rank cohort/tie/missing-result rules; certified transcript/verification formats and signing/numbering, plus whether rosters need an official certified format beyond the implemented school CSV; teacher announcement and homeroom authority; SMS/email provider, consent and retry behavior; whether source-school officers can request transfers without destination membership; common denominator treatment for missing/unpublished regional marks.
- **Still materially partial:** full student/enrollment statistics and exports; attendance rate/eligible enrollment denominators and complete annual/period school statistics; official academic ranking; certified records; longitudinal parent progress; homeroom communication; complete notification coverage and external SMS; regional academic denominator/comparability questions.
- **Still needs verification:** production `ems_database` remains outside the confirmed test target; regional-subject compatibility outside the already-migrated test schema; six-role browser walkthroughs; external notification delivery; and production release checks. The latest `ems_test_database` tests/build and exam migration were run by the user, not Codex.
- **Tests:** current new school-attendance and regional-attendance/student-record regression tests have been linted/formatted but not executed. Historical suite results are preserved but do not establish a pass for latest source.

### Demonstration path (source-level only)

- Teacher: assigned-section attendance/assessment entry, assignments, schedules and permitted communication.
- Record Officer: student registration/enrollment, school attendance reports/export, active-card printing, student records, timetables and school results reports.
- Director: approve attendance/results/transfers/timetables, school attendance report/export and school academic reports.
- Student: own published results/transcript, attendance, schedules, assignments, messages, documents and ID.
- Parent: linked-child results, attendance, schedules, assignments, records and permitted communication.
- Education Officer: configured region reports, period mapping and aggregate academic/attendance summaries with scoped drilldown.
- System Admin: account and access management only; academic data remains denied.

This list is a demonstration plan, not evidence that these flows passed. The EMS is **not finished or release-ready** until the open decisions are settled and database-backed/full-suite and role-level runtime verification pass.

## Matrix-derived count

| Status | Count |
|---|---:|
| A — historical or user-reported requirement-specific pass evidence | 23 |
| B — confirmed broken | 0 |
| C — partial | 18 |
| D — not started | 0 |
| E — implemented, current verification missing | 113 |
| Total atomic requirements | 154 |

Equal-weight evidence estimate: (23 + 0.5*18) / 154 = **20.8%**. Row complexity varies; this is not a readiness or quality score. The latest full-suite results are user-reported and do not establish production behavior or resolve policy gaps.

## Evidence limits

The matrix covers each original feature and development task plus approved account, regional, subject mapping, transfer, historical-results, security and infrastructure rules. Source inspection does not prove runtime behavior. No current database, service health, migration ledger, current log, full test/build, browser workflow, or worktree status was established. No code changes were made; only this report and the progress log were authorized.

## Current continuation update (2026-11-28)

- The exact Antigravity completion report was not found in project documents or the project file-name search. The Phase 1 completion claim is recorded in `EMS_MASTER_PROGRESS.md`; this is not independent runtime proof.
- The later Phase 1 progress section records that `ems_test_database` was verified, the regional-subject migration applied, and 66 tests / 585 assertions passed in that earlier run. These are historical results. No fresh identity or ledger query was made in this continuation.
- Exam scheduling is now present in source: migration (creates only `exam_schedules`), model/resource/controller/routes, Angular workspace/navigation, and focused feature tests. Validation checks same-school/year/class/section/subject/term references and the exact teacher assignment. The migration and tests were not run here.
- Ranking source and UI are present, but official ranking policy is unresolved. The whole-school warning mismatch (`school` versus `overall`) is fixed; API metadata says provisional, UI labels output a preview, and a regression assertion covers the metadata. Cohort, cross-grade, tie, absence, incomplete-result, missing-result and publication rules remain undecided. Do not use the preview for official decisions.
- Static verification: PHP syntax passed for 195 files before the last small PHP edit; `php -l` passed on both final changed PHP files. Pint `--test` passed on changed backend PHP files. Composer validation and platform requirements passed. TypeScript `tsc --noEmit` and Angular `ngc --noEmit` passed both before and after the latest ranking warning template edit.
- Production `npm run build` stopped before compile because Node v24.14.1 is below Angular's accepted minimum (v22.22.3, v24.15.0, or v26.0.0). No package/runtime install was performed.
- No feature tests ran. The persistent Docker named-pipe permission issue prevents use of the existing container and the DB identity was not independently established as `ems_test_database`; no migration, DB query/write, seed, volume, or environment change was made.
- Updated matrix counts: A=21, B=0, C=23, D=2, E=107 (153 total). Exam timetable is implemented but runtime-unverified; rankings remain partial because policy is not approved.
- Remaining gaps noted in the source audit: official transcript/roster/verification documents, bulk ID printing, Education Officer attendance analytics, complete school attendance/enrollment statistics/exports, notification/SMS provider behavior, and full database-backed/browser verification.

## Current continuation source and verification update (2026-11-28)

- The later `Five-Phase Execution — Phase 1` section in `EMS_MASTER_PROGRESS.md` records that `ems_test_database` was verified and the regional-subject migration and Phase 1 tests were applied/passed in that earlier run. Those are historical records. In this continuation, Docker named-pipe access failed in the prior check; it was not retried. A fresh DB identity or migration-ledger check was not made.
- The exact Antigravity completion report was not found in the project documentation or file-name search. Its Phase 1 completion claim is therefore not independently attributable beyond project progress history.
- Exam scheduling now has a source migration (creates only `exam_schedules`), model, resource, controller, routes, Angular workspace/navigation, and focused tests. Source checks enforce school/year/class/section/subject/term consistency and the teacher's matching section-subject assignment. The migration is not applied or ledger-verified here; workflow tests are unrun.
- Ranking now has an API/service/workspace and focused tests. Source review found and fixed the whole-school warning mismatch (`school` scope versus an `overall` comparison). The API marks results provisional; the UI calls it a preview and displays unresolved cohort/tie/absence/incomplete-result/publication rules. It is not an approved official ranking workflow. Focused ranking tests are unrun.
- Current static checks: PHP syntax passed for 195 files before the last small ranking metadata/test edit; Pint `--test` passed for all changed backend PHP files, including the final ranking service and test; Composer validation and platform requirements passed; TypeScript `tsc --noEmit` and Angular compiler `ngc --noEmit` passed before the last template warning edit. These checks do not execute database workflows.
- The production Angular build was attempted and stopped before compilation because local Node is v24.14.1 while Angular CLI requires >=22.22.3, >=24.15.0 or >=26.0. No dependency install/version change was made.
- No backend feature tests were run in this continuation. The persistent Docker Desktop named-pipe denial prevents using the existing container, and the database identity could not be established from the local environment. No database, migration, volume, environment file, or key was changed.
- Matrix status counts are updated here for current source findings: A=21, B=0, C=23, D=1, E=109 (154 total). Ranking remains C because institutional policy is outstanding; exam schedule, bulk printing and regional attendance aggregation are E because implementation exists but runtime verification is missing. This evidence score is not a completion or readiness claim.
- Remaining essential gaps documented by the preceding source audit include official transcript/roster/verification issuance, bulk ID printing, Education Officer attendance analytics, complete school attendance/enrollment statistics and exports, unresolved ranking and communications policies, external SMS delivery, and current database-backed/browser end-to-end verification.

## Verification addendum — reported regression fixes (2026-11-28)

- Regional attendance aggregation's grouping column is now qualified as `sessions.school_id`; PHP syntax and Pint passed after this source edit. The existing endpoint test is the regression test, but it has not yet been rerun after the fix.
- The exam schedule test fixture now creates a distinct next-year record for its mismatch scenario instead of duplicating the school's current-year name; PHP syntax and Pint passed. Exam workflow runtime verification remains blocked because the user-reported `ems_test_database` migration ledger shows `2026_11_28_000000_create_exam_schedules_table` Pending and the test database lacks `exam_schedules`.
- User-provided pre-fix evidence: the targeted test command had 15 passes and 1 failure; the full suite had 77 passes and 3 failures (regional aggregate SQL ambiguity, pending exam table, duplicate academic-year fixture). The Angular production build succeeded. These are not post-fix verification results.
- No migrations or database writes were performed. The migration's test-database application remains a separate required action after review and another exact database identity check.

## Latest verification addendum — user-run test database results (2026-11-28)

This section supersedes earlier statements in this document that the exam schedule migration remained pending or that the latest focused/full tests had not been run. Results below were supplied by the user; they were not independently rerun by this Codex session.

- The user-run identity query returned exactly `ems_test_database`.
- Before migration, `migrate:status` showed `2026_11_28_000000_create_exam_schedules_table` Pending and the preceding regional reporting and regional subject migrations Ran. The user then applied the exam schedule migration to `ems_test_database`; Artisan reported `DONE`. Only that test database was named in the commands. The main `ems_database` was not reported modified.
- `RegionalAttendanceReportTest.php` plus `ExamScheduleWorkflowTest.php`: **4 passed, 28 assertions** after applying the exam schedule migration and after the regional query and fixture fixes.
- Full backend feature suite: **80 passed, 676 assertions** against `ems_test_database`.
- Angular production build: the last user-reported build succeeded before the latest backend-only changes. No frontend source changed after that build.
- In the matrix, `TEA-TIM-003` (view exam schedule) and `EDU-005` (regional attendance analytics) now have user-reported requirement-specific pass evidence from the focused suite. Other requirements remain at their existing evidence status; a full-suite pass does not by itself validate undocumented policy choices or a production database.
- Remaining policy decisions are unchanged: official ranking semantics; official transcript/verification/signing/numbering; teacher announcements and homeroom scope; SMS/email provider and consent/retry behavior; source-school transfer initiation; regional missing/incomplete-result denominator; System Admin peer creation; inclusive period-end and handling for missing historical enrollment intervals.
- This does not verify the production `ems_database`, six-role browser walkthroughs, frontend unit tests, external notification delivery, or production deployment readiness. No production database/configuration/key change was performed in this Codex session.

## Continuation — selected-student bulk ID issuance (2026-11-28)

The prior audit marked bulk ID issuance as not started because its replacement and expiration behavior was not defined. Inspection confirmed the existing single-student issuance workflow already establishes those rules: the issue date must not be in the future, expiry is optional but must follow issue date, and issuing a replacement revokes the prior active card while retaining its row with issuer and issue/expiry details. This continuation reuses those exact rules and introduces no new expiration or replacement policy.

### Implemented in source

- Added `POST /api/schools/{school}/id-cards/bulk`. A Record Officer needs the existing `students.id_cards.manage` permission and active membership in the route's school. The request must explicitly select 1–100 student IDs. Every selected student must belong to that school; mixed or foreign-school batches return 404 before any card is issued. The batch is transactional and locks selected student rows in a stable order.
- Each selected student receives a normal `student_id_cards` row with a unique generated card number and the acting issuer. Any previous active card is revoked as in the individual issuance route. No migration or table change is needed.
- The student records screen now lets Record Officers select from the current school search results, set the same issue/optional expiry dates, confirm replacement behavior, and see loading, validation, success, and error feedback. The selection is bounded to the first 100 visible search results; the API independently validates all IDs and school scope.
- Added focused feature tests for authorized multi-student issuance and replacement, mixed cross-school rollback, Director denial, and invalid expiry with no writes.

### Files changed

- Backend: `Backend/app/Http/Controllers/Api/Students/StudentRecordsController.php`, `Backend/app/Policies/StudentPolicy.php`, `Backend/routes/api.php`, `Backend/tests/Feature/Students/StudentRecordsTest.php`.
- Frontend: `frontend/src/app/features/students/student-records-api.service.ts`, `frontend/src/app/features/students/student-records.component.ts`, `frontend/src/app/features/students/student-operations.component.scss`.
- Documentation: this audit and `EMS_MASTER_PROGRESS.md`.

### Verification

- PHP syntax checks for all four changed PHP files: **PASS**.
- Pint formatting for the same PHP files: **PASS**.
- Angular 22.3 production build with Node v24.22.3: **PASS**, final application bundle generation complete (2026-11-28 11:41 UTC); output was directed to a fresh temporary directory so the project's existing build output was preserved.
- `php artisan route:list --path=id-cards/bulk --except-vendor`: **PASS**; GET listing and POST issuance routes both resolve.
- Backend feature tests for `StudentRecordsTest.php`: **NOT RUN** after this change because this session did not use Docker. The earlier 80/676 full-suite result predates bulk issuance and does not verify these new tests.
- No database, migration, environment file, encryption key, or Docker volume was changed in this continuation.

### Remaining requirements

Bulk issuance is implemented in source but remains pending the focused/full backend test run. Official rankings, official transcript/verification/signing formats, teacher announcement/homeroom authority, external notification provider and consent/retry behavior, source-school transfer initiation, regional missing-result denominator, System Admin peer creation, inclusive period-end conventions, broader school statistics, and six-role browser walkthroughs remain unresolved or unverified. The test database/full suite and prior build do not verify production behavior.
## Decision register reference

See [EMS_REQUIREMENTS_DECISIONS.md](D:/EMS/EMS_REQUIREMENTS_DECISIONS.md) for detailed decision statements and affected requirements. Proposed defaults in that file are advisory and do not authorize implementation. The separate register also lists settled decisions and operational verification work.

## Owner response and implementation audit (2026-11-29)

The owner supplied decisions for D1–D11. This section supplements rather than replaces the historical audit and matrix above. The decision register is the detailed authority record.

### Approved direction and current source status

- **D1 accounts:** the interactive `SystemAdminBootstrapSeeder` accepts a private, confirmed operator-entered temporary password, requires first-login change, and writes an audit event. Account API tests cover staff creation, access changes, audit, self-change denial, and blocked peer System Admin grant. The seeder refuses a new admin while any System Admin role assignment exists. Recovery where that assignment remains but its owner is inaccessible is not an in-app feature and needs a documented operator incident process; no owner role or reusable password exists.
- **D2 promotion:** source inspection confirms Record Officer-only same-school promotion, date/year/class/section validation, preserved source enrollment, approved mobility history, and actor audit fields. Existing feature tests remain the runtime evidence; they were not rerun in this continuation.
- **D3 transfers:** current destination active-membership check and Director review remain in place. Requesting does not change student school; approval records source/destination enrollment and changes current school. No source-only bypass or destination-acceptance workflow was added.
- **D4 ranking:** source now checks a complete mark set across assessments whose batch is submitted, approved, or published, uses only published marks as score inputs, and omits numeric rank/tie claims. The list remains provisional and staff-only. Formal cohort, weighting, absence, corrections, and publication policy are still open.
- **D5 records:** transcript is labeled `unofficial_student_transcript`; documents use protected endpoints. No certification or signature/serial/QR claims were added.
- **D6 communication:** source role gate remains Director/Record Officer for announcement publication; a regression test verifies that a Teacher remains denied even if assigned the announcement permission. Direct messages retain assignment/participant checks. No additional homeroom data was added.
- **D7 delivery:** existing in-app notification behavior remains. No SMS/provider was configured, and no external delivery claim was made.
- **D8 regional results:** reports use explicit period and subject mappings, published results, distinct student aggregation, and aggregate-only CSV. Response/UI now states the represented-student denominator, reports represented school counts, and separates period-end enrollment from the result average. No overall completeness rate or all-enrolled claim is made; formal coverage denominator/threshold remains open.
- **D9 boundaries:** period-end enrollment now excludes and flags transfers effective exactly at period end or with unresolved effective dates, including boundary transfers where academic-year windows do not include the date. School ownership is not guessed. Historical results continue to use their recorded source enrollment/assessment school, academic year, and term. Exact-boundary policy is still required to attribute a student to a single school. Archived periods are immutable; their term mappings are locked, and subject/catalog mappings are locked for schools with archived regional reports so the archived report's unmapped-subject list also remains stable. This school-level lock is intentionally broad. There is no immutable data snapshot/recalculation workflow; old mapping changes made before the guard may require audit-log review.
- **D10 attendance:** regional attendance aggregation remains based on approved sessions and counts, explicitly disclaims attendance rates, and keeps enrollment separate. No attendance denominator was added.
- **D11 parents:** parent result access uses linked-parent relationships and published batches. A new focused test covers linked versus unrelated parents and unpublished-result exclusion; this test has not yet been run.

### Files changed in this continuation

- Backend: `Backend/app/Services/Assessments/StudentRankingService.php`; `Backend/app/Http/Controllers/Api/RegionalReportingController.php`; `Backend/app/Http/Controllers/Api/RegionalSubjectController.php`; `Backend/tests/Feature/Assessments/StudentRankingTest.php`; `Backend/tests/Feature/Assessments/AssessmentResultsWorkflowTest.php`; `Backend/tests/Feature/RegionalReportingTest.php`; `Backend/tests/Feature/Communication/CommunicationWorkflowTest.php`.
- Frontend: `frontend/src/app/features/assessments/ranking-workspace.component.ts`; `frontend/src/app/features/assessments/ranking-api.service.ts`; `frontend/src/app/features/reports/regional-reporting.component.ts`; `frontend/src/app/features/reports/regional-reporting.service.ts`.
- Documentation: `EMS_REQUIREMENTS_DECISIONS.md`, `EMS_MASTER_PROGRESS.md`, and this file.
- No migration or database schema/table effect was introduced.

### Current verification and remaining actions

- PHP syntax: **PASS** for all seven changed backend source/test files.
- Pint: **PASS** for those same seven files.
- Angular build: default output location completed bundling but failed on Windows `EPERM` while unlinking the existing `frontend/dist/ems/3rdpartylicenses.txt`. Build to the new path `C:\Users\dawit\Documents\Codex\ems-build-verify` completed with exit code 0. This validates the changed Angular sources without replacing project `dist` artifacts.
- Database-backed tests: **NOT RUN**. The configured PostgreSQL host `postgres` cannot resolve outside the Docker network; the read-only local connection check could not return a database identity. No test was run without verifying `ems_test_database`; Docker was not retried. The user-reported historical full suite (80 / 676) predates this source work.
- Next required verification: obtain an execution path where the database identity command returns exactly `ems_test_database`; run targeted student ranking, assessment workflow/parent result, regional reporting, communication, and Student Records tests, then the full feature suite. Do not run migrations or tests against `ems_database`.

## Frontend presentation update — 2026-11-29

### Completed in this pass

- Added a responsive public landing page at `/home` describing EMS workflows and user roles, with prominent sign-in links. Root `/` now redirects to `/home`; the authenticated `/workspace` route and login flow remain in place. The login screen includes a return link to the landing page.
- Replaced the workspace's long list of action buttons with grouped, role-filtered navigation. Menu visibility follows the existing route roles for Teacher, Record Officer, Director, Student, Parent, Education Officer, and System Admin. System Admin sees account/access administration and profile only.
- Moved that navigation into the root app shell, where it stays present across workspace route changes. The active route receives a visible tinted highlight and edge marker. On narrow viewports, the menu stays sticky in a horizontally scrollable navigation strip rather than disappearing.
- Restyled the overview dashboard, cards, global background/focus styles, shared operational forms/tables/buttons, and sign-in screen. Existing API calls, feature forms, and backend authorization were not changed.
- Adjusted Angular `anyComponentStyle` thresholds to 12 KB warning / 16 KB error to accommodate the responsive landing and workspace styles. No TypeScript or Angular strictness option was relaxed.

### Changed files

`frontend/src/app/app.routes.ts`; new `frontend/src/app/features/home/landing-page.component.ts` and `.scss`; `frontend/src/app/features/workspace/workspace-page.component.ts` and `.scss`; `frontend/src/app/features/auth/login-page.component.ts` and `.scss`; `frontend/src/app/features/students/student-operations.component.scss`; `frontend/src/styles.scss`; `frontend/angular.json`.

No backend, migration, database, credential, or environment changes were made.

### Actual verification

- Local Angular production build from `D:\EMS\frontend`: `npm run build -- --output-path .angular/ui-redesign-build` — **PASS**, application bundle generation complete, exit code 0. The first attempt exposed an incorrect `NumberPipe` import; it was corrected to `DecimalPipe`. The original per-component style budget was also below the responsive page style size; after adjusting the budget, the final build completed without errors or budget warnings.
- Follow-up to keep navigation persistent: menu now lives in the root app shell, highlights the active route, stays sticky on narrow screens, and is hidden on public auth pages and required first-login password setup. Final build against this exact source: `npm run build -- --output-path 'C:\Users\dawit\Documents\Codex\ems-ui-redesign-final-v2-20261129'` from `D:\EMS\frontend` — **PASS**, exit code 0. Two outputs under `frontend\.angular` compiled but encountered Windows `EPERM` during final directory operations; the successful alternate output avoided touching `frontend\dist`.
- Backend tests were not run for this UI-only change.
- No browser walkthrough or screen-reader test was run. Manual visual checks across viewport sizes and all seven account roles remain outstanding. Existing backend route guards remain the authorization boundary; this frontend navigation update is not a security control.

### Remaining work

- Rerun the previously failing focused and full backend suites after the documented test-only fixes; post-fix results remain unknown.
- Manually verify the landing/sign-in flow, navigation on narrow and desktop widths, and role-specific links with authorized test accounts. Test direct unauthorized URLs against backend guards as well.
- Business-policy, production database, delivery-provider, and role walkthrough items already recorded above remain outstanding. This visual refresh does not close them or declare EMS complete.

## Account audit display correction — 2026-11-29

- Replaced raw JSON on the System Admin account page with readable summaries for account creation, role changes, scope changes, and activation/deactivation. The affected user's name is shown where available, alongside the actor and timestamp; role labels and school/region names are resolved from account options.
- Changed “Change details” to “View recorded changes,” added a read-only notice, and styled audit events as review history rather than editable records.
- Confirmed from `Backend/routes/api.php` that the audit endpoint is `GET /admin/accounts/audit`. Account administration routes include account create and access/status updates, but no audit update/delete endpoint. No backend or database changes were needed for the visible behavior.
- Changed files: `frontend/src/app/features/admin/account-management.component.ts`; `frontend/src/app/features/students/student-operations.component.scss`.
- Production build after the final change: `npm run build -- --output-path 'C:\Users\dawit\Documents\Codex\ems-admin-audit-final-v2-20261129'` from `D:\EMS` — **PASS**, exit code 0. Backend tests were not run because the change is presentation-only.
- The user's message ended with “another thing” but did not include the second issue; it remains unspecified.

## Internship project report — 2026-11-30

- Added `EMS_INTERNSHIP_REPORT.md`, a system-level report for an intern or new project reader. It covers EMS objectives and scope, all seven users, role-to-role relationships, conceptual relational data structure, architecture and declared tools/versions, the exact stateful Sanctum cookie/CSRF authentication flow, authorization boundaries, security principles, demonstration steps, glossary, and known incomplete items.
- The report differentiates documented/current source facts, declared versions, historical test results, and work not verified in production. The latest audit checkpoint is represented as 86 passes / 3 failures before test-only fixes were rerun; the project is not described as fully verified.
- Read-only source review for report preparation; no application behavior, database, migration, environment, or key was changed. No tests/build were run for this documentation-only change.

## Staff-facing role guide — 2026-11-29

- Added `EMS_ROLE_GUIDE.md` with simple explanations of all seven EMS roles: who each person is, why the role exists, tasks available in EMS, access boundaries, a role-to-role workflow example, and a plain-English glossary.
- The guide is based on the current access-control seeder, frontend route role lists, approved business decisions, and the current audit/progress notes. It distinguishes intended access from production verification and documents provisional/unofficial areas without presenting them as completed official workflows.
- Documentation-only update; no code, database, migration, or environment change. No build or tests were run for the Markdown guide.

## Account creation and Record Officer scope update — 2026-12-01

### Implemented in source

- Record Officer API access now requires exactly one active school membership. Middleware derives the assigned school from that membership, rejects a supplied different `school_id` with 404, and forces that assigned ID into school-scoped requests. Student registration derives the school on the server and prohibits request-provided school, role, or scope fields.
- Record Officer student lists reject a `school_id` filter and are explicitly queried only for the assigned school. School-specific routes check the bound school against that assignment.
- **Historical and superseded:** an earlier 2026-12-02 note allowed System Admin teacher management. The user's later same-day correction explicitly prohibits it. Current rule: System Admin manages authorized non-teacher staff only; Record Officers manage teachers within their own assigned school.
- Student registration and parent registration are separate. Student registration creates no parent account or parent link. During parent registration, the Record Officer selects one or more existing, unlinked students within the assigned school. One parent may link to multiple students; a student may link to at most one parent. The backend must enforce this cardinality, including concurrent requests.
- Initial-password delivery by email, first-login password change, and the rule that creators cannot see generated passwords remain requirements. Current live email delivery is not verified by this documentation update.
- Account creation audit events and first-login password change requirements remain. No migration or environment/key change was made. The updated `EmsAccessControlSeeder` adds and grants `teachers.create`; it has not been run against a database in this pass.

### Remaining boundary exception

- The existing transfer workflow still exposes a limited destination-school directory and destination academic structure to Record Officers through transfer-specific endpoints. It is used to submit a transfer request for Director review and does not expose destination students or teacher rosters. This is an exception to a literal reading of “cannot see or access any other school.” If the requirement intends no destination-school metadata access at all, transfer destination entry and approval need a separate approved design.

### Changed files and verification

- Backend changed: account, auth, student, teacher, mobility, and academic-structure controllers; `Backend/app/Http/Middleware/EnforceRoleDataScope.php`; initial-password service, Mailable, and email view; `Backend/bootstrap/app.php`; `Backend/routes/api.php`; `Backend/database/seeders/EmsAccessControlSeeder.php`.
- Tests changed: `Backend/tests/Feature/Auth/AuthAccountWorkflowTest.php`; `Backend/tests/Feature/Students/StudentOperationsTest.php`; `Backend/tests/Feature/Students/StudentMobilityTest.php`.
- Frontend changed: account-management service/component; student API service and student operations/mobility/records screens; attendance, assessment, ranking, communication, timetable, and exam-schedule screens. Record Officers see their assigned school label instead of a general school selector; password display/copy was removed.
- PHP syntax checks (`php -l`) for 15 changed PHP files: **PASS**. Angular production build from `D:\EMS\frontend`, `npm run build -- --output-path 'C:\Users\dawit\Documents\Codex\ems-account-scope-build'`: **PASS**, application bundle generation complete.
- Backend feature tests were **not run** because this local execution environment could not independently confirm `ems_test_database`; Docker was not retried. Direct Pint formatting was blocked because the sandbox would not let Pint write the project files. Pint was run against temporary copies of all 15 changed PHP files, and the final comparison reported no remaining formatting differences. No backend tests are claimed as passing.
- No migration/schema/table effect. Before live use, apply the updated permission seeder only after deliberately confirming the intended database, configure a real email transport, and run focused plus full feature tests against `ems_test_database`.

## Follow-up: single-school labels and missing tables — 2026-12-01

- School pickers now render a static school label when the current account has only one active school, including the relevant Record Officer student, attendance, assessment, ranking, communication, timetable, exam-schedule, and student-record views. The transfer destination remains a distinct transfer-workflow choice.
- The dashboard now displays the Record Officer's assigned school name. This comes from the active school membership in the authenticated user payload.
- The reported PostgreSQL errors identify missing tables in `ems_database`. Existing additive migrations are `Backend/database/migrations/2026_11_25_000001_create_student_mobility_requests_table.php` (`student_mobility_requests`) and `Backend/database/migrations/2026_11_25_000005_create_student_records_tables.php` (`student_documents`, `student_id_cards`). No migration status check or migration was run; database changes remain outstanding. Do not reset data. First check migration status/database identity, then apply only whichever of these migrations is pending.
- Angular production build from `D:\EMS\frontend`, `npm run build -- --output-path 'C:\Users\dawit\Documents\Codex\ems-recordofficer-labels-build-final'`: **PASS**, application bundle generation complete, exit code 0 after the final template and initialization changes. No backend tests or migrations were run. The migrations must be applied to `ems_database` for the shown UI queries to succeed; source code cannot create database tables without applying the existing migrations.

### User-reported resolution — 2026-12-01

- User reports PostgreSQL role `ems` was updated to match the credential supplied by Compose. No environment files, volumes, or database data were changed.
- User-run verification reports the Laravel connection is `ems_database` as user `ems`; migration `2026_11_25_000001_create_student_mobility_requests_table` ran in batch 7 and `2026_11_25_000005_create_student_records_tables` ran in batch 8. Read-only schema inspection reports all three expected tables exist: `student_mobility_requests`, `student_documents`, and `student_id_cards`.
- User reports two unrelated regional reporting migrations remain Pending. This record does not assume their exact names because they were not supplied, and does not recommend applying them without reviewing their scope and compatibility.
- Not independently verified in this Codex session: Docker engine access still returns permission denied for the Windows Desktop named pipe, so no database command or backend test was run here.

## Pending regional migrations — static review — 2026-12-01

- Source identifies the two migrations reported Pending as `2026_11_27_000000_create_regional_reporting_tables.php` and `2026_11_27_010000_create_regional_subject_catalog_tables.php`. Apply in filename order: the second relies on the schools `(id, region_id)` unique key created by the first.
- Migration one adds unique `(id, school_id)` on `academic_years`, `(id, academic_year_id)` on `terms`, `(id, region_id)` on `schools`; creates `regional_reporting_periods`, `school_term_reporting_periods`, and `regional_reporting_audit_events`.
- Migration two adds unique `(id, school_id)` on `subjects`; creates `regional_subjects` and `school_subject_regional_subjects`; includes the `(regional_subject_id, region_id)` index. Existing subjects remain unchanged and unmapped until explicit mappings are entered.
- The added composite unique keys begin with primary-key `id`, so duplicate pairs are not expected from existing rows under the declared source schema. This cannot validate the actual `ems_database` schema or migration ledger.
- Rollback drops all five new regional tables and thus removes any reporting periods, mappings, subject catalog entries, and audit entries stored there; it also removes the four new composite unique keys from existing tables. No rollback or migration was performed.
- User reports both regional migrations Pending on the application database. Docker is still unavailable in this Codex session (`npipe` permission denied), so these findings are static and the live status remains user-reported.

## User-reported regional migration application — 2026-12-01

- User reports that both `2026_11_27_000000_create_regional_reporting_tables.php` and `2026_11_27_010000_create_regional_subject_catalog_tables.php` were run against `ems_database` and each Artisan command returned `DONE`.
- This supersedes the earlier user-reported Pending status. The migrations were run on the application database, not the isolated test database.
- Not independently verified by this Codex session: Docker named-pipe access is still denied. No post-migration tests or independent schema check were run here; the prior detailed schema effect and rollback consequences remain as documented above.

## User-reported regional and full-suite verification — 2026-12-01

- User-run against `ems_test_database`: `RegionalReportingTest.php` and `AssessmentReportsTest.php` — **14 passed, 204 assertions**, 7.84 seconds.
- User-run against `ems_test_database`: full backend feature suite — **94 passed, 789 assertions**, 32.75 seconds.
- Both commands explicitly set `DB_CONNECTION=pgsql`, `DB_DATABASE=ems_test_database`, and `DB_URL=` inside the existing backend container. These results verify the test database only, not the user-reported migration application to `ems_database`.
- Results are user-reported and were not independently rerun in this Codex session. No frontend files changed after the last recorded Angular production build pass.

## Login 500 investigation — 2026-12-01

- Current source/runtime check: read-only `GET http://localhost:8000/api/status` returned HTTP 500 with PostgreSQL password-authentication failure for `ems` on `ems_database`. This confirms the login failure originates from backend database access, not login form validation.
- User previously reported fresh Artisan migration commands succeeded after updating the PostgreSQL role. The discrepancy suggests the existing long-running backend HTTP process retained stale connection/config state. A restart of only the backend service is the safe first remediation; no container recreation, environment edit, volume operation, or database mutation is needed for that step.
- Not executed here: backend restart, login retry, or verification after restart. Docker named-pipe access remains denied in this session. The unrelated Codex UI message `Can't add file system: <illegal path>` was not identified as an EMS API error.

### Restart attempt and next step

- User reports `docker compose restart backend` completed, but the subsequent `/api/status` request remained HTTP 500 with the same PostgreSQL password-authentication error.
- A Compose restart does not refresh a container's environment from the current Compose file/root `.env`. A stale `DB_PASSWORD` in the existing backend container is the leading hypothesis; a secret-safe comparison is still needed to confirm it.
- If the running backend's `DB_PASSWORD` differs from the currently resolved Compose value, recreate only backend using `docker compose up -d --no-deps --force-recreate backend`. This preserves PostgreSQL and its volume; no such command was run by this session.

## Latest account and parent-link implementation review — 2026-12-02

- Current implementation changes are described in `EMS_MASTER_PROGRESS.md`, including the staff-only System Admin boundary, Record Officer school derivation, separate parent registration, multi-child registration, and one-parent-per-student rule.
- The route search found no current frontend source caller for `/api/schools/{id}/parents`; the prior Angular parent-registration request was `/api/students/{student}/parents`. The new parent registration uses `/api/students/parents`; authorized GET and POST compatibility aliases now also exist at `/api/schools/{school}/parents`, with middleware and controller checks that reject any school other than the Record Officer's assigned school.
- `parent_student` migration adds only a unique index on `student_id`, after a duplicate preflight. Existing duplicate links are a deployment blocker requiring review; no data is automatically removed or changed by the migration.
- PHP syntax checks passed for the changed backend PHP files; Pint and `git diff --check` passed. Local read-only Laravel route listing confirmed the student-parent registration routes. Angular workflow tests passed (**7 tests**) and the production build completed. Docker named-pipe access was denied, so backend feature tests, test database identity, duplicate preflight against live data, and migration status were not verified.


# EMS Requirements-to-Implementation Audit and Project Status Assessment

Audit date: 2026-11-28 (Africa/Addis_Ababa). Read-only source and documentation review.

 
## Executive status

This is a substantial but incomplete EMS source tree, not a currently verified release. Read-only inspection found connected Laravel API and Angular work for authentication/accounts, student operations, attendance, assessment/results, mobility, timetables, assignments, communication, student records, dashboards, and explicit regional reporting/subject mapping. Current runtime, database state, tests, builds and browser workflows were not verified in this audit.

Architecture found in source/docs: Angular 22.3 frontend at D:\EMS\frontend; Laravel 13 API at D:\EMS\Backend; PHP 8.5/PostgreSQL 18 are the declared target; Sanctum stateful middleware is enabled; Compose defines postgres/backend/frontend. Runtime versions and service health were not rechecked. PHPUnit defaults to SQLite :memory:; historical tests reportedly used explicit PostgreSQL settings for ems_test_database. Actual DB identity/ledger is unknown.

### Status method
A = implementation has historical requirement-specific passing evidence, not current-session verification. B = confirmed broken. C = materially partial. D = no meaningful implementation found. E = implementation exists but current or sufficient verification is absent. No defect was reproduced, so B=0. E is not a pass. Completeness estimate is equal-weight (A + 0.5*C) / total; it is an evidence estimate, not readiness.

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
| TEA-TIM-003 | View exam schedule | D | No exam timetable entity, API, screen or test found. |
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
| REC-RANK-001 | Generate class rank | D | No ranking code/route/UI/test found. |
| REC-RANK-002 | Generate section rank | D | No ranking code/route/UI/test found. |
| REC-RANK-003 | Generate overall rank | D | No implementation; “overall” cohort/tie/missing-mark rules need definition. |
| REC-REP-001 | Student statistical reports | C | Student list/dashboard data exist; comprehensive school report/export not established. |
| REC-REP-002 | Enrollment reports | C | Regional period summary exists; school-level enrollment report/export not established. |
| REC-REP-003 | Academic performance reports | A | AssessmentReportsController/class CSV; tests historically 2 passed/5 assertions. |
| REC-DOC-001 | Transcript generation | C | Transcript screen/API is explicitly unofficial and print-oriented; official output absent. |
| REC-DOC-002 | Student roster generation | C | Student list exists; no print/export roster workflow found. |
| REC-DOC-003 | Official document printing | C | Unofficial browser print exists; no official PDF/signature/verification flow found. |
| REC-DOC-004 | Verification document management | E | StudentRecordsController protected upload/review/download; historical test counts conflict (3/24 and 3/14); not rerun. |
| REC-ID-001 | Issue/replace student ID | E | StudentRecordsController individual issue/revocation; current workflow not run. |
| REC-ID-002 | Bulk ID printing | D | No bulk endpoint, screen or job found. |
| REC-TIM-001 | Create timetable | E | TimetableController store + permission/school scope; test exists. |
| REC-TIM-002 | Update timetable | E | Draft/rejected-only update; current lifecycle unverified. |
| REC-TIM-003 | Assign teachers/classes | E | assertReferencesMatch validates school/year/section/subject/teacher; test exists, no current adversarial run. |
| REC-DEV-001 | Registration page | E | Student operations component/API; historical tests only. |
| REC-DEV-002 | Rank module | D | No meaningful implementation found. |
| REC-DEV-003 | Report module | C | Academic/regional reports exist; enrollment/statistical/attendance coverage missing. |
| REC-DEV-004 | Transcript page | C | Unofficial print view exists; official workflow missing. |
| REC-DEV-005 | ID module | E | Individual card issuance exists; bulk printing absent. |
| REC-DEV-006 | Timetable management page | E | Screen/API/test exist; not currently verified. |
| DIR-ATT-001 | View teacher attendance | E | TeacherAttendanceController/policy; tests exist, Director scope not currently run. |
| DIR-ATT-002 | Monitor attendance summary | C | Record views exist; dedicated attendance summary not evidenced. |
| DIR-ATT-003 | Generate attendance reports | C | No dedicated attendance report/export identified. |
| DIR-TIM-001 | View school timetable | E | Timetable visibleTo scopes active school; tests exist. |
| DIR-TIM-002 | Approve/reject timetable update | E | Review API and workflow test covers approval; rejection/audit not fully established. |
| DIR-REP-001 | Academic reports | A | School assessment report API/export and historical focused test. |
| DIR-REP-002 | Attendance reports | C | No dedicated report workflow/test identified. |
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
| EDU-005 | Attendance analytics | D | No Education Officer attendance aggregation endpoint/screen found. |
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
| ACC-003 | System Admin creates staff/role/scope | E | AccountManagementController requires accounts.manage; manageableRoles includes system_admin, policy clarification needed. |
| ACC-004 | Record Officer only creates student/parent accounts in registration | E | StudentController registration creates scoped records; current runtime not checked. |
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
| Account and scope management | System Admin; Record Officer student/parent registration | AccountManagementController, StudentController; roles, school_user, audit events | Interactive bootstrap, audit writes and self-change block in source; historical verification only. |
| Registration/enrollment/mobility | Record Officer, Director review | StudentController/StudentMobilityController; students, enrollments, mobility, parent_student | Prior focused suites reported; no current run. |
| Attendance | teacher/Record Officer entry, Director approval, scoped readers | attendance controllers/policies/tables | Historical attendance suite 18 passed. |
| Results and grading | Teacher entry, Director review/publish, student/parent published reads | assessment controllers/calculator/tables | Historical workflow tests; latest historical attribution code unverified. |
| Timetables/assignments | Record Officer manage, Director review, teacher/student/parent views | controllers/workspaces and tables | Tests exist; no current runtime. |
| Communication | participant messaging and school announcements | CommunicationController and message/announcement/notification tables | Source/test partial; parent and homeroom coverage incomplete. |
| Private documents/individual IDs | school staff and authorized student/parent | StudentRecordsController, protected storage | Focused counts in history conflict by checkpoint; bulk ID absent. |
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

Partial: school enrollment/statistical reports; official transcript/roster/verification output; director attendance summaries/reports and grade comparisons; richer Education Officer analytics; parent longitudinal progress; homeroom panel; SMS and complete external notifications; current transfer-aware historical results verification; first-party Angular tests/browser demonstration.

## Not-started features

Not started based on current source search: exam timetable, class/section/overall ranking, Education Officer attendance aggregation, bulk ID printing. “Not found” applies only to this checkout.

## Security assessment

Positive source evidence: authenticated Sanctum route groups; mandatory first-login setup; System Admin route allowlist; account API role/permission check and self-change rejection; private document stream route authorization; parent-child and student ownership checks; teacher assignment and active-school checks; explicit regional scope checks. Risks: no current exhaustive route-by-role negative suite; authorization logic is distributed between roles/permissions; global Education Officer scope and admin peer creation require policy decisions; transfer destination membership constraint; audit coverage across every workflow needs tests. Temporary passwords are returned once by account creation APIs; verify authorized display, clearing and log redaction. No secret values were read. This is not a penetration test; no critical vulnerability was confirmed.

## Database and architecture

Migrations define users/roles/permissions, regions/schools/memberships, student/parent/teacher/officer profiles, years/terms/classes/sections/subjects/enrollments, attendance, assessments/results/grading/corrections/workflow events/notifications, mobility, timetables, assignments/submissions, announcements/messages, student records, account audit, regional periods/term mapping/audit, regional subject catalog/local mapping. Regional reporting migration timestamp 2026_11_27_000000 precedes regional subject migration 2026_11_27_010000. Source order is reporting then subject catalog. The live schema, migration ledger, duplicate compatibility, DB identity and FK/index catalog are unknown; no database was queried. Historical progress says account audit migration and System Admin bootstrap were applied to ems_database after user authorization; not independently verified. Regional subject rollback/data effects need review against live ledger before use. Explicit term and subject mappings are source design; cross-school subject equivalence remains governed by catalog/mappings. School academic CSV and regional aggregate CSV exist; attendance/statistical/roster/ranking exports are incomplete or absent. Notification code inspected is database/in-app; no SMS provider found.

## Testing and verification report

Performed now: read-only review of the pasted prompt, progress, routes, selected controllers/policies/middleware, test inventory, migrations, Compose service declarations and frontend spec inventory. D:\EMS source is readable. Git status access was denied, so worktree changes are unknown. No Docker, tests, build, migration, database query, install or application write was performed. This respects the prior instruction not to retry Docker and the audit restrictions.

Historical, not rerun: RegionalReportingTest 7/62; AssessmentReportsTest 2/5; full backend feature suite 59/373; AuthAccountWorkflowTest 13/96 against ems_test_database; successful Angular builds and a 2026-11-26 live login/status flow. Earlier progress also records different StudentRecordsTest checkpoints (3/24 and 3/14) and earlier missing local dependencies followed by later restoration. These are dated historical records, not current verification.

Not currently verified: full/focused Laravel suites, historical transfer regression, PHP syntax/Pint/Composer, Angular build/tests, browser workflow, live logs/services/versions, database identity/schema/migration ledger. Frontend-owned unit specs were not found under frontend/src. Before database-writing tests, prove Laravel returns exactly ems_test_database.

## Prioritized roadmap

| Priority/task | Requirements | Work/dependencies | Acceptance / recommended tests |
|---|---|---|---|
| P0 AUD-001 | REG-008..011, HIST-001..005 | Verify isolated DB identity/ledger, then run transfer/history/regional suites; AssessmentResultCalculator and reporting tests. No migration without separate authorization. | End-date transfers, unique enrollment, source-school history/grading, missing/unpublished semantics, region boundary. |
| P0 SEC-001 | SYS-ROLE-001..007, ACC-003..009, PAR-001..004 | Route-by-role authorization tests across routes/policies/controllers. Resolve admin-peer and transfer initiation policy. | System Admin denied academic APIs; no cross-school/region/child access; account scope audit snapshots complete. |
| P1 DOC-001 | REC-DOC-001..004, REC-ID-001..002 | Official transcript/roster/verification and bulk ID only after format/authority decisions. | Protected storage, scoped downloads, audited documents/cards; focused tests. |
| P1 RPT-001 | REC-REP-001..003, DIR-ATT-001..003, DIR-REP-002..003, EDU-001..005 | Scoped enrollment/statistical/attendance reports and regional attendance analytics. | Real-data summaries reconcile to source; exports preserve school/region boundaries. |
| P1 RANK-001 | REC-RANK-001..003 | Define cohort/tie/missing-result policy, then service/API/UI/tests. | Deterministic class/section/overall rank with edge cases. |
| P1 EXAM-001 | TEA-TIM-003 | Define exam schedule data/approval, then API/UI/tests. | Assigned teachers and authorized students/parents view correct schedules. |
| P1 COMM-001 | TEA-COM-001..004, PAR-003..004, SYS-NOT-001..003 | Define teacher announcement/homeroom/SMS/email policies; add tests and delivery jobs as authorized. | Participant-only messaging and reliable notification states. |
| P1 REG-001 | REG-001..008, SUB-001..006 | Verify migrations and current regional tests on ems_test_database; migration application is separate approval. | Explicit mappings, exact exclusion reasons, weighted aggregates, boundary enrollment, audit, aggregate CSV. |
| P2 UX-001 | all UI tasks | Add Angular unit/API-contract tests and role walkthroughs. | Current production build and six/seven-role workflows with form/loading/error/empty states. |
| P2 INFRA-001 | SYS-INFRA-001..004 | Reconcile current Compose health/version/API/database identity without recreation. | Verified services and isolated database target, no secrets exposed. |
| P3 HARD-001 | cross-cutting | File validation, audit retention, notification retry, accessibility/performance | Security-hardening tests without access-control weakening. |

## Decisions requiring supervisor input

1. Is System Admin allowed to create additional System Admins? Current account controller permits it.
2. Can a Record Officer at the source school initiate a transfer without membership in destination school? Current request endpoint requires destination membership.
3. Define rank “overall” cohort, ties, absent/missing results and publication rules.
4. Define official transcript/roster/verification formats, signatures, numbering and audit requirements.
5. Should teachers publish announcements? Define homeroom communication content.
6. Define SMS/email provider, consent, retries/failure behavior and events.
7. Define regional average denominator for missing/incomplete/unpublished results; do not infer missing as zero.
8. Confirm inclusive reporting-period end-date convention and handling when historical enrollment intervals are missing.
9. Read-only verify current ems_test_database migration ledger and subject compatibility before separately authorizing migrations.

## Matrix-derived count

| Status | Count |
|---|---:|
| A — historical working evidence | 21 |
| B — confirmed broken | 0 |
| C — partial | 19 |
| D — not started | 7 |
| E — implemented, current verification missing | 106 |
| Total atomic requirements | 153 |

Equal-weight evidence estimate: (21 + 0.5*19) / 153 = **19.9%**. Row complexity varies; this is not a readiness or quality score. Historical pass counts do not establish current source behavior.

## Evidence limits

The matrix covers each original feature and development task plus approved account, regional, subject mapping, transfer, historical-results, security and infrastructure rules. Source inspection does not prove runtime behavior. No current database, service health, migration ledger, current log, full test/build, browser workflow, or worktree status was established. No code changes were made; only this report and the progress log were authorized.

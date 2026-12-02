# EMS Requirements Decision Register

Updated: 2026-12-02 (Africa/Addis_Ababa)

## Purpose and status

This document collects requirements and policy choices that are still needed before the remaining EMS work can be completed without inventing authority or business rules. It supplements `EMS_MASTER_PROGRESS.md` and `EMS_REQUIREMENTS_AUDIT.md`; it does not replace their implementation history.

The original question and recommendation sections below are preserved as historical context. The owner-response register records the approved answers and supersedes recommendations where noted; items explicitly marked open remain unresolved. Do not treat any unresolved recommendation as approval.

## Owner response and approved interim rules (2026-11-29)

| Decision | Status | Accepted direction |
|---|---|---|
| D1 System Admin | Approved, refined 2026-12-02 | Keep peer System Admin creation/promotion disabled. Bootstrap/recovery remains the only mechanism to establish another System Admin until separately authorized. System Admins manage other staff accounts only and must not create, edit, deactivate, or delete teacher, student, or parent accounts. Preserve audit events, self-change denial, and last-active-admin protections. No separate owner account or reusable source password. |
| D2 Promotion | Approved | A Record Officer may promote a student within their own school without Director approval. Preserve the source enrollment and history; record source/destination class, section, academic year, effective date, actor, and audit event. Reject duplicates and invalid destination years. A promotion is not a transfer. |
| D3 Transfer | Approved to retain existing workflow | Keep current destination-school active-membership requirement for transfer requesters and Director review. Do not add source-only initiation or destination acceptance. A request must not change school ownership; preserve transfer history and school scope. Do not infer school ownership on a transfer date or report boundary. |
| D4 Ranking | Approved interim; official policy open | Keep results provisional and staff-only. Use published marks; exclude students with incomplete eligible assessment results; missing, unpublished, or absent work is not zero. Do not assign formal tie ranks, publish/export official ranks, or expose preview ranks to students/parents. Cohort, official weighting, absence, and final publication rules remain open. |
| D5 Documents and transcripts | Approved interim | Keep transcripts explicitly unofficial and private documents behind protected routes. Preserve historical school/year attribution. Roster generation may continue only in its existing authorized scope. Do not claim certification, signatures, seals, serials, QR verification, or an unimplemented verification process. |
| D6 Announcements and homeroom | Approved interim | Keep teacher announcement publishing disabled. Directors and Record Officers may publish within existing school scope. Teachers may direct-message under current assignment rules. A homeroom view may be added only where it grants no new authority and exposes no welfare/private information. |
| D7 Notifications | Approved interim | Continue in-app notifications; preserve email only where already configured and verified. Do not add an external SMS/provider integration or claim delivery without evidence. Retain/log delivery failures through the existing architecture. |
| D8 Regional results | Approved interim; denominator policy open | Include only published marks for explicitly mapped periods and subjects. Never infer equivalence from names. Missing, incomplete, unpublished, or unavailable marks are excluded, not zero. Show represented students/schools and coverage warnings; no average when there are no valid results. CSV remains aggregate-only. A formal denominator/coverage threshold remains open. |
| D9 Period dates and historical ownership | Approved interim; exact-boundary attribution unresolved | Use inclusive local calendar dates and recorded effective dates. Do not infer ownership from the current school. Missing dates are flagged and excluded when attribution is unresolved. Preserve prior reports unless recalculation is authorized. A transfer effective exactly on period end is flagged and excluded from school attribution until a rule is approved. |
| D10 Attendance statistics | Approved interim; rate denominators open | Continue active-enrollment snapshots and approved attendance counts, clearly labeled as counts/snapshots. Do not call them attendance rates; unsubmitted sessions are not absences. Keep regional CSV aggregate-only. |
| D11 Parent access | Approved | Parents see only linked children, published results, and authorized attendance/record history, including historical school/year data. Missing results are not poor performance. Do not expose cross-student comparisons, private teacher notes, welfare/disciplinary information, or unpublished results. |

### Recovery, implementation, and unresolved policy notes

- The existing interactive `SystemAdminBootstrapSeeder` is the initial setup path: it accepts a user-entered password, requires confirmation and minimum length, marks the account for first-login password change, and writes an audit event. It refuses to create another account while any System Admin role assignment exists. Peer creation is disabled by default. Recovery from an inaccessible but still-existing admin assignment is an operator incident, not an in-app workflow; use an approved, identity-verified maintenance procedure, never a source-code password, and record the action. No manual database recovery command is authorized by this register.
- The ranking preview now excludes a student who is missing marks for any assessment in the selected section set whose batch is submitted, approved, or published; draft/rejected assessments are not treated as due. It emits no numeric rank or tie policy. The displayed score is the existing provisional total-marks/total-maximum calculation. Official cohort, weighting, ties, absences, corrections, and publication still require institutional policy.
- Regional period-end enrollment excludes students with a transfer effective on that date or an unresolved transfer date and reports the aggregate exclusion count. Historical marks remain attached to the school/year/term where recorded. Subject averages show represented student/school counts and explain that enrollment is a separate snapshot, not the denominator.
- Archived regional periods are now read-only. Term mappings, school-subject mappings, and regional subject labels/status cannot be changed if they affect published results in an archived report. This prevents those reports from silently changing through later mapping edits. A governed recalculation workflow is not implemented; prior mapping changes made before this guard cannot be reconstructed from current mappings alone, though the existing audit snapshots support review.
- No transfer initiation or acceptance permissions, teacher announcement authority, notification provider, official document status, or official ranking publication behavior was expanded by this update.

### Current verification checkpoint

- The user reported that `ems_test_database` was identity-checked, the exam-schedule migration was applied there, and the backend suite passed at **80 tests / 676 assertions**. That run predates the newly implemented bulk ID issuance endpoint/tests.
- The Angular production build after the bulk ID issuance UI change passed in Codex on 2026-11-28 at 11:41 UTC.
- Bulk ID issuance has source code and focused tests, but those tests have not yet been run. No new migration was added for it.
- The production database `ems_database`, production release behavior, external notification delivery, and complete role-by-role browser workflows are not verified here.

## Decisions requiring supervisor requirements

### D1. System Admin peer creation and recovery

**Current behavior:** The initial System Admin is established through the configured bootstrap/seed mechanism. Account management supports changing staff roles, but creation or assignment of another `system_admin` is guarded by `services.ems.allow_peer_system_admin_creation`, which defaults to `false`. The System Admin cannot change their own role/scope, and the last active System Admin has protection against removal/deactivation.

**Decide:**

1. Is the bootstrap seed the mechanism only for the initial administrator, after which an existing System Admin may create or promote another System Admin?
2. Or must all future System Admin grants also be performed through the seed/recovery procedure?
3. If peer creation is permitted, should every creation, promotion, demotion, and deactivation remain an immediate System Admin account-management action with the existing audit event, with no additional approval process?
4. What is the approved recovery procedure if the sole active administrator loses access? It must not introduce a separate owner role or reusable source-code password.

**Recommended default (not approved):** Keep peer System Admin creation disabled until an authorized administrator policy explicitly allows it. Maintain a documented, operator-controlled seed/recovery procedure without hard-coded credentials or an owner account.

**Affected requirements:** System Admin bootstrap, account creation, role assignment, auditability, emergency access, and prevention of self-escalation.

### D2. Student promotion authority and workflow

**Current behavior:** The source records promotion/enrollment changes through the Record Officer workflow and currently records the action as approved by that actor. The audit identifies the absence of a separately defined approval rule.

**Decide:**

1. May a Record Officer complete a promotion immediately, or must a Director review it?
2. If review is required, which Director is authorized (student's current school, receiving school, or both), and what are the pending/approved/rejected states?
3. May promotion change grade/class/section within the same school only, or also move a student to another school/academic year?
4. What should happen to the source enrollment: close it, preserve it as history, and on what effective date?
5. What validations are required for capacity, active enrollment, academic-year alignment, and duplicate destination enrollment?

**Recommended default (not approved):** Keep promotions within the student's current school and active academic year; preserve the source enrollment as history; require an authorized Record Officer and retain the existing audit trail. Do not add an approval step unless the authority is specified.

**Affected requirements:** student progression, enrollment history, duplicate prevention, approval workflow, school scope, and audit history.

### D3. Transfer initiation, approval, and effective date

**Current behavior:** The transfer request path requires the requester to have active membership in the destination school. The review path is scoped to an authorized Director and school. The audit flags the destination-membership requirement as a policy question.

**Decide:**

1. May a Record Officer at the source school initiate a transfer without membership in the destination school?
2. Who approves: the source-school Director, destination-school Director, both, or a defined district/region actor?
3. Can the destination school reject a request before the source school releases the student?
4. At what point does the student's current school change: request, approval, acceptance, or a specified effective date?
5. Which school owns attendance/results on the transfer date, especially when the transfer date equals a reporting-period end date?
6. What source/destination notifications and audit details are required?

**Recommended default (not approved):** Allow the source Record Officer to submit a request for a student in their own school; require explicit destination acceptance and retain source history. Keep all target-school IDs validated and hide cross-school records from unauthorized actors. This changes current authorization, so it must not be implemented without approval.

**Affected requirements:** Record Officer scope, transfer lifecycle, enrollment attribution, student privacy, regional period-end populations, and school reporting.

### D4. Official student-ranking rules

**Current behavior:** Ranking API/service/UI are present as a clearly provisional preview. The system warns that results are not official while cohort, tie, absence, incomplete-result, and publication rules are unsettled.

**Decide:**

1. **Cohort:** rank within section, class/grade, school, or a combination? Does “overall” mean across all grades or only students in the same grade/year?
2. **Period:** rank for a term, academic year, or selected assessment set?
3. **Score calculation:** average of percentages, weighted by subject/assessment credits, or another existing grading rule? How are subjects with different maximum marks normalized?
4. **Eligibility:** must students have a published result in every required subject? What minimum completeness is sufficient?
5. **Missing data:** exclude students with no result, mark incomplete, or use another explicit rule? Missing/unpublished results must not silently become zero.
6. **Absence/exemption:** how are absent, excused, exempted, withdrawn, or transferred students handled?
7. **Ties:** competition ranking (1, 1, 3), dense ranking (1, 1, 2), shared rank with deterministic display order, or another rule?
8. **Publication:** can users see draft/provisional ranks, or only results after Director publication? Who may generate/export official rank lists?
9. **Corrections:** when a published result is corrected, is the rank recalculated immediately, versioned, or re-approved?

**Recommended default (not approved):** Keep all rankings labeled preview; only use published marks; exclude students without the defined complete result set rather than treating missing results as zero; do not expose or export official ranks until cohort, weighting, ties, and correction behavior are approved.

**Affected requirements:** student ranking, Director/Record Officer reports, student/parent visibility, fairness, and official academic decisions.

### D5. Official transcripts, verification documents, and certified rosters

**Current behavior:** Students can view an explicitly unofficial transcript/print view. Protected student-document upload, review, and download, and school roster CSV exist. Official/certified formats and signing/numbering rules are not defined.

**Decide:**

1. **Transcript fields:** which student identity, school, academic-year/term, subject, mark, grade, credit, attendance, promotion, and grading-scale fields are required?
2. **Historical attribution:** should each result show the school, academic year, term, and grading scale where it was earned? (Current source aims to preserve this history.)
3. **Status:** what exact watermark/label distinguishes unofficial preview from official transcript? When may an official copy be generated?
4. **Authentication:** which titles/roles may sign or certify; is a digital signature, seal, verification URL/QR code, or paper signature required?
5. **Numbering/versioning:** are official documents serial-numbered, versioned, reissued after correction, and linked to a revocation/replacement history?
6. **Language/layout:** required languages, school/region branding, date/calendar format, and print/PDF format?
7. **Roster:** is the current authorized school CSV sufficient, or is a signed/numbered official roster required? Which personal fields may it contain?
8. **Document review:** which uploads require verification, who may approve/reject each document type, what evidence/rejection note is required, and how long are rejected/verified files retained?
9. **Audit:** which generation, download, verification, correction, and reissue events must be retained, and who can inspect them?

**Recommended default (not approved):** Keep the existing transcript labeled unofficial; keep documents private behind authorized routes; do not create official signing or verification claims until fields, signers, versioning, and retention are approved. Avoid adding extra student identifiers to exports without an explicit need.

**Affected requirements:** transcripts, official records, student documents, roster generation, printing, privacy, retention, and audit.

### D6. Teacher announcements and homeroom communication

**Current behavior:** Direct messaging is present with assignment/participant checks. Announcement publishing is limited to Director/Record Officer. The audit notes a teacher announcement requirement and no dedicated homeroom panel, but the teacher's authority and audience are not specified.

**Decide:**

1. May teachers publish announcements, or only Directors/Record Officers?
2. If permitted, must the teacher be assigned to the target class/section/subject or designated homeroom teacher?
3. May announcements reach students, parents, or both? Should parents receive only announcements for linked children?
4. Can announcements be school-wide, section-specific, or only class/subject-specific?
5. Which audience can reply, and should replies become direct messages?
6. Are edits/deletions allowed after publication? Is review/approval needed before publication?
7. What information may be included, and are attachments allowed?
8. What is the scope and purpose of a homeroom panel (attendance, student welfare, notes, parent contacts), and which roles may view/edit it?

**Recommended default (not approved):** Keep teacher publishing disabled until authorized audiences are specified; if approved, limit teachers to assigned sections and parent access to linked children. Preserve existing direct-message checks.

**Affected requirements:** Teacher communication, student/parent announcements, homeroom workflow, notifications, and school/class data isolation.

### D7. External email/SMS notification delivery

**Current behavior:** In-app/database notifications and email verification/password-reset mechanisms exist. No approved SMS provider or complete external delivery/retry policy is established.

**Decide:**

1. Which email/SMS vendor and delivery environment (sandbox/production) are approved?
2. Which events should send external messages (attendance, published results, assignments, announcements, transfer decisions, password recovery)?
3. Which recipients are eligible for each event, including parent-child relationships and verified contact requirements?
4. What consent, opt-out, quiet-hour, language, and contact-verification rules apply?
5. What delivery, retry/backoff, dead-letter, duplicate-prevention, and failure-notification behavior is required?
6. Which delivery statuses and audit fields should users/admins see? How long are message contents and provider IDs retained?
7. What PII may appear in message bodies? Should sensitive results/documents only be linked behind authenticated pages?
8. Who configures provider credentials? They must be managed outside source code and environment changes must be separately authorized.

**Recommended default (not approved):** Continue in-app notifications only for workflows without an approved provider and consent rules. Do not send sensitive grades, documents, or credentials in plaintext SMS/email.

**Affected requirements:** notification center, parent/student updates, system operations, security, consent, and production reliability.

### D8. Regional academic average and missing-result denominator

**Current behavior:** Regional reporting uses explicit shared reporting periods, school-term mappings, regional subject catalog entries, and explicit school-subject mappings. The regional average is student-weighted over represented/published result data; the audit requires a defined treatment for missing, incomplete, or unpublished results. The implementation must not infer subject equivalence by name or infer missing marks as zero.

**Decide:**

1. Which students are eligible for the denominator: enrolled at period end, enrolled at any time during the period, or students with a published result for the mapped subject?
2. If an eligible student has no assessment/result, an incomplete result, or an unpublished batch, should they be excluded, flagged as missing, or cause the period/subject aggregate to be withheld?
3. Are absent/excused students excluded, included only when a teacher submits a mark, or handled under another rule?
4. Is each student weighted equally, or should credits/subjects/assessments have explicit weights? The current requirement describes student-weighted averages; confirm whether any additional weight applies.
5. Should an aggregate be emitted if only some mapped schools/subjects have published marks? What minimum coverage threshold is acceptable?
6. How should grading-scale differences be handled? Marks should remain attributed to their source school/term; confirm whether comparable normalized percentages may be combined for the same explicitly mapped regional subject.
7. Should reports disclose coverage counts and excluded/missing counts alongside averages, while keeping CSVs aggregate-only?
8. Who can approve/revise a regional subject mapping, and should changing a mapping affect already published regional reports or require a new report version?

**Recommended default (not approved):** Exclude unpublished/missing marks from numeric averages, never convert them to zero, report the number of represented students/schools and an explicit coverage warning, and preserve published report snapshots. Do not publish an aggregate when its denominator is zero. Confirm the eligible enrollment population before using it in official comparisons.

**Affected requirements:** regional performance, subject comparisons, Education Officer dashboard, aggregate exports, historical attribution, and fairness.

### D9. Reporting-period boundaries and transfer-aware enrollment history

**Current behavior:** Periods have explicit start/end dates; the regional enrollment query aims to determine which school/region a student belongs to at the period end. The audit calls out the inclusive end-date convention, transfers on the end date, and missing historical enrollment intervals. Source records can contain enrollment dates and transfer history, but historical data completeness requires runtime/data verification.

**Decide:**

1. Are reporting periods closed intervals including both `starts_on` and `ends_on`, with an enrollment effective on `ends_on` counted in that period?
2. If a student transfer becomes effective on the end date, does the student belong to the source school or receiving school for that report?
3. Which event controls the effective date: approval timestamp, requested date, receiving-school acceptance, or an explicit transfer date?
4. How are overlapping, duplicate, or same-day source/destination enrollments resolved? Should invalid overlaps block reporting or be flagged?
5. If older enrollment/transfer rows lack reliable start/end dates, should the student be excluded, assigned from current school, or reported in an “unknown history” bucket?
6. Should corrections to historical enrollment recalculate old periods, or preserve previously issued report snapshots?
7. What timezone/calendar convention governs date-only boundaries? Are dates interpreted as local school dates?

**Recommended default (not approved):** Keep period dates inclusive as local calendar dates; use a single explicitly approved transfer effective date; do not silently assign missing historical intervals to the student's current school; surface unresolvable history as a data-quality warning/exclusion.

**Affected requirements:** enrollment reports, regional school membership, transfer history, historical results, duplicate prevention, and all as-of-period reports.

### D10. School and regional statistical/attendance report definitions

**Current behavior:** Implemented reports include a current active-enrollment snapshot, approved attendance-session/record counts, and regional approved-session status counts. These are clearly counts; they do not claim an attendance rate or a historical enrollment denominator. Broader school demographics, grade-level monitoring, year-to-year comparison, and attendance rates are partial.

**Decide:**

1. Which statistics are required (e.g. enrollment by grade/class/section, gender, age bands, transfers, promotion/retention, attendance counts/rates, result distributions)?
2. For every metric, define its population and date: current active students, academic-year enrollment, or enrollment as of a selected report date.
3. For attendance rate, define numerator statuses (present, late, excused) and denominator (submitted records, scheduled student-sessions, enrollment as of each session, or another population).
4. How should excused absences, missing sessions, unsubmitted sessions, transfers, mid-year enrollment, and students with no attendance records affect the rate?
5. Should school statistics include only approved attendance/result workflows? Are provisional metrics visually separated?
6. Which comparisons are required (grade-to-grade, class-to-class, term-to-term, year-to-year), and what cohorts make those comparisons valid?
7. Which fields may appear in CSV/PDF exports? The current attendance CSV is aggregate-only; decide whether any authorized named roster export is separately needed.
8. What minimum cell-size or suppression rule is needed for small regional groups?

**Recommended default (not approved):** Keep existing aggregate counts and current-enrollment snapshot; do not label them rates. Require approved sessions/results, use an explicitly defined as-of population for future rates, and keep regional CSVs aggregate-only.

**Affected requirements:** Record Officer/Director reports, Education Officer analytics, school dashboards, exports, and privacy.

### D11. Parent longitudinal progress view

**Current behavior:** Parent-linked children can access authorized published results and some dashboard information. The audit marks a coherent longitudinal progress workflow as partial because the time span and metric definition are not clear.

**Decide:**

1. Which measures should appear over time: term averages, subject-by-subject marks, attendance, assignment completion, promotion history, teacher feedback, or only a subset?
2. Which periods should be compared, and how should school transfers, different grading scales, curricula, and missing terms be shown?
3. Are only published results visible? Should parents see missing/unpublished result status or only data already released to families?
4. Can parents compare a child with class/school averages? If so, define minimum cohort size and whether comparisons are anonymized.
5. Should the view include teacher comments or welfare/disciplinary information? Specify permission and privacy rules before exposing such records.
6. What alerts/notifications should be generated from changes, and under the external messaging decision above, through which channel?

**Recommended default (not approved):** Show only the parent's linked child's published results and approved attendance history; avoid cross-student comparisons or private teacher notes until explicitly authorized.

**Affected requirements:** Parent dashboard, progress monitoring, published-result boundary, child privacy, and notifications.

## Settled choices (do not reopen as unanswered)

- **Regional subject comparability design:** The user approved Option A: a regional subject catalog with explicit school-subject mappings. Do not infer equivalence from local subject names. Existing mappings and the regional reporting migration order are part of that approved design.
- **Bulk ID issuance behavior:** The new bulk action reuses existing single-card behavior: Record Officer with active school membership, explicit student selection (1–100), issue date not in the future, optional expiry after issue date, and revocation/history when replacing an active card. This is implemented in source; its new backend tests remain to be run.
- **Exam timetable workflow:** The user-reported test database migration and focused/full tests passed at the checkpoint listed above; this does not constitute production schema verification.
- **System Admin separation:** System Admin account management is limited from academic data and approvals; no separate system owner or approval workflow should be introduced.

### Historical account creation and parent-student linking — teacher-admin rule superseded later on 2026-12-02

- Student registration and parent registration are separate workflows. Registering a student does not create a parent account or link a parent.
- During the separate parent-registration workflow, a Record Officer selects one or more already-registered students who do not yet have a linked parent. The choices are limited to the officer's assigned school; school scope is derived and enforced by the backend, with no school selector.
- One parent account may link to multiple students. Each student may link to at most one parent account. The backend must enforce this invariant, including concurrent requests; filtering the UI alone is insufficient.
- Adding another student to an existing parent must preserve the parent's existing links. A student already linked to a parent must not be offered for another parent registration.
- This historical section said System Admins may create/manage teachers; the later correction prohibits that. Current rule: System Admins cannot manage teachers, students, or parents. Record Officers may manage teachers, students, and parents within their assigned school and cannot assign roles or scope.
- The separation of student and parent workflows and the parent-link cardinality remain approved. System Admin remains restricted from academic records, results, attendance, and approvals.
- These are approved requirements, not verification that the current implementation satisfies them. No migration or database change is implied. The reported `api/schools/{id}/parents` route error still requires source and runtime diagnosis.

## Operational acceptance checks (not supervisor policy decisions)

1. Run `StudentRecordsTest.php` against `ems_test_database` after confirming database identity, then run the full backend suite. The current 80/676 user-reported result predates bulk ID issuance.
2. Run a role walkthrough for Teacher, Record Officer, Director, Student, Parent, Education Officer, and System Admin. Verify normal workflows and negative boundaries (school, region, teacher assignment, linked child, published results, System Admin academic denial).
3. Verify migration status and schema for the intended deployment database separately. `ems_test_database` verification does not prove the state of `ems_database`; do not apply migrations to the latter without explicit authorization and a reviewed plan.
4. Verify external notification delivery only after D7 is approved and credentials are configured by the authorized operator. Never put provider credentials or passwords in source code.
5. Review temporary-password display, one-time visibility, and log redaction in the account-management UI/API; do not expose credentials in logs.

## Latest account-management correction — 2026-12-02

This is the current rule and supersedes the earlier D1 wording and account-workflow notes above where they say System Admin may manage teachers.

- System Admins manage authorized staff accounts other than teachers. They cannot create, edit, deactivate, or delete teacher, student, or parent accounts; they remain excluded from academic records, results, attendance, and approvals.
- Record Officers manage student, parent, and teacher accounts only in their single active assigned school. The backend derives the school and rejects client-supplied scope.
- Student registration and parent registration are separate. Parent registration can link multiple currently unlinked same-school students to one parent. A student may have only one linked parent. The UI filters eligible students, and the API/database enforce the cardinality.
- The current frontend source had no `/api/schools/{id}/parents` request. Angular parent creation uses the school-derived `/api/students/parents` route. For compatibility, the API also exposes GET and POST at `/api/schools/{school}/parents`; middleware/controller checks require that path school to match the authenticated Record Officer's assigned school, and creation still derives school from that assignment.
- Implementation has been updated in source. The additive migration changes only `parent_student` by adding unique `student_id` (`parent_student_student_id_unique`) and performs a duplicate preflight. Existing duplicate links need review before applying it. Runtime tests/build and migration status remain unverified in this environment.

## Response template

Copy and fill this section to resolve decisions. You may answer with “approve the proposed default” per item, or provide a custom rule.

```text
D1 System Admin peer creation/recovery:
D2 Promotion authority/workflow:
D3 Transfer initiation/approval/effective date:
D4 Official ranking:
D5 Official documents/transcripts/rosters:
D6 Teacher announcements/homeroom:
D7 Email/SMS provider and delivery policy:
D8 Regional average denominator/missing results:
D9 Period boundaries and historical enrollment:
D10 School/regional statistics and attendance rates:
D11 Parent longitudinal progress:
```

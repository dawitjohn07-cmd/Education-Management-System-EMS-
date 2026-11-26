# EMS Database Architecture

Laravel migrations are the authoritative schema. Changes are additive; the three original Laravel
starter migrations remain unchanged so existing PostgreSQL data and migration history are preserved.

## Identity, roles, and school scope

- `users` stores login identities. Role-specific records link to users without copying credentials.
- `roles` and `permissions` define the seven EMS roles and their capabilities. `role_user` assigns
  roles, and `permission_role` maps capabilities to roles. System Admin is restricted to account
  and access management; academic access is enforced by backend authorization.
- `regions` contain `schools`. `school_user` scopes school staff memberships to a school.
- `students`, `parents`, `teachers`, and `education_officers` hold role-specific profile data.
- `parent_student` links each parent to only their registered children. Student and parent API
  policies must check these links on the server.
- Education officer profiles carry an explicit global, regional, or school access scope.

## Academic structure

- `academic_years` belong to schools; `terms` belong to academic years.
- `grade_levels` are configured per school. `school_classes` group one grade for an academic year,
  and `sections` divide that class into teaching groups.
- `subjects` belong to a school; `class_subjects` describe subjects available to a class.
- `student_enrollments` tie a student to one academic year, class, and section. A unique student/year
  constraint prevents duplicate annual enrollment.
- `teacher_assignments` connect a teacher, section, and subject.

## Attendance

- `attendance_sessions` identify a dated daily, periodic, or homeroom roll call for one section.
  A section/date/type/period unique key prevents duplicate sessions; non-period sessions use period
  number zero.
- `attendance_records` link one active student enrollment to one session, with a unique session and
  enrollment key to prevent duplicate marks. Requests verify that the enrollment, section, academic
  year, and school agree before writing.
- `teacher_attendance_records` store one daily attendance mark per teacher and school date.
- Sessions move from draft to submitted and then approved or rejected. The submitter and reviewer,
  timestamps, and review note are retained for the workflow record.
- Teachers assigned to the section and active school record officers may replace marks while a
  session is still in draft. Submission locks those marks; directors alone approve or reject them.
- Authenticated APIs record and list sessions, submit sessions for review, record teacher daily
  attendance, and expose a student's own or parent-linked published attendance history. Teacher
  lists are assignment-scoped; school staff and education officers are restricted to their school
  membership or configured region/school scope.
- Attendance feature tests use database transactions. Run all database-backed tests only against the
  isolated PostgreSQL `ems_test_database`; the starter PHPUnit configuration defaults to SQLite in
  memory, so confirm and explicitly select the PostgreSQL test database before testing.

The foundation migration contains several independent foreign keys but does not encode every
cross-record school/class invariant as a composite database constraint. Attendance writes therefore
validate these invariants in the request layer as well as enforcing uniqueness and foreign keys in
PostgreSQL.

## Additional modules

The additive migrations also provide assessment/result workflows and grading, student mobility,
timetables, assignments and submissions, announcements and messages, student documents and ID
cards, account-access audit events, and shared regional reporting periods and subject mappings.
These records reference the identity and academic records above rather than duplicating school,
class, or person data. The regional reporting and subject catalog migrations are ordered so that
the catalog's composite school/region constraints depend on the regional reporting schema.

## Data integrity

Foreign keys protect relationships, unique constraints protect identifiers and enrollment rules, and
status values remain strings so school workflows can evolve without PostgreSQL enum migrations.
Approval, promotion, transfer, and result-writing operations will use database transactions. Existing
records are not reset or deleted as part of schema work.
# Assessments, grading, and student results

The assessment module is introduced by the additive migration
`2026_11_25_000000_create_assessment_and_results_tables.php`. It adds:

- `assessments`: school/year/term, class/section/subject, assigned teacher, configurable type, maximum marks, dates, status, creator, and soft deletion.
- `assessment_result_batches`: one workflow state per assessment, with submit/review/publish actors and timestamps, decision notes, and revision number.
- `assessment_marks`: one row per assessment and student enrollment, with a database unique constraint, entered-by user, marks, and student feedback. The assessment's `maximum_marks` is authoritative.
- `grading_scales` and `grading_scale_items`: school-owned grading configuration. A school can activate one scale; item ranges must not overlap.
- `assessment_workflow_events`: append-only workflow history with actor, transition, note, event time, and optional metadata.
- `assessment_mark_corrections` and `assessment_mark_changes`: requested mark corrections and immutable before/after audit entries.
- `notifications`: database notifications for workflow actions.

Assessment and mark foreign keys use restrictive deletion. Assessments are archived using soft deletion; marks are unique by assessment and enrollment. Enrollment eligibility is checked against the assessment section, school class, academic year, active status, and student school before a mark is saved. Submission requires exactly one mark for every active enrollment in that section.

Published result calculations are derived from published assessment batches. Marks and maximum marks are summed per subject and term, percentages are calculated from those totals, and the active school grading scale assigns the grade and grade point. Percentages are rounded to two decimals; zero maximum totals produce a null percentage and no grade. No assessment weighting formula is assumed.

The existing foundation migration is unchanged. Apply the new migration only after reviewing its generated SQL and confirming the target database. Do not use destructive migration commands.

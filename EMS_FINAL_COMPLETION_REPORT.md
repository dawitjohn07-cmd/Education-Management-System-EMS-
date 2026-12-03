# EMS Project Status Report

Updated: 2026-12-02

## Status

EMS is an existing, substantial application with source for the core school workflows. It is not certified as fully complete or production-ready. The latest account/parent-management changes and their database constraint still need current-environment verification, and there is no current seven-role browser acceptance run recorded.

## Implemented in source

- Laravel 13 API, Angular 22.3 client, PostgreSQL 18 Compose service, Sanctum SPA authentication.
- Seven roles with school, region, teacher-assignment, enrollment, and parent-child access boundaries.
- Account/profile workflows, password reset and first-login password change, staff access management, account audit.
- Student enrollment, promotion and transfer review; separate Parent registration; attendance and assessment/result workflows.
- Timetables and exams, assignments/submissions, school communication and in-app notifications.
- Protected student documents, ID cards, unofficial transcript/print view, dashboards, school and regional reports.
- Explicit regional period/subject mappings, student-weighted aggregates, aggregate-only CSV.

## Current account rules

- System Admin manages authorized non-teacher staff only. It cannot manage Teacher, Student, or Parent accounts and has no academic-data or approval access.
- Record Officers manage Student, Parent, and Teacher accounts in exactly one assigned school; the backend derives school scope and the UI presents the assigned school as a label.
- Student and Parent registration are separate. One Parent may link several existing unlinked students; each Student may have only one linked Parent.
- New account initial passwords are emailed directly to account holders and changed at first login.

## Verification recorded

User-reported earlier results: 94 backend feature tests / 789 assertions and focused regional tests of 14 tests / 204 assertions. These preceded the newest account/route/migration changes. Previous Codex progress records report selected PHP syntax/Pint checks, six Angular workflow tests, and a successful production build after the then-current account UI changes. This documentation update did not run tests, builds, Docker, or database commands. These results do not verify the newest full source or live SMTP/database state.

## Remaining before release

1. Confirm test database identity and migration ledger; inspect duplicate parent-student links before applying the new unique constraint.
2. Run focused account/student tests and the full backend suite against ems_test_database.
3. Run Angular workflow tests and a production build in the existing frontend environment.
4. Verify live permissions/seeder state and account email delivery.
5. Perform browser acceptance for all seven roles, including forbidden cross-scope requests.
6. Resolve open reporting, ranking, certification, and delivery policies in EMS_REQUIREMENTS_DECISIONS.md.

No database, environment, volume, or application source changes were made by this report rewrite. See EMS_MASTER_PROGRESS.md for handover steps and verification details.

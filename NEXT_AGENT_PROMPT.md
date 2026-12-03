# Next Agent Prompt — EMS Current-State Continuation

Continue the existing Education Management System at D:\EMS. This is not a new project. Preserve architecture, source, user data, databases, and Docker volumes. Do not recreate or restart the application.

## Read first

1. EMS_MASTER_PROGRESS.md
2. EMS_REQUIREMENTS_AUDIT.md
3. EMS_REQUIREMENTS_DECISIONS.md
4. Backend/AGENTS.md
5. Relevant current routes, policies, frontend components, migrations, and focused tests.

Treat current source and approved rules below as authoritative. Historical results are not proof that the newest source passes.

## Immediate scope

Finish verification and fix only confirmed defects in the 2026-12-02 account/registration increment. Do not start unrelated features or redesign regional reporting.

Verify and, only if still broken, fix:

- System Admin list/create/edit/deactivate/delete excludes Teacher, Student, Parent; admin is denied academic, attendance, result, and approval routes.
- Record Officer sees the name of exactly one assigned school as a label. No school selector or client-supplied school_id is used for student/parent/teacher operations.
- Record Officer can find distinct Student registration, Parent registration, and Teacher management actions.
- Student registration creates only Student/enrollment data and rejects parent fields.
- Parent registration links one or more existing active same-school students with no current parent. One Parent may link multiple students; each student has at most one Parent. Backend enforces this against concurrent requests.
- GET/POST /api/schools/{school}/parents compatibility routes and canonical /api/students/parents are authorized and return expected responses. Cross-school paths must not reveal data.
- Initial passwords go directly to the account holder by email, never to the creator; first login requires password change.
- Audit entries include actor/action/old/new values/time and are read-only through the UI. Safe deletion preserves history or is blocked when referenced.
- Diagnose the last reported POST /api/auth/login HTTP 500 from the actual backend exception log before changing authentication or database settings. The user previously corrected the PostgreSQL role password and cleared config, but no confirmed successful login or root cause is recorded.
- If still reproducible, inspect the Communication screen's reported non-iterable response error against the actual API response and component type before changing either contract.

## Migration and database safety

Source contains Backend/database/migrations/2026_12_02_000001_limit_parent_student_to_one_parent.php. It adds one unique index on parent_student.student_id and changes no other table. Its live status is unknown. Before considering it:

1. Use the existing Windows PowerShell/Docker environment if available.
2. Verify Laravel's actual database identity; proceed only if it is exactly ems_test_database for tests/schema changes.
3. Inspect migration status and read-only duplicate parent_student.student_id groups.
4. If duplicates exist, stop and report affected rows for owner review; never merge/delete them automatically.
5. Never apply this migration to ems_database without separate explicit authorization and reviewed duplicate handling.

Never run migrate:fresh, db:wipe, drops, volume deletion/pruning, or reset commands. Never change .env, .env.docker, credentials, or encryption keys. Do not reinstall dependencies or recreate containers unnecessarily. Do not repeatedly retry a known Docker named-pipe denial; report the limitation and continue independent source work.

## Required verification

After source changes, run focused account/student feature tests, the role authorization matrix, then the full backend suite against the verified ems_test_database. Run Angular workflow tests and production build in the existing frontend container, plus PHP syntax/Pint for changed PHP files. Run a browser walkthrough of all seven roles and negative scope cases when possible.

Record actual commands and exact output in EMS_MASTER_PROGRESS.md. Do not reuse historical results as current. Do not claim mail transport, migrations, browser acceptance, or production readiness without direct evidence.

## Approved rules

- Roles: Teacher, Record Officer, Director, Student, Parent, Education Officer, System Admin.
- System Admin manages authorized staff other than Teachers and has no Teacher/Student/Parent management or academic access.
- Record Officer manages Student, Parent, and Teacher accounts within exactly one assigned school; cannot grant roles or scope.
- Student/Parent forms are separate; parent linking occurs only during parent registration. One Parent can link multiple Students; one Student can link one Parent.
- Parent/student access is linked-child/own-record only; Students/Parents see published results only.
- Regional equivalence requires explicit mapping. Missing results are not zero; regional CSV is aggregate-only; historical marks stay at original school/term.
- Do not invent unresolved ranking, official transcript, attendance-rate, notification-provider, regional denominator, or exact transfer-boundary policy. Document the exact decision required.

## Finish

Update progress, audit, and decision documents only where source or actual checks support the change. Preserve framework instructions and skill files. Summarize changed files, verification, migration status, remaining limitations, and a short demonstration path. Do not call EMS complete if an essential workflow remains unverified.

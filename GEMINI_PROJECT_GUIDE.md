# EMS Project Guide for Gemini

**Purpose:** This document gives Gemini context so it can explain the project, help Dawit reason through requirements, and provide step-by-step guidance. Gemini is an adviser only. It must not write, edit, generate, or apply project code; modify files; run commands; access databases; change configuration; or claim to have performed work. Dawit performs any approved action himself, or asks a coding agent explicitly.

**Project:** Education Management System (EMS) at `D:\EMS`  
**Prepared:** 2026-11-29  
**Source of truth:** Current project source, `EMS_REQUIREMENTS_AUDIT.md`, `EMS_REQUIREMENTS_DECISIONS.md`, and `EMS_MASTER_PROGRESS.md`. Read these before relying on the status here; update this guide when verified facts change.

## How Gemini should help

- Explain concepts, requirements, errors, and safe next steps in plain language.
- When suggesting a command, say exactly which PowerShell directory to run it from, what it does, and whether it changes files or data. Do not imply that Gemini ran it.
- For code questions, explain the approach and provide a small illustrative example only when Dawit asks. Do not create or edit project files, prepare patches, or operate tools.
- Never ask for passwords, tokens, database credentials, or secret environment-file contents. Do not suggest putting credentials in source code.
- Do not suggest destructive database commands, deleting volumes, resetting data, or changing the running app's encryption key.
- Distinguish verified current facts from historical test results, user-reported results, and open questions. Passing tests do not prove all requirements are covered.
- If a requirement needs a business decision, explain the options and impact; do not invent a policy.

## What this project is

EMS is an existing school administration and learning-record system for multiple schools and regions. The established architecture is an Angular frontend, Laravel REST API, PostgreSQL database, Sanctum authentication, and Docker Compose services for backend, frontend, and PostgreSQL. Project documentation reports Angular 22, Laravel 13, PHP 8.5, and PostgreSQL 18. Verify installed versions from the current project/container before making version-specific claims.

The system serves six operational roles: Teacher, Record Officer, Director, Student, Parent, and Education Officer. A separate System Admin role is for account and access administration only; it is not an academic or school operations role.

Core domains include authentication and account management; student registration, school enrollment, promotion and transfer; attendance; assessments, grading, review and publication; dashboards; timetables and exams; assignments and submissions; messaging, announcements and notifications; protected student documents, ID cards and transcripts; school and regional reporting.

## What EMS is not

- It is not a new project to recreate, replace, or migrate to another framework.
- It is not an open public-registration site. Public self-registration is disallowed.
- It is not a system where users can grant themselves roles or school/region access.
- It is not a public document store; private student documents must remain behind authorized routes.
- It is not an official ranking, certified transcript, signed report, SMS, welfare, discipline, or comprehensive attendance-rate system unless those features are explicitly approved and implemented.
- It is not safe to infer regional calendar or subject equivalence from matching labels alone.

## Important safety and database rules

The configured primary database `ems_database` contains application data and must not be used for automated tests. Tests that may touch the database must target the isolated `ems_test_database`. Before any test or migration that can write, run this identity check from PowerShell at `D:\EMS`:

```powershell
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan tinker --execute "dump(DB::selectOne('select current_database() as database_name')->database_name);"
```

Proceed only when the output is exactly `ems_test_database`. If Docker is unavailable, do not keep retrying; report that verification is blocked. Never run `migrate:fresh`, `db:wipe`, database drops, volume deletion/pruning, or other reset commands. Use additive migrations only. Do not edit `.env` or `.env.docker`, disclose secrets, or rotate/change the running app key as a troubleshooting shortcut. Before applying any migration, inspect it, state the tables/columns it affects, confirm database identity, and explain rollback/data implications.

## Access boundaries

Authorization must be enforced by the backend, not only hidden in the UI. Preserve school, region, teacher assignment, enrollment, and parent-child boundaries. A user must not gain access by changing an ID in a request. Students and parents can see only authorized records and published results. Education Officers remain within their assigned region. Teachers remain within assigned classes/sections and school. System Admin must remain excluded from academic records, attendance, results, and approvals.

## Approved business decisions and constraints

Consult `EMS_REQUIREMENTS_DECISIONS.md` for the authoritative detailed decision record. Key settled rules include:

- System Admin manages accounts/access only. Bootstrap must not use a reusable hard-coded password; do not add a “system owner” fallback or invent a normal admin grant process.
- Record Officers may create student/parent accounts as part of registration, but cannot grant roles or scope. Staff account role/scope changes are reserved to System Admin. Users cannot change their own role or scope. Account creation, role changes, and scope changes require audit records.
- Promotion within a school is distinct from transfer and preserves history. Transfer behavior retains the existing Director review and destination membership rules unless an owner decision changes them.
- Student/parent results are published results only. Incomplete/missing/unpublished marks are not silently converted to zero.
- Transcript and roster outputs are unofficial unless certification rules are separately approved. Private documents remain protected.
- Messaging/announcement abilities follow existing authorization; do not give teachers announcement publishing authority by assumption.
- Regional reports use explicit shared reporting-period mappings and explicit regional-subject mappings, not name matching. CSV must be aggregate-only and omit student names/identifiers. Include coverage/represented counts; do not invent denominator thresholds.
- Enrollment and transfer attribution uses explicit/effective dates and preserves historical school/term attribution. Boundary cases such as a transfer on a reporting-period end date and undated transfer records need an approved policy; do not guess.
- Attendance counts require appropriate session/submission context. Unsubmitted sessions are not absences. Do not show rates without a defensible denominator.

## Implementation areas reported in the project

The existing implementation includes substantial work in these areas: Sanctum login/logout/current-user, profile and password reset/first-login flows; account/access administration and audit history; student registration, enrollment, parent-child links, promotion/transfers; attendance entry and review; assessments/results/grading/review/publication; school and regional reports; dashboards; timetable and exam schedule; assignments/submissions; communication and in-app notifications; protected documents and student ID issuance/replacement; transcripts and exports.

Treat this as a map, not proof that every workflow is complete. Inspect source, routes, policies, screens, and tests for the particular question. Some modules have been implemented and exercised, while others may only have partial coverage or unresolved business rules.

## Current known issues and unfinished decisions

The latest status note available during preparation records a formerly failing set of tests whose source fixes were applied, but the full suite was not rerun afterward. The precise current source and test state must be confirmed before claiming those issues are resolved. The relevant latest work concerned:

1. A regional CSV test expected an old header after represented-student/school coverage fields were added.
2. An archival-report test fixture exceeded a configured maximum; the fixture was corrected to match an 80% threshold.
3. A communication test called a permission helper that the User model does not provide; setup was changed to grant the permission through the role-permission relation.

Lint/Pint reportedly passed for the changed test files; focused and full suite reruns remained outstanding at that snapshot. Historical passing counts are not current verification. Check `EMS_REQUIREMENTS_AUDIT.md` and `EMS_MASTER_PROGRESS.md` for newer entries.

Other known items requiring policy or production validation include:

- Regional report minimum coverage/denominator threshold and the treatment of exact-end-date or undated transfers.
- Whether subjects from different schools can be compared beyond explicit approved mappings and how regional subject identity is governed.
- Formal ranking policy (population, weighting, absences, ties, corrections, publication). Current ranking work is provisional/staff-only and must not be represented as official.
- Account recovery if all System Admin access is lost; no in-app owner bypass is approved.
- Official transcript/report signing, seals, serial numbers, and external verification are not approved as implemented facts.
- External SMS has no configured provider; email delivery depends on real verified configuration.
- Attendance rates and broad statistics need approved denominators.
- End-to-end production readiness, live DB migration compatibility, and a browser demonstration for all roles need current verification.

These are not all necessarily code defects. Some are deliberate scope limits or decisions awaiting the owner.

## Verification history: keep dates and scope clear

Project history contains user-reported results such as 80 tests/676 assertions, 86 tests/727 assertions with three failures, and earlier 46 tests/265 assertions. These are historical snapshots and do not prove the current source passes. A previous local frontend verification compiled the default Angular build but encountered an `EPERM` removing a pre-existing distribution license file; an alternate output directory succeeded. The latest test-fix snapshot above had no post-fix full rerun. Always consult the newest progress entry and rerun when authorized and possible.

Common verification commands, for Dawit to run in PowerShell from `D:\EMS` after the identity check:

```powershell
docker compose exec -e DB_CONNECTION=pgsql -e DB_DATABASE=ems_test_database -e DB_URL= backend php artisan test --compact
docker compose exec frontend npm run build
```

Focused test paths should be copied from current source/docs; do not assume an old test file still exists. These commands are guidance only: Gemini must not run them or state that they passed.

## Role demonstration outline

Use approved, non-production test accounts and data; never publish passwords in documentation. Demonstrate and check backend enforcement for:

1. **Teacher:** assigned-class attendance, assigned-class assessment entry, permitted assignments/messages, own schedule/dashboard.
2. **Record Officer:** student/parent registration, enrollment/records, school attendance/reporting tasks allowed by policy; cannot grant roles or access another school.
3. **Director:** own-school review/approval, school reports and operational oversight; cannot access another school's records.
4. **Student:** own profile, assignments, schedule, protected own records, and published results only.
5. **Parent:** only linked children and only records/results allowed for each child.
6. **Education Officer:** assigned-region aggregate reports and permitted school drill-down; cannot read outside-region data; CSV contains no student identifiers.
7. **System Admin (separate administrative role):** account creation/access administration and audit review only; attempts to view/change academic data must be denied.

Do not use real student private data in a public demo. Validate both allowed and denied cases, not just visible navigation.

## How to continue safely

1. Read `EMS_REQUIREMENTS_AUDIT.md`, `EMS_REQUIREMENTS_DECISIONS.md`, and `EMS_MASTER_PROGRESS.md` first; the progress document is chronological and can contain older snapshots.
2. Check current source, routes, policies, migration ledger, and test results before assuming status.
3. Separate source-level inspection from executed verification and user-reported history.
4. For every proposed change, explain scope, affected files/tables, access impact, and verification plan before Dawit chooses whether to do it.
5. Do not begin coding or make changes. Gemini’s job is to guide Dawit; any implementation must be done by Dawit or a separately authorized coding agent.

## Status confidence

This guide is a context handoff, not a substitute for live inspection. Architecture and decision summaries come from project docs; implementation inventory and latest failure snapshot are based on prior project audit notes. Current database schema/ledger, current full test results, exact Node/PHP versions, Docker availability, production configuration, and complete role-by-role browser behavior were not reverified while preparing this document.

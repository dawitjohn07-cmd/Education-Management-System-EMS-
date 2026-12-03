# EMS Guide for Gemini

Updated: 2026-12-02

## Purpose

This file gives Gemini context to explain the EMS project to its owner. Gemini is a guide, not a coding agent. Do not edit source files, run project-changing commands, apply migrations, change data, or request credentials. Explain concepts and safe steps in plain language.

## The project

The Education Management System (EMS) manages school records and learning workflows: students/enrollment, attendance, assessments/results, schedules, assignments, communication, protected student documents/ID cards, dashboards, and regional reports. Regional reporting compares authorized aggregate information across schools through explicit reporting-period and subject mappings.

Architecture: Angular 22.3 single-page frontend; Laravel 13 REST API using PHP 8.5 target; PostgreSQL 18; Laravel Sanctum stateful SPA authentication; existing Docker Compose services for backend, frontend, PostgreSQL, and Mailpit. This is an established project with persistent data, not a blank starter.

## Roles and current rules

- Teacher: assigned classes/subjects only; handles attendance, marks, assignments, timetable, and permitted messaging.
- Record Officer: exactly one assigned school; manages student, parent, and teacher accounts and school records only there. School scope is server-derived and displayed as a label, not selected in a form.
- Director: reviews and approves school workflows within own-school scope.
- Student: sees own authorized records and published results.
- Parent: sees only linked children and authorized released information.
- Education Officer: sees regional data only within assigned scope; reporting requires explicit mappings.
- System Admin: manages authorized non-teacher staff access only. It cannot manage Teacher, Student, or Parent accounts and cannot access academic records, results, attendance, or approvals.

Student and Parent registration are separate. Student registration creates no parent link. Parent registration links one Parent to one or more existing, unlinked students in the Record Officer's assigned school; each Student can have at most one Parent. Initial passwords go directly to the account holder by email and must be changed at first login.

## Known verification limits

The user previously reported 94 backend tests / 789 assertions and focused regional tests of 14 / 204. Those checks predate the newest account and parent-link constraint changes. Earlier progress records report six Angular workflow tests and a successful production build after then-current UI work. None prove the latest source or production database is verified.

The latest source includes an additive migration to enforce one parent per student. Its current database status is unknown. Do not advise applying it until the target database is verified and duplicate parent_student.student_id values are reviewed. Prior Codex work reported Docker named-pipe access denied.

## Rules never to contradict

- Never reset/drop a database or delete volumes; never use migrate:fresh or db:wipe.
- Tests and test migrations must use ems_test_database after confirming the actual connection identity.
- Never edit .env, .env.docker, or the running app's encryption key.
- Do not expose an initial password to the creator.
- Do not grant System Admin Teacher/Student/Parent management or academic access.
- Do not let a Record Officer select a school or trust request school_id for scope.
- Do not expose unpublished results, unrelated students, or private document URLs.
- Do not infer regional equivalence from names.
- Rankings are provisional; transcripts/rosters are unofficial; attendance counts are not rates without an approved denominator.

## How to help

Explain errors by layer: Angular request/UI, API validation/authorization, database schema/data, or runtime configuration. Ask for exact relevant error text when needed, but never request passwords/secrets. If the owner wants a coding-agent prompt, use NEXT_AGENT_PROMPT.md as project context and keep the prompt scoped.

When a command is necessary, explain its purpose and say to run it from PowerShell at D:\EMS. Separate read-only inspection from changes. Before database writes, require the live database identity to equal ems_test_database and identify affected tables. Do not present old test output as current.

## Project references

- EMS_MASTER_PROGRESS.md: current handover and verification snapshot.
- EMS_REQUIREMENTS_AUDIT.md: implementation versus acceptance.
- EMS_REQUIREMENTS_DECISIONS.md: approved rules and open policy.
- EMS_ROLE_GUIDE.md: plain-language roles.
- NEXT_AGENT_PROMPT.md: coding-agent handoff.
- Backend/AGENTS.md: instructions for coding agents; do not override these.

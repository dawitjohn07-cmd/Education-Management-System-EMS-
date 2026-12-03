# Internship Report: Education Management System

Updated: 2026-12-02

## 1. Introduction

The Education Management System (EMS) is a web application for coordinating school records and learning workflows. It connects enrollment, classroom work, school review, family access, and regional reporting while enforcing role and data boundaries.

## 2. Purpose

EMS aims to keep school information in one system, preserve student enrollment and academic history, support teachers and school leaders, give learners and linked families appropriate access, and provide regional staff with comparable aggregate reports without exposing student identities unnecessarily.

## 3. Technology

- Frontend: Angular 22.3, TypeScript 6, RxJS.
- Backend: Laravel 13 REST API; PHP 8.5 target.
- Authentication: Laravel Sanctum stateful SPA/session authentication with CSRF protection; API authorization is enforced server-side.
- Database: PostgreSQL 18.
- Local orchestration: Docker Compose services for backend, frontend, PostgreSQL, and Mailpit.
- Project verification tools include PHPUnit, Laravel Pint, Angular/Vitest workflow tests, and Angular production builds.

## 4. Roles and purpose

1. **Teacher:** teaches assigned classes, records attendance, enters assessment marks, creates assignments, and works with assigned students.
2. **Record Officer:** maintains records and accounts within exactly one assigned school. Registers Students; separately registers Parents and links eligible students; manages Student, Parent, and Teacher accounts; and supports enrollment, attendance, student documents/IDs, and school reports. The assigned school is shown as a read-only label.
3. **Director:** leads a school, reviews attendance/results/transfers/documents, publishes approved results where permitted, and oversees school operations.
4. **Student:** views personal school information, published results, schedule and assignments; submits assigned work.
5. **Parent:** follows only linked children and their authorized, released information.
6. **Education Officer:** views regional information within assigned scope and uses explicit reporting-period and subject mappings.
7. **System Admin:** manages authorized staff accounts/access. It cannot manage Teacher, Student, or Parent accounts and cannot access academic data, results, attendance, or approvals.

## 5. How the roles relate

A Record Officer registers a student and enrollment without parent details. In a separate action, the officer creates a Parent account and links existing eligible students. One Parent can link to multiple Students; each Student can link to at most one Parent. Teachers work with assigned sections. Directors review school submissions before results are released. Students and Parents see only authorized information. Education Officers see aggregate regional information built from explicit mappings. System Admin administers access separately from education work.

## 6. Main modules

Source includes authentication/profile, account access and audit, school structure, enrollment/promotion/transfer, attendance, assessments/grading/results, timetables/exam schedules, assignments/submissions, announcements/messages/notifications, documents/ID cards, transcripts, dashboards, school reports, and regional reports/exports.

Regional periods and subjects are mapped explicitly. Regional averages are student-weighted over eligible published results; missing/incomplete/unpublished marks are excluded, not zero. Enrollment counts are a separate as-of-period snapshot. Historical marks remain attributed to the school and term where earned. Regional exports are aggregate-only.

## 7. Authentication and account safety

Sanctum authenticates the Angular SPA through Laravel's stateful session and CSRF mechanism. Backend authorization is required even when navigation hides an action. Public self-registration is not an approved workflow. The bootstrap seeder establishes the initial System Admin interactively without a reusable source password. New account holders receive their initial password directly by email and must change it on first sign-in. The creator does not receive that secret. External mail delivery requires separate configuration and verification.

## 8. Data protection

School and regional operations are server-scoped. Teachers are limited by assignments; Students by their own record/enrollment; Parents by explicit parent-child links. Documents are accessed through protected routes. Students and Parents do not see unpublished marks or unrelated records. System Admin is denied academic routes. Account changes create audit events, which are read-only in the account UI.

## 9. Current status and limitations

Core module source and feature tests exist. Historical user-reported results include 94 backend tests / 789 assertions and focused regional tests with 14 tests / 204 assertions. These predate the newest account and parent-link constraint changes. A prior Codex record reports six Angular workflow tests and a successful build after then-current UI work. The latest source has not been fully rerun in this documentation pass. Current database migration status, external email delivery, and complete role-by-role browser acceptance remain unverified.

Migration 2026_12_02_000001_limit_parent_student_to_one_parent.php is in source and adds a unique index to parent_student.student_id. Its current status is unknown. Review duplicate links and confirm the intended database before applying it.

Open matters include administrator recovery, official ranking, official transcript/certification, regional report denominator/coverage, exact transfer-on-period-end attribution, subject equivalence beyond explicit mapping, external notification delivery, attendance-rate denominators, and parent comparisons. See EMS_REQUIREMENTS_DECISIONS.md.

## 10. Demonstration path

1. Sign in as Record Officer; confirm the assigned school is a label. Register/enroll a student without parent details.
2. Separately register a parent and link one or more currently unlinked students from that school.
3. Manage a teacher from the Record Officer school workspace; verify another school is inaccessible.
4. Sign in as Teacher; enter assigned-class attendance/results and publish assignments for the assigned class.
5. Sign in as Director; review attendance/results, publish an approved result, and verify other-school records are denied.
6. Sign in as Student and Parent; confirm own/linked-child access and published-only results.
7. Sign in as Education Officer; configure explicit mappings and view regional aggregates only within scope.
8. Sign in as System Admin; manage permitted staff and inspect account audit, then confirm academic/student/teacher/parent endpoints are denied.

## 11. Verification and safety

This report does not certify runtime readiness. Before database-backed tests, verify the active database is exactly ems_test_database. Preserve ems_database and all volumes. Never run destructive reset commands or change live environment keys. See EMS_MASTER_PROGRESS.md for the current handover.

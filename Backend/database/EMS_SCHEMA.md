# EMS Database Schema Guide

Laravel migrations in Backend/database/migrations are authoritative. This file summarizes logical relationships; it is not a live schema inspection.

## Identity and authorization

- users stores login identities; role-specific tables store Student, Parent, Teacher, and Education Officer profiles.
- roles, permissions, role_user, and permission_role define role and permission assignments.
- regions contain schools; school membership scopes school staff.
- parent_student links Parent profiles to Students. Approved cardinality is one Parent to many Students and at most one Parent per Student. Migration 2026_12_02_000001_limit_parent_student_to_one_parent.php adds a unique index on parent_student.student_id. Its current migration status is not verified; existing duplicates must be reviewed before applying it.

## Academic structure and history

- Schools own academic years, terms, grade levels, classes/sections, and local subjects.
- Student enrollment records link a student to academic year/class/section. Enrollment history supports promotion and transfer.
- Teacher assignments connect teachers to sections and subjects and limit attendance/assessment access.
- Historical marks remain linked to the enrollment, school, term, and subject where earned; mutable current-school fields must not rewrite historical ownership.

## Main workflow data

- Attendance sessions/records preserve session state, enrollment, and submit/review metadata; teacher attendance is separate.
- Assessments, result batches, marks, grading scales, workflow events, corrections, and mark changes support entry, review, publication, and audit.
- Mobility requests preserve promotion/transfer workflow history.
- Timetable/exam schedule, assignment/submission, announcements/messages, protected documents, ID cards, and account-audit records are introduced by later migrations.
- Regional reporting periods, regional subject catalog, school term mappings, school-subject mappings, and audit events are separate tables. They explicitly map local periods/subjects to shared regional definitions; labels are not implicitly matched.

## Migration and data safety

Regional reporting migration precedes the regional subject catalog migration because the catalog depends on regional reporting tables. The parent uniqueness migration is additive and changes only parent_student by adding one unique index. Verify actual tables/indexes and the migration ledger in the intended database before any migration. Historic user-reported results are summarized in EMS_MASTER_PROGRESS.md; they are not current inspection.

Tests must use ems_test_database after confirming current_database(). Never run migrate:fresh, db:wipe, database drops, or volume resets. Preserve ems_database and all data.

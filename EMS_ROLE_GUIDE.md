# EMS Role Guide

Updated: 2026-12-02

## What the roles mean

EMS has six education roles plus a system-administration role. A role describes the work an account may perform. The backend also checks school, region, teacher assignment, enrollment, and parent-child relationships. A menu item never replaces server authorization.

| Role | Purpose |
|---|---|
| Teacher | Teach assigned classes and record classroom work. |
| Record Officer | Maintain student and school records for one assigned school. |
| Director | Review school work and oversee school operations. |
| Student | View and complete the learner's own school work. |
| Parent | Follow only children linked to the Parent account. |
| Education Officer | Review regional information within an assigned region/scope. |
| System Admin | Manage authorized staff accounts/access; no academic duties. |

## Teacher

Teachers work with assigned sections, subjects, and students. They can record assigned-class attendance, prepare assessments and enter marks, create class assignments, review permitted student work, view their schedule, and use authorized messaging. A Teacher cannot cross school or assignment boundaries, approve/publish final results, or publish school-wide announcements under current rules.

## Record Officer

A Record Officer is assigned exactly one school by an administrator. The server derives that school from the user's active assignment. The page should show its name as a read-only label, not a school chooser. A Record Officer cannot assign roles or change school/region scope.

The Record Officer can register and enroll Students, separately register Parents and link existing eligible students, manage Student/Parent/Teacher accounts in that school, maintain permitted student records and IDs, promote a student within the same school, record attendance, support school operations, and use authorized school reports. Parent registration can link one Parent to several Students; each Student may link to at most one Parent. Teacher management is a Record Officer responsibility, not a System Admin responsibility.

## Director

A Director oversees one school. This role reviews submitted attendance and results, publishes approved results where allowed, reviews transfers and student documents, oversees schedules and school communication, and views authorized school reports. Regional term/subject mapping is limited to the Director's own school. Directors do not manage staff access assignments.

## Student

Students can view their own published results, authorized attendance history, timetable, assignments, submissions, and permitted documents/ID information. They can submit assigned work and manage ordinary profile/password details. They cannot see another learner's records or unpublished marks, or change their role, school, enrollment, marks, or attendance.

## Parent

A Parent account is linked to one or more Students during the separate Parent registration workflow. Parents can select only their linked children and see the information authorized for them, including published results and permitted attendance, schedule, assignment, and record information. Parents cannot search unrelated students, see unpublished marks, private staff notes, welfare/disciplinary details, or cross-student comparisons.

## Education Officer

An Education Officer supports regional oversight. This role can view authorized aggregate reports and manage regional periods/subject catalogs where scope and permissions allow. Regional reporting includes only explicitly mapped periods and subjects; similar labels do not prove equivalence. School drill-down is allowed only within scope. Regional CSV exports omit student identifiers.

## System Admin

A System Admin administers authorized staff accounts and assigns permitted staff roles and school or regional access. It may activate/deactivate or delete eligible staff accounts under audit and history safeguards. It cannot manage Teacher, Student, or Parent accounts and cannot view/change attendance, results, academic records, or approvals. It cannot change its own role or scope. Initial setup uses the interactive bootstrap seeder; there is no separate owner account or reusable password in source.

## How roles work together

1. A Record Officer registers a Student without parent information and enrolls the learner in the assigned school.
2. Separately, the Record Officer registers a Parent and links only existing, currently unlinked students from that school.
3. Teachers record attendance, assessments, marks, and assignments for assigned classes.
4. The Director reviews school submissions and publishes approved results.
5. Students and linked Parents see their authorized information after release.
6. Education Officers review regional summaries built from explicit mappings.
7. System Admin manages staff access; the account audit shows who changed what and when. The admin does not join academic workflows.

## Important terms and limits

- **Promotion:** move a learner forward within the same school while retaining enrollment history.
- **Transfer:** a separate school-mobility workflow with review.
- **Published result:** result released after required review.
- **Regional mapping:** explicit link from a school's period/subject to a regional equivalent.
- Rankings are provisional and staff-only. Transcripts and rosters are unofficial. Attendance reports are counts unless an approved denominator defines a rate. Ambiguous transfer attribution on a reporting-period end date is flagged/excluded. Missing/incomplete/unpublished marks are not zero. External email delivery must be verified; no SMS provider is part of the current system.

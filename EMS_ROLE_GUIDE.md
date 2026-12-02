# EMS Role Guide

## Purpose

This guide explains who uses the Education Management System (EMS), why each role exists, and what each person can do. It is written for school staff, families, learners, and administrators.

EMS has seven roles: six education roles and one system administration role. Each account has an approved school or regional scope. A role does not give access to every school or every student's information. The menu only helps people find pages; the server still checks permissions and access boundaries.

## Roles at a glance

| Role | Who this person is | Main purpose |
|---|---|---|
| Teacher | A teacher assigned to classes or subjects | Teach, record attendance, prepare assessments, and manage assigned class work |
| Record Officer | A school's records and operations staff member | Register students, maintain enrollment and school records, and support school operations |
| Director | A school leader | Review and approve school work and oversee school operations |
| Student | A learner with an EMS account | View their own school information and complete assigned work |
| Parent | A parent or guardian linked to students | Follow only their linked children's school information |
| Education Officer | An education office user assigned a region or other approved scope | Review regional summaries and manage regional reporting setup |
| System Admin | An account and access administrator | Create/manage authorized non-teacher staff accounts and their access scope; cannot manage teachers, students, or parents and has no academic-record access |

## Teacher

**Who and why:** A Teacher works directly with learners in assigned classes or subjects. Teachers need tools for daily classroom work, while school leaders retain review and publishing duties.

**In EMS, a Teacher can:**

- Record attendance for assigned sections.
- Create assessments and enter or submit marks for assigned classes.
- Create and manage assignments for their assigned class work; students can submit work through EMS.
- View their authorized timetable and permitted student/class information.
- Use role-appropriate communication, including direct messages allowed by assignment and participant rules.

**Limits:** A Teacher cannot use one assignment to access another school's learners; cannot approve or publish final results; and cannot publish school-wide announcements under the current approved rules.

## Record Officer

**Who and why:** A Record Officer maintains student records and supports school administration. This role keeps registration, enrollment, and records organized so teachers and school leaders can rely on them.

**In EMS, a Record Officer can:**

- Register students and enroll them in the correct school, year, class, and section.
- Register students without parent fields or parent links.
- In the separate parent-registration workflow, create a parent account and link it to one or more existing students at the Record Officer's assigned school, provided each student is not already linked to a parent. One student may have at most one linked parent account.
- Create, edit, and delete teacher accounts within the assigned school under the account-management rules.
- Manage permitted student documents and issue student ID cards within the school scope.
- Promote students within the same school while preserving prior enrollment history.
- Start a transfer request under the current transfer workflow.
- Record attendance, manage permitted school academic setup and timetables, and view school reports.
- Publish school announcements where allowed.

**Limits:** A Record Officer cannot assign staff roles or grant school/region access, approve a transfer request, or approve/publish final results. Their assigned school is fixed; they cannot choose or change it. A promotion is within the same school; it is not a transfer. Access stays within that assigned school.

## Director

**Who and why:** A Director leads a school and reviews work that needs school-level oversight. This helps ensure important records and results are checked before they are finalized or shared.

**In EMS, a Director can:**

- Review and approve submitted attendance and assessment results where the workflow requires it.
- Publish approved results when permitted by the workflow.
- Review result corrections, student transfers, and student documents within their school authority.
- Review timetable work and oversee school academic setup.
- Publish school announcements and view authorized school reports.
- Map their own school's terms and subjects to approved regional reporting periods and subjects where allowed.

**Limits:** A Director's authority is limited to the assigned school. Regional mapping is limited to that school; regional-wide reporting-period and subject-catalog management belong to an Education Officer with the proper scope. A Director does not manage staff accounts or access scope.

## Student

**Who and why:** A Student is a learner linked to a student record and enrollment. The role gives learners a safe way to follow their own school work.

**In EMS, a Student can:**

- View their own published results, authorized attendance history, and approved schedule.
- View assignments available to their active enrollment and submit work where allowed.
- View their own permitted documents and ID-card information through protected pages.
- Update ordinary profile details and change their password.

**Limits:** A Student can see only their own information. Students cannot see unpublished results, other students' records, or staff-only ranking previews. They cannot change their role, school scope, enrollment, marks, or attendance.

## Parent

**Who and why:** A Parent is a parent or guardian linked to one or more student records. This role lets families follow their own children's school information without exposing other learners.

**In EMS, a Parent can:**

- Select and view only children linked to their account.
- View those children's published results, authorized attendance history, schedules, and available assignments.
- View permitted student records through protected pages.
- Use role-appropriate school communication and update their own profile or password.

**Limits:** Parents cannot look up unrelated students. They see published results only, not draft or unpublished marks. Private teacher notes, welfare or disciplinary information, and cross-student comparisons are not part of the approved parent view.

## Education Officer

**Who and why:** An Education Officer is a regional education staff member with an assigned region or another specifically approved scope. The role supports oversight across schools while protecting each school's data.

**In EMS, an Education Officer can:**

- View authorized regional assessment summaries and aggregate reports.
- Manage regional reporting periods and the regional subject catalog within their assigned scope and permissions.
- Review represented student/school counts and report warnings about inclusion or coverage.
- Use a school drill-down only where the backend permits it within their scope.

**Limits:** An Education Officer cannot access schools or regions outside their assigned scope. School terms and subjects must be explicitly mapped to regional equivalents; similar names alone do not prove equivalence. Regional CSV exports are aggregate-only and contain no student names or identifiers. Missing, incomplete, unpublished, or unavailable marks are not treated as zero. Ambiguous transfer dates may be flagged and excluded rather than guessed.

## System Admin

**Who and why:** A System Admin is trusted to manage staff accounts and access. This is an account-administration role, not a school leadership or academic role.

**In EMS, a System Admin can:**

- Create staff accounts and assign/change permitted staff roles and school or regional scope.
- Create and manage teacher accounts as staff accounts under the existing scope and audit safeguards.
- Activate or deactivate staff accounts where allowed.
- Review who changed an account, which account was affected, what changed, and when.
- Ensure new account holders set their own password at first sign-in.

**Limits:** System Admin access is for accounts and access only. It does not include student results, attendance, academic records, school approvals, or regional academic reporting. An administrator cannot change their own role or scope. Audit history is read-only and cannot be edited or deleted through the account-management interface. The initial System Admin is established through the approved bootstrap process; there is no separate system-owner role or public self-registration.

## How work moves between roles

1. **A student joins:** A Record Officer registers and enrolls the student without parent information. Separately, the officer registers a parent and links that parent to one or more existing, unlinked students. Each student may have only one linked parent account. New users set their own password at first sign-in.
2. **Teaching happens:** A Teacher records attendance, prepares assessments, enters marks, and creates work for assigned classes.
3. **School review happens:** A Director reviews submitted work and approves or publishes results under the relevant workflow. An authorized Director also reviews transfer requests.
4. **Families follow progress:** Students and linked Parents see authorized records and published results.
5. **Regional oversight happens:** An Education Officer uses explicit period and subject mappings to review aggregate information within their scope.
6. **Access is maintained:** A System Admin manages authorized staff accounts and access, excluding teachers, then reviews the read-only audit history. Record Officers manage teacher accounts within their assigned school.

## Plain-English terms

- **School scope:** The school or schools a staff account is allowed to work with.
- **Region scope:** The region an Education Officer is allowed to review or manage.
- **Published result:** A result that completed the required review and is released for student/parent viewing.
- **Promotion:** Moving a student forward within the same school while keeping the old enrollment as history.
- **Transfer:** Moving a student's school enrollment through a separate request and review process.
- **Audit event:** A read-only record of who changed an account or its access, what changed, and when.
- **Regional mapping:** An explicit approved link between a school term/subject and a regional reporting period/subject.

## Current limits to remember

- Rankings are a provisional staff preview, not an official published ranking.
- Transcripts and rosters are unofficial unless a future approved process adds certification.
- Attendance reports show counts and enrollment snapshots. Do not call them rates unless a valid denominator is defined.
- The school responsible for a transfer effective exactly on a regional reporting-period end date is not yet decided; ambiguous attribution is flagged/excluded rather than guessed.
- Email depends on verified configuration. No external SMS provider is part of the current implementation.

## Source basis

This guide reflects the source and approved decisions through 2026-12-02. It describes intended role access but does not claim that the latest account workflows or the reported parent-route integration have been runtime-verified. Update it when permissions or approved business rules change.

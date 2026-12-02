# Internship Project Report: Education Management System (EMS)

**Project:** Education Management System  
**Project location:** `D:\EMS`  
**Report date:** 30 November 2026  
**Prepared for:** Internship learning and project handover  
**Report basis:** Current source code and project documentation. This report describes the design and implementation found in the repository; it is not a production certification.

## Abstract

The Education Management System (EMS) is a web application for managing important school activities in one place. It connects school administration, classroom work, student and parent access, and regional reporting. The system is built around seven roles: Teacher, Record Officer, Director, Student, Parent, Education Officer, and System Admin.

The frontend is an Angular single-page application. It communicates with a Laravel REST API. The API stores structured information in PostgreSQL and applies authentication, role permissions, school or regional scope, and workflow rules on the server. The application includes workflows for student registration and enrollment, attendance, assessments and results, timetables, assignments, communication, student records and ID cards, and school/regional reports.

EMS is an existing, actively developed project. Some workflows have source code and tests; the project is not yet fully production-verified. This report explains the system and also states what has not been verified so that an intern or reviewer does not mistake a design description for a test result.

## 1. Introduction

### 1.1 Background

Schools work with many connected records. A student's enrollment affects which class and section the student belongs to. That enrollment affects which teacher can record attendance or marks. A school leader needs to review submitted records. Students and parents should see the appropriate information after it is released. Regional staff need comparable summaries across schools, but those summaries must respect each school's records and regional boundaries.

When these activities are managed in disconnected records or by informal handoffs, staff may repeat work, lose history, or share information with people who should not see it. EMS is intended to make those workflows easier to follow while keeping access limited to the user's role and authorized scope.

### 1.2 Project purpose

EMS provides a shared digital workspace for school administration and learning operations. It gives each user a role-specific view, connects school workflows, and keeps important actions traceable.

### 1.3 Main objectives

- Maintain student identity, enrollment, school progression, and transfer history.
- Support teachers in recording attendance, preparing assessments, and managing class assignments.
- Provide school review and approval steps before selected results or records are finalized.
- Let students and linked parents see information they are authorized to access.
- Give regional education staff aggregate reporting within an explicitly assigned region.
- Protect private student documents and maintain account and workflow audit records.
- Centralize staff account setup while preventing users from granting themselves roles or wider access.

## 2. Scope and system overview

EMS is a school management and education records application. Its scope covers:

- Authentication, profiles, password reset, first-login password setup, and staff account access management.
- Student registration, enrollment, promotion, and transfer requests/reviews.
- Daily, periodic, and homeroom attendance workflows and review.
- Assessments, mark entry, grading scales, result review, correction requests, publication, student results, and reports.
- School timetables and exam schedules.
- Assignments, submissions, and teacher review/grading.
- School announcements, direct messages, and in-app notifications.
- Protected student documents, ID cards, unofficial transcripts, and roster/report outputs.
- Regional reporting with explicit school-term and school-subject mappings.

EMS is not an open public-registration system. It is not intended to let users access any school by changing an ID in a URL. It is also not yet an official ranking or certification platform: rankings remain provisional, transcripts/rosters are unofficial, and external SMS delivery is not implemented.

## 3. Users and roles

EMS has seven roles. Six are education roles; System Admin is a separate account/access role. Permissions are checked by the backend and are also limited by school membership, teacher assignments, regional access, student enrollment, or parent-child links.

### 3.1 Teacher

**Who:** A teacher working with assigned classes, subjects, or sections.

**Why needed:** Teachers do the daily classroom work and need a reliable way to record what happens in their assigned classes.

**Typical work in EMS:**

- Record attendance for assigned sections.
- Create assessments and enter/submit marks for assigned students.
- Create and manage assignments for assigned class work.
- View an authorized timetable and student/class information.
- Communicate with permitted participants under assignment and school rules.

**Boundaries:** Teachers cannot access other schools through a class assignment. They do not approve or publish final results and cannot publish school-wide announcements under the approved rules.

### 3.2 Record Officer

**Who:** A school records or operations staff member.

**Why needed:** Student records and enrollment must be kept accurate so that teaching, reporting, and family access use the correct information.

**Typical work in EMS:**

- Register students and enroll them in the right school, academic year, class, and section.
- Register and enroll students without parent data or parent links. In a separate workflow, register a parent and link that account to one or more already registered students who do not already have a linked parent. Each student may link to at most one parent account.
- Create, edit, and delete teacher accounts within the Record Officer's assigned school, subject to authorization and safe-deletion rules.
- Maintain permitted student records and documents, issue ID cards, and support school operations.
- Promote a student within the same school while preserving the prior enrollment as history.
- Initiate a student transfer request under the current transfer workflow.
- Record school attendance, manage permitted school setup and schedules, and use school reports.
- Publish school announcements where permitted.

**Boundaries:** A Record Officer cannot assign staff roles or grant school/region access. A Record Officer cannot approve a transfer request or approve/publish final results. Promotion is within one school; it is not a transfer. Access remains within assigned school scope.

### 3.3 Director

**Who:** A school leader with authority for an assigned school.

**Why needed:** Some school records require review so errors can be caught before results or operational decisions are finalized.

**Typical work in EMS:**

- Review submitted attendance and assessment results where the workflow requires it.
- Approve and publish results when allowed by the workflow.
- Review result correction requests, student transfers, and student documents within school scope.
- Review timetable work, oversee academic setup, publish school announcements, and view school reports.
- Map their own school's terms and subjects to approved regional reporting periods/subjects where authorized.

**Boundaries:** The Director's school scope does not authorize access to unrelated schools. Regional term/subject mapping is limited to the Director's school. System Admin manages staff accounts and access scope.

### 3.4 Student

**Who:** A learner linked to a student record and enrollment.

**Why needed:** Students need to see their own learning information and complete assigned work without browsing other learners' private records.

**Typical work in EMS:**

- View their own published results, authorized attendance history, and approved schedule.
- View assignments for their active enrollment and submit work where allowed.
- View their own permitted documents or ID-card information through protected pages.
- Update ordinary profile information and change their password.

**Boundaries:** A Student sees only their own authorized information. Unpublished results and staff-only ranking previews are not visible to students. Students cannot edit role, school scope, enrollment, marks, or attendance records.

### 3.5 Parent

**Who:** A parent or guardian account linked to one or more student records.

**Why needed:** Families need to follow their own children's school information while the privacy of other students is protected.

**Typical work in EMS:**

- Select and view only students linked to their parent account.
- View linked children's published results, authorized attendance history, schedules, and available assignments.
- View permitted student records through protected pages.
- Use allowed school communication and manage their own profile/password.

**Boundaries:** Parent access is based on the parent-child relationship. A Parent cannot search for unrelated students, see unpublished results, private teacher notes, or cross-student comparisons.

### 3.6 Education Officer

**Who:** An education office user whose access is assigned to a region or another specifically approved scope.

**Why needed:** Regional education staff need to review comparable summaries across schools without receiving unrestricted access to all school data.

**Typical work in EMS:**

- View authorized regional assessment summaries and aggregate reports.
- Manage regional reporting periods and the regional subject catalog within assigned scope and permissions.
- Review represented student/school counts and explanations of report coverage.
- Use a school drill-down only when the backend permits it within the officer's scope.

**Boundaries:** The Education Officer cannot access unrelated regions. Regional comparisons depend on explicit mappings, not similar school labels. Regional CSV exports are aggregate-only and omit student names/identifiers. Missing, incomplete, unpublished, or unavailable results are excluded rather than treated as zero.

### 3.7 System Admin

**Who:** A trusted administrator for staff accounts and access.

**Why needed:** EMS needs a controlled person who can create staff accounts and assign the correct staff role and school/region access.

**Typical work in EMS:**

- Create staff accounts and assign/change permitted roles and access scope.
- Create and manage teacher accounts as staff accounts under the account-management safeguards.
- Activate or deactivate staff accounts where allowed.
- Review read-only account audit history.
- Ensure newly created accounts set their own password at first sign-in.

**Boundaries:** System Admin is an access-management role only. It cannot view student results, attendance, academic records, school approvals, or regional academic reports. A System Admin cannot change their own role or scope. Audit history cannot be edited or deleted through the account-management interface. The project does not define a separate system-owner role or public self-registration.

## 4. How the roles work together

The roles have different responsibilities in shared workflows. They are not a general supervisor chain: each user may act only within the permissions and scope assigned to their account.

```mermaid
flowchart LR
    SA[System Admin] -->|Creates staff accounts and assigns scope| Staff[Teacher, Record Officer, Director, Education Officer]
    RO[Record Officer] -->|Registers and enrolls without parent fields| ST[Student]
    RO -->|Separately registers parent and links existing unlinked students| PA[Parent]
    PA -.->|One parent may link multiple students; each student has at most one parent| ST
    T[Teacher] -->|Records attendance and submits marks| D[Director]
    D -->|Reviews and publishes approved results| ST
    ST -->|Authorized published information| PA
    SCH[Mapped school data] -->|Aggregate regional reporting| EO[Education Officer]
    SA -->|Reviews account audit history| AUDIT[Read-only account audit]
```

### Example end-to-end school cycle

1. A Record Officer registers and enrolls a learner without parent fields. Separately, the officer registers a Parent and links the account to one or more existing, unlinked Students; each Student may have at most one linked Parent account.
2. The learner is placed in a school class and section for the correct academic year. A parent-child link is recorded if a parent account is associated.
3. A Teacher works with assigned classes, records attendance, creates assessments, enters marks, and publishes class assignments.
4. Submitted attendance/results go through the applicable school review. A Director reviews and approves/publishes results where the workflow requires it.
5. The Student sees their own published results and assigned work. The Parent sees only the linked child's permitted and published information.
6. An Education Officer uses explicit regional period and subject mappings to review aggregate information within the assigned regional scope.
7. A System Admin manages staff access separately and can review the audit events created by account changes. The System Admin does not join the academic approval chain.

## 5. Conceptual data relationships

The database uses relational records and foreign-key relationships. The following describes the main concepts; it is not a complete schema listing.

| Concept | Relationship in the system |
|---|---|
| User account | A user can have one or more roles and school memberships. Role-permission relationships determine allowed actions. Some users also have a Student, Parent, Teacher, or Education Officer profile. |
| Region and school | A region contains schools. A school is the main boundary for school operations and belongs to a region. |
| School and academic structure | A school has academic years, terms, grade levels/classes, sections, and school subjects. Classes/sections are associated with an academic year. |
| Student and enrollment | A student has enrollment history. Each enrollment links the student to an academic year, class, and section. Promotion adds/updates progression while preserving historical enrollment information. |
| Parent and student | A Parent profile can link to multiple students. A student can link to at most one parent account. Parent views rely on this relationship. |
| Teacher and assignment | A Teacher profile belongs to a school. A teacher assignment links the teacher to a class-subject/section, and controls teaching access to relevant students and work. |
| Attendance and assessment | Attendance sessions belong to school/year/section and contain records tied to student enrollments. Assessments and marks also point back to the school/year/class/section and their review/publication records. |
| Assignments and messages | Assignments belong to a class/school context and connect to student submissions. Messages and announcements retain school, audience, or participant context. |
| Student records | Documents and ID cards belong to a student and school. File access is through protected routes rather than public file URLs. |
| Regional reporting | A region has reporting periods and regional subjects. School terms and school subjects are explicitly mapped to them. Mapping and reporting actions have audit records. |
| Audits | Account and regional audit events record the actor, affected record, action, values, and time according to their workflow. Account audit viewing is read-only in the administration interface. |

Historical school/year/term attribution matters. A student's current school must not be substituted for the school where an old result was earned. Regional comparisons use explicit mappings so different local calendars or subject names are not assumed to mean the same thing.

## 6. Application architecture

EMS separates the user interface, API, and database:

```mermaid
flowchart LR
    U[User browser] -->|Uses screens and forms| FE[Angular 22 SPA]
    FE -->|JSON API requests and session cookies| API[Laravel 13 REST API]
    API -->|Eloquent queries and transactions| DB[(PostgreSQL 18)]
    API -->|Protected document responses| FE
    FE -.->|Local development proxy / CORS and Sanctum stateful setup| API
```

### Frontend

The Angular application is under `frontend/`. It uses standalone components and lazy-loaded routes, Angular Router guards for page navigation, Angular `HttpClient` for API calls, reactive/template-driven forms, RxJS for asynchronous requests, signals for local state, and SCSS for styling. The frontend presents role-appropriate menus but does not make the security decision; the API does.

### Backend

The Laravel application is under `Backend/`. API routes are grouped by domain, including authentication, accounts, students, attendance, assessment/results, timetables, assignments, communication, student records, and regional reporting. Controllers handle requests, request validation checks input, Eloquent models represent records and relations, policies and middleware enforce access, and services/controllers implement workflows.

### Database

PostgreSQL stores accounts, roles/permissions, schools and regions, academic structures, student enrollments, teacher assignments, attendance, assessments/results, schedules, assignments, communication, student records, and audit histories. Laravel migrations define schema changes. Migration history and existing data must be preserved; destructive resets are not part of the approved workflow.

### Local services

The Compose project defines three services: `backend`, `frontend`, and `postgres`. The local development addresses documented by the project are `http://localhost:8000` for the Laravel service and `http://localhost:4200` for Angular. The `/up` endpoint on port 8000 is a Laravel health check; it is not the Angular EMS landing page.

## 7. Technologies and development tools

| Technology/tool | Project declaration | What it is used for |
|---|---|---|
| Angular | 22.3 package range | Browser application, routes, forms, and screens |
| TypeScript | 6.0 package range | Typed frontend code |
| RxJS | 7.8 package range | Asynchronous HTTP and workflow streams |
| SCSS | Angular component/global styling | Layout and visual design |
| Laravel | 13.17 package range | Backend REST API, middleware, validation, Eloquent, and workflows |
| PHP | README target: 8.5 | Runs the Laravel backend |
| Laravel Sanctum | 4.5 package range | Stateful first-party SPA authentication |
| PostgreSQL | 18 target/image | Relational application database |
| Docker Compose | Existing project configuration | Runs frontend, backend, and PostgreSQL services together |
| Composer | PHP dependency manager | Installs PHP packages from the lock file |
| Node.js and npm | Node 22 image in Compose; README documents supported Node lines | Installs/runs Angular dependencies and builds the frontend |
| Angular CLI | `@angular/cli` package | Starts the development server and builds Angular |
| PHPUnit | 12.5 package range | Backend automated tests |
| Laravel Pint | 1.27 package range | PHP formatting |
| Laravel Boost | 2.10 development dependency | Laravel development guidance/tools; not a user-facing runtime feature |
| Git | Project repository | Source control and change history |

These versions are read from project declarations. The operating environment was not revalidated while writing this report, so the declarations should not be read as proof that every running container currently has precisely those versions.

## 8. Authentication: what it uses and how it works

### 8.1 Authentication method

The Angular single-page application uses **Laravel Sanctum in stateful SPA mode**. For this first-party browser application, login is based on a Laravel session and secure browser cookies, with a CSRF token. The frontend does not store a bearer API token in local storage as its login mechanism.

The backend enables Sanctum's stateful API middleware in `Backend/bootstrap/app.php`. Authenticated API routes use `auth:sanctum`, followed by middleware for first-login password setup and the System Admin boundary. The frontend's HTTP interceptor sends browser credentials and includes the `X-XSRF-TOKEN` header when the CSRF cookie is present.

### 8.2 Sign-in sequence

```mermaid
sequenceDiagram
    actor User
    participant Browser as Angular browser app
    participant API as Laravel API
    participant Session as Laravel session
    User->>Browser: Enters email and password
    Browser->>API: GET /sanctum/csrf-cookie
    API-->>Browser: Sets CSRF cookie
    Browser->>API: POST /api/auth/login with credentials and CSRF token
    API->>API: Verify credentials and active account
    API->>Session: Regenerate authenticated session
    API-->>Browser: Return account profile and roles as JSON
    Browser->>API: Later API requests include session cookie and CSRF header
    API->>API: Check Sanctum session, role, permission, and data scope
```

### 8.3 Login and account protections

- Login is handled by the Laravel `web` session guard after Sanctum's stateful middleware recognizes the first-party SPA request.
- The backend verifies the password and rejects an inactive account. It regenerates the session after login.
- The Angular app calls `/sanctum/csrf-cookie` before login and password-reset submissions. Its credential interceptor sends cookies and the XSRF header for API requests.
- Public self-registration is not available. A System Admin manages authorized staff accounts, but cannot manage teachers, students, or parents. A Record Officer manages student, parent, and teacher accounts only within the assigned school. Student registration and parent registration are separate: the parent workflow links one or more existing unlinked students, while student registration creates no parent account or link. Each student may be linked to only one parent account.
- Newly created accounts are required to set their own password before normal EMS use. The backend middleware allows only the necessary current-user/password/logout operations during this step.
- Password reset and email verification routes are provided. Authentication endpoints are rate limited in the API route definitions.
- Logout ends the session, invalidates it, and regenerates the CSRF token.
- The login/session design is for the first-party SPA. Any future third-party API client would need its own reviewed authentication design.

### 8.4 Authorization after sign-in

Authentication answers, “Who is signed in?” Authorization answers, “What may this user do, and to which records?” EMS uses both role/permission checks and record-level scope checks.

- Role and permission definitions are seeded in `EmsAccessControlSeeder` and attached through role/permission relationships.
- Angular route guards and role-filtered menus improve navigation, but they are not a security boundary.
- Laravel middleware, policies, and controller/service checks enforce API permissions and school/region/student relationships.
- Teachers are constrained by teaching assignments and active school membership.
- Record Officers and Directors are constrained by active school access and workflow permission.
- Students are constrained to their own record; Parents to linked children.
- Education Officers are constrained by their assigned access level and region/scope.
- A System Admin is restricted to account/access management and ordinary account profile operations, not academic records.

## 9. Security, privacy, and integrity principles

1. **Least privilege:** Give each user only the role and scope needed for their work.
2. **Server-side authorization:** Do not rely on a hidden menu item to protect data; the API must reject unauthorized requests.
3. **School and region isolation:** Never trust a submitted school, region, student, class, or section ID without checking its relationship to the signed-in user.
4. **Parent-child privacy:** Parent access comes from an explicit student-parent link.
5. **Published results:** Students and Parents see released results only. Unpublished or incomplete marks are not silently changed into zeroes.
6. **Protected files:** Private documents are served through authorized routes, not a public URL.
7. **Auditability:** Account access changes and important reporting mappings are recorded so a reviewer can see who acted and when. Account audit entries are read-only in the administration interface.
8. **History preservation:** Enrollment, promotion, transfer, and historical results need to preserve where and when the event occurred.
9. **Safe data operations:** Automated tests must use `ems_test_database`, not `ems_database`. Never reset application data or remove Docker volumes as a test shortcut.

## 10. Project status and verification

### 10.1 Implemented areas

The source tree contains implementations for authentication/profile workflows, account/access management, student registration/enrollment/mobility, attendance, assessment/results, regional reporting, timetables/exams, assignments, communication/notifications, documents/ID cards, transcripts, dashboards, and school-level reports. Related feature tests are present for many of these workflows.

“Implemented in source” does not mean every requirement is covered, all browsers are checked, or production behavior is verified.

### 10.2 Latest documented verification

The latest backend checkpoint recorded in `EMS_REQUIREMENTS_AUDIT.md` is **86 passed, 3 failed, 727 assertions** in the full suite, before three test-only corrections were rerun. The recorded fixes addressed an outdated regional CSV header expectation, an invalid archival-report fixture mark, and a communication test using a nonexistent permission helper. The documentation says those corrections were not followed by a full suite rerun at that checkpoint. Therefore, the backend suite must not be described as currently passing based on that record.

The recent Angular production build after the account-audit presentation change was reported as **PASS**, exit code 0, with output directed to a separate Codex output directory to avoid Windows file cleanup problems in the project `dist` folder. The source audit does not constitute a manual browser walkthrough.

This report-writing task was read-only with respect to runtime services: no database was queried, no migrations were run, and no backend tests/build were run for this Markdown file. Check the latest `EMS_MASTER_PROGRESS.md` before quoting verification results in another report.

### 10.3 Known open items and limitations

- The full backend feature suite needs a fresh run after the recorded test corrections; run it only after verifying the live connection is exactly `ems_test_database`.
- Official ranking policy is unresolved; the current screen is a staff-only provisional preview.
- Regional report denominator/coverage policy remains open. Reports show represented counts and exclusions rather than an all-enrolled coverage claim.
- A transfer effective exactly on a regional period end date is flagged/excluded from attribution; final ownership policy is not decided.
- A governed immutable snapshot/recalculation workflow for old regional reports is not implemented.
- Official transcript/roster certification, signatures, seals, serial numbers, and QR verification are not implemented.
- No external SMS provider is configured. Email delivery depends on verified mail configuration.
- A recovery workflow for a still-assigned but inaccessible sole System Admin is not implemented in the application.
- Live production database state, deployment security, complete role-by-role browser behavior, and end-to-end acceptance are not fully verified.

### 10.4 Database safety note

The main application database is named `ems_database`; automated database tests must use the isolated `ems_test_database`. Before tests or migrations that can write, verify the live connection reports exactly `ems_test_database`. Never use `migrate:fresh`, `db:wipe`, database drops, or Docker volume deletion/reset commands. Do not include credentials or encryption keys in an internship report.

## 11. Suggested internship demonstration

Use approved test accounts and non-production student data. Do not put test passwords in this report.

1. Sign in as a System Admin and show staff account setup, scope assignment, and read-only audit history. Confirm that the academic menu is absent.
2. Sign in as a Record Officer and register/enroll a test student without parent data. Separately register a parent and link one or more existing unlinked students at that school; verify that students already linked to a parent are not offered. Demonstrate teacher account management within the assigned school and the first-login requirement.
3. Sign in as a Teacher and show assigned class work, attendance, assessment entry, and assignment management.
4. Sign in as a Director and show a submitted attendance/result review, a permitted approval/publication step, and own-school reports.
5. Sign in as the Student and show own assignments, schedule, records, attendance history, and only published results.
6. Sign in as the linked Parent and show the linked-child selector. Attempting to select an unrelated student should not expose that student's information.
7. Sign in as an Education Officer and show only the assigned regional scope, explicit reporting mappings, aggregate report, and aggregate-only export.
8. For each role, test one denied action or out-of-scope record in addition to a successful action. This verifies the server boundary as well as the menu.

## 12. Glossary

- **Academic year:** The school-defined year in which enrollment and learning records are organized.
- **Assessment:** A test or other graded activity associated with a class/subject and period.
- **Enrollment:** A student's placement in a school, academic year, class, and section.
- **First-login password change:** A required step for a new user to replace their initial temporary password with a private one.
- **Laravel Sanctum stateful SPA:** Cookie/session authentication for the first-party browser app, with CSRF protection.
- **Permission:** A named ability such as viewing reports or managing attendance.
- **Published result:** A result released after the required review so authorized learners/parents can see it.
- **Regional mapping:** An explicit link between local school terms/subjects and the regional reporting calendar/catalog.
- **Role:** A named category of user responsibilities, such as Teacher or Record Officer.
- **Scope:** The school(s), region, student, class, or assignment boundary inside which an action is permitted.
- **Section:** A group of students within a class used to organize enrollment and classroom workflows.
- **Session cookie:** A browser cookie that carries the authenticated Laravel session for the first-party SPA.
- **Transfer:** A school change handled through the separate transfer request and review workflow.

## 13. Conclusion

EMS connects the people and records involved in a student's school experience. Teachers enter classroom information, Record Officers maintain student records, Directors review school workflows, Students and Parents see authorized information, Education Officers review scoped regional summaries, and System Admins manage staff access separately from academic activity.

Its architecture separates the Angular interface from the Laravel API and PostgreSQL data store. Sanctum provides session-based authentication for the first-party SPA, while backend roles, permissions, policies, middleware, and relationship checks determine authorization. The system has substantial implemented functionality, but its current documented backend test suite still needs a successful post-fix run and several policy and production-readiness items remain open. A responsible project report should describe those limits along with the system's capabilities.

## Source references

- `README.md` — declared architecture, development setup, and database safety rules.
- `EMS_ROLE_GUIDE.md` — staff-friendly role descriptions and approved boundaries.
- `EMS_REQUIREMENTS_DECISIONS.md` — approved interim business rules and open decisions.
- `EMS_REQUIREMENTS_AUDIT.md` — requirements coverage and verification history.
- `EMS_MASTER_PROGRESS.md` — chronological project work and current handoff.
- `frontend/src/app/app.routes.ts` — frontend route and role lists.
- `frontend/src/app/core/auth/auth.service.ts` — frontend login/session API flow.
- `frontend/src/app/core/auth/api-credentials.interceptor.ts` — cookie credentials and XSRF header handling.
- `Backend/routes/api.php` — API endpoints and middleware groups.
- `Backend/bootstrap/app.php` — Sanctum stateful API middleware and aliases.
- `Backend/database/seeders/EmsAccessControlSeeder.php` — roles and permissions.
- `Backend/app/Models/` — Eloquent records and relationships.

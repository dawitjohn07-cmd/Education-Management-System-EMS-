# EMS MVP progress

This note tracks the source changes made for the final MVP task. No database migration, application test, or Angular production build was run by Codex because this Windows execution session has no project `vendor/autoload.php`, the local Angular builder package is absent, and Docker Desktop's engine is not exposed to this session.

## Existing functionality retained

- Laravel Sanctum authentication and six-role access control.
- Attendance session recording and review API.
- Assessment, mark entry, approval, publication, correction, results, and grading workflows.
- Existing assessment and attendance test suites reported as passing before this task by the project owner.

## Source work added or extended

- Student roster, registration, enrollment, profile update, and school/class setup API and Angular workspace.
- Additive student mobility schema and API for same-school promotion and inter-school transfer requests. A transfer stays pending until a director with the review permission and active membership in the source school approves it; the previous enrollment remains in the database.
- Focused feature tests for student registration, school-boundary enforcement, promotion history, and transfer approval.
- Angular attendance workspace using assigned sections for teachers and active school membership for record officers. It supports recording drafts, submitting drafts, and director approval or rejection through the existing attendance API. Students see their own published attendance history; parents can switch among only their linked children.
- The attendance view is reachable from the workspace navigation for the authorized roles.
- The parent child selector now reads and writes the selected-child signal value correctly; it no longer binds `ngModel` to the signal function.
- Expanded the access-control seeder with promotion and transfer permissions.

## Migration

- `2026_11_25_000001_create_student_mobility_requests_table.php` adds an indexed, foreign-key-protected mobility history table. It does not alter or remove existing tables.

## Not yet implemented

- Timetable management and role-specific timetable views.
- Assignments and student submissions.
- Announcements, general messaging, and shared notifications beyond the existing assessment notification workflow.
- Transcript/ID document generation and bulk ID printing.
- Full student and parent dashboards for attendance, timetable, and assignments.
- A complete education-officer analytics dashboard and export flow.
- Promotion/transfer frontend forms and a transfer approval queue UI; the APIs and persistence are present, but these actions are not yet exposed in Angular.
- End-to-end verification of the newly added source changes.

## Safe verification in the existing Docker project

Run from `D:\EMS` in Windows PowerShell. These commands target only `ems_test_database`; they do not reset it or touch PostgreSQL volumes.

```powershell
docker compose exec backend sh -lc 'unset DB_URL; export DB_CONNECTION=pgsql DB_DATABASE=ems_test_database; php artisan migrate --database=pgsql'
docker compose exec backend sh -lc 'unset DB_URL; export DB_CONNECTION=pgsql DB_DATABASE=ems_test_database; php artisan db:seed --database=pgsql --class="Database\Seeders\EmsAccessControlSeeder"'
docker compose exec backend sh -lc 'unset DB_URL; export DB_CONNECTION=pgsql DB_DATABASE=ems_test_database; php artisan test tests/Feature/Students/StudentOperationsTest.php tests/Feature/Students/StudentMobilityTest.php'
docker compose exec backend sh -lc 'unset DB_URL; export DB_CONNECTION=pgsql DB_DATABASE=ems_test_database; php artisan test tests/Feature/Assessments/AssessmentResultsWorkflowTest.php tests/Feature/Attendance tests/Feature/Students'
docker compose exec frontend npm run build
```

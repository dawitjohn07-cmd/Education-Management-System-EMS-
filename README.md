# Education Management System (EMS)

EMS is an existing school management and learning platform. It supports student enrollment and records, attendance, assessments/results, schedules, assignments, school communication, protected student documents/ID cards, dashboards, and school/regional reports.

## Architecture

- Angular 22.3 frontend in frontend/
- Laravel 13 REST API with Sanctum in Backend/
- PHP 8.5 target
- PostgreSQL 18
- Existing Docker Compose services: backend, frontend, postgres, Mailpit

The project contains persistent user data and completed modules. Do not recreate it or reset databases/volumes.

## Existing Compose environment

From PowerShell in D:\EMS:

    docker compose up -d
    docker compose ps

Usual local URLs: frontend http://localhost:4200, API http://localhost:8000, Mailpit http://localhost:8025.

## Current access rules

Seven roles are supported: Teacher, Record Officer, Director, Student, Parent, Education Officer, and System Admin. Backend authorization is authoritative.

- System Admin manages authorized non-teacher staff access only; no Teacher, Student, Parent, or academic-data access.
- Record Officer is fixed to one assigned school and manages Students, Parents, and Teachers there. The school is displayed as a label.
- Student and Parent registration are separate. Parent registration links existing unlinked students; a student may have one linked parent.
- Students and Parents see only authorized own/linked-child information and published results.
- Regional periods and subjects require explicit mappings; regional CSV is aggregate-only.

See EMS_ROLE_GUIDE.md, EMS_REQUIREMENTS_DECISIONS.md, and EMS_MASTER_PROGRESS.md.

## Testing and database safety

The application database is ems_database; automated PostgreSQL tests must use isolated ems_test_database. Confirm the live database identity immediately before any database-writing test or migration. Never use migrate:fresh, db:wipe, database drops, or volume reset/prune commands. Do not change .env, .env.docker, or the live application encryption key.

The parent-student uniqueness migration may still be pending. Inspect its duplicate preflight and the migration ledger before considering it. See the master progress and audit documents for exact verification status; old test results may predate current changes.

## Documentation

- EMS_MASTER_PROGRESS.md: authoritative handover and next steps.
- EMS_REQUIREMENTS_AUDIT.md: acceptance status and gaps.
- EMS_REQUIREMENTS_DECISIONS.md: approved decisions and unresolved policy.
- EMS_ROLE_GUIDE.md: plain-language role guide.
- NEXT_AGENT_PROMPT.md: current coding-agent handoff.
- GEMINI_PROJECT_GUIDE.md: guide-only context for Gemini.

# EMS Backend

This folder contains the Laravel 13 REST API for EMS. The project targets PHP 8.5, uses Laravel Sanctum for SPA authentication, and uses PostgreSQL 18 in the existing Compose environment.

## Backend rules

- Read AGENTS.md before code changes; follow Laravel Boost guidance and existing conventions.
- Enforce authorization and scope in the API even if Angular hides an action.
- System Admin is account/access-only and cannot manage Teacher, Student, or Parent accounts or academic records.
- Record Officers have exactly one assigned school and can manage Students, Parents, and Teachers there.
- Do not trust a client-supplied school_id when scope comes from the authenticated Record Officer.
- Preserve history and use additive migrations.

## Database/test safety

Use the existing Compose environment. Before database-backed tests or migrations, confirm Laravel actually connects to ems_test_database. Never run tests against ems_database. Do not use migrate:fresh, db:wipe, drops, or volume resets. Do not edit environment files or application keys.

## Useful commands

From PowerShell at D:\EMS:

    docker compose exec backend php artisan route:list --path=api
    docker compose exec frontend npm test -- --watch=false
    docker compose exec frontend npm run build

For PostgreSQL tests, explicitly select and verify ems_test_database before test execution. See EMS_MASTER_PROGRESS.md for the safe sequence and pending migration note.

ASSESSMENTS_API.md documents assessment/regional API behavior. database/EMS_SCHEMA.md is a logical schema guide, not a live database inspection.

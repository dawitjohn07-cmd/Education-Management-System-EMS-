# EMS Frontend

This folder contains the Angular 22.3 single-page application for EMS. It uses strict TypeScript and calls the Laravel 13 API.

## Roles and navigation

Navigation is role-aware for Teacher, Record Officer, Director, Student, Parent, Education Officer, and System Admin. The API remains the security boundary; hiding a menu item is not authorization.

The Record Officer is assigned exactly one school. Show the name as a read-only label, not a selector. Keep Student registration separate from Parent registration; only Parent registration links existing unlinked students. System Admin screens must not expose Teacher, Student, or Parent management or academic records.

## Development and verification

The existing Docker frontend service mounts this source and stores dependencies in its named volume. From PowerShell at D:\EMS:

    docker compose exec frontend npm test -- --watch=false
    docker compose exec frontend npm run build

Do not reinstall packages or recreate containers unnecessarily. Record exact output; previous build results may predate current source changes.

Read ../EMS_MASTER_PROGRESS.md for the handover and ../EMS_REQUIREMENTS_AUDIT.md for acceptance gaps. NEXT_AGENT_PROMPT.md is the coding-agent task context.

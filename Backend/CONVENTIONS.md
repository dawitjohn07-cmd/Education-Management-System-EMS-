# EMS Backend Conventions

Updated: 2026-12-02

This guide reflects repeated patterns in the current EMS source. Follow Backend/AGENTS.md for mandatory Laravel Boost and skill instructions.

## Structure

- Laravel API routes are grouped in routes/api.php and usually point to feature-focused controllers under app/Http/Controllers/Api.
- Domain behavior is organized by feature under app/Services; Eloquent models live under app/Models.
- Feature authorization uses middleware, policies, explicit role/permission checks, and scoped queries. Reuse the established feature pattern rather than trusting frontend navigation.
- Requests generally validate in controllers or dedicated Form Requests according to the existing neighboring feature. Responses use JSON data/message envelopes and Laravel validation errors.
- Migrations are additive and provide down() methods. Preserve existing data and migration history.
- Feature tests use PHPUnit in tests/Feature, factories/fixtures, actingAs with the guard expected by the route, and HTTP JSON assertions.

## Access and data scope

- Derive school scope from the authenticated user's active assignment for Record Officers and Directors. Reject a client-selected school where the request is meant to be server-scoped.
- Check teacher profile, active membership, and assignment before exposing class/student records.
- Check student ownership and parent-child links for family-facing APIs.
- Keep System Admin within account/access workflows; do not give academic data access.
- Keep student files behind authorized download routes; do not return public storage URLs.
- Preserve account/workflow audit data and historical school/year/term attribution.

## Current account requirements

- System Admin manages authorized non-teacher staff access only.
- Record Officers manage Student, Parent, and Teacher accounts within one assigned school.
- Student and Parent creation are separate. Parent linking selects existing eligible students and is validated in the backend.
- Do not return a generated initial password to the account creator; use the existing delivery service and first-login password-change behavior.

## Verification and safety

- Read Backend/AGENTS.md and relevant feature tests before changing code.
- Run the narrowest relevant feature tests, then broader tests when appropriate. PostgreSQL tests must target verified ems_test_database.
- Run Pint for changed PHP files and the frontend tests/build for changed Angular files.
- Never run migrate:fresh, db:wipe, drops, or volume resets. Do not edit environment files or the running application's encryption key.
- State clearly which checks were actually executed; historical results do not verify later source.

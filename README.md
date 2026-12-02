# Education Management System

The EMS uses Laravel 13, Angular 22, and PostgreSQL 18.

## Local development

Requirements:

- PHP 8.5 with `pdo_pgsql`, Composer, and the PHP extensions required by
  `Backend/composer.lock`.
- Node.js supported by the installed Angular 22 packages (Node 22.22.3 or
  newer in the 22.x line, Node 24.15 or newer in the 24.x line, or Node 26+),
  and npm.
- A local PostgreSQL 18 server and the project's existing, privately managed
  environment configuration. Do not copy credentials into this file.

Install the locked dependencies from separate PowerShell terminals:

```powershell
Set-Location D:\EMS\Backend
composer install --no-interaction --prefer-dist
```

```powershell
Set-Location D:\EMS\frontend
npm ci
```

Start the backend and frontend in their respective terminals:

```powershell
Set-Location D:\EMS\Backend
php artisan serve --host=127.0.0.1 --port=8000
```

```powershell
Set-Location D:\EMS\frontend
npm start -- --host=127.0.0.1 --port=4200
```

The application URLs are `http://localhost:8000` and
`http://localhost:4200`.

When using Docker Compose, account setup emails are captured by the local
Mailpit inbox at `http://localhost:8025`. This is for development only; those
messages are not delivered to external email addresses. Configure a real SMTP
provider separately for external delivery. Docker Compose accepts `EMS_MAIL_MAILER`, `EMS_MAIL_HOST`, `EMS_MAIL_PORT`,
`EMS_MAIL_USERNAME`, `EMS_MAIL_PASSWORD`, `EMS_MAIL_SCHEME`,
`EMS_MAIL_FROM_ADDRESS`, and `EMS_MAIL_FROM_NAME` from the host environment
and maps them to Laravel's `MAIL_*` settings in the backend container. The
mailer defaults to `smtp`; after changing settings, recreate the backend with
`docker compose up -d backend`. Keep SMTP credentials out of tracked files.
For Gmail, set `EMS_MAIL_HOST=smtp.gmail.com`, `EMS_MAIL_PORT=587`,
`EMS_MAIL_SCHEME=smtp`, and set the username/from address to the full Gmail
address. Use a Google App Password for `EMS_MAIL_PASSWORD` (not the regular
account password). Remove the spaces Google displays between the App Password's
character groups before saving it as a single value. Store these values in the
ignored root `.env` file and recreate the backend; never paste the app password
into chat or commit it.

## Database and test safety

The application database is `ems_database`; database-backed automated tests
must use the isolated `ems_test_database`. Do not run tests with the default
SQLite PHPUnit configuration, and never run tests against `ems_database`.

Before any database-backed test or migration, explicitly select the PostgreSQL
test database in the current PowerShell session and verify the live connection:

```powershell
Set-Location D:\EMS\Backend
$env:DB_CONNECTION = 'pgsql'
$env:DB_DATABASE = 'ems_test_database'
$env:DB_URL = ''
php artisan tinker --execute='echo DB::selectOne("select current_database() as name")->name, PHP_EOL;'
```

Proceed only if the query prints exactly `ems_test_database`. If it fails or
prints another name, stop: do not run tests or migrations. Before applying any
pending additive migration, inspect the migration ledger and affected schema,
review the migration effects, and confirm the same test database is still
active. Preserve existing records and migration history. Never use
`migrate:fresh`, `db:wipe`, or any database/volume reset command.

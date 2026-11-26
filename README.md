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

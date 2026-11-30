<p align="center">
  <img src="branding/trainerroster-banner.svg" alt="TrainerRoster — Self-hosted personal trainer management" width="100%">
</p>

<h1 align="center">TrainerRoster</h1>

<p align="center">
  <strong>Open-source personal trainer management, built with pure PHP.</strong><br>
  Lessons, attendance, credits and member progress — on your own server.
</p>

<p align="center">
  <a href="https://github.com/erenkoyuncu/trainer-roster/releases/latest"><img src="https://img.shields.io/github/v/release/erenkoyuncu/trainer-roster?style=flat-square" alt="Latest release"></a>
  <a href="https://github.com/erenkoyuncu/trainer-roster/actions/workflows/ci.yml"><img src="https://github.com/erenkoyuncu/trainer-roster/actions/workflows/ci.yml/badge.svg" alt="PHP checks"></a>
  <img src="https://img.shields.io/badge/PHP-8.3%2B-777BB4?style=flat-square&amp;logo=php&amp;logoColor=white" alt="PHP 8.3+">
  <img src="https://img.shields.io/badge/SQLite-PDO-003B57?style=flat-square&amp;logo=sqlite&amp;logoColor=white" alt="SQLite">
  <img src="https://img.shields.io/badge/Tests-232-16A34A?style=flat-square" alt="232 regression checks">
  <img src="https://img.shields.io/badge/Languages-EN%20%2F%20TR-blue?style=flat-square" alt="English and Turkish">
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-16A34A?style=flat-square" alt="MIT"></a>
</p>

<p align="center">
  <a href="https://github.com/erenkoyuncu/trainer-roster/releases/latest"><strong>Latest release</strong></a> · <a href="#quick-start">Quick start</a> · <a href="#features">Features</a> · <a href="#try-a-local-demo">Local demo</a> · <a href="#architecture">Architecture</a>
</p>

---

TrainerRoster brings trainer–member assignments, lesson scheduling, attendance, session credits and member progress into a single mobile-first web application. It is designed for personal trainers and small training studios that want control over their own data without a separate database server or PHP framework.

[Quick start](#quick-start) · [Features](#features) · [Local demo](#try-a-local-demo) · [Architecture](#architecture) · [Testing](#testing)

## Why TrainerRoster?

- **Self-hosted:** keep application data in your own SQLite database.
- **Operational integrity:** lesson conflicts, attendance, credit debits and cancellation refunds are handled by server-side rules and database transactions.
- **Minimal setup:** no Composer packages or separate database server; compiled CSS is included.
- **Three distinct roles:** admin, trainer and member, with server-side role and ownership checks.
- **Verified regression coverage:** 232 checks across five suites; the initial source commit passed GitHub Actions on PHP 8.3 and 8.4.

## Features

| Area | Capabilities |
| --- | --- |
| Administration | User management, trainer–member assignments, role-specific dashboards and reports |
| Training operations | Private and group lessons, weekly schedules, appointments, attendance and conflict detection |
| Credit management | Member packages, credit balances and a transaction ledger; automatic debit and cancellation refunds |
| Member tracking | Daily nutrition, calorie and macronutrient records, body measurements and lesson history |
| Organization | Calendar, private personal notes and trainer notes for assigned members |
| Interface | Mobile-first layout, light/dark appearance, English and Turkish localization |

### Access model

- **Admin:** manages accounts, trainer assignments and studio-wide operations.
- **Trainer:** manages their own lessons and assigned members, including packages and trainer notes.
- **Member:** manages their own nutrition, measurements and personal records; views lesson and credit history.

Private personal notes are isolated from trainer notes. Access rules are enforced on the server, not only in the UI.

## Screenshots

Real browser captures from a local installation populated exclusively with synthetic demo data.

| Admin dashboard | Trainer dashboard |
| --- | --- |
| ![Admin dashboard](docs/screenshots/admin-dashboard.png) | ![Trainer dashboard](docs/screenshots/trainer-dashboard.png) |

<p align="center">
  <img src="docs/screenshots/login-mobile.png" alt="Mobile login" width="29%">
  <img src="docs/screenshots/member-dashboard.png" alt="Member dashboard" width="29%">
  <img src="docs/screenshots/login-mobile-dark.png" alt="Dark mode login" width="29%">
</p>

[Lessons](docs/screenshots/trainer-lessons.png) · [Calendar](docs/screenshots/trainer-calendar.png) · [Nutrition](docs/screenshots/member-nutrition.png) · [Measurements](docs/screenshots/member-measurements.png) · [Desktop login](docs/screenshots/login-desktop.png)

## Technology

Pure PHP 8.3+, PDO, SQLite, server-rendered HTML, Tailwind CSS v4 and vanilla JavaScript. No Composer dependencies or separate database service are required. The bundled stylesheet is ready to use. Node.js/npm is optional for rebuilding CSS. The current layouts load Plus Jakarta Sans from Google Fonts; the application uses system fallback fonts when unavailable.

## Download

Download the [latest release](https://github.com/erenkoyuncu/trainer-roster/releases/latest) or the [v1.0.0 distribution ZIP](https://github.com/erenkoyuncu/trainer-roster/releases/download/v1.0.0/trainerroster-1.0.0.zip). The accompanying [SHA256SUMS.txt](https://github.com/erenkoyuncu/trainer-roster/releases/download/v1.0.0/SHA256SUMS.txt) verifies the archive's integrity. Extract the archive and follow the quick-start instructions below.

## Quick start

Requirements: PHP 8.3 or later with `pdo_sqlite`, `sqlite3`, `mbstring` and `session` enabled in CLI and web SAPIs.

From the project root, copy `.env.example` to `.env` if it does not already exist:

```sh
cp .env.example .env
```

On Windows PowerShell, use `Copy-Item .env.example .env` instead. Then run:

```sh
php scripts/check.php
php database/migrate.php
php database/seed_admin.php admin@example.invalid
php -S localhost:8000 -t public scripts/router.php
```

Open [http://localhost:8000](http://localhost:8000). The admin script prints a random password once. Save it privately; never publish the output. Existing accounts are not overwritten. A custom password can be supplied via standard input with `--password-stdin` (12–72 bytes), not as a command-line argument.

### Try a local demo

Use a **new, separate** SQLite database. Set `APP_ENV=local` and `DB_DATABASE=database/demo.sqlite` in `.env` or the process environment before running:

```sh
php database/migrate.php
php database/seed_admin.php admin@example.invalid
php database/seed_demo.php --demo
php -S localhost:8000 -t public scripts/router.php
```

The demo seed requires exactly one active admin and no existing business records. It rejects a second run and cannot run in production. Trainer/member credentials printed by the demo script are intentionally public test credentials. Keep the demo bound to localhost, never deploy its database, and never use these credentials for real accounts. To return to your regular database, restore the previous `DB_DATABASE` setting.

## Configuration and deployment

| Setting | Purpose |
| --- | --- |
| `APP_ENV` | `local` or `production` |
| `APP_DEBUG` | Local debugging only; forced off in production |
| `APP_URL` | Application base URL; HTTPS in production |
| `APP_TIMEZONE` | Business timezone, default `Europe/Istanbul` |
| `APP_LOCALE` | `en` (default) or `tr` |
| `DB_DATABASE` | Project-relative SQLite path outside `public/` |
| `SESSION_NAME` | Session cookie name |
| `SESSION_LIFETIME` | Session inactivity lifetime, in minutes |

Environment variables override `.env`. Use Apache or Nginx with the **document root set to `public/`**. The PHP built-in server is for local development only. Use HTTPS in production and restrictive file permissions for the database and runtime directories. The PHP service account must be able to read/write the database and its directory, `storage/cache/` and `storage/logs/`. Do not expose the project root or commit `.env`, databases, logs, uploads or backup archives.

Run migrations before serving requests. Existing migrations are skipped. Back up SQLite during a maintenance window with the application stopped. See [SECURITY.md](SECURITY.md) for deployment and reporting guidance.

## Architecture

```text
public/             Front controller and bundled assets
bootstrap/          Autoload, environment and session initialization
app/Core/           Routing, authentication, CSRF, database, translation
app/Middleware/     Role and ownership guards
app/Controllers/    HTTP request handling
app/Services/       Business rules and database operations
resources/views/    Server-rendered pages and partials
resources/lang/     English and Turkish catalogs
database/           12 migrations and local seed scripts
scripts/            Preflight check and development router
tests/              Regression and HTTP integration suites
```

See [PROJECT.md](PROJECT.md) for architecture and domain invariants. The application is server-rendered, not a general-purpose REST API. A health endpoint is available at `/api/health`.

## Testing

```sh
php tests/release_regression.php
php tests/auth_regression.php
php tests/lesson_regression.php
php tests/translation_regression.php
php tests/http_regression.php
```

The five suites contain **232 regression checks**: 9 release/configuration, 36 authentication, 27 lesson integrity, 23 localization and 137 HTTP/installation checks. All passed in the local release candidate and in [GitHub Actions for the initial source commit](https://github.com/erenkoyuncu/trainer-roster/actions/runs/46022728186) on PHP 8.3 and 8.4. The HTTP suite starts an isolated loopback PHP server and installs a temporary synthetic database; it requires `proc_open` and `allow_url_fopen`. No production database or credentials are used. CI runs on PHP 8.3 and 8.4 for pushes and pull requests. Browser and native WebView testing are separate.

To rebuild the CSS after modifying styles or templates:

```sh
npm ci
npm run build:css
```

## Scope and roadmap

The initial release focuses on trainer operations and member tracking. Native Android/iOS wrappers, push notifications, payment processing, a workout/exercise programming library, email password recovery and multi-studio tenancy are not included. These are potential future enhancements, not release commitments.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) and [CHANGELOG.md](CHANGELOG.md). Never use real member data in issues, screenshots, fixtures or pull requests.

## License

TrainerRoster is licensed under the [MIT License](LICENSE). Third-party components retain their respective licenses; see [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).

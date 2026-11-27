# TrainerRoster — Architecture notes

The application is a framework-independent PHP web core with server-rendered views. Controllers accept HTTP requests, enforce access rules and delegate business operations to services. Services use PDO and prepared statements. The front controller lives in `public/index.php` and routes are defined in `routes/web.php` and `routes/api.php`.

## Domain invariants

- Roles are `admin`, `trainer` and `member`. Trainers are scoped to their own lessons and active member assignments. Member self-service uses the authenticated session identity. Private personal notes remain owner-only; trainer notes are a separate data model.
- Lesson scheduling prevents overlapping active lessons for the same trainer and overlapping non-cancelled participation for the same member. Adjacent time ranges are permitted. Creating and rescheduling lessons uses SQLite write transactions to guard against competing writes.
- Cancellation is a terminal lesson state. Attendance on a cancelled lesson is immutable. Attendance debits are associated with the original member package; cancellation refunds that package once. Ledger operations and lesson changes commit or roll back together.
- The application stores timestamps in UTC and business dates as `YYYY-MM-DD`, using the configured business timezone for date boundaries.
- SQLite foreign keys are enabled. Schema changes are applied using numbered migrations (001–012 at the first release candidate). Do not edit an already deployed migration.
- Passwords are hashed. A central authentication version and token revocation invalidate old sessions after password, role or status changes. Remember tokens are hashed, rotate atomically and have a fixed 90-day lifetime. Login failures are limited by account, IP and their combination.
- User interface strings are resolved through English and Turkish translation catalogs. Canonical form values, role codes, status codes and historical user-entered data are not translated.
- The `gym_session`, `gym_locale` and existing local-storage identifiers are retained for compatibility with earlier local installations.

## Deployment boundaries

Only `public/` may be exposed as the web document root. Use HTTPS for production. Demo data belongs in a separate local database. There is no general-purpose REST API, native mobile wrapper, payment gateway, push service or exercise programming engine in this release.

See [README.md](README.md), [SECURITY.md](SECURITY.md) and the regression tests for installation, operational guidance and verified behavior.

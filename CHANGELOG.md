# Changelog

## [1.0.0](https://github.com/erenkoyuncu/trainer-roster/releases/tag/v1.0.0) — 2026-11-30

First public release of TrainerRoster.

### Added
- Mobile-first admin, trainer and member workflows for lessons, packages, credits, nutrition, measurements, calendar, notes and reports.
- English/Turkish translation catalogs and persistent language preference.
- Isolated demo setup, system preflight, secure admin creation and SQLite migrations.
- Five regression suites covering configuration, authentication, lesson integrity, localization and real HTTP workflows.
- PHP 8.3/8.4 continuous integration configuration and public-facing documentation.

### Fixed and hardened before release
- Atomic lesson cancellation and original-package credit refunds; duplicate refunds and cancelled-lesson attendance changes are prevented.
- Trainer/member schedule conflicts are checked during creation, rescheduling and participant reactivation.
- Authentication versioning, token rotation and revocation, inactivity timeout and account/IP login throttling.
- Production debug restrictions, database path validation and demo isolation.

# Contributing

Thanks for considering a contribution to TrainerRoster.

1. Discuss substantial changes in an issue before implementing them. For vulnerabilities, follow [SECURITY.md](SECURITY.md).
2. Fork and clone the repository once available; create a focused branch.
3. Install the project using [README.md](README.md). Use an isolated local database and synthetic fixtures.
4. Preserve the controller/service separation, server-side role/ownership checks, prepared queries and transaction boundaries. Add a new migration for schema changes; never rewrite a deployed migration.
5. Keep both translation catalogs in sync. Escape user-provided content and do not introduce secrets or personal data into tests or docs.
6. Run all five regression suites and PHP syntax checks. If changing CSS, rebuild the bundled stylesheet using `npm ci` and `npm run build:css`.
7. Submit a focused pull request explaining the problem, the changes, and verified tests. Mention any untested scenarios and include synthetic screenshots for UI changes where helpful.

Do not commit `.env`, SQLite data, logs, uploads, archives, `node_modules` or local editor/AI-tool configuration. Keep changes focused; new dependencies and changes to the access model need explicit review.

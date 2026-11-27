# Security policy

## Reporting a vulnerability

Please do not publish exploit details or sensitive information in a public issue. Once the GitHub repository is created, use **Security → Report a vulnerability** if private vulnerability reporting is enabled. If it is unavailable, request a private contact channel without including exploit details. Include the affected version, reproduction steps using synthetic data, expected impact and a suggested mitigation if available. Never send real member records, database copies, passwords, tokens or session cookies.

There is no guaranteed support or response-time SLA. The first release candidate is not a substitute for an independent security review.

## Deployment checklist

- Set the web document root to `public/`; never serve the application root.
- Use HTTPS, `APP_ENV=production`, `APP_DEBUG=false` and a correct `APP_URL`.
- Keep SQLite files and sidecars, `.env`, logs and backups inaccessible over HTTP. Restrict filesystem access.
- Use unique administrator credentials. Do not deploy demo accounts or demo databases.
- Back up before applying migrations and keep PHP and OS security updates current.
- Treat nutrition, body measurements and member notes as potentially sensitive personal information. Define appropriate access, retention and deletion policies before collecting real data. TrainerRoster does not itself establish regulatory compliance.

Authentication and authorization regression tests are provided, but passing tests does not guarantee the absence of vulnerabilities.

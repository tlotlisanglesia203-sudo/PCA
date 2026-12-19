# Security changes (issue -> fix)

| Issue in original | Fix |
|---|---|
| Evidence and PII exports reachable anonymously | Staff-role checks, ownership checks, audit log, forced downloads |
| SQL injection (string-built queries) | Prepared statements / whitelists throughout |
| Unauthenticated admin actions (assign, delete, update, add admin) | Dead pages deleted; live ones require `require_admin` + role + CSRF |
| Hard-coded Gmail app password, root DB with blank password | Moved to `private/config.php` / env vars; none shipped. **Revoke the old Gmail app password.** |
| Host-header password-reset poisoning | Links built from fixed `app_url` |
| Reset tokens stored in clear | SHA-256 hashed, expiring |
| Track by ID number (IDOR) | Tracking only own complaints by logged-in user |
| Logout didn't log out | Sessions destroyed; separate public/staff session names |
| Session fixation | ID rotated on login; strict, HttpOnly, Secure, SameSite cookies |
| No CSRF | Tokens on every POST/fetch |
| Username enumeration, no brute-force protection | Generic errors, lockout, IP rate limiting |
| Weak passwords / roles inconsistent | Strength rules, canonical roles, forced first-login change |
| XSS (reflected redirect, unescaped output) | Output escaping, flash messages, JSON-encoded JS data, CSP |
| Unsafe uploads | finfo MIME whitelist, size limit, forced download, nosniff |
| CSV formula injection | Cells neutralised |
| Race condition on complaint numbers | Transactional insert + update |
| Debug/test files (create user, test-password-save, reset_test_data, run_migrations, logs) | Removed |
| `.php` in URLs | `.htaccess` clean-URL rewrite, all links updated |
| Directory listing, sensitive files exposed | `Options -Indexes`, dotfile/sql/log/md blocked |

## Removed features/files
Legacy duplicates (services1-3, edit/delete user pages, complaints_process, update-case, etc.), message-supervisor, reset_test_data, run_migrations and test pages. Reviewer/viewer dashboards and audit log viewer were rebuilt.

## Verification
91 automated end-to-end checks on PHP 8.3 / MariaDB 10.11 (php -S and Apache+mod_php); all pass apart from 3 test-harness artifacts (absolute redirect URLs, 403 vs 404, cookie-jar quirk). Not tested: real SMTP, Nginx, load.

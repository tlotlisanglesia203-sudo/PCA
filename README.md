# PCA Lesotho - Complaints Management System

A PHP / MySQL web application for the Police Complaints Authority (Lesotho). Members of the public register, file complaints with evidence and track progress; staff (super admin, reviewer, investigator, viewer) manage cases. This is the **hardened, deployable** version: clean URLs (no `.php` in the address bar), secrets kept outside the web root, and the security issues found in the audit fixed (see [docs/SECURITY_CHANGES.md](docs/SECURITY_CHANGES.md)).

## Features
- Public: register, e-mail verification, login, forgot/reset password, file complaint with evidence, add more evidence, track own complaints, English/Sesotho switcher, cookie banner
- Staff roles: **super_admin** (everything, users, reports, audit log), **reviewer** (review/assign), **investigator** (only their assigned cases), **viewer** (read-only statistics, no personal data)
- Evidence downloads and CSV reports are access-controlled and audit-logged

## Demo video
A narrated walkthrough of the whole system (public portal, all four staff roles, security checks), recorded with demo data only: [docs/demo/PCA_system_tour.mp4](docs/demo/PCA_system_tour.mp4)

## Structure
```
public_html/   web root (point your domain here)
private/       config, bootstrap, DB, mail, PHPMailer - NOT web accessible
database/      schema.sql, migrate.php, create_first_admin.php
docs/          DEPLOYMENT.md, SECURITY_CHANGES.md
```
`private/` must sit **next to** `public_html/`, not inside it.

## Requirements
PHP 8.1+ (`mysqli`, `fileinfo`, `mbstring`, `openssl`), MySQL 5.7+/MariaDB 10.4+, Apache with `mod_rewrite` and `AllowOverride All` (Nginx: see docs/DEPLOYMENT.md), HTTPS in production.

## Quick start (local / XAMPP)
1. Put the folder where Apache can serve `public_html/` (or use `php -S 127.0.0.1:8000 -t public_html`).
2. Create DB and import: `mysql -u root -e "CREATE DATABASE policedb CHARACTER SET utf8mb4"` then `mysql -u root policedb < database/schema.sql`
3. `cp private/config.sample.php private/config.php` and set `env` to `development`, `app_url` to your local URL, and DB credentials.
4. Create the first admin: `php database/create_first_admin.php`
5. Open the site and go to `/admin_login`.

If the site is in a sub-folder, change `RewriteBase /` in `public_html/.htaccess` to that folder.

## Production
Follow [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md). In short: `env=production`, correct `app_url` (https), dedicated DB user (not root), SMTP provider credentials, HTTPS, first admin via CLI, then run the post-deploy checklist.

## Configuration
Set in `private/config.php` or as environment variables `PCA_<KEY>` (env wins): `env`, `app_url`, `db_host`, `db_user`, `db_pass`, `db_name`, `mail_host`, `mail_port`, `mail_secure`, `mail_user`, `mail_pass`, `mail_from`, `mail_from_name`, `max_upload_mb`, `client_ip_header`.

## Upgrading an existing database
Back up first, then `php database/migrate.php` (idempotent; adds missing columns/tables, normalises roles).

## Security summary
Prepared statements everywhere; CSRF tokens on all state-changing requests; bcrypt passwords with strength rules; generic login errors, account lockout and IP rate limiting; hashed reset tokens; fixed site URL for e-mailed links (no Host-header trust); role-based access with per-case ownership for investigators; uploads validated by real MIME type and served as forced downloads; CSV formula-injection protection; secure session cookies and rotation on login; CSP and other security headers; audit log; dotfiles/SQL/log files blocked.

## Known limitations
- No CAPTCHA (honeypot + rate limit only); per-account lockout can be abused to lock someone out temporarily
- Evidence is stored as database BLOBs (watch DB size / `max_allowed_packet`)
- CSP still allows `'unsafe-inline'` and CDN scripts (Tailwind/Chart.js)
- E-mail sending needs real SMTP and was not tested end-to-end
- Tracking works for logged-in complainants' own complaints only (ID-number lookup removed as an IDOR risk)
- Legacy/test pages were removed (see SECURITY_CHANGES.md)

## License
Proprietary - all rights reserved. See [LICENSE](LICENSE). Contact the owner for permission to use or reuse this code.

# Deployment guide

## 1. cPanel / shared hosting
```
~/public_html/   <- contents of public_html/
~/private/       <- contents of private/   (one level above public_html)
```
If your host won't allow files above public_html, put `private/` elsewhere and edit the `require` path at the top of the pages, or keep it inside public_html **only if** its `.htaccess` ("Require all denied") is honoured - verify `https://your-site/private/config.php` returns 403.

1. Create a MySQL database and a **dedicated user** (SELECT, INSERT, UPDATE, DELETE, CREATE on that DB only).
2. Import `database/schema.sql` (phpMyAdmin) - or for existing data run `php database/migrate.php` after backing up.
3. `cp private/config.sample.php private/config.php`; set `env=production`, `app_url=https://your-domain`, DB and SMTP values.
4. Enable HTTPS (AutoSSL / Let's Encrypt).
5. Create the first admin: `php database/create_first_admin.php` (SSH). Without SSH, generate a hash with `php -r "echo password_hash('YourStrong#Pass1', PASSWORD_DEFAULT);"` and insert a row into `admins` with role `super_admin` using phpMyAdmin; the app forces a password change on first login.
6. PHP settings: `upload_max_filesize=16M`, `post_max_size=36M` (`.htaccess`/`.user.ini` already set these where allowed). MySQL `max_allowed_packet` >= 32M.

## 2. VPS with Nginx (PHP-FPM)
```nginx
server {
    server_name complaints.example.org.ls;
    root /var/www/pca/public_html;
    index index.php;

    # strip .php from visible URLs
    if ($request_uri ~ ^/(.*)\.php(\?|$)) { return 301 /$1$is_args$args; }
    location = /index { return 301 /; }

    location / { try_files $uri $uri.php $uri/ =404; }
    location ~ \.php$ { include snippets/fastcgi-php.conf; fastcgi_pass unix:/run/php/php8.3-fpm.sock; }

    location ~ /\. { deny all; }
    location ~* \.(sql|log|md|ini|json|txt)$ { deny all; }
    location = /robots.txt { allow all; }
    client_max_body_size 36M;
}
```
Add HTTPS with `certbot --nginx`. Security headers/CSP are sent by PHP.

## 3. Post-deploy checklist
- [ ] `/private/config.php` and `/database/schema.sql` are not reachable (403/404)
- [ ] `http://` redirects to `https://`
- [ ] No `.php` visible after clicking around; `/login.php` redirects to `/login`
- [ ] Register -> verification e-mail arrives and link works
- [ ] File a complaint with evidence; staff can download it; anonymous cannot
- [ ] Logout really ends the session
- [ ] DB user is not root; leaked/old credentials revoked
- [ ] Daily DB backups (evidence lives in the DB) and tested restore

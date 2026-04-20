# VitalBits Hackathon — Team Registration Portal

PHP + MySQL portal for the **VitalBits Hackathon** organized by the IEEE Student Branch at
Alamein International University (AIU), held as part of the Health Promotion Activity.

Teams of **3–5 students** register, upload a filled IEEE registration template, and
submit a YouTube/Drive pitch video. Professors review assigned teams; admins assign
reviewers and manage staff.

## Stack

- PHP 7.4+ (works on PHP 8.x)
- MySQL 5.7+ / MariaDB 10.x (MySQL 8 recommended for `ALTER ... IF NOT EXISTS`)
- Apache with `mod_rewrite`, `mod_headers`, `mod_deflate`, `mod_expires` enabled

## Local setup (XAMPP)

1. Clone into your htdocs (e.g. `C:\xampp\htdocs\aiu\drEssam`).
2. Create the DB and tables:
   ```sql
   -- in phpMyAdmin
   SOURCE C:/path/to/sql/schema.sql;
   ```
3. (Optional) Override DB credentials per host without editing `config.php`:
   ```php
   // config.local.php
   <?php
   define('DB_HOST','127.0.0.1');
   define('DB_NAME','aiu_health');
   define('DB_USER','root');
   define('DB_PASS','');
   ```
4. Open `http://localhost/aiu/drEssam/`.
5. Default admin login (change immediately): `admin@aiu.edu.eg` / `admin123` via the **Staff** button.

## Deploy to a host (cPanel / shared)

1. Push this repo to GitHub.
2. On the server: `git clone …` into your `public_html` (or a subfolder).
3. Create a MySQL DB in cPanel; import [sql/schema.sql](sql/schema.sql).
4. Drop a `config.local.php` with your real DB credentials (this file is git-ignored).
5. Make sure `assets/uploads/` is writable by the web user (`chmod 775`).
6. The included `.htaccess` files harden the site and block PHP execution in the
   uploads folder.

## Roles

- **Student team** — registers via [index.php](index.php), checks status via
  [result.php](result.php) (signs in with student ID + team password).
- **Professor** — sees assigned teams in [professor/dashboard.php](professor/dashboard.php),
  opens each one in [professor/team.php](professor/team.php) to chat, attach files,
  and record a decision.
- **Admin** — assigns teams to professors and manages staff in
  [admin/dashboard.php](admin/dashboard.php).

## Project layout

```
.htaccess              hardening + caching
config.php             DB credentials + URL helpers (rel_url, asset, url)
index.php              public registration form (3 stages: members, project, video)
result.php             student sign-in + status / chat
staff.php              staff sign-in
admin/dashboard.php    admin: assignments + staff
professor/dashboard.php  index of assigned teams
professor/team.php     per-team review (chat, status, activity)
partials/              shared layout (header / footer)
lib/db.php             PDO + helpers (auth, activity log, message files)
assets/                css, js, uploads (uploads is git-ignored)
sql/schema.sql         MySQL schema + safe ALTER for template_url
```

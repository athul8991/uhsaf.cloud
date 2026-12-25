# Hostinger Setup — UHSAF PHP Portal

Plain PHP 8 + MySQL. No Composer, no build step, no NocoBase.

## 1. Create the MySQL database
1. Log in to **hPanel** → **Hosting** → select your hosting plan.
2. Go to **Databases** → **MySQL Databases** (on some plans: **Advanced** → **MySQL Databases**).
3. Under **Create Database**, enter name `uhsaf_portal` → **Create**.
   Hostinger automatically adds a prefix, e.g. `u123456789_uhsaf_portal`. **Write down the full name.**
4. Under **Create User**, enter username `uhsaf_admin`, generate/save a strong password → **Create**.
   Full username will be `u123456789_uhsaf_admin`. Save it too (hPanel won't show the password again).
5. Under **Add User to Database**, select the database and the user, tick **All Privileges**, click **Add / Connect**.
6. Note your MySQL hostname (usually `localhost`) and port `3306`.

## 2. Import the tables and seeded accounts
1. In hPanel open **Databases** → **phpMyAdmin**.
2. In the left sidebar click your prefixed database (`u123456789_uhsaf_portal`).
3. Click **Import** → **Choose File** → upload one of:
   - `hostinger_clean.sql` — clean schema + 3 seeded users, 1 employee, 1 school (recommended for production)
   - `hostinger_import.sql` — full export of your local `uhsaf_portal` including test data
   > Do **not** import `uhsaf_portal_export.sql` on Hostinger: it contains `CREATE DATABASE uhsaf_portal` without Hostinger's `u123456789_` prefix.
4. Click **Go**. Verify **11 tables**: `super_admins`, `admins`, `users`, `employees`, `tasks`, `leaves`, `attendance`, `visits`, `schools`, `notifications`, `registrations`.
   Accounts are split into separate tables by role: `super_admins` (Super Admin), `admins` (Admin), `users` (Employees).
5. Default logins (change these after first login under **Profile → Change Password**):
   - `superadmin@uhsaf.local` / `Super@12345` → `super_admins`
   - `admin@uhsaf.local` / `Admin@12345` → `admins`
   - `employee@uhsaf.local` / `Employee@12345` → `users`

## 3. Set the PHP version
1. hPanel → **Advanced** → **PHP Configuration** (or **PHP**).
2. Select **PHP 8.1 / 8.2 / 8.3** → **Save**.
3. Make sure `pdo_mysql` is enabled (it is by default on Hostinger). `mbstring` is optional — the portal has built-in fallbacks.

## 4. Upload the portal files
1. hPanel → **File Manager** → open `public_html` (or the folder for your domain/subdomain, e.g. `public_html/portal`).
2. Upload **contents** of this folder (not the parent folder itself):
   - `index.php`
   - `.htaccess`
   - `app/` (including `app/config.php`, `app/lib/`, `app/partials/`, `app/api/`, all `*.php`)
   - `public/` (`assets/css/portal.css`, `assets/js/portal.js`)
   > You do not need to upload `database.sql`, `hostinger_*.sql`, `uhsaf_portal_export.sql`, `README.md`, or `legacy/`.
3. Alternatively use **FTP** (FileZilla): Host = `ftp.yourdomain.com`, Username = your hPanel FTP account, port 21 / SFTP 22.

## 5. Configure the database connection
Open `public_html/app/config.php` in File Manager (Code Editor) and set:

```php
'db' => [
    'host' => 'localhost',
    'port' => 3306,
    'name' => 'u123456789_uhsaf_portal',   // exact name from step 1
    'user' => 'u123456789_uhsaf_admin',    // exact user from step 1
    'pass' => 'YOUR_SAVED_PASSWORD',
    'charset' => 'utf8mb4',
],

'base_url' => '',          // '' if uploaded to public_html root; '/portal' if in subfolder
```

Save the file.

## 6. Test
1. Open `https://yourdomain.com/` → should redirect to `/app/login.php`.
2. Sign in with `superadmin@uhsaf.local` / `Super@12345`.
3. Check **Settings → Table Status** — all 12 tables should show **Connected** with row counts.
4. Create a task for `UHSAF001` and verify **Notifications** shows `New Task Assigned`.
5. Sign out, try `employee@uhsaf.local` / `Employee@12345` — employee can only see their own data and is blocked from the Admin tab.

## Troubleshooting
| Symptom | Fix |
|---|---|
| "Database: SQLSTATE[28000] Access denied" | Wrong DB user/password in `app/config.php`, or user not connected to the DB with All Privileges |
| "Unknown database ..." | `db.name` must include Hostinger's `u123456789_` prefix |
| HTTP 500 blank page | PHP < 8.0 or `pdo_mysql` disabled; switch to PHP 8.1+ in hPanel |
| CSS/JS missing (unstyled page) | `public/` folder was not uploaded, or `base_url` doesn't match the subfolder |
| Login loops / CSRF error | Cookie/session blocked; ensure HTTPS and that no cache plugin strips cookies |

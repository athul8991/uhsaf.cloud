# UHSAF PHP Web Portal (new standalone system)

A plain **PHP 8 + MySQL** web portal for **Super Admin, Admin, and Employees**.
This is a **new, independent system** — it does **not** use NocoBase or any existing app database.

## Local credentials (seeded)
Import `database.sql` (clean schema + seed) or `uhsaf_portal_export.sql` (full export of the local `uhsaf_portal` database including current data) into MySQL (phpMyAdmin or `mysql -u root -p < uhsaf_portal_export.sql`), then sign in at `http://localhost/uhsaf` (or the PHP built-in server URL) with:

| Role | Email | Password |
|---|---|---|
| Super Admin | `superadmin@uhsaf.local` | `Super@12345` |
| Admin | `admin@uhsaf.local` | `Admin@12345` |
| Employee | `employee@uhsaf.local` | `Employee@12345` |

Passwords are stored with PHP `password_hash()` (bcrypt). Change them after first login via **Profile → Change Password**.

## Separate account tables per role
Accounts are stored in **three separate MySQL tables**, not one `users` table with a role column:

| Table | Role | Access |
|---|---|---|
| `super_admins` | Super Admin | Everything + Users & Roles, Settings, account management across all 3 tables |
| `admins` | Admin | Employees, Tasks, Leaves, Attendance, Visits, Schools, Registrations, Reports, Notifications |
| `users` | Employee | Own tasks/leaves/attendance/visits/notifications only; blocked from Admin login |

Total 12 tables: `super_admins`, `admins`, `users`, `employees`, `tasks`, `leaves`, `attendance`, `visits`, `events`, `schools`, `notifications`, `registrations`.

## Config
`app/config.php`:
- `db.host`, `db.port`, `db.name`, `db.user`, `db.pass` (XAMPP default `root` / empty password)
- `base_url` — `''` for root, or `'/uhsaf'` when hosted in a subfolder
- `notification_poll_ms` (20s)

## Roles & permissions
| Role | Access |
|---|---|
| **Super Admin** | Everything + Users & Roles, Settings, delete operations |
| **Admin** | Dashboard, Employees, Tasks (assign/edit/complete/delete), Leaves (approve/reject), Attendance, School Visits, Schools, Registrations, Reports, Notifications, Profile |
| **Employee** | Dashboard (own data), My Tasks (view only), Apply Leave, Check-in/out, My Visits, My Notifications, Profile |

Employee accounts are blocked from the **Admin** login tab and cannot access admin pages.

## Modules
Dashboard, Employees, Tasks, Leaves, Attendance, School Visits, Schools, Student Registrations, Notifications, Reports, Users & Roles, Settings, Profile.
Assigning a task creates a notification for the selected employee. Approving/rejecting a leave also notifies the employee.

## Theme
Exact palette from `field_app/lib/theme/app_theme.dart` — Saffron `#E99A27`, Forest Green `#176B45`, Navy `#082E56`, Blue `#007BFF`; both light and dark palettes with a toggle, saffron app bar, 14px cards, 10px inputs, and animated canvas/mouse-glow background.

## Run locally (XAMPP / PHP built-in server)
```powershell
& 'C:\Program Files\PHP\current\php.exe' -d extension=pdo_mysql -S localhost:8000 -t E:\work\Projects\uhsaf
```
> If `localhost:8000` is already in use, stop it first: `Stop-Process -Id (Get-NetTCPConnection -LocalPort 8000 -State Listen).OwningProcess -Force`.
> `pdo_mysql` is disabled by default in this PHP 8.6 install; if you can edit `C:\Program Files\PHP\current\php.ini` as Administrator, uncomment `extension=pdo_mysql` so `php -S localhost:8000` works without `-d`.
Open `http://127.0.0.1:8000/` → redirects to `app/login.php`.

> The original starter `index.php`, `style.css`, `contact.php` were preserved in `legacy/`.

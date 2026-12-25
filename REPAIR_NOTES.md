# UHSAF portal — targeted repair, 25 December 2026

## Diagnosis

The supplied active application is standalone PHP / MySQL, not NocoBase. The compatibility function `noco()` returns the local `Store` in `app/lib/db.php`, which uses PDO, and `safe_list()` uses the same Store. Both `app/tasks.php` and `app/dashboard.php` load the same `app/bootstrap.php` and list tasks through this data layer. The text "UHSAF database connection failed" originates in the PDO connection catch block in `app/lib/db.php`.

MySQL 1045 means the server rejected the account's connection/authentication attempt. This is not evidence that the password is necessarily wrong. The active file contains no Tasks-specific database credentials or separate connection implementation. The reason for a live Tasks-only failure cannot be established from the source alone; the exact deployed route, deployed configuration, effective environment variable and the server-side MySQL account/host permissions require verification on Hostinger. The active config supports UHSAF_DB_PASSWORD as an environment override; it was preserved byte-for-byte, with all existing settings and credentials. No connection was attempted.

The ZIP also contained two alternate Tasks scripts in the active app folder and a complete older backup site. In particular, tasks-dl.php contained output before declare(strict_types=1), which can cause a fatal PHP error if used as the live page. That is a separate problem, not the cause of SQLSTATE 1045. Do not deploy or rename backup versions into active routes.

## Changes

- app/tasks.php: One Admin/Super Admin permission gate used for all mutations and action buttons; delete now works for both administrator roles through the existing Store::destroy method with CSRF protection and confirmation. Employees can only view their own tasks. Validates task action/ID and selected employee, preserves existing assigned date on edit, includes description-only updates in notification triggering, and reports assignment notification failure accurately. Search, filters, task statistics, modal form, styling and existing task assignment/status behavior retained.
- app/lib/db.php: A successful PDO connection is reused as before. A failed connection is now memoized for the current request, so bootstrap, task list and notification helpers do not repeatedly attempt failed authentication in one request. The detailed PDO message remains in the server error log and the user-facing message is generic. This does not change MySQL account/grants or fix externally rejected credentials.
- app/lib/auth.php and app/lib/helpers.php: Protected pages return a controlled HTTP 503 if active account validation fails, rather than continuing with unverified session privileges. Employee row filtering verifies ownership defensively, and notifications are filtered using only employee_record_id (notifications has no employee_id column). Employee task notification dates use MySQL/MariaDB-compatible UTC datetime format.
- app/api/index.php: The existing employee-only field/mobile API allows task reads, but denies all task writes with 403 when authenticated (401 if unauthenticated); the old PATCH route allowed employees to modify their own task title/status/remarks. Admins manage tasks through the web portal. Bearer authentication failures now enter the API error handler; connection failures return JSON 503. If the Flutter app still displays its old task-complete control, its backend will reject that action; Flutter source was not supplied.
- app/api/notifications-count.php: Returns HTTP 503 on failed account verification/notification reads so polling does not falsely replace the notification badge with zero.
- .htaccess and router.php: Deny web access to old backup task scripts, bkp-old and .git. These inactive backup files and git history are excluded from this deployable ZIP; they remain in the original uploaded archive.
- README.md: Updated task permission description.
- REPAIR_NOTES.md: This repair report.

## Deploy safely on the existing Hostinger website

1. Back up the current website (including app/config.php) and database first. Back up only; do not import or run any SQL from this archive.
2. The ZIP contains the complete active project under uhsaf/. Extract locally and copy changed files into the matching existing document root. Keep the working server app/config.php; do not replace it or reset credentials. The bundled config is byte-identical to the uploaded version, not verified against production. Keep this archive private because the supplied config includes private connection settings.
3. For a minimal overlay, upload the eight changed runtime files: app/tasks.php, app/lib/db.php, app/lib/auth.php, app/lib/helpers.php, app/api/index.php, app/api/notifications-count.php, .htaccess, router.php. Preserve all existing public/uploads contents. On hosting without the local dev router, router.php is not needed.
4. Check the actual active URL is /tasks (or /app/tasks.php), and that no older tasks-dl.php, tasks-bkp copy.php, or bkp-old directory is accessible. Keep backups outside the public document root.
5. If 1045 persists, compare the working dashboard and failing Tasks URL on the same Hostinger site/account. Verify that both really execute app/bootstrap.php and app/config.php from this deployment, that any UHSAF_DB_PASSWORD environment override matches the existing authorized configuration, and have Hostinger verify the MySQL account's authorization for the connecting host/IP address. Check the error log entry from that exact request; no password is needed in a support message. Do not change passwords or grant broad access merely to test.
6. Test against a staging copy: Admin and Super Admin can assign, edit, complete and delete a disposable task; employees can view only their own tasks and cannot POST even with a valid CSRF token. Verify search, filters, modal, assignment/update/complete notifications, invalid CSRF rejection, employee mobile task write rejection (403), and user isolation. Test inactive sessions and simulated connection failure. Do not delete production records as a test.

## Validation completed and limitations

- Inspected the complete active PHP source tree and relevant shared connection, authentication, layout, API, task and notification paths.
- Static lexical/delimiter and literal-include checks completed for all 30 active PHP files; no issues flagged. Confirmed the task mutation gates, employee ownership safeguards, API write denial and delete confirmation in source.
- Existing portal JavaScript passed node --check; CSS, JavaScript and SQL files remain byte-identical.
- app/config.php is byte-identical; no records/tables/configuration were changed on a server.
- Native PHP CLI is not installed in this execution environment. Static checks are NOT equivalent to php -l, so PHP lint and live/runtime tests remain pending. On a machine with PHP 8.1+ (or Hostinger SSH if available), run from the deployed project directory:

      find . -name '*.php' -type f -print0 | xargs -0 -n 1 php -l

  Windows PowerShell:

      Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }

This is a focused repair, not a promise that every possible hosting/database/runtime issue has been resolved. The MySQL 1045 origin is confirmed in source, but the live server rejection and why it appeared only on Tasks are not verified.

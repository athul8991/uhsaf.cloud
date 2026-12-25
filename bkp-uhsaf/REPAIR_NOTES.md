# UHSAF Portal repaired package — 24 December 2026

## Implemented
- Tasks accessible to signed-in employees, but only their assigned tasks are shown. Only administrators can create, edit, or update task status; only super admins can delete tasks.
- Employee dashboard task, leave, visit, attendance and notification listings fail closed when no employee is linked.
- Notification read operations check ownership for employees; sending is administrator-only.
- Notification badge count uses employee scoping; polling reduced to at most once every two minutes and paused in hidden tabs.
- Database connection failures no longer disclose connection credentials/host details to the browser.
- API CORS no longer reflects arbitrary third-party origins.
- Employee visit submission uses the linked employee code.
- Removed .git history and diagnostic/test entry points from deployment archive.
- Removed the embedded database password from config.php.

## Required before deployment
1. Rotate the old Hostinger MySQL password immediately. The original uploaded ZIP contained it.
2. Set UHSAF_DB_PASSWORD in your hosting environment, or replace SET_DATABASE_PASSWORD_HERE in app/config.php with the newly rotated password on the server. Never upload credentials to public repositories.
3. Back up the existing website and MySQL database, then deploy the archive contents to the matching document root.
4. Test employee, admin and super admin roles against a staging database before production deployment.

## Limits of validation
All packaged PHP files passed `php -l` syntax validation. No live database, browser, or end-to-end authentication testing was performed. Some other pages and mobile API routes may need further role/ownership review. This is a targeted repair package, not a certification that every feature or security issue is fixed. The hosting plan's MySQL hourly limit remains in effect.

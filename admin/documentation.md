# Admin page authorization

Every admin page requires an authenticated user whose session role is exactly `admin`. Each page calls `AuthController::requireRole('admin')` before producing output:

- `dashboard.php`
- `transactions.php`
- `user.php`

The guard first validates the authenticated session and its active account status. Missing, malformed, or inactive sessions are destroyed and redirected to `/public/login.php`. Authenticated users with a different role receive HTTP 403 and cannot continue to the page content. The role used for this check is stored in the session only after a successful login.
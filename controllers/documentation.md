# Authentication controller

`AuthController` coordinates credential verification and session lifecycle. It receives a `UserModel` in its constructor; it does not read HTTP request parameters itself.

## Login flow

`public/login.php` accepts `identifier` (username or email) and `password` from a POST form, validates that both are non-empty strings, then passes them to `AuthController::login($identifier, $password)`.

The controller:

1. Calls `UserModel::findForAuthentication()` to retrieve only `user_id`, `username`, `password_hash`, `status`, and `role_name`.
2. Rejects missing users, non-active accounts, and passwords that fail `password_verify()`.
3. Starts the session and calls `session_regenerate_id(true)` after valid credentials are verified, preventing reuse of the pre-authentication session ID.
4. Stores only `user_id`, `username`, `status`, and `role_name` in `$_SESSION['user']`; the password hash is never stored in the session.

`login()` returns `true` for success and `false` for invalid credentials or inactive accounts. Session start and ID regeneration failures raise `RuntimeException`.

## Authorization and logout

- `AuthController::requireAuthenticatedUser()` starts the session and returns the authenticated user. Missing, malformed, or non-active session data causes the session to be logged out and the request to redirect to `/public/login.php`.
- `AuthController::requireRole($roleName)` first requires an active authenticated user. A role mismatch returns HTTP 403 and stops execution.
- `AuthController::logout()` clears session data, expires the session cookie using its configured cookie attributes, then destroys the session. A failure to destroy the session raises `RuntimeException`.

The POST-only route `public/logout.php` calls `logout()` and redirects to the login page. Calling it with another HTTP method returns HTTP 405 with `Allow: POST`.
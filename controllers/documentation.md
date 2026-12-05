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

## Account controller

`AccountController` receives an `AccountModel` and handles the account API when its `handleRequest()` method is invoked. It uses the authenticated session user ID for all customer-scoped operations and sends JSON responses with a `success` flag and either `data` or an `error` object. It returns HTTP 401 for unauthenticated requests, 404 when an account is missing or not owned by the caller, 422 for invalid input, 405 for unsupported methods, 403 for forbidden operations, 201 for account creation, and 200 for successful reads or status changes.

Supported requests:

- `GET` with no query parameters lists the authenticated user's accounts.
- `GET?account_id=<id>` returns one owned account and customer information.
- `GET?account_number=<number>` retrieves an owned account by account number.
- `POST` with JSON fields `account_type` and `currency` creates an active, zero-balance account for the authenticated user's customer record.
- `PATCH?account_id=<id>` with JSON `{ "status": "deactivated" }` changes an account's status. Account owners may deactivate only their own accounts. Admins may set any supported status (`active`, `deactivated`, or `suspended`) and may manage accounts across customers.

The controller rejects unauthenticated/inactive sessions and destroys invalid session data. Use the `AccountController` from an application route after creating a PDO-backed `AccountModel`; including the controller alone does not dispatch a request.
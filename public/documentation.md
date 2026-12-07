# Public authentication pages

## Login

`login.php` presents a POST form with the `identifier`, `password`, and session-bound `csrf_token` fields. The identifier may be a username or email. The page checks the CSRF token and input types before constructing `UserModel` and delegating authentication to `AuthController::login()`. Missing or invalid CSRF tokens receive HTTP 403; invalid credentials or an inactive account display a generic error. The model's password hash is not rendered or retained in the session.

The token is generated using cryptographically secure randomness and is compared in constant time. After credentials are verified, the controller regenerates the session ID, creates a fresh CSRF token, and stores the authenticated user's ID, username, active status, and role in `$_SESSION['user']`.

## Protected pages

These pages require an authenticated active user:

- `dashboard.php`
- `transaction.php`
- `transfer.php`

Requests without a valid active-user session are logged out and redirected to `login.php`.

`accounts.php` is the account JSON API. It loads the PDO connection and calls `AccountController::handleRequest()`, which validates the authenticated session and returns JSON errors instead of redirecting.

### Account API

- `GET /public/accounts.php` lists the signed-in user's accounts.
- `GET /public/accounts.php?account_id=<id>` returns one account with customer information, if owned by the signed-in user.
- `GET /public/accounts.php?account_number=<number>` looks up an account number within the signed-in user's accounts.
- `POST /public/accounts.php` accepts JSON such as `{ "account_type": "savings", "currency": "USD" }` and creates a zero-balance active account for the signed-in user's customer profile.
- `PATCH /public/accounts.php?account_id=<id>` accepts JSON such as `{ "status": "deactivated" }`. Owners may deactivate their own accounts; only admins may activate or suspend accounts or change status across customer ownership.

An authenticated GET response includes the session CSRF token in its `X-CSRF-Token` response header. Send that value in the `X-CSRF-Token` request header on every POST or PATCH request; missing or invalid tokens are rejected with HTTP 403. Successful requests return `{"success":true,"data":...}`. Errors return `{"success":false,"error":{"code":"...","message":"..."}}`. The API uses HTTP 401 for unauthenticated requests, 403 for forbidden or CSRF-invalid requests, 404 for missing/not-owned accounts, 422 for invalid input, 405 for unsupported methods, and 201 for account creation.

## Logout

Submit a POST request to `logout.php` with the current session CSRF token in the `csrf_token` field to log out. It clears session data, expires the session cookie, destroys the session, then redirects to `login.php`. Invalid tokens receive HTTP 403; non-POST requests receive HTTP 405. A protected page can link a logout form with:

```html
<form method="post" action="/public/logout.php">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(AuthController::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <button type="submit">Log out</button>
</form>
```
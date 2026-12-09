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

`transaction.php` is the transaction JSON API. It loads the PDO connection and calls `TransactionController::handleRequest()`; unlike the protected HTML pages, it returns JSON responses for authentication and validation errors.

### Account API

- `GET /public/accounts.php` lists the signed-in user's accounts.
- `GET /public/accounts.php?account_id=<id>` returns one account with customer information, if owned by the signed-in user.
- `GET /public/accounts.php?account_number=<number>` looks up an account number within the signed-in user's accounts.
- `POST /public/accounts.php` accepts JSON such as `{ "account_type": "savings", "currency": "USD" }` and creates a zero-balance active account for the signed-in user's customer profile.
- `PATCH /public/accounts.php?account_id=<id>` accepts JSON such as `{ "status": "deactivated" }`. Owners may deactivate their own accounts; only admins may activate or suspend accounts or change status across customer ownership.

An authenticated GET response includes the session CSRF token in its `X-CSRF-Token` response header. Send that value in the `X-CSRF-Token` request header on every POST or PATCH request; missing or invalid tokens are rejected with HTTP 403. Successful requests return `{"success":true,"data":...}`. Errors return `{"success":false,"error":{"code":"...","message":"..."}}`. The API uses HTTP 401 for unauthenticated requests, 403 for forbidden or CSRF-invalid requests, 404 for missing/not-owned accounts, 422 for invalid input, 405 for unsupported methods, and 201 for account creation.

### Transaction API

- `GET /public/transaction.php` lists the authenticated user's transactions; optional `limit` and `offset` query parameters control pagination.
- `GET /public/transaction.php?transaction_id=<id>` reads an accessible transaction.
- `GET /public/transaction.php?view=entries&transaction_id=<id>` reads its ledger entries, subject to transaction ownership/participation authorization.
- `POST /public/transaction.php` creates a `deposit`, `withdrawal`, `payment`, or `transfer`. Requests require `transaction_type` and a positive `amount`; amounts must be integers or decimal strings with at most two fractional digits. Floats are rejected. Deposits, withdrawals, and payments require an owned `account_id`. Transfers require `sender_account_id` owned by the caller and a `recipient_account_id` belonging to any customer; both accounts must be active and have the same currency.

As with the account API, authenticated GET responses include `X-CSRF-Token`, which must be returned on POST requests. The transaction API returns HTTP 201 for successful creation, 401 for unauthenticated requests, 403 for forbidden account access or invalid CSRF, 404 for inaccessible transaction records, 409 for account or balance conflicts, 422 for invalid input, and 405 for unsupported methods. Unhandled exceptions are logged at the `transaction.php` entry point and return a generic JSON HTTP 500 response without exposing internal details. For entry lookup, inaccessible/nonexistent transactions return 404, while an accessible transaction with no entries returns an empty list.

## Logout

Submit a POST request to `logout.php` with the current session CSRF token in the `csrf_token` field to log out. It clears session data, expires the session cookie, destroys the session, then redirects to `login.php`. Invalid tokens receive HTTP 403; non-POST requests receive HTTP 405. A protected page can link a logout form with:

```html
<form method="post" action="/public/logout.php">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(AuthController::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <button type="submit">Log out</button>
</form>
```
# Authentication controller

`AuthController` coordinates credential verification and session lifecycle. It receives a `UserModel` in its constructor; it does not read HTTP request parameters itself.

## Login flow

`public/login.php` accepts `identifier` (username or email), `password`, and a session-bound `csrf_token` from a POST form. The controller's `csrfToken()` creates a cryptographically random 256-bit token in the session; `isValidCsrfToken()` compares submitted tokens with `hash_equals()`. The login page rejects an invalid/missing token with HTTP 403 before checking credentials. On successful login, the session ID is regenerated and a fresh CSRF token is generated for the authenticated session.

The controller:

1. Calls `UserModel::findForAuthentication()` to retrieve only `user_id`, `username`, `password_hash`, `status`, and `role_name`.
2. Rejects missing users, non-active accounts, and passwords that fail `password_verify()`.
3. Starts the session and calls `session_regenerate_id(true)` after valid credentials are verified, preventing reuse of the pre-authentication session ID.
4. Stores only `user_id`, `username`, `status`, and `role_name` in `$_SESSION['user']`; the password hash is never stored in the session.

`login()` returns `true` for success and `false` for invalid credentials or inactive accounts. Session start and ID regeneration failures raise `RuntimeException`.

## Authorization and logout

- `AuthController::currentAuthenticatedUser()` verifies the session user against the database on every protected request, refreshes the username and role, and destroys sessions for missing, deactivated, suspended, or invalid users. `requireAuthenticatedUser()` redirects when that check fails.
- `AuthController::requireRole($roleName)` first requires an active authenticated user. A role mismatch returns HTTP 403 and stops execution.
- Sessions use strict mode, cookie-only IDs, HttpOnly and SameSite=Lax cookies, and the Secure flag on HTTPS. Login regenerates the session ID after credentials are verified.
- `AuthController::logout()` clears session data, expires the session cookie using its configured cookie attributes, then destroys the session. A failure to destroy the session raises `RuntimeException`.

The POST-only route `public/logout.php` requires a valid session CSRF token in the `csrf_token` form field before calling `logout()` and redirecting to the login page. Invalid or missing tokens return HTTP 403; other HTTP methods return HTTP 405 with `Allow: POST`.

## Account controller

`AccountController` receives an `AccountModel` and handles the account API when its `handleRequest()` method is invoked. It uses the authenticated session user ID for all customer-scoped operations and sends JSON responses with a `success` flag and either `data` or an `error` object. It returns HTTP 401 for unauthenticated requests, 404 when an account is missing or not owned by the caller, 422 for invalid input, 405 for unsupported methods, 403 for forbidden operations, 201 for account creation, and 200 for successful reads or status changes.

Supported requests:

- `GET` with no query parameters lists the authenticated user's accounts.
- `GET?account_id=<id>` returns one owned account and customer information.
- `GET?account_number=<number>` retrieves an owned account by account number.
- `POST` with JSON fields `account_type` and `currency` creates an active, zero-balance account for the authenticated user's customer record.
- `PATCH?account_id=<id>` with JSON `{ "status": "deactivated" }` changes an account's status. Account owners may deactivate only their own accounts. Admins may set any supported status (`active`, `deactivated`, or `suspended`) and may manage accounts across customers.

The controller rejects unauthenticated/inactive sessions and destroys invalid session data. A successful authenticated GET returns the session CSRF token in the `X-CSRF-Token` response header. POST and PATCH must send that token back in the `X-CSRF-Token` request header; missing or invalid tokens receive HTTP 403 before the account operation is run. Use the `AccountController` from an application route after creating a PDO-backed `AccountModel`; including the controller alone does not dispatch a request.

## Transaction controller

`TransactionController` receives a `TransactionModel` and dispatches the JSON transaction API through `handleRequest()`. The public route in `public/transaction.php` creates the PDO-backed model and invokes the controller. Only `GET` and `POST` are supported. The controller validates the active session, JSON/form body shape, transaction type, amount format, account identifiers, and CSRF token before calling the transaction model. Ownership and account-state checks are enforced by the model; attempts to use an account the caller does not own return HTTP 403.

Supported requests:

- `GET /public/transaction.php` lists the signed-in user's transactions. Optional `limit` (integer from `1` to `100`, default `50`) and `offset` (non-negative integer, default `0`) query parameters paginate the results.
- `GET /public/transaction.php?transaction_id=<id>` retrieves a transaction initiated by the caller or involving one of the caller's accounts.
- `GET /public/transaction.php?view=entries&transaction_id=<id>` retrieves ledger entries only when the caller initiated the transaction or owns an involved account. Missing or inaccessible transactions return HTTP 404; an accessible transaction with no entries returns an empty array.
- `POST /public/transaction.php` creates a transaction. The JSON body (or form fields) must include `transaction_type`, `amount`, and a unique 64-character lowercase hexadecimal `idempotency_key`. Repeating the key with the same payload returns the original transaction ID; reusing it with different details returns HTTP 409. Amounts may be positive integers or decimal strings with up to 16 whole-number digits and 2 fractional digits, such as `25` or `"25.50"`; JSON floating-point numbers are rejected to avoid precision loss. An optional `description` must be a string.
- Deposit, withdrawal, and payment requests additionally require `account_id`, which must belong to the signed-in user.
- Transfers require `sender_account_id` and `recipient_account_id`. The sender must belong to the signed-in user; the recipient may belong to another customer. The model requires both accounts to be active and use the same currency.

Every successful authenticated GET returns the session CSRF token in `X-CSRF-Token`. POST requests must include it in that request header. Responses use JSON with a `success` flag and either `data` or `error`; status codes include 401 for missing authentication, 403 for invalid CSRF or forbidden account access, 404 for inaccessible transaction records, 409 for account-state or balance conflicts, 422 for invalid input, 405 for unsupported methods, 201 for a completed transaction, and 500 for unexpected failures. Unhandled exceptions are logged and converted to a generic JSON 500 response by the `public/transaction.php` entry point; internal exception details are not returned to clients.
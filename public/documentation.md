# Public banking pages

## Authentication

`login.php` accepts a username or email, password, and session-bound CSRF token. It delegates credential verification to `AuthController::login()` and displays a generic error for invalid credentials or inactive accounts. Successful login regenerates the session ID and stores only the user ID, username, status, and role. Authenticated users visiting login or registration are redirected to the appropriate dashboard.

Sessions use strict mode, cookie-only IDs, HttpOnly and SameSite=Lax cookies, and the Secure flag on HTTPS. Protected page and API requests revalidate the session user's current status and role against the database; deactivated, suspended, missing, or invalid users are logged out.

The HTML pages `dashboard.php`, `account-view.php`, `transfer.php`, `history.php`, `profile.php`, and `help.php` require authentication. `logout.php` accepts POST only and requires a valid CSRF token before destroying the session.

## Account API

- `GET /public/accounts.php` lists the signed-in user's accounts.
- `GET /public/accounts.php?account_id=<id>` returns one account with customer information, if owned by the signed-in user.
- `GET /public/accounts.php?account_number=<number>` looks up an account number within the signed-in user's accounts.
- `POST /public/accounts.php` accepts JSON such as `{ "account_type": "savings", "currency": "USD" }` and creates a zero-balance active account for the signed-in user's customer profile.
- `PATCH /public/accounts.php?account_id=<id>` accepts JSON such as `{ "status": "deactivated" }`. Owners may deactivate their own accounts; only admins may activate or suspend accounts or change status across customer ownership.

Authenticated GET responses include the session CSRF token in `X-CSRF-Token`; send it in the request header on every POST or PATCH. The account page shows account statuses and lets owners deactivate active accounts. The transaction form selects the current user's active accounts, while server-side ownership checks remain authoritative.

## Transaction API

- `GET /public/transaction.php` lists the authenticated user's transactions; optional `limit` (1–100, default `50`) and `offset` (default `0`) query parameters control pagination.
- `GET /public/transaction.php?transaction_id=<id>` reads an accessible transaction.
- `GET /public/transaction.php?view=entries&transaction_id=<id>` reads ledger entries only when the caller initiated the transaction or owns an involved account.
- `POST /public/transaction.php` creates a `deposit`, `withdrawal`, `payment`, or `transfer`. Requests require `transaction_type`, a positive `amount`, and a fresh 64-character lowercase hexadecimal `idempotency_key`. Amounts must be integers or decimal strings with at most two fractional digits; floats are rejected. Deposits, withdrawals, and payments require an owned `account_id`. Transfers require `sender_account_id` owned by the caller and a `recipient_account_id` belonging to any customer; both accounts must be active and have the same currency.

The database stores each idempotency key and a fingerprint of its request. Repeating the same key and payload returns the original transaction; reusing the key with different details returns HTTP 409. GET responses include `X-CSRF-Token`, which must be returned on POST requests. Unhandled exceptions are logged and returned as generic JSON HTTP 500 responses. Inaccessible transactions return 404, while an accessible transaction with no ledger entries returns an empty list.

The history page displays 50 transactions per page with Previous/Next controls; its filter applies to the loaded page. Existing databases must run `database/migrate_transaction_idempotency.sql` once before using the updated transaction API. Fresh installs receive the required columns and unique index through `database/schema.sql`.

## Registration

`register.php` serves the unauthenticated customer registration form and JSON POST endpoint, accepting `username`, `email`, `password`, `confirm_password`, `first_name`, `last_name`, and optional `phone`. Success returns `201` with a message; validation, duplicate, CSRF, and server failures return JSON error objects with appropriate HTTP status codes. Registration creates the user and customer profile atomically. It does not create a bank account or accept a role or status from the visitor.

# Public banking pages

`account-view.php` uses `assets/js/banking-read.js` to load the authenticated user's accounts from `accounts.php`, submit account creation with the API's CSRF token, deactivate owned active accounts through the existing `PATCH` endpoint, and refresh the list after changes.

`transfer.php` submits deposit, withdrawal, transfer, or payment requests to `transaction.php`. Source choices come from the user's active accounts; transfer-only recipient fields and request parameter names follow the existing transaction controller contract. Each transaction includes a cryptographically random idempotency key, retained for retries with unchanged form values. The page reports API success and validation/server errors, disables its submit button during a request, and refreshes recent activity after success.

`history.php` loads 50 transactions per page through `transaction.php`, with Previous/Next controls and a filter applied to the loaded page. `register.php` serves the unauthenticated customer registration form and JSON POST endpoint, accepting `username`, `email`, `password`, `confirm_password`, `first_name`, `last_name`, and optional `phone`. Success returns `201` with a message; validation, duplicate, CSRF, and server failures return JSON error objects with appropriate HTTP status codes. The page uses the existing session CSRF token and `assets/js/register.js`; successful registration redirects to sign in without logging the customer in.

Registration creates the user and customer profile atomically. It does not create a bank account or accept a role or status from the visitor.

Existing databases must run `database/migrate_transaction_idempotency.sql` once before using transaction submission. Fresh installs get the same columns and unique index from `database/schema.sql`.

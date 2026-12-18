# Public banking pages

`account-view.php` uses `assets/js/banking-read.js` to load the authenticated user's accounts from `accounts.php`, submit account creation with the API's CSRF token, and refresh the list on success.

`transfer.php` submits deposit, withdrawal, transfer, or payment requests to `transaction.php`. Transfer-only recipient fields and request parameter names follow the existing transaction controller contract. The page reports API success and validation/server errors, disables its submit button during a request, and refreshes the recent-transaction list after a successful submission.

`history.php` loads the authenticated user's transactions through `transaction.php`; its filter is applied by `banking-read.js` to the rendered fields. `register.php` is intentionally marked unavailable because the project has no registration endpoint or registration method; it does not collect or submit credentials.

No backend files or API contracts were changed for this integration.

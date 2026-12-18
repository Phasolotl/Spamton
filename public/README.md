# Public banking pages

`account-view.php` uses `assets/js/banking-read.js` to load the authenticated user's accounts from `accounts.php`, submit account creation with the API's CSRF token, and refresh the list on success.

`transfer.php` submits deposit, withdrawal, transfer, or payment requests to `transaction.php`. Transfer-only recipient fields and request parameter names follow the existing transaction controller contract. The page reports API success and validation/server errors, disables its submit button during a request, and refreshes the recent-transaction list after a successful submission.

`history.php` loads the authenticated user's transactions through `transaction.php`; its filter is applied by `banking-read.js` to the rendered fields. `register.php` serves the unauthenticated customer registration form and JSON POST endpoint, accepting `username`, `email`, `password`, `confirm_password`, `first_name`, `last_name`, and optional `phone`. Success returns `201` with a message; validation, duplicate, CSRF, and server failures return JSON error objects with appropriate HTTP status codes. The page uses the existing session CSRF token and `assets/js/register.js`; successful registration redirects to sign in without logging the customer in.

Registration creates the user and customer profile atomically. It does not create a bank account or accept a role or status from the visitor.

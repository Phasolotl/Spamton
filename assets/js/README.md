# Banking frontend scripts

`banking-read.js` renders account and transaction records using DOM nodes and `textContent`, using the field names returned by the existing models. It retrieves CSRF tokens from authenticated API GET responses and includes them with same-origin JSON POST/PATCH requests. It handles account creation and owner deactivation, source-account selection, all supported transaction types, in-flight duplicate-submit prevention, retry-safe transaction idempotency keys, paginated history, and filtering of the loaded history page.

Pages that render account lists, transaction history, or transaction forms load this script with `defer`.

`register.js` submits the public registration form to `public/register.php` using the session CSRF token and same-origin credentials, displays server-side validation errors, disables repeated submission, and redirects successful registrations to the login page.

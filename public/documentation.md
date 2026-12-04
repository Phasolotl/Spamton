# Public authentication pages

## Login

`login.php` presents a POST form with the `identifier` and `password` fields. The identifier may be a username or email. The page checks input types and non-empty values, constructs `UserModel` using the PDO connection, then delegates authentication to `AuthController::login()`. Successful login redirects to `dashboard.php`; invalid credentials or an inactive account display a generic error. The model's password hash is not rendered or retained in the session.

After credentials are verified, the controller regenerates the session ID and stores the authenticated user's ID, username, active status, and role in `$_SESSION['user']`.

## Protected pages

These pages call `AuthController::requireAuthenticatedUser()` before output:

- `dashboard.php`
- `accounts.php`
- `transaction.php`
- `transfer.php`

Requests without a valid active-user session are logged out and redirected to `login.php`.

## Logout

Submit a POST request to `logout.php` to log out. It clears session data, expires the session cookie, destroys the session, then redirects to `login.php`. Non-POST requests receive HTTP 405. A protected page can link a logout form with:

```html
<form method="post" action="/public/logout.php">
    <button type="submit">Log out</button>
</form>
```
# Models

The `models/` directory contains database-access classes. They do not handle HTTP requests, read request parameters, or produce responses. Each model receives a configured `PDO` connection through its constructor and uses prepared statements for queries.

## Setup and usage

`../config/database.php` creates a PDO connection in `$pdo`, using the `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` environment variables (with local development defaults). From an application entry point, load the connection and controller like this:

```php
require_once 'config/database.php';
require_once 'controllers/auth_controller.php';

$auth = new AuthController(new UserModel($pdo));
$authenticated = $auth->login($identifier, $password);
```

The examples assume the MySQL tables defined in `../database/schema.sql`. PDO is configured to throw exceptions on database errors and return rows as associative arrays.

## `UserModel`

Provides database-backed user lookup. Authentication decisions and session handling are performed by `AuthController`:

- `findById(int $userId): ?array` retrieves a user by ID.
- `findByUsernameOrEmail(string $identifier): ?array` looks up a username or email. The result includes the role name and any customer or staff profile fields, using `LEFT JOIN`s so a missing profile does not hide the user.
- `findForAuthentication(string $identifier): ?array` returns only `user_id`, `username`, `password_hash`, `status`, and `role_name`, for use by the authentication controller only.

`public/login.php` accepts a username/email and password from its POST form and passes them to `AuthController::login(string $identifier, string $password): bool`. The controller gets the record from `findForAuthentication()`, checks that the account status is `active`, and verifies the submitted password with `password_verify()`. Invalid credentials or a non-active account return `false`. On success, the controller starts the session, regenerates its ID to prevent session fixation, and stores the user ID, username, status, and role in `$_SESSION['user']` without `password_hash`. Session start or ID regeneration failures raise a `RuntimeException`. Do not expose the result of `findForAuthentication()` to clients or store its password hash in a session.

`AuthController::requireAuthenticatedUser()` redirects unauthenticated or inactive sessions to `/public/login.php` and destroys their session. `AuthController::requireRole('admin')` additionally returns HTTP 403 unless the authenticated user's role is `admin`. The public dashboard, account, transaction, and transfer pages require an active authenticated session; the admin dashboard, transaction, and user pages require the admin role.

`POST /public/logout.php` clears the session data, expires the session cookie, destroys the session, and redirects to the login page. It rejects other HTTP methods with HTTP 405. A protected page can provide a logout form using `method="post"` and `action="/public/logout.php"`.

## `AccountModel`

Retrieves accounts and balances and supports setting a balance:

- `getAccountsForUser(int $userId): array` returns accounts linked to the user's customer record.
- `getAccount(int $accountId, int $userId): ?array` retrieves one account only if it belongs to that user.
- `getBalance(int $accountId, int $userId): ?string` returns the balance as a decimal string, or `null` when the account is not owned by that user.
- `updateBalance(int $accountId, int $userId, string $balance): bool` accepts a non-negative decimal with up to two fractional digits, and updates only an active account owned by that user. It returns `false` if no matching active account exists. If the requested balance is already set, it checks ownership and status separately because a database may report zero changed rows for an unchanged value.

Balances are strings to avoid floating-point rounding in monetary values. This method only updates the account balance; it does not create a transaction record.

## `TransactionModel`

Records transactions and reads a user's transaction history:

- `recordTransaction(int $initiatedBy, string $amount, string $type, array $entries, string $status = 'completed', ?string $description = null): int` validates the transaction type, status, positive decimal amounts, and entry fields. It inserts the transaction and its account entries in one PDO transaction, commits on success, and rolls back and rethrows the error if an insert fails. The returned integer is the new transaction ID.
- `getHistoryForUser(int $userId, int $limit = 50, int $offset = 0): array` returns transactions initiated by the user or associated with one of the user's accounts through transaction entries. Results are ordered newest first and support pagination.

Each entry passed to `recordTransaction()` has this shape:

```php
[
    'account_id' => 12,
    'amount' => '25.00',
    'entry_type' => 'debit', // or 'credit'
]
```

Recording a transaction does not update account balances. Callers must coordinate balance changes and transaction records appropriately for the operation they implement.

## Database and validation behavior

All model SQL uses prepared statements; user-provided values are bound as parameters rather than interpolated into SQL. Invalid amounts, transaction types/statuses, entry data, and history pagination arguments raise `InvalidArgumentException`. Database errors are allowed to propagate as PDO exceptions (or the original error when transaction recording rolls back).

# Models

The `models/` directory contains database-access classes. They do not handle HTTP requests, read request parameters, or produce responses. Each model receives a configured `PDO` connection through its constructor and uses prepared statements for queries.

## Setup and usage

`config/database.php` creates a PDO connection in `$pdo`, using the `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` environment variables (with local development defaults). Include the connection and the model files where needed:

```php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/user.php';
require_once __DIR__ . '/../models/account.php';
require_once __DIR__ . '/../models/transaction.php';

$users = new UserModel($pdo);
$accounts = new AccountModel($pdo);
$transactions = new TransactionModel($pdo);
```

The examples assume the MySQL tables defined in `database/schema.sql`. PDO is configured to throw exceptions on database errors and return rows as associative arrays.

## `UserModel`

Provides user lookup and credential authentication:

- `findById(int $userId): ?array` retrieves a user by ID.
- `findByUsernameOrEmail(string $identifier): ?array` looks up a username or email. The result includes the role name and any customer or staff profile fields, using `LEFT JOIN`s so a missing profile does not hide the user.
- `authenticate(string $identifier, string $password): ?array` retrieves the stored password hash and status, then uses `password_verify()`. It returns user information only when the account status is `active` and the password matches; otherwise it returns `null`.
- `getUserInfo(int $userId): ?array` is an alias for `findById()`.

Password hashes are not included in the user information returned by the lookup methods.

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
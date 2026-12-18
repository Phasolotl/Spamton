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
- `findForAuthentication(string $identifier): ?array` returns exactly `user_id`, `username`, `password_hash`, `status`, and `role_name`, for use by the authentication controller only. The password hash is deliberately not selected by the regular user lookup methods.

The authentication lookup accepts either username or email. It uses a prepared statement and prioritizes an exact username match if an identifier happens to match both fields. `public/login.php` passes submitted credentials to `AuthController`; it does not change model behavior or return the hash to the browser. Do not expose `findForAuthentication()` results or store their password hash in a session.

CSRF tokens are part of the controller/session layer, not the model. Login and logout forms require the session token, and the account API requires a token for state-changing requests.

`AuthController::currentAuthenticatedUser()` rechecks the signed-in user's status and role against the database for every protected request, refreshes the session identity, and destroys sessions for missing or inactive users. `AuthController::requireAuthenticatedUser()` redirects when that check fails; `requireRole('admin')` additionally returns HTTP 403 unless the current database role is `admin`.

`POST /public/logout.php` clears the session data, expires the session cookie, destroys the session, and redirects to the login page. It rejects other HTTP methods with HTTP 405. A protected page can provide a logout form using `method="post"` and `action="/public/logout.php"`.

## `AccountModel`

Provides prepared-statement database operations for customer accounts:

- `getAccountsForCustomer(int $customerId): array` retrieves accounts linked to a customer record.
- `getAccountsForUser(int $userId): array` returns accounts linked to the user's customer record.
- `getAccount(int $accountId, int $userId): ?array` retrieves one account only if it belongs to that user.
- `getAccountByNumber(string $accountNumber, int $userId): ?array` finds an account number within that user's accounts.
- `getAccountInformation(int $accountId, int $userId): ?array` retrieves the account and its customer contact information, scoped to its owner.
- `ownsAccount(int $accountId, int $userId): bool` checks account ownership.
- `createAccount(int $userId, string $accountType, string $currency): int` validates the account type and currency, requires a customer record for the user, generates a random 16-digit account number, and creates an active account with a zero balance.
- `updateAccountStatusForUser(int $accountId, int $userId, string $status): bool` updates an owned account's status.
- `updateAccountStatus(int $accountId, string $status): bool` updates an account by ID; the controller uses this unrestricted operation only after checking the caller is an admin.
- `getBalance(int $accountId, int $userId): ?string` returns the balance as a decimal string, or `null` when the account is not owned by that user.
- `updateBalance(int $accountId, int $userId, string $balance): bool` accepts a non-negative decimal with up to two fractional digits, and updates only an active account owned by that user. It returns `false` if no matching active account exists. If the requested balance is already set, it checks ownership and status separately because a database may report zero changed rows for an unchanged value.

Supported account types are `checking`, `savings`, and `fixed_deposit`; supported statuses are `active`, `deactivated`, and `suspended`. Balances are strings to avoid floating-point rounding in monetary values. `updateBalance()` changes only the balance; it does not create a transaction record.

## `TransactionModel`

Records financial transactions and reads transaction history:

- `deposit($userId, $accountId, $amount, $description, $idempotencyKey): int` credits an active account owned by the user.
- `withdrawal($userId, $accountId, $amount, $description, $idempotencyKey): int` debits an active account owned by the user if it has sufficient funds.
- `payment($userId, $accountId, $amount, $description, $idempotencyKey): int` debits an active account owned by the user if it has sufficient funds.
- `transfer($userId, $senderId, $recipientId, $amount, $description, $idempotencyKey): int` transfers funds from an account owned by the user to a different customer's account. Both accounts must be active, use the same currency, and the sender must have sufficient funds; the recipient does not need to be owned by the initiating user.

Each operation locks its account rows and updates the transaction record, ledger entries, and balances atomically. A per-user unique idempotency key and request fingerprint make exact retries return the existing transaction while rejecting a reused key with different details. Transfers lock accounts in account-ID order and create one debit and one credit entry. A failed operation rolls back all database changes.

The model verifies ownership of every account used for deposits, withdrawals, and payments, and verifies sender ownership for transfers while permitting a recipient account owned by another customer. Ownership failures raise `TransactionPermissionException` (a `DomainException`); invalid account state, currency mismatch, or insufficient funds raises `DomainException`.

Amounts may be provided as an integer or decimal string, for example `25`, `'25.5'`, or `'25.50'`. Public transaction methods accept `string|int`; values are normalized to a decimal string and stored to two decimal places. Amounts must be positive, have at most 16 whole-number digits, and have no more than two fractional digits. Floats are rejected to avoid precision loss; pass decimal values as strings.

- `getTransactionById($transactionId, $userId): ?array` retrieves a transaction if the user initiated it or owns an account involved in it.
- `getTransactionsForUser($userId, $pagination): array` returns transactions initiated by the user or associated with one of the user's accounts. Pass an array with optional `limit` (default `50`) and `offset` (default `0`) keys; results are ordered newest first.
- `getTransactionEntries($transactionId, $userId): ?array` returns the ledger entries only when the transaction was initiated by the user or involves one of the user's accounts. It returns `null` for an inaccessible or nonexistent transaction, and an empty array when the accessible transaction has no entries.

## Database and validation behavior

All model SQL uses prepared statements; user-provided values are bound as parameters rather than interpolated into SQL. Invalid amounts, transaction types/statuses, entry data, idempotency keys, and history pagination arguments raise `InvalidArgumentException`. Database errors are allowed to propagate as PDO exceptions (or the original error when transaction recording rolls back).

New installs need the idempotency columns and unique index in `database/schema.sql`. Existing installs must run `database/migrate_transaction_idempotency.sql` once before transaction submissions are accepted.

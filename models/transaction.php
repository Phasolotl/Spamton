<?php

declare(strict_types=1);

class TransactionPermissionException extends DomainException
{
}

class TransactionModel
{
    private const TRANSACTION_TYPES = ['deposit', 'withdrawal', 'payment', 'transfer'];
    private const TRANSACTION_STATUSES = ['pending', 'cancelled', 'completed'];
    private const ENTRY_TYPES = ['debit', 'credit'];

    public function __construct(private PDO $pdo)
    {
    }

    public function deposit(
        $userId,
        $accountId,
        string|int $amount,
        $description,
        string $idempotencyKey
    ): int {
        $userId = $this->positiveId($userId, 'userId');
        $accountId = $this->positiveId($accountId, 'accountId');
        $amount = $this->validatedAmount($amount);
        $description = $this->validatedDescription($description);
        $idempotencyKey = $this->validatedIdempotencyKey($idempotencyKey);
        $requestHash = $this->requestFingerprint('deposit', [$accountId], $amount, $description);

        return $this->withIdempotency($userId, $idempotencyKey, $requestHash, function () use (
            $userId,
            $accountId,
            $amount,
            $description,
            $idempotencyKey,
            $requestHash
        ): int {
            $account = $this->lockUserAccount($accountId, $userId);
            $this->requireActiveAccount($account);

            $transactionId = $this->insertTransaction(
                $userId,
                $amount,
                'deposit',
                $description,
                $idempotencyKey,
                $requestHash
            );
            $this->insertEntry($transactionId, $accountId, $amount, 'credit');
            $this->changeBalance($accountId, $amount, true);

            return $transactionId;
        });
    }

    public function withdrawal(
        $userId,
        $accountId,
        string|int $amount,
        $description,
        string $idempotencyKey
    ): int {
        $userId = $this->positiveId($userId, 'userId');
        $accountId = $this->positiveId($accountId, 'accountId');
        $amount = $this->validatedAmount($amount);
        $description = $this->validatedDescription($description);
        $idempotencyKey = $this->validatedIdempotencyKey($idempotencyKey);
        $requestHash = $this->requestFingerprint('withdrawal', [$accountId], $amount, $description);

        return $this->withIdempotency($userId, $idempotencyKey, $requestHash, function () use (
            $userId,
            $accountId,
            $amount,
            $description,
            $idempotencyKey,
            $requestHash
        ): int {
            $account = $this->lockUserAccount($accountId, $userId);
            $this->requireActiveAccount($account);
            $this->requireSufficientFunds($account, $amount);

            $transactionId = $this->insertTransaction(
                $userId,
                $amount,
                'withdrawal',
                $description,
                $idempotencyKey,
                $requestHash
            );
            $this->insertEntry($transactionId, (int) $account['account_id'], $amount, 'debit');
            $this->changeBalance((int) $account['account_id'], $amount, false);

            return $transactionId;
        });
    }

    public function transfer(
        $userId,
        $senderId,
        $recipientId,
        string|int $amount,
        $description,
        string $idempotencyKey
    ): int {
        $userId = $this->positiveId($userId, 'userId');
        $senderId = $this->positiveId($senderId, 'senderId');
        $recipientId = $this->positiveId($recipientId, 'recipientId');
        $amount = $this->validatedAmount($amount);
        $description = $this->validatedDescription($description);
        $idempotencyKey = $this->validatedIdempotencyKey($idempotencyKey);
        $requestHash = $this->requestFingerprint(
            'transfer',
            [$senderId, $recipientId],
            $amount,
            $description
        );

        if ($senderId === $recipientId) {
            throw new InvalidArgumentException('Sender and recipient accounts must be different.');
        }

        return $this->withIdempotency($userId, $idempotencyKey, $requestHash, function () use (
            $userId,
            $senderId,
            $recipientId,
            $amount,
            $description,
            $idempotencyKey,
            $requestHash
        ): int {
            $accounts = $this->lockAccounts([$senderId, $recipientId]);
            $sender = $accounts[$senderId];
            $recipient = $accounts[$recipientId];
            if ((int) $sender['user_id'] !== $userId) {
                throw new TransactionPermissionException('The sender account does not belong to this user.');
            }
            if ($sender['currency'] !== $recipient['currency']) {
                throw new DomainException('Transfers between different currencies are not supported.');
            }
            $this->requireActiveAccount($sender);
            $this->requireActiveAccount($recipient);
            $this->requireSufficientFunds($sender, $amount);

            $transactionId = $this->insertTransaction(
                $userId,
                $amount,
                'transfer',
                $description,
                $idempotencyKey,
                $requestHash
            );
            $this->insertEntry($transactionId, $senderId, $amount, 'debit');
            $this->insertEntry($transactionId, $recipientId, $amount, 'credit');
            $this->changeBalance($senderId, $amount, false);
            $this->changeBalance($recipientId, $amount, true);

            return $transactionId;
        });
    }

    public function payment(
        $userId,
        $accountId,
        string|int $amount,
        $description,
        string $idempotencyKey
    ): int {
        $userId = $this->positiveId($userId, 'userId');
        $accountId = $this->positiveId($accountId, 'accountId');
        $amount = $this->validatedAmount($amount);
        $description = $this->validatedDescription($description);
        $idempotencyKey = $this->validatedIdempotencyKey($idempotencyKey);
        $requestHash = $this->requestFingerprint('payment', [$accountId], $amount, $description);

        return $this->withIdempotency($userId, $idempotencyKey, $requestHash, function () use (
            $userId,
            $accountId,
            $amount,
            $description,
            $idempotencyKey,
            $requestHash
        ): int {
            $account = $this->lockUserAccount($accountId, $userId);
            $this->requireActiveAccount($account);
            $this->requireSufficientFunds($account, $amount);

            $transactionId = $this->insertTransaction(
                $userId,
                $amount,
                'payment',
                $description,
                $idempotencyKey,
                $requestHash
            );
            $this->insertEntry($transactionId, (int) $account['account_id'], $amount, 'debit');
            $this->changeBalance((int) $account['account_id'], $amount, false);

            return $transactionId;
        });
    }

    public function getTransactionById($transactionId, $userId): ?array
    {
        $transactionId = $this->positiveId($transactionId, 'transactionId');
        $userId = $this->positiveId($userId, 'userId');

        $statement = $this->pdo->prepare(
            'SELECT t.transaction_id, t.initiated_by, t.amount, t.transaction_type,
                    t.status, t.description, t.created_at
             FROM transactions t
             WHERE t.transaction_id = :transaction_id
               AND (
                    t.initiated_by = :user_id
                    OR EXISTS (
                        SELECT 1
                        FROM transaction_entries te
                        INNER JOIN accounts a ON a.account_id = te.account_id
                        INNER JOIN customers c ON c.customer_id = a.customer_id
                        WHERE te.transaction_id = t.transaction_id AND c.user_id = :account_user_id
                    )
               )'
        );
        $statement->execute([
            'transaction_id' => $transactionId,
            'user_id' => $userId,
            'account_user_id' => $userId,
        ]);
        $transaction = $statement->fetch();

        return $transaction === false ? null : $transaction;
    }

    public function getTransactionsForUser($userId, $pagination): array
    {
        $userId = $this->positiveId($userId, 'userId');
        if (!is_array($pagination)) {
            throw new InvalidArgumentException('Pagination must be an array.');
        }

        $limit = $this->paginationValue($pagination['limit'] ?? 50, 'limit', true);
        $offset = $this->paginationValue($pagination['offset'] ?? 0, 'offset', false);

        $statement = $this->pdo->prepare(
            'SELECT t.transaction_id, t.initiated_by, t.amount, t.transaction_type,
                    t.status, t.description, t.created_at
             FROM transactions t
             WHERE t.initiated_by = :user_id
                OR EXISTS (
                    SELECT 1
                    FROM transaction_entries te
                    INNER JOIN accounts a ON a.account_id = te.account_id
                    INNER JOIN customers c ON c.customer_id = a.customer_id
                    WHERE te.transaction_id = t.transaction_id AND c.user_id = :account_user_id
                )
             ORDER BY t.created_at DESC, t.transaction_id DESC
             LIMIT :limit OFFSET :offset'
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':account_user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function getTransactionsForAdmin(
        ?string $type,
        ?string $status,
        int $limit,
        int $offset
    ): array {
        $conditions = [];
        $parameters = [];
        if ($type !== null) {
            $conditions[] = 't.transaction_type = :transaction_type';
            $parameters['transaction_type'] = $type;
        }
        if ($status !== null) {
            $conditions[] = 't.status = :status';
            $parameters['status'] = $status;
        }

        $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
        $statement = $this->pdo->prepare(
            'SELECT t.transaction_id, t.initiated_by, u.username AS initiated_by_username,
                    t.amount, t.transaction_type, t.status, t.description, t.created_at
             FROM transactions t
             INNER JOIN users u ON u.user_id = t.initiated_by
             ' . $where . '
             ORDER BY t.created_at DESC, t.transaction_id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $name => $value) {
            $statement->bindValue(':' . $name, $value, PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function countAdminTransactions(?string $type, ?string $status): int
    {
        $conditions = [];
        $parameters = [];
        if ($type !== null) {
            $conditions[] = 'transaction_type = :transaction_type';
            $parameters['transaction_type'] = $type;
        }
        if ($status !== null) {
            $conditions[] = 'status = :status';
            $parameters['status'] = $status;
        }

        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM transactions' . $where);
        $statement->execute($parameters);

        return (int) $statement->fetchColumn();
    }

    public function getTransactionByIdForAdmin(int $transactionId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT t.transaction_id, t.initiated_by, u.username AS initiated_by_username,
                    t.amount, t.transaction_type, t.status, t.description, t.created_at
             FROM transactions t
             INNER JOIN users u ON u.user_id = t.initiated_by
             WHERE t.transaction_id = :transaction_id'
        );
        $statement->execute(['transaction_id' => $transactionId]);

        $transaction = $statement->fetch();
        return $transaction === false ? null : $transaction;
    }

    public function getTransactionEntriesForAdmin(int $transactionId): ?array
    {
        if ($this->getTransactionByIdForAdmin($transactionId) === null) {
            return null;
        }

        return $this->fetchTransactionEntries($transactionId);
    }

    public function getTransactionEntries($transactionId, $userId): ?array
    {
        $transactionId = $this->positiveId($transactionId, 'transactionId');
        $userId = $this->positiveId($userId, 'userId');

        $authorization = $this->pdo->prepare(
            'SELECT 1
             FROM transactions t
             WHERE t.transaction_id = :transaction_id
               AND (
                    t.initiated_by = :user_id
                    OR EXISTS (
                        SELECT 1
                        FROM transaction_entries owned_entry
                        INNER JOIN accounts a ON a.account_id = owned_entry.account_id
                        INNER JOIN customers c ON c.customer_id = a.customer_id
                        WHERE owned_entry.transaction_id = t.transaction_id AND c.user_id = :account_user_id
                    )
               )'
        );
        $authorization->execute([
            'transaction_id' => $transactionId,
            'user_id' => $userId,
            'account_user_id' => $userId,
        ]);
        if ($authorization->fetchColumn() === false) {
            return null;
        }

        return $this->fetchTransactionEntries($transactionId);
    }

    private function fetchTransactionEntries(int $transactionId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT te.entry_id, te.transaction_id, te.account_id, te.amount,
                    te.entry_type, te.created_at, a.account_number, a.currency
             FROM transaction_entries te
             INNER JOIN accounts a ON a.account_id = te.account_id
             WHERE te.transaction_id = :transaction_id
             ORDER BY te.entry_id'
        );
        $statement->execute(['transaction_id' => $transactionId]);

        return $statement->fetchAll();
    }

    public function countAdminTransactionsTotal(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM transactions')->fetchColumn();
    }

    private function withTransaction(callable $operation)
    {
        if ($this->pdo->inTransaction()) {
            throw new LogicException('A transaction is already active on this connection.');
        }

        $this->pdo->beginTransaction();
        try {
            $result = $operation();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }

    private function withIdempotency(
        int $userId,
        string $idempotencyKey,
        string $requestHash,
        callable $operation
    ): int {
        try {
            return $this->withTransaction(function () use (
                $userId,
                $idempotencyKey,
                $requestHash,
                $operation
            ): int {
                $existing = $this->findIdempotentTransaction($userId, $idempotencyKey, true);
                if ($existing !== null) {
                    return $this->matchIdempotentTransaction($existing, $requestHash);
                }

                return $operation();
            });
        } catch (PDOException $exception) {
            if (!$this->isDuplicateEntry($exception)) {
                throw $exception;
            }

            $existing = $this->findIdempotentTransaction($userId, $idempotencyKey, false);
            if ($existing === null) {
                throw $exception;
            }

            return $this->matchIdempotentTransaction($existing, $requestHash);
        }
    }

    private function findIdempotentTransaction(
        int $userId,
        string $idempotencyKey,
        bool $forUpdate
    ): ?array {
        $statement = $this->pdo->prepare(
            'SELECT transaction_id, request_hash
             FROM transactions
             WHERE initiated_by = :initiated_by AND idempotency_key = :idempotency_key'
             . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $statement->execute([
            'initiated_by' => $userId,
            'idempotency_key' => $idempotencyKey,
        ]);
        $transaction = $statement->fetch();

        return $transaction === false ? null : $transaction;
    }

    private function matchIdempotentTransaction(array $existing, string $requestHash): int
    {
        if (!is_string($existing['request_hash']) || !hash_equals($existing['request_hash'], $requestHash)) {
            throw new DomainException('This request key has already been used with different transaction details.');
        }

        return (int) $existing['transaction_id'];
    }

    private function lockUserAccount(int $accountId, int $userId): array
    {
        $accounts = $this->lockUserAccounts([$accountId], $userId);
        return $accounts[$accountId];
    }

    private function lockUserAccounts(array $accountIds, int $userId): array
    {
        $accounts = $this->lockAccounts($accountIds);
        foreach ($accounts as $account) {
            if ((int) $account['user_id'] !== $userId) {
                throw new TransactionPermissionException('One or more accounts do not belong to this user.');
            }
        }

        return $accounts;
    }

    private function lockAccounts(array $accountIds): array
    {
        sort($accountIds, SORT_NUMERIC);
        $placeholders = [];
        $parameters = [];

        foreach ($accountIds as $index => $accountId) {
            $placeholder = 'account_id_' . $index;
            $placeholders[] = ':' . $placeholder;
            $parameters[$placeholder] = $accountId;
        }

        $statement = $this->pdo->prepare(
            'SELECT a.account_id, a.balance, a.status, a.currency, c.user_id
             FROM accounts a
             INNER JOIN customers c ON c.customer_id = a.customer_id
             WHERE a.account_id IN (' . implode(', ', $placeholders) . ')
             ORDER BY a.account_id
             FOR UPDATE'
        );
        $statement->execute($parameters);

        $accounts = [];
        foreach ($statement->fetchAll() as $account) {
            $accounts[(int) $account['account_id']] = $account;
        }

        if (count($accounts) !== count($accountIds)) {
            throw new TransactionPermissionException('One or more accounts do not belong to this user.');
        }

        return $accounts;
    }

    private function insertTransaction(
        int $userId,
        string $amount,
        string $type,
        ?string $description,
        string $idempotencyKey,
        string $requestHash
    ): int {
        if (!in_array($type, self::TRANSACTION_TYPES, true)) {
            throw new InvalidArgumentException('Unsupported transaction type.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO transactions
                (initiated_by, amount, transaction_type, status, description, idempotency_key, request_hash)
             VALUES
                (:initiated_by, :amount, :transaction_type, :status, :description, :idempotency_key, :request_hash)'
        );
        $statement->execute([
            'initiated_by' => $userId,
            'amount' => $amount,
            'transaction_type' => $type,
            'status' => 'completed',
            'description' => $description,
            'idempotency_key' => $idempotencyKey,
            'request_hash' => $requestHash,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    private function insertEntry(int $transactionId, int $accountId, string $amount, string $type): void
    {
        if (!in_array($type, self::ENTRY_TYPES, true)) {
            throw new InvalidArgumentException('Unsupported transaction entry type.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO transaction_entries (transaction_id, account_id, amount, entry_type)
             VALUES (:transaction_id, :account_id, :amount, :entry_type)'
        );
        $statement->execute([
            'transaction_id' => $transactionId,
            'account_id' => $accountId,
            'amount' => $amount,
            'entry_type' => $type,
        ]);
    }

    private function changeBalance(int $accountId, string $amount, bool $isCredit): void
    {
        $operation = $isCredit ? '+' : '-';
        $statement = $this->pdo->prepare(
            'UPDATE accounts
             SET balance = balance ' . $operation . ' :amount
             WHERE account_id = :account_id AND status = \'active\''
        );
        $statement->execute([
            'amount' => $amount,
            'account_id' => $accountId,
        ]);

        if ($statement->rowCount() !== 1) {
            throw new DomainException('The account balance could not be updated.');
        }
    }

    private function requireActiveAccount(array $account): void
    {
        if ($account['status'] !== 'active') {
            throw new DomainException('The account is not active.');
        }
    }

    private function requireSufficientFunds(array $account, string $amount): void
    {
        $balance = $this->validatedAmount((string) $account['balance'], true);
        if ($this->compareAmounts($balance, $amount) < 0) {
            throw new DomainException('The account has insufficient funds.');
        }
    }

    private function positiveId($value, string $name): int
    {
        if (is_int($value)) {
            if ($value > 0) {
                return $value;
            }
        } elseif (is_string($value) && ctype_digit($value)) {
            $normalized = ltrim($value, '0');
            $normalized = $normalized === '' ? '0' : $normalized;
            $maximum = (string) PHP_INT_MAX;
            if (
                strlen($normalized) <= strlen($maximum)
                && (strlen($normalized) < strlen($maximum) || strcmp($normalized, $maximum) <= 0)
                && $normalized !== '0'
            ) {
                return (int) $normalized;
            }
        }

        throw new InvalidArgumentException($name . ' must be a positive integer.');
    }

    private function validatedAmount($amount, bool $allowZero = false): string
    {
        if (!is_string($amount) && !is_int($amount)) {
            throw new InvalidArgumentException('Amount must be a decimal string or integer.');
        }

        $amount = (string) $amount;
        if (!preg_match('/\A(0|[1-9]\d{0,15})(?:\.(\d{1,2}))?\z/', $amount, $matches)) {
            throw new InvalidArgumentException(
                'Amount must be positive and have no more than 16 whole digits and 2 decimal places.'
            );
        }

        $fraction = str_pad($matches[2] ?? '', 2, '0');
        $normalized = $matches[1] . '.' . $fraction;
        if (!$allowZero && $normalized === '0.00') {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        return $normalized;
    }

    private function compareAmounts(string $left, string $right): int
    {
        $leftMinorUnits = str_replace('.', '', $left);
        $rightMinorUnits = str_replace('.', '', $right);
        $leftMinorUnits = ltrim($leftMinorUnits, '0');
        $rightMinorUnits = ltrim($rightMinorUnits, '0');
        $leftMinorUnits = $leftMinorUnits === '' ? '0' : $leftMinorUnits;
        $rightMinorUnits = $rightMinorUnits === '' ? '0' : $rightMinorUnits;

        if (strlen($leftMinorUnits) !== strlen($rightMinorUnits)) {
            return strlen($leftMinorUnits) <=> strlen($rightMinorUnits);
        }

        return strcmp($leftMinorUnits, $rightMinorUnits) <=> 0;
    }

    private function validatedDescription($description): ?string
    {
        if ($description !== null && !is_string($description)) {
            throw new InvalidArgumentException('Description must be a string or null.');
        }

        return $description;
    }

    private function validatedIdempotencyKey(string $idempotencyKey): string
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $idempotencyKey) !== 1) {
            throw new InvalidArgumentException('Idempotency key must be 64 lowercase hexadecimal characters.');
        }

        return $idempotencyKey;
    }

    private function requestFingerprint(
        string $type,
        array $accountIds,
        string $amount,
        ?string $description
    ): string {
        return hash('sha256', json_encode([
            'type' => $type,
            'account_ids' => $accountIds,
            'amount' => $amount,
            'description' => $description,
        ], JSON_THROW_ON_ERROR));
    }

    private function isDuplicateEntry(PDOException $exception): bool
    {
        return $exception->getCode() === '23000'
            && isset($exception->errorInfo[1])
            && (int) $exception->errorInfo[1] === 1062;
    }

    private function paginationValue($value, string $name, bool $positive): int
    {
        if (!$positive && (is_int($value) || (is_string($value) && ctype_digit($value)))) {
            if ((int) $value === 0) {
                return 0;
            }
        }

        return $this->positiveId($value, $name);
    }
}

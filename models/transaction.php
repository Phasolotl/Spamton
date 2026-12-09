<?php

declare(strict_types=1);

class TransactionModel
{
    private const TRANSACTION_TYPES = ['deposit', 'withdrawal', 'payment', 'transfer'];
    private const TRANSACTION_STATUSES = ['pending', 'cancelled', 'completed'];
    private const ENTRY_TYPES = ['debit', 'credit'];

    public function __construct(private PDO $pdo)
    {
    }

    public function deposit($userId, $accountId, int $amount, $description): int
    {
        $userId = $this->positiveId($userId, 'userId');
        $accountId = $this->positiveId($accountId, 'accountId');
        $amount = $this->positiveAmount($amount);
        $description = $this->validatedDescription($description);

        return $this->withTransaction(function () use ($userId, $accountId, $amount, $description): int {
            $account = $this->lockUserAccount($accountId, $userId);
            $this->requireActiveAccount($account);

            $transactionId = $this->insertTransaction($userId, $amount, 'deposit', $description);
            $this->insertEntry($transactionId, $accountId, $amount, 'credit');
            $this->changeBalance($accountId, $amount, true);

            return $transactionId;
        });
    }

    public function withdrawal($userId, $accountId, int $amount, $description): int
    {
        $userId = $this->positiveId($userId, 'userId');
        $accountId = $this->positiveId($accountId, 'accountId');
        $amount = $this->positiveAmount($amount);
        $description = $this->validatedDescription($description);

        return $this->withTransaction(function () use ($userId, $accountId, $amount, $description): int {
            $account = $this->lockUserAccount($accountId, $userId);
            $this->requireActiveAccount($account);
            $this->requireSufficientFunds($account, $amount);

            $transactionId = $this->insertTransaction($userId, $amount, 'withdrawal', $description);
            $this->insertEntry($transactionId, (int) $account['account_id'], $amount, 'debit');
            $this->changeBalance((int) $account['account_id'], $amount, false);

            return $transactionId;
        });
    }

    public function transfer($userId, $senderId, $recipientId, int $amount, $description): int
    {
        $userId = $this->positiveId($userId, 'userId');
        $senderId = $this->positiveId($senderId, 'senderId');
        $recipientId = $this->positiveId($recipientId, 'recipientId');
        $amount = $this->positiveAmount($amount);
        $description = $this->validatedDescription($description);

        if ($senderId === $recipientId) {
            throw new InvalidArgumentException('Sender and recipient accounts must be different.');
        }

        return $this->withTransaction(function () use (
            $userId,
            $senderId,
            $recipientId,
            $amount,
            $description
        ): int {
            $accounts = $this->lockUserAccounts([$senderId, $recipientId], $userId);
            $sender = $accounts[$senderId];
            $recipient = $accounts[$recipientId];
            $this->requireActiveAccount($sender);
            $this->requireActiveAccount($recipient);
            $this->requireSufficientFunds($sender, $amount);

            $transactionId = $this->insertTransaction($userId, $amount, 'transfer', $description);
            $this->insertEntry($transactionId, $senderId, $amount, 'debit');
            $this->insertEntry($transactionId, $recipientId, $amount, 'credit');
            $this->changeBalance($senderId, $amount, false);
            $this->changeBalance($recipientId, $amount, true);

            return $transactionId;
        });
    }

    public function payment($userId, $accountId, int $amount, $description): int
    {
        $userId = $this->positiveId($userId, 'userId');
        $accountId = $this->positiveId($accountId, 'accountId');
        $amount = $this->positiveAmount($amount);
        $description = $this->validatedDescription($description);

        return $this->withTransaction(function () use ($userId, $accountId, $amount, $description): int {
            $account = $this->lockUserAccount($accountId, $userId);
            $this->requireActiveAccount($account);
            $this->requireSufficientFunds($account, $amount);

            $transactionId = $this->insertTransaction($userId, $amount, 'payment', $description);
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

    public function getTransactionEntries($transactionId): array
    {
        $transactionId = $this->positiveId($transactionId, 'transactionId');

        $statement = $this->pdo->prepare(
            'SELECT entry_id, transaction_id, account_id, amount, entry_type, created_at
             FROM transaction_entries
             WHERE transaction_id = :transaction_id
             ORDER BY entry_id'
        );
        $statement->execute(['transaction_id' => $transactionId]);

        return $statement->fetchAll();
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

    private function lockUserAccount(int $accountId, int $userId): array
    {
        $accounts = $this->lockUserAccounts([$accountId], $userId);
        return $accounts[$accountId];
    }

    private function lockUserAccounts(array $accountIds, int $userId): array
    {
        sort($accountIds, SORT_NUMERIC);
        $placeholders = [];
        $parameters = ['user_id' => $userId];

        foreach ($accountIds as $index => $accountId) {
            $placeholder = 'account_id_' . $index;
            $placeholders[] = ':' . $placeholder;
            $parameters[$placeholder] = $accountId;
        }

        $statement = $this->pdo->prepare(
            'SELECT a.account_id, a.balance, a.status
             FROM accounts a
             INNER JOIN customers c ON c.customer_id = a.customer_id
             WHERE c.user_id = :user_id
               AND a.account_id IN (' . implode(', ', $placeholders) . ')
             ORDER BY a.account_id
             FOR UPDATE'
        );
        $statement->execute($parameters);

        $accounts = [];
        foreach ($statement->fetchAll() as $account) {
            $accounts[(int) $account['account_id']] = $account;
        }

        if (count($accounts) !== count($accountIds)) {
            throw new DomainException('One or more accounts do not belong to this user.');
        }

        return $accounts;
    }

    private function insertTransaction(int $userId, int $amount, string $type, ?string $description): int
    {
        if (!in_array($type, self::TRANSACTION_TYPES, true)) {
            throw new InvalidArgumentException('Unsupported transaction type.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO transactions (initiated_by, amount, transaction_type, status, description)
             VALUES (:initiated_by, :amount, :transaction_type, :status, :description)'
        );
        $statement->execute([
            'initiated_by' => $userId,
            'amount' => $this->formatAmount($amount),
            'transaction_type' => $type,
            'status' => 'completed',
            'description' => $description,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    private function insertEntry(int $transactionId, int $accountId, int $amount, string $type): void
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
            'amount' => $this->formatAmount($amount),
            'entry_type' => $type,
        ]);
    }

    private function changeBalance(int $accountId, int $amount, bool $isCredit): void
    {
        $operation = $isCredit ? '+' : '-';
        $statement = $this->pdo->prepare(
            'UPDATE accounts
             SET balance = balance ' . $operation . ' :amount
             WHERE account_id = :account_id AND status = \'active\''
        );
        $statement->execute([
            'amount' => $this->formatAmount($amount),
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

    private function requireSufficientFunds(array $account, int $amount): void
    {
        $balance = (string) $account['balance'];
        if (!preg_match('/\A\d+(?:\.\d+)?\z/', $balance)) {
            throw new UnexpectedValueException('The account balance has an invalid database value.');
        }

        $wholeBalance = ltrim(explode('.', $balance, 2)[0], '0');
        $wholeBalance = $wholeBalance === '' ? '0' : $wholeBalance;
        $required = (string) $amount;
        if (
            strlen($wholeBalance) < strlen($required)
            || (strlen($wholeBalance) === strlen($required) && strcmp($wholeBalance, $required) < 0)
        ) {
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

    private function positiveAmount(int $amount): int
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        $amountString = (string) $amount;
        if (
            strlen($amountString) > 16
            || (strlen($amountString) === 16 && strcmp($amountString, '9999999999999999') > 0)
        ) {
            throw new InvalidArgumentException('Amount exceeds the supported account limit.');
        }

        return $amount;
    }

    private function formatAmount(int $amount): string
    {
        return $amount . '.00';
    }

    private function validatedDescription($description): ?string
    {
        if ($description !== null && !is_string($description)) {
            throw new InvalidArgumentException('Description must be a string or null.');
        }

        return $description;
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

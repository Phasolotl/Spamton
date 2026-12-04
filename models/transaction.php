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

  /**
   * @param array<array{account_id:int, amount:string, entry_type:string}> $entries
   */
    public function recordTransaction(
        int $initiatedBy,
        string $amount,
        string $type,
        array $entries,
        string $status = 'completed',
        ?string $description = null
    ): int {
        if (!$this->isValidAmount($amount)) {
            throw new InvalidArgumentException('Transaction amount must be positive with up to two decimals.');
        }
        if (!in_array($type, self::TRANSACTION_TYPES, true)) {
            throw new InvalidArgumentException('Unsupported transaction type.');
        }
        if (!in_array($status, self::TRANSACTION_STATUSES, true)) {
            throw new InvalidArgumentException('Unsupported transaction status.');
        }
        if ($entries === []) {
            throw new InvalidArgumentException('A transaction must contain at least one entry.');
        }

        foreach ($entries as $entry) {
            if (
                !isset($entry['account_id'], $entry['amount'], $entry['entry_type'])
                || !is_int($entry['account_id'])
                || $entry['account_id'] < 1
                || !is_string($entry['amount'])
                || !$this->isValidAmount($entry['amount'])
                || !in_array($entry['entry_type'], self::ENTRY_TYPES, true)
            ) {
                throw new InvalidArgumentException('Each entry must have a valid account, amount, and entry type.');
            }
        }

        $this->pdo->beginTransaction();

        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO transactions (initiated_by, amount, transaction_type, status, description)
                 VALUES (:initiated_by, :amount, :transaction_type, :status, :description)'
            );
            $statement->execute([
                'initiated_by' => $initiatedBy,
                'amount' => $amount,
                'transaction_type' => $type,
                'status' => $status,
                'description' => $description,
            ]);
            $transactionId = (int) $this->pdo->lastInsertId();

            $entryStatement = $this->pdo->prepare(
                'INSERT INTO transaction_entries (transaction_id, account_id, amount, entry_type)
                 VALUES (:transaction_id, :account_id, :amount, :entry_type)'
            );
            foreach ($entries as $entry) {
                $entryStatement->execute([
                    'transaction_id' => $transactionId,
                    'account_id' => $entry['account_id'],
                    'amount' => $entry['amount'],
                    'entry_type' => $entry['entry_type'],
                ]);
            }

            $this->pdo->commit();
            return $transactionId;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }

    public function getHistoryForUser(int $userId, int $limit = 50, int $offset = 0): array
    {
        if ($limit < 1 || $offset < 0) {
            throw new InvalidArgumentException('Limit must be positive and offset cannot be negative.');
        }

        $statement = $this->pdo->prepare(
            'SELECT t.transaction_id, t.initiated_by, t.amount, t.transaction_type,
                    t.status, t.description, t.created_at
             FROM transactions t
             WHERE t.initiated_by = :initiated_user
                OR EXISTS (
                    SELECT 1
                    FROM transaction_entries te
                    INNER JOIN accounts a ON a.account_id = te.account_id
                    INNER JOIN customers c ON c.customer_id = a.customer_id
                    WHERE te.transaction_id = t.transaction_id
                      AND c.user_id = :account_user
                )
             ORDER BY t.created_at DESC, t.transaction_id DESC
             LIMIT :limit OFFSET :offset'
        );
        $statement->bindValue(':initiated_user', $userId, PDO::PARAM_INT);
        $statement->bindValue(':account_user', $userId, PDO::PARAM_INT);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    private function isValidAmount(string $amount): bool
    {
        return preg_match('/\A(?:0\.(?:0*[1-9]\d?)|[1-9]\d{0,15}(?:\.\d{1,2})?)\z/', $amount) === 1;
    }
}

<?php

declare(strict_types=1);

class AccountModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function getAccountsForUser(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT a.account_id, a.customer_id, a.account_number, a.account_type,
                    a.currency, a.balance, a.status, a.created_at
             FROM accounts a
             INNER JOIN customers c ON c.customer_id = a.customer_id
             WHERE c.user_id = :user_id
             ORDER BY a.account_id'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    public function getAccount(int $accountId, int $userId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT a.account_id, a.customer_id, a.account_number, a.account_type,
                    a.currency, a.balance, a.status, a.created_at
             FROM accounts a
             INNER JOIN customers c ON c.customer_id = a.customer_id
             WHERE a.account_id = :account_id AND c.user_id = :user_id'
        );
        $statement->execute([
            'account_id' => $accountId,
            'user_id' => $userId,
        ]);

        $account = $statement->fetch();
        return $account === false ? null : $account;
    }

    public function getBalance(int $accountId, int $userId): ?string
    {
        $account = $this->getAccount($accountId, $userId);
        return $account === null ? null : (string) $account['balance'];
    }

    public function updateBalance(int $accountId, int $userId, string $balance): bool
    {
        if (!preg_match('/\A\d{1,16}(?:\.\d{1,2})?\z/', $balance)) {
            throw new InvalidArgumentException('Balance must be a non-negative amount with up to two decimals.');
        }

        $statement = $this->pdo->prepare(
            'UPDATE accounts a
             INNER JOIN customers c ON c.customer_id = a.customer_id
             SET a.balance = :balance
             WHERE a.account_id = :account_id
               AND c.user_id = :user_id
               AND a.status = \'active\''
        );
        $statement->execute([
            'balance' => $balance,
            'account_id' => $accountId,
            'user_id' => $userId,
        ]);

        if ($statement->rowCount() > 0) {
            return true;
        }

        $check = $this->pdo->prepare(
            'SELECT 1
             FROM accounts a
             INNER JOIN customers c ON c.customer_id = a.customer_id
             WHERE a.account_id = :account_id
               AND c.user_id = :user_id
               AND a.status = \'active\''
        );
        $check->execute([
            'account_id' => $accountId,
            'user_id' => $userId,
        ]);

        return $check->fetchColumn() !== false;
    }
}

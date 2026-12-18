<?php

declare(strict_types=1);

class AccountModel
{
    private const ACCOUNT_TYPES = ['checking', 'savings', 'fixed_deposit'];
    private const ACCOUNT_STATUSES = ['active', 'deactivated', 'suspended'];

    public function __construct(private PDO $pdo)
    {
    }

    public function getAccountsForCustomer(int $customerId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT a.account_id, a.customer_id, a.account_number, a.account_type,
                    a.currency, a.balance, a.status, a.created_at
             FROM accounts a
             WHERE a.customer_id = :customer_id
             ORDER BY a.account_id'
        );
        $statement->execute(['customer_id' => $customerId]);

        return $statement->fetchAll();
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

    public function getAccountsForAdminCustomer(int $userId): array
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

    public function countAdminAccounts(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM accounts')->fetchColumn();
    }

    public function getAccount(int $accountId, int $userId): ?array
    {
        return $this->fetchAccount(
            'a.account_id = :account_id AND c.user_id = :user_id',
            ['account_id' => $accountId, 'user_id' => $userId]
        );
    }

    public function getAccountByNumber(string $accountNumber, int $userId): ?array
    {
        return $this->fetchAccount(
            'a.account_number = :account_number AND c.user_id = :user_id',
            ['account_number' => $accountNumber, 'user_id' => $userId]
        );
    }

    public function getAccountInformation(int $accountId, int $userId): ?array
    {
        return $this->fetchAccount(
            'a.account_id = :account_id AND c.user_id = :user_id',
            ['account_id' => $accountId, 'user_id' => $userId],
            true
        );
    }

    public function ownsAccount(int $accountId, int $userId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1
             FROM accounts a
             INNER JOIN customers c ON c.customer_id = a.customer_id
             WHERE a.account_id = :account_id AND c.user_id = :user_id'
        );
        $statement->execute([
            'account_id' => $accountId,
            'user_id' => $userId,
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function createAccount(int $userId, string $accountType, string $currency): int
    {
        if (!in_array($accountType, self::ACCOUNT_TYPES, true)) {
            throw new InvalidArgumentException('Unsupported account type.');
        }
        if (!preg_match('/\A[A-Z]{3}\z/', $currency)) {
            throw new InvalidArgumentException('Currency must be a three-letter uppercase code.');
        }

        $customerStatement = $this->pdo->prepare(
            'SELECT customer_id FROM customers WHERE user_id = :user_id'
        );
        $customerStatement->execute(['user_id' => $userId]);
        $customerId = $customerStatement->fetchColumn();

        if ($customerId === false) {
            throw new DomainException('An account can only be created for a registered customer.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO accounts
                (customer_id, account_number, account_type, currency, balance, status)
             VALUES
                (:customer_id, :account_number, :account_type, :currency, 0.00, \'active\')'
        );
        $statement->execute([
            'customer_id' => (int) $customerId,
            'account_number' => $this->generateAccountNumber(),
            'account_type' => $accountType,
            'currency' => $currency,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateAccountStatus(int $accountId, string $status): bool
    {
        $this->validateStatus($status);

        $statement = $this->pdo->prepare(
            'UPDATE accounts SET status = :status WHERE account_id = :account_id'
        );
        $statement->execute([
            'status' => $status,
            'account_id' => $accountId,
        ]);

        if ($statement->rowCount() > 0) {
            return true;
        }

        $check = $this->pdo->prepare(
            'SELECT 1 FROM accounts WHERE account_id = :account_id'
        );
        $check->execute(['account_id' => $accountId]);

        return $check->fetchColumn() !== false;
    }

    public function updateAccountStatusForUser(int $accountId, int $userId, string $status): bool
    {
        $this->validateStatus($status);

        $statement = $this->pdo->prepare(
            'UPDATE accounts a
             INNER JOIN customers c ON c.customer_id = a.customer_id
             SET a.status = :status
             WHERE a.account_id = :account_id AND c.user_id = :user_id'
        );
        $statement->execute([
            'status' => $status,
            'account_id' => $accountId,
            'user_id' => $userId,
        ]);

        if ($statement->rowCount() > 0) {
            return true;
        }

        return $this->ownsAccount($accountId, $userId);
    }

    public function getBalance(int $accountId, int $userId): ?string
    {
        $account = $this->getAccount($accountId, $userId);
        return $account === null ? null : (string) $account['balance'];
    }

    private function fetchAccount(string $condition, array $parameters, bool $includeCustomer = false): ?array
    {
        $fields = 'a.account_id, a.customer_id, a.account_number, a.account_type,
                   a.currency, a.balance, a.status, a.created_at';
        if ($includeCustomer) {
            $fields .= ', c.first_name, c.last_name, c.phone';
        }

        $statement = $this->pdo->prepare(
            'SELECT ' . $fields . '
             FROM accounts a
             INNER JOIN customers c ON c.customer_id = a.customer_id
             WHERE ' . $condition
        );
        $statement->execute($parameters);

        $account = $statement->fetch();
        return $account === false ? null : $account;
    }

    private function validateStatus(string $status): void
    {
        if (!in_array($status, self::ACCOUNT_STATUSES, true)) {
            throw new InvalidArgumentException('Unsupported account status.');
        }
    }

    private function generateAccountNumber(): string
    {
        $number = '';
        for ($digit = 0; $digit < 16; $digit++) {
            $number .= (string) random_int(0, 9);
        }

        return $number;
    }
}

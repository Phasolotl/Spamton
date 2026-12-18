<?php

declare(strict_types=1);

class UserModel
{
    private const USER_FIELDS = <<<'SQL'
        u.user_id,
        u.username,
        u.email,
        u.status,
        u.created_at,
        u.updated_at,
        r.role_name,
        c.first_name AS customer_first_name,
        c.last_name AS customer_last_name,
        c.phone AS customer_phone,
        s.first_name AS staff_first_name,
        s.last_name AS staff_last_name,
        s.position AS staff_position
        SQL;

    private const USER_TABLES = <<<'SQL'
        FROM users u
        LEFT JOIN roles r ON r.role_id = u.role_id
        LEFT JOIN customers c ON c.user_id = u.user_id
        LEFT JOIN staff s ON s.user_id = u.user_id
        SQL;

    public function __construct(private PDO $pdo)
    {
    }

    public function findById(int $userId): ?array
    {
        return $this->fetchUser(
            'WHERE u.user_id = :user_id',
            ['user_id' => $userId]
        );
    }

    public function findByUsernameOrEmail(string $identifier): ?array
    {
        return $this->fetchByIdentifier($identifier);
    }

    /**
     * Returns user details and the password hash for credential verification.
     * The caller must not expose or store the hash in the authenticated session.
     */
    public function findForAuthentication(string $identifier): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT u.user_id, u.username, u.password_hash, u.status, r.role_name
             FROM users u
             LEFT JOIN roles r ON r.role_id = u.role_id
             WHERE u.username = :username OR u.email = :email
             ORDER BY (u.username = :username_match) DESC
             LIMIT 1'
        );
        $statement->execute([
            'username' => $identifier,
            'email' => $identifier,
            'username_match' => $identifier,
        ]);

        $user = $statement->fetch();
        return $user === false ? null : $user;
    }

    public function registerCustomer(
        string $username,
        string $email,
        string $passwordHash,
        string $firstName,
        string $lastName,
        ?string $phone
    ): int {
        try {
            $this->pdo->beginTransaction();

            $existingUser = $this->pdo->prepare(
                'SELECT 1 FROM users WHERE username = :username OR email = :email LIMIT 1'
            );
            $existingUser->execute([
                'username' => $username,
                'email' => $email,
            ]);
            if ($existingUser->fetchColumn() !== false) {
                throw new DomainException('That username or email address is already registered.');
            }

            $role = $this->pdo->prepare(
                'SELECT role_id FROM roles WHERE role_name = :role_name'
            );
            $role->execute(['role_name' => 'customer']);
            $roleId = $role->fetchColumn();
            if ($roleId === false) {
                throw new RuntimeException('The customer role is not configured.');
            }

            $insertUser = $this->pdo->prepare(
                'INSERT INTO users (role_id, username, email, password_hash, status)
                 VALUES (:role_id, :username, :email, :password_hash, :status)'
            );
            $insertUser->execute([
                'role_id' => (int) $roleId,
                'username' => $username,
                'email' => $email,
                'password_hash' => $passwordHash,
                'status' => 'active',
            ]);
            $userId = (int) $this->pdo->lastInsertId();
            if ($userId < 1) {
                throw new RuntimeException('Unable to retrieve the newly created user ID.');
            }

            $insertCustomer = $this->pdo->prepare(
                'INSERT INTO customers (user_id, first_name, last_name, phone)
                 VALUES (:user_id, :first_name, :last_name, :phone)'
            );
            $insertCustomer->execute([
                'user_id' => $userId,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'phone' => $phone,
            ]);

            $this->pdo->commit();
            return $userId;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            if ($exception instanceof PDOException && $this->isDuplicateEntry($exception)) {
                throw new DomainException(
                    'That username or email address is already registered.',
                    0,
                    $exception
                );
            }

            throw $exception;
        }
    }

    private function fetchByIdentifier(string $identifier): ?array
    {
        return $this->fetchUser(
            'WHERE u.username = :username OR u.email = :email'
            . ' ORDER BY (u.username = :username_match) DESC LIMIT 1',
            [
                'username' => $identifier,
                'email' => $identifier,
                'username_match' => $identifier,
            ]
        );
    }

    private function fetchUser(string $condition, array $parameters, ?string $fields = null): ?array
    {
        $fields ??= self::USER_FIELDS;
        $statement = $this->pdo->prepare(
            'SELECT ' . $fields . ' ' . self::USER_TABLES . ' ' . $condition
        );
        $statement->execute($parameters);

        $user = $statement->fetch();
        return $user === false ? null : $user;
    }

    private function isDuplicateEntry(PDOException $exception): bool
    {
        return $exception->getCode() === '23000'
            && isset($exception->errorInfo[1])
            && (int) $exception->errorInfo[1] === 1062;
    }
}

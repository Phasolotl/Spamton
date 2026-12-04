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
}

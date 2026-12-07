<?php

declare(strict_types=1);

require_once __DIR__ . '/../models/user.php';

class AuthController
{
    public function __construct(private UserModel $users)
    {
    }

    public function login(string $identifier, string $password): bool
    {
        $user = $this->users->findForAuthentication($identifier);

        if (
            $user === null
            || $user['status'] !== 'active'
            || !password_verify($password, $user['password_hash'])
        ) {
            return false;
        }

        self::startSession();
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Unable to regenerate the authentication session ID.');
        }

        $_SESSION = [
            'user' => [
                'user_id' => $user['user_id'],
                'username' => $user['username'],
                'status' => $user['status'],
                'role_name' => $user['role_name'],
            ],
            'csrf_token' => self::newCsrfToken(),
        ];

        return true;
    }

    public static function csrfToken(): string
    {
        self::startSession();

        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = self::newCsrfToken();
        }

        return $_SESSION['csrf_token'];
    }

    public static function isValidCsrfToken(mixed $token): bool
    {
        self::startSession();
        $sessionToken = $_SESSION['csrf_token'] ?? null;

        return is_string($token)
            && is_string($sessionToken)
            && $token !== ''
            && hash_equals($sessionToken, $token);
    }

    public static function requireAuthenticatedUser(): array
    {
        self::startSession();
        $user = $_SESSION['user'] ?? null;

        if (
            !is_array($user)
            || !isset($user['user_id'], $user['username'], $user['role_name'])
            || ($user['status'] ?? null) !== 'active'
        ) {
            self::logout();
            header('Location: /public/login.php', true, 302);
            exit;
        }

        return $user;
    }

    public static function requireRole(string $roleName): array
    {
        $user = self::requireAuthenticatedUser();

        if (($user['role_name'] ?? null) !== $roleName) {
            http_response_code(403);
            exit('Forbidden');
        }

        return $user;
    }

    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $cookie = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $cookie['path'],
                'domain' => $cookie['domain'],
                'secure' => $cookie['secure'],
                'httponly' => $cookie['httponly'],
                'samesite' => $cookie['samesite'] ?? 'Lax',
            ]);
        }

        if (!session_destroy()) {
            throw new RuntimeException('Unable to destroy the authentication session.');
        }
    }

    private static function startSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
            throw new RuntimeException('Unable to start the authentication session.');
        }
    }

    private static function newCsrfToken(): string
    {
        return bin2hex(random_bytes(32));
    }
}

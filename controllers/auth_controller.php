<?php

declare(strict_types=1);

require_once __DIR__ . '/../models/user.php';
require_once __DIR__ . '/../config/app.php';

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
            || !in_array($user['role_name'] ?? null, ['admin', 'customer'], true)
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

    public function registerCustomer(array $input): int
    {
        $allowedFields = [
            'username',
            'email',
            'password',
            'confirm_password',
            'first_name',
            'last_name',
            'phone',
            'csrf_token',
        ];
        foreach (array_keys($input) as $field) {
            if (!in_array($field, $allowedFields, true)) {
                throw new InvalidArgumentException('Registration contains an unsupported field.');
            }
        }

        $username = $this->requiredString($input, 'username');
        $email = strtolower(trim($this->requiredString($input, 'email')));
        $password = $this->requiredString($input, 'password');
        $confirmation = $this->requiredString($input, 'confirm_password');
        $firstName = $this->requiredString($input, 'first_name');
        $lastName = $this->requiredString($input, 'last_name');
        $phone = $input['phone'] ?? null;

        if ($phone !== null && !is_string($phone)) {
            throw new InvalidArgumentException('Phone number must be a string.');
        }
        $phone = $phone === null ? null : trim($phone);
        if ($phone === '') {
            $phone = null;
        }

        $username = trim($username);
        $firstName = trim($firstName);
        $lastName = trim($lastName);

        $this->validateLength($username, 'Username', 50);
        $this->validateLength($email, 'Email', 255);
        $this->validateLength($firstName, 'First name', 50);
        $this->validateLength($lastName, 'Last name', 50);
        if ($phone !== null) {
            $this->validateLength($phone, 'Phone number', 20);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Enter a valid email address.');
        }
        $passwordLength = $this->characterLength($password);
        if ($passwordLength === null || $passwordLength < 12 || strlen($password) > 72) {
            throw new InvalidArgumentException(
                'Password must be at least 12 characters and no more than 72 bytes.'
            );
        }
        if (!hash_equals($password, $confirmation)) {
            throw new InvalidArgumentException('Password confirmation does not match.');
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if ($passwordHash === false) {
            throw new RuntimeException('Unable to hash the registration password.');
        }

        return $this->users->registerCustomer(
            $username,
            $email,
            $passwordHash,
            $firstName,
            $lastName,
            $phone
        );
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
        $user = self::currentAuthenticatedUser();
        if ($user === null) {
            header('Location: ' . url('public/login.php'), true, 302);
            exit;
        }

        return $user;
    }

    public static function currentAuthenticatedUser(): ?array
    {
        self::startSession();
        $user = $_SESSION['user'] ?? null;
        if ($user === null) {
            return null;
        }

        if (
            !is_array($user)
            || !isset($user['user_id'], $user['username'], $user['role_name'])
            || !is_string($user['username'])
            || !is_string($user['role_name'])
            || ($user['status'] ?? null) !== 'active'
            || filter_var($user['user_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
        ) {
            self::logout();
            return null;
        }

        global $pdo;
        require_once __DIR__ . '/../config/database.php';
        $currentUser = (new UserModel($pdo))->findById((int) $user['user_id']);
        if (
            $currentUser === null
            || $currentUser['status'] !== 'active'
            || !in_array($currentUser['role_name'] ?? null, ['admin', 'customer'], true)
        ) {
            self::logout();
            return null;
        }

        $authenticatedUser = [
            'user_id' => (int) $currentUser['user_id'],
            'username' => $currentUser['username'],
            'status' => $currentUser['status'],
            'role_name' => $currentUser['role_name'],
        ];
        $_SESSION['user'] = $authenticatedUser;

        return $authenticatedUser;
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
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (ini_set('session.use_strict_mode', '1') === false
            || ini_set('session.use_only_cookies', '1') === false
        ) {
            throw new RuntimeException('Unable to configure secure authentication sessions.');
        }

        $cookie = session_get_cookie_params();
        $secure = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
        if (!session_set_cookie_params([
            'lifetime' => 0,
            'path' => $cookie['path'] !== '' ? $cookie['path'] : '/',
            'domain' => $cookie['domain'],
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]) || !session_start()) {
            throw new RuntimeException('Unable to start the authentication session.');
        }
    }

    private static function newCsrfToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    private function requiredString(array $input, string $field): string
    {
        $value = $input[$field] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(ucfirst(str_replace('_', ' ', $field)) . ' is required.');
        }

        return $value;
    }

    private function validateLength(string $value, string $label, int $maximum): void
    {
        $length = $this->characterLength($value);
        if ($length === null) {
            throw new InvalidArgumentException($label . ' must be valid UTF-8 text.');
        }
        if ($length < 1 || $length > $maximum) {
            throw new InvalidArgumentException(
                $label . ' must be between 1 and ' . $maximum . ' characters.'
            );
        }
    }

    private function characterLength(string $value): ?int
    {
        $matches = [];
        $count = preg_match_all('/./us', $value, $matches);
        return $count === false ? null : $count;
    }
}

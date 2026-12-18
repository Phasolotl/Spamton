<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Run this utility from the command line.\n");
    exit(1);
}

function prompt(string $label): string
{
    fwrite(STDOUT, $label . ': ');
    $value = fgets(STDIN);

    if ($value === false) {
        throw new RuntimeException('Unable to read input.');
    }

    return rtrim($value, "\r\n");
}

function promptPassword(): string
{
  return prompt('Password');
}

try {
    $username = trim(prompt('Username'));
    $email = trim(prompt('Email'));
    $firstName = trim(prompt('First name'));
    $lastName = trim(prompt('Last name'));
    $position = trim(prompt('Staff position'));
    $hireDate = trim(prompt('Hire date (YYYY-MM-DD)'));
    $password = promptPassword();

    foreach ([
        'Username' => $username,
        'Email' => $email,
        'First name' => $firstName,
        'Last name' => $lastName,
        'Staff position' => $position,
    ] as $label => $value) {
        if ($value === '') {
            throw new InvalidArgumentException($label . ' cannot be empty.');
        }
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Enter a valid email address.');
    }
    if (trim($password) === '') {
        throw new InvalidArgumentException('Password cannot be empty.');
    }

    $parsedHireDate = DateTimeImmutable::createFromFormat('!Y-m-d', $hireDate);
    $dateErrors = DateTimeImmutable::getLastErrors();
    if (
        $parsedHireDate === false
        || $parsedHireDate->format('Y-m-d') !== $hireDate
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
    ) {
        throw new InvalidArgumentException('Hire date must be a valid date in YYYY-MM-DD format.');
    }

    $pdo = (static function (): PDO {
      require __DIR__ . '/../config/database.php';
      return $pdo;
    })();

    $roleStatement = $pdo->prepare(
        'SELECT role_id FROM roles WHERE role_name = :role_name'
    );
    $roleStatement->execute(['role_name' => 'admin']);
    $roleId = $roleStatement->fetchColumn();

    if ($roleId === false) {
        throw new RuntimeException("The 'admin' role does not exist in the database.");
    }

    $usernameStatement = $pdo->prepare(
        'SELECT 1 FROM users WHERE username = :username'
    );
    $usernameStatement->execute(['username' => $username]);
    if ($usernameStatement->fetchColumn() !== false) {
        throw new InvalidArgumentException('That username is already in use.');
    }

    $emailStatement = $pdo->prepare(
        'SELECT 1 FROM users WHERE email = :email'
    );
    $emailStatement->execute(['email' => $email]);
    if ($emailStatement->fetchColumn() !== false) {
        throw new InvalidArgumentException('That email address is already in use.');
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $pdo->beginTransaction();

    $userStatement = $pdo->prepare(
        'INSERT INTO users (role_id, username, email, password_hash, status)
         VALUES (:role_id, :username, :email, :password_hash, :status)'
    );
    $userStatement->execute([
        'role_id' => (int) $roleId,
        'username' => $username,
        'email' => $email,
        'password_hash' => $passwordHash,
        'status' => 'active',
    ]);
    $userId = (int) $pdo->lastInsertId();

    $staffStatement = $pdo->prepare(
        'INSERT INTO staff (user_id, first_name, last_name, position, hire_date)
         VALUES (:user_id, :first_name, :last_name, :position, :hire_date)'
    );
    $staffStatement->execute([
        'user_id' => $userId,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'position' => $position,
        'hire_date' => $parsedHireDate->format('Y-m-d'),
    ]);

    $pdo->commit();

    fwrite(STDOUT, "Created active administrator/staff account #{$userId} ({$username}).\n");
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
        fwrite(STDERR, "Account creation failed: that username or email address is already in use.\n");
    } else {
        fwrite(STDERR, 'Account creation failed: ' . $exception->getMessage() . "\n");
    }
    exit(1);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, 'Account creation failed: ' . $exception->getMessage() . "\n");
    exit(1);
}

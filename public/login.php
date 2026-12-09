<?php

declare(strict_types=1);

require_once __DIR__ . '/../controllers/auth_controller.php';

$csrfToken = AuthController::csrfToken();
$error = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!AuthController::isValidCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'The form expired or could not be verified. Please try again.';
    } else {
        $identifier = $_POST['identifier'] ?? null;
        $password = $_POST['password'] ?? null;

        if (!is_string($identifier) || !is_string($password) || $identifier === '' || $password === '') {
            $error = 'Enter your username or email and password.';
        } else {
            require_once __DIR__ . '/../config/database.php';
            $auth = new AuthController(new UserModel($pdo));

            if ($auth->login(trim($identifier), $password)) {
                header('Location: /public/dashboard.php', true, 303);
                exit;
            }

            $error = 'The username/email or password is incorrect, or the account is inactive.';
        }
    }
}
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in</title>
</head>
<body>
    <main>
        <h1>Sign in</h1>
        <?php if ($error !== null): ?>
            <p role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <form method="post" action="/public/login.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <label for="identifier">Username or email</label>
            <input id="identifier" name="identifier" type="text" autocomplete="username" required>

            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>

            <button type="submit">Sign in</button>
        </form>
    </main>
</body>
</html>

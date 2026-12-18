<?php

declare(strict_types=1);

require_once __DIR__ . '/../controllers/auth_controller.php';
require_once __DIR__ . '/../config/app.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method Not Allowed');
}

$authenticatedUser = AuthController::currentAuthenticatedUser();
if ($authenticatedUser !== null) {
    $dashboard = $authenticatedUser['role_name'] === 'admin'
        ? 'admin/dashboard.php'
        : 'public/dashboard.php';
    header('Location: ' . url($dashboard), true, 303);
    exit;
}

$csrfToken = AuthController::csrfToken();
$error = null;

if ($method === 'POST') {
    if (!AuthController::isValidCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'The form expired or could not be verified. Please try again.';
    } else {
        $identifier = $_POST['identifier'] ?? null;
        $loginPassword = $_POST['password'] ?? null;

        if (
            !is_string($identifier)
            || !is_string($loginPassword)
            || $identifier === ''
            || $loginPassword === ''
        ) {
            $error = 'Enter your username or email and password.';
        } else {
            require_once __DIR__ . '/../config/database.php';

            $auth = new AuthController(new UserModel($pdo));

            if ($auth->login(trim($identifier), $loginPassword)) {
                $dashboard = $_SESSION['user']['role_name'] === 'admin'
                    ? 'admin/dashboard.php'
                    : 'public/dashboard.php';
                header('Location: ' . url($dashboard), true, 303);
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
        <title>Sign in | Spamton</title>
        <link rel="stylesheet" href="../assets/css/banking-ui.css">
    </head>
    <body class="auth">
        <aside class="authintro"><a class="brand" href="../index.php"><img class="brand-logo" src="../assets/img/logo.png" alt="Spamton"></a>
            <h1>Bank Smarter with Spamton.</h1>
            <p>Welcome back! Enter your Username or email and Password to sign in.</p>
        </aside>
        <main class="authmain">
            <section class="card">
                <p class="eyebrow">Welcome back</p>
                <h1>Sign in</h1>
                <p class="muted">Access your banking workspace.</p>
                <?php if ($error !== null): ?>
                <p role="alert">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>
                    <form method="post" action="<?= htmlspecialchars(url('public/login.php'), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <label for="identifier">Username or email</label>
                        <input id="identifier" name="identifier" type="text" autocomplete="username" required>
                        <label for="password">Password</label>
                        <input id="password" name="password" type="password" autocomplete="current-password" required>
                        <button type="submit">Sign in</button>
                    </form>
                    <p>New here? <a href="register.php">Create an account</a>
                    </p>
                </section>
            </main>
            <script src="../assets/js/banking-ui.js">
            </script>
        </body>
    </html>

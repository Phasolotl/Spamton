<?php

declare(strict_types=1);

require_once __DIR__ . '/../controllers/auth_controller.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error' => ['code' => 'method_not_allowed', 'message' => 'Use GET or POST.'],
    ], JSON_THROW_ON_ERROR);
    exit;
}

$authenticatedUser = AuthController::currentAuthenticatedUser();
if ($authenticatedUser !== null) {
    $dashboard = $authenticatedUser['role_name'] === 'admin'
        ? 'admin/dashboard.php'
        : 'public/dashboard.php';
    header('Location: ' . url($dashboard), true, 303);
    exit;
}

if ($method === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $respond = static function (int $status, array $body): never {
        http_response_code($status);
        echo json_encode($body, JSON_THROW_ON_ERROR);
        exit;
    };

    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? null;
    if (!AuthController::isValidCsrfToken($csrfToken)) {
        $respond(403, [
            'success' => false,
            'error' => [
                'code' => 'csrf_failed',
                'message' => 'The form expired or could not be verified. Reload the page and try again.',
            ],
        ]);
    }

    $input = $_POST;
    if ($input === []) {
        $rawInput = file_get_contents('php://input');
        if ($rawInput === false || trim($rawInput) === '') {
            $input = [];
        } else {
            parse_str($rawInput, $input);
        }
    }

    try {
        require_once __DIR__ . '/../config/database.php';
        $auth = new AuthController(new UserModel($pdo));
        $auth->registerCustomer($input);
        $respond(201, [
            'success' => true,
            'data' => ['message' => 'Registration successful. You can now sign in.'],
        ]);
    } catch (InvalidArgumentException $exception) {
        $respond(422, [
            'success' => false,
            'error' => ['code' => 'invalid_input', 'message' => $exception->getMessage()],
        ]);
    } catch (DomainException $exception) {
        $respond(409, [
            'success' => false,
            'error' => ['code' => 'duplicate_user', 'message' => $exception->getMessage()],
        ]);
    } catch (Throwable $exception) {
        error_log('Customer registration failed: ' . $exception);
        $respond(500, [
            'success' => false,
            'error' => [
                'code' => 'registration_failed',
                'message' => 'Registration could not be completed. Please try again later.',
            ],
        ]);
    }
}

$csrfToken = AuthController::csrfToken();
header('Cache-Control: no-store');
?>
<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title>Register | Spamton</title>
        <link rel="stylesheet" href="../assets/css/banking-ui.css">
    </head>
    <body class="auth">
        <aside class="authintro"><a class="brand" href="../index.php"><img class="brand-logo" src="../assets/img/logo.png" alt="Spamton"></a>
            <h1>Let's Get Started</h1>
            <p>Create a customer profile to start using Spamton.</p>
        </aside>
        <main class="authmain">
            <section class="card">
                <p class="eyebrow">New customer</p>
                <h1>Create an account</h1>
                <p class="muted">Your information is used to create your customer profile. No bank account is opened automatically.</p>
                <p id="registration-message" role="status" aria-live="polite"></p>
                <form id="registration-form" action="register.php" method="post">
                    <input id="csrf-token" type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <label for="username">Username</label>
                    <input id="username" name="username" type="text" autocomplete="username" maxlength="50" required>
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" autocomplete="email" maxlength="255" required>
                    <label for="password">Password</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required>
                    <label for="confirm-password">Confirm password</label>
                    <input id="confirm-password" name="confirm_password" type="password" autocomplete="new-password" minlength="12" required>
                    <label for="first-name">First name</label>
                    <input id="first-name" name="first_name" type="text" autocomplete="given-name" maxlength="50" required>
                    <label for="last-name">Last name</label>
                    <input id="last-name" name="last_name" type="text" autocomplete="family-name" maxlength="50" required>
                    <label for="phone">Phone number (optional)</label>
                    <input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="20">
                    <button type="submit">Create account</button>
                </form>
                <p><a href="login.php">Back to sign in</a></p>
            </section>
        </main>
        <script src="../assets/js/register.js" defer></script>
    </body>
</html>

<?php

declare(strict_types=1);

require_once __DIR__ . '/../controllers/auth_controller.php';
$admin = AuthController::requireRole('admin');

try {
    require_once __DIR__ . '/../config/database.php';
    require_once __DIR__ . '/../controllers/admin_controller.php';

    (new AdminController(
        new UserModel($pdo),
        new AccountModel($pdo),
        new TransactionModel($pdo)
    ))->handleCustomers($admin);
} catch (Throwable $exception) {
    error_log('Admin customer API failed: ' . $exception);
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode([
        'success' => false,
        'error' => ['code' => 'internal_error', 'message' => 'An unexpected error occurred.'],
    ], JSON_THROW_ON_ERROR);
}

<?php

declare(strict_types=1);

try {
    require_once __DIR__ . '/../config/database.php';
    require_once __DIR__ . '/../controllers/transaction_controller.php';

    $controller = new TransactionController(new TransactionModel($pdo));
    $controller->handleRequest();
} catch (Throwable $exception) {
    error_log('Unhandled transaction API exception: ' . $exception);
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode([
        'success' => false,
        'error' => [
            'code' => 'internal_error',
            'message' => 'An unexpected error occurred.',
        ],
    ], JSON_THROW_ON_ERROR);
}

<?php

declare(strict_types=1);

require_once __DIR__ . '/../controllers/auth_controller.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed');
}

if (!AuthController::isValidCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Invalid CSRF token');
}

AuthController::logout();
header('Location: ' . url('public/login.php'), true, 303);
exit;

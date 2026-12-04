<?php

declare(strict_types=1);

require_once __DIR__ . '/../controllers/auth_controller.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed');
}

AuthController::logout();
header('Location: /public/login.php', true, 303);
exit;

<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../controllers/account_controller.php';

$controller = new AccountController(new AccountModel($pdo));
$controller->handleRequest();

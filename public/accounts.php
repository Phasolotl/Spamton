<?php

require_once __DIR__ . '/../controllers/auth_controller.php';
AuthController::requireAuthenticatedUser();

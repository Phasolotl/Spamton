<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/user.php';

$model = new UserModel($pdo);

$username = 'spamton_test';
$password = 'spamton12345';

$user = $model->findForAuthentication($username);

var_dump([
  'user_found' => $user !== null,
  'status' => $user['status'] ?? null,
  'role' => $user['role_name'] ?? null,
  'hash_length' => isset($user['password_hash'])
    ? strlen($user['password_hash'])
    : null,
  'password_matches' => $user !== null
    && password_verify($password, $user['password_hash']),
]);

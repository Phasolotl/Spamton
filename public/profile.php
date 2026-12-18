<?php
require_once __DIR__ . '/../controllers/auth_controller.php';
AuthController::requireAuthenticatedUser();
require_once __DIR__ . '/../views/layout.php';
uiStart('Profile & security');
?>
<section class="card">
    <h2>Your identity</h2>
    <p>Username: <strong>
        <?= uiEscape($_SESSION['user']['username'] ?? '') ?></strong>
    </p>
    <p>Role: <?= uiEscape($_SESSION['user']['role_name'] ?? '') ?></p>
</section>
<?php uiEnd(); ?>

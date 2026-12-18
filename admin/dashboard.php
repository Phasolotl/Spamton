<?php

require_once __DIR__ . '/../controllers/auth_controller.php';
AuthController::requireRole('admin');
require_once __DIR__ . '/../views/layout.php';
uiStart('Admin overview', true);
?>
<section class="card hero">
    <h2>Administration workspace</h2>
    <p>Manage customer records and monitor banking activity.</p>
</section>
<div class="grid">
    <article class="card">
        <h2>Customers</h2><a href="user.php">Customer management</a>
    </article>
    <article class="card">
        <h2>Transactions</h2><a href="transactions.php">Transaction monitoring</a>
    </article>
</div>
<?php uiEnd(); ?>

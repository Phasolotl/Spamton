<?php

require_once __DIR__ . '/../controllers/auth_controller.php';
AuthController::requireRole('customer');
require_once __DIR__ . '/../views/layout.php';
uiStart('Overview');
?>
<section class="card hero">
    <p class="muted">Welcome to your banking workspace</p>
    <h2>Manage your money with confidence.</h2>
    <p>View your accounts and keep track of your activity.</p><a class="btn" href="transfer.php">Move money</a>
</section>
<div class="grid">
    <article class="card">
        <h2>My accounts</h2>
        <p class="muted">View balances and account details.</p><a href="account-view.php">View accounts →</a>
    </article>
    <article class="card">
        <h2>Transactions</h2>
        <p class="muted">Review your banking activity.</p><a href="history.php">View history →</a>
    </article>
    <article class="card">
        <h2>Profile</h2>
        <p class="muted">Review your signed-in identity.</p><a href="profile.php">View profile →</a>
    </article>
</div>
<section class="card">
    <h2>Account overview</h2>
    <div id="account-list" aria-live="polite">Loading accounts…</div>
    <p id="account-list-message" role="status" aria-live="polite"></p>
</section>
<script src="../assets/js/banking-read.js" defer>
</script>
<?php uiEnd(); ?>

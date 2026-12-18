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
<section id="admin-statistics" class="grid" aria-live="polite">
    <article class="card"><p class="muted">Total customers</p><p class="amount" data-stat="total_customers">Loading…</p></article>
    <article class="card"><p class="muted">Active customers</p><p class="amount" data-stat="active_customers">Loading…</p></article>
    <article class="card"><p class="muted">Total bank accounts</p><p class="amount" data-stat="total_accounts">Loading…</p></article>
    <article class="card"><p class="muted">Total transactions</p><p class="amount" data-stat="total_transactions">Loading…</p></article>
</section>
<p id="dashboard-message" role="status" aria-live="polite"></p>
<div class="grid">
    <article class="card">
        <h2>Customers</h2><p class="muted">Review customer profiles and login access.</p>
        <a href="user.php">Customer management</a>
    </article>
    <article class="card">
        <h2>Transactions</h2><p class="muted">Monitor transaction activity and ledger entries.</p>
        <a href="transactions.php">Transaction monitoring</a>
    </article>
</div>
<script src="../assets/js/admin.js" defer></script>
<?php uiEnd(); ?>

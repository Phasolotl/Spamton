<?php
require_once __DIR__ . '/../controllers/auth_controller.php';
AuthController::requireAuthenticatedUser();
require_once __DIR__ . '/../views/layout.php';
uiStart('My accounts');
?>
<p class="muted">Your account balances and status.</p>
<section class="card">
    <h2>Accounts</h2>
    <div id="account-list" aria-live="polite">Loading accounts…</div>
    <p id="account-list-message" role="status" aria-live="polite"></p>
</section>
<section class="card">
    <h2>Open an account</h2>
    <form id="create-account-form">
        <label for="kind">Account type</label>
        <select id="kind" name="account_type">
            <option value="checking">Checking</option>
            <option value="savings">Savings</option>
            <option value="fixed_deposit">Fixed deposit</option>
        </select>
        <label for="currency">Currency</label>
        <select id="currency" name="currency">
            <option>USD</option>
            <option>KHR</option>
        </select>
        <p id="account-form-message" role="status" aria-live="polite"></p>
        <button type="submit">Open account</button>
    </form>
</section>
<script src="../assets/js/banking-read.js" defer></script>
<?php uiEnd(); ?>

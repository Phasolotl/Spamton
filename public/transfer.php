<?php

require_once __DIR__ . '/../controllers/auth_controller.php';
AuthController::requireAuthenticatedUser();
require_once __DIR__ . '/../views/layout.php';
uiStart('Move money');
?>
<p class="muted">Choose a banking operation and enter its details.</p>
<section class="card">
    <form id="transaction-form">
        <label for="type">Operation</label>
        <select id="type" name="transaction_type">
            <option>transfer</option>
            <option>deposit</option>
            <option>withdrawal</option>
            <option>payment</option>
        </select>
        <label for="source">Your account</label>
        <select id="source" name="account_id" required>
            <option value="">Loading your accounts…</option>
        </select>
        <div id="recipient-field" hidden>
            <label for="recipient">Recipient account ID (transfer)</label>
            <input id="recipient" name="recipient_account_id" type="number" min="1" disabled>
        </div>
        <label for="amount">Amount</label>
        <input id="amount" name="amount" type="number" min="0.01" step="0.01" required>
        <label for="description">Description (optional)</label>
        <textarea id="description" name="description">
        </textarea>
        <p id="transaction-form-message" role="status" aria-live="polite"></p>
        <button type="submit">Submit transaction</button>
    </form>
</section>
<section class="card">
    <h2>Recent transactions</h2>
    <div id="history-list" aria-live="polite">Loading transactions…</div>
</section>
<script src="../assets/js/banking-read.js" defer></script>
<?php uiEnd(); ?>

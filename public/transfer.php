<?php

require_once __DIR__ . '/../controllers/auth_controller.php';
AuthController::requireAuthenticatedUser();
require_once __DIR__ . '/../views/layout.php';
uiStart('Move money');
?>
<p class="muted">Choose a banking operation and enter its details.</p>
<section class="card">
    <form>
        <label for="type">Operation</label>
        <select id="type" name="transaction_type">
            <option>transfer</option>
            <option>deposit</option>
            <option>withdrawal</option>
            <option>payment</option>
        </select>
        <label for="source">Your account ID</label>
        <input id="source" name="account_id" type="number" min="1" required>
        <div id="recipient-field">
            <label for="recipient">Recipient account ID (transfer)</label>
            <input id="recipient" name="recipient_account_id" type="number" min="1">
        </div>
        <label for="amount">Amount</label>
        <input id="amount" name="amount" type="number" min="0.01" step="0.01" required>
        <label for="description">Description (optional)</label>
        <textarea id="description" name="description">
        </textarea>
        <button type="button" disabled>Review transaction</button>
    </form>
</section>
<script>
    document.getElementById('type').addEventListener('change',function() {
        const transfer=this.value==='transfer';
        document.getElementById('recipient-field').hidden=!transfer;
        document.getElementById('source').name=transfer?'sender_account_id':'account_id';
    });
    document.getElementById('source').name='sender_account_id';
</script>
<?php uiEnd(); ?>

<?php

require_once __DIR__ . '/../controllers/auth_controller.php';
AuthController::requireRole('admin');
require_once __DIR__ . '/../views/layout.php';
uiStart('Transaction monitoring', true);
?>
<section class="card">
    <form id="transaction-filter-form">
        <div class="grid">
            <div>
                <label for="transaction-type">Transaction type</label>
                <select id="transaction-type" name="type">
                    <option value="">All types</option>
                    <option value="deposit">Deposit</option>
                    <option value="withdrawal">Withdrawal</option>
                    <option value="payment">Payment</option>
                    <option value="transfer">Transfer</option>
                </select>
            </div>
            <div>
                <label for="transaction-status">Status</label>
                <select id="transaction-status" name="status">
                    <option value="">All statuses</option>
                    <option value="pending">Pending</option>
                    <option value="cancelled">Cancelled</option>
                    <option value="completed">Completed</option>
                </select>
            </div>
            <div><button type="submit">Apply filters</button></div>
        </div>
    </form>
    <p id="transaction-message" role="status" aria-live="polite">Loading transactions…</p>
    <div class="tablewrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Transaction ID</th>
                    <th scope="col">Initiated by</th>
                    <th scope="col">Type</th>
                    <th scope="col">Amount</th>
                    <th scope="col">Status</th>
                    <th scope="col">Created</th>
                    <th scope="col">Details</th>
                </tr>
            </thead>
            <tbody id="transaction-rows"></tbody>
        </table>
    </div>
    <div class="grid" aria-label="Transaction list pagination">
        <button id="transaction-previous" class="secondary" type="button" disabled>Previous</button>
        <p id="transaction-page" aria-live="polite">Page 1</p>
        <button id="transaction-next" type="button" disabled>Next</button>
    </div>
</section>
<section id="transaction-details" class="card" hidden aria-live="polite"></section>
<script src="../assets/js/admin.js" defer></script>
<?php uiEnd(); ?>

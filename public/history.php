<?php
require_once __DIR__ . '/../controllers/auth_controller.php';
AuthController::requireAuthenticatedUser();
require_once __DIR__ . '/../views/layout.php';
uiStart('Transaction history');
?>
<section class="card">
    <label for="filter">Filter loaded transactions</label>
    <input id="filter" data-filter="#history-table" placeholder="Search type or status">
    <div id="history-list" aria-live="polite">Loading transactions…</div>
    <nav id="history-pagination" aria-label="Transaction history pages">
        <button id="history-previous" class="secondary" type="button" disabled>Previous</button>
        <span id="history-page" aria-live="polite">Loading page…</span>
        <button id="history-next" class="secondary" type="button" disabled>Next</button>
    </nav>
</section>
<script src="../assets/js/banking-read.js" defer>
</script>
<?php uiEnd(); ?>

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
</section>
<script src="../assets/js/banking-read.js" defer>
</script>
<?php uiEnd(); ?>

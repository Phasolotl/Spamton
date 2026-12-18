<?php
require_once __DIR__ . '/../controllers/auth_controller.php';
AuthController::requireAuthenticatedUser();
require_once __DIR__ . '/../views/layout.php';
uiStart('Help center');
?>
<section class="card">
    <h2>Frequently asked questions</h2>
    <details>
        <summary>Where can I see my balance?</summary>
        <p>Open My accounts from the navigation.</p>
    </details>
    <details>
        <summary>Where can I see transactions?</summary>
        <p>Open Transactions to review available records.</p>
    </details>
    <details>
        <summary>How do I sign out?</summary>
        <p>Use the Sign out button in the navigation.</p>
    </details>
</section>
<?php uiEnd(); ?>

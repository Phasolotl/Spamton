<?php

require_once __DIR__ . '/../controllers/auth_controller.php';
AuthController::requireRole('admin');
require_once __DIR__ . '/../views/layout.php';
uiStart('Transaction monitoring', true);
?>
<section class="card">
    <div class="tablewrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Type</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td colspan="5">No data connected.</td>
                </tr>
            </tbody>
        </table>
    </div>
</section>
<?php uiEnd(); ?>

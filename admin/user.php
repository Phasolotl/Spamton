<?php

require_once __DIR__ . '/../controllers/auth_controller.php';
AuthController::requireRole('admin');
require_once __DIR__ . '/../views/layout.php';
uiStart('Customer management', true);
?>
<section class="card">
    <label for="customer-search">Search customers</label>
    <input id="customer-search" placeholder="Username or email" disabled>
    <div class="tablewrap">
        <table>
            <thead>
                <tr>
                    <th>User ID</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td colspan="6">No data connected.</td>
                </tr>
            </tbody>
        </table>
    </div>
    <button disabled>Add customer</button>
</section>
<?php uiEnd(); ?>

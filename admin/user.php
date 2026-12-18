<?php

require_once __DIR__ . '/../controllers/auth_controller.php';
AuthController::requireRole('admin');
require_once __DIR__ . '/../views/layout.php';
uiStart('Customer management', true);
?>
<section class="card">
    <form id="customer-search-form">
        <label for="customer-search">Search customers</label>
        <div class="grid">
            <input id="customer-search" name="search" type="search" maxlength="100" placeholder="Username or email">
            <button type="submit">Search</button>
        </div>
    </form>
    <p id="customer-message" role="status" aria-live="polite">Loading customers…</p>
    <div class="tablewrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">User ID</th>
                    <th scope="col">Username</th>
                    <th scope="col">Email</th>
                    <th scope="col">Role</th>
                    <th scope="col">Status</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody id="customer-rows"></tbody>
        </table>
    </div>
    <div class="grid" aria-label="Customer list pagination">
        <button id="customer-previous" class="secondary" type="button" disabled>Previous</button>
        <p id="customer-page" aria-live="polite">Page 1</p>
        <button id="customer-next" type="button" disabled>Next</button>
    </div>
</section>
<section id="customer-details" class="card" hidden aria-live="polite"></section>
<script src="../assets/js/admin.js" defer></script>
<?php uiEnd(); ?>

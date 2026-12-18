<?php
function uiEscape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function uiStart($title, $admin = false)
{
    $links = $admin ? ['Dashboard'=>'dashboard.php','Customers'=>'user.php','Transactions'=>'transactions.php','Personal banking'=>'../public/dashboard.php'] : ['Overview'=>'dashboard.php','My accounts'=>'account-view.php','Move money'=>'transfer.php','Transactions'=>'history.php','Profile'=>'profile.php','Help'=>'help.php'];
    $user = $_SESSION['user'] ?? [];
?>
<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title><?= uiEscape($title) ?> | Spamton</title>
        <link rel="stylesheet" href="../assets/css/banking-ui.css">
    </head>
    <body>
        <div class="shell">
            <aside class="side" id="navigation"><a class="brand" href="dashboard.php"><img class="brand-logo" src="../assets/img/logo.png" alt="Spamton"></a><small>
                <?= $admin ? 'ADMINISTRATION' : 'PERSONAL BANKING' ?></small>
                <nav aria-label="Main navigation">
                    <?php foreach($links as $label=>$url): ?><a href="<?= uiEscape($url) ?>" <?= basename($_SERVER['SCRIPT_NAME']) === $url ? 'aria-current="page"' : '' ?>>
                    <?= uiEscape($label) ?></a><?php endforeach; ?><?php if(!$admin && ($user['role_name'] ?? '') === 'admin'): ?><a href="../admin/dashboard.php">Admin workspace</a>
                    <?php endif; ?></nav>
                    <form method="post" action="../public/logout.php">
                        <input type="hidden" name="csrf_token" value="<?= uiEscape(AuthController::csrfToken()) ?>">
                        <button class="secondary">Sign out</button>
                    </form>
                </aside>
                <div>
                    <header class="top">
                        <button class="menu" aria-controls="navigation" aria-expanded="false">Menu</button><strong>
                        <?= uiEscape($title) ?></strong><span>
                        <?= uiEscape($user['username'] ?? '') ?></span>
                    </header>
                    <main class="content">
                        <p class="eyebrow">
                            <?= $admin ? 'Administration' : 'Your workspace' ?></p>
                            <h1>
                            <?= uiEscape($title) ?></h1>
                            <?php }
function uiEnd()
{
?>
                            <footer class="footer">Spamton · University banking project</footer>
                        </main>
                    </div>
                </div>
                <script src="../assets/js/banking-ui.js">
                </script>
            </body>
        </html><?php }

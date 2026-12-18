<?php
?>
<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title>Register | Spamton</title>
        <link rel="stylesheet" href="../assets/css/banking-ui.css">
    </head>
    <body class="auth">
        <aside class="authintro"><a class="brand" href="../index.php"><img class="brand-logo" src="../assets/img/logo.png" alt="Spamton"></a>
            <h1>Let's Get Started</h1>
            <p>It takes only a few minutes to get a bank account with zero waiting time!</p>
        </aside>
        <main class="authmain">
            <section class="card">
                <h1>Create an account</h1>
                <form>
                    <div class="fieldrow">
                        <div>
                            <label for="first">First name</label>
                            <input id="first" name="first_name" required>
                        </div>
                        <div>
                            <label for="last">Last name</label>
                            <input id="last" name="last_name" required>
                        </div>
                    </div>
                    <label for="username">Username</label>
                    <input id="username" name="username" required>
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" required>
                    <label for="password">Password</label>
                    <input id="password" name="password" type="password" required>
                    <button type="button" disabled>Create account</button>
                </form>
                <p><a href="login.php">Back to sign in</a>
                </p>
            </section>
        </main>
    </body>
</html>

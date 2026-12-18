# CLI utilities

## Create an administrator/staff test account

From the project root, run:

```sh
php scripts/create-test-account.php
```

The script prompts for a username, email, name, staff position, hire date (`YYYY-MM-DD`), and password. Password input is hidden in Windows PowerShell and supported Unix terminals; if terminal echo cannot be disabled, the script warns that input will be visible. It validates required values, the email address, and the calendar date before connecting to the database.

The script loads `config/database.php`, which provides the PDO connection using the existing `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` configuration (or its local defaults). It looks up the `admin` role by name, checks for an existing username and email, and creates an active user with a `password_hash()` hash plus the matching staff profile in one transaction. If an insert fails, it rolls back so a user cannot be left without the corresponding staff row. Duplicate username/email conflicts are reported directly, including conflicts caused by a concurrent account creation.

The configured database currently has role rows `admin` (ID 1), `customer` (ID 2), and `staff` (ID 3). The script looks up `admin` by name rather than hard-coding its ID, because the application authorizes administrator pages using that exact role name. The script uses the existing `staff` columns `user_id`, `first_name`, `last_name`, `position`, and `hire_date`; it does not create a customer profile or assign a customer account. The role table in `database/schema.sql` defines the columns but does not seed role records, so the configured database must continue to contain an `admin` role.
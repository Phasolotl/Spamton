# Admin page authorization

Every admin page requires an authenticated user whose session role is exactly `admin`. Each page calls `AuthController::requireRole('admin')` before producing output:

- `dashboard.php`
- `transactions.php`
- `user.php`

The guard first validates the authenticated session and its active account status. Missing, malformed, or inactive sessions are destroyed and redirected to `/public/login.php`. Authenticated users with a different role receive HTTP 403 and cannot continue to the page content. The role used for this check is stored in the session only after a successful login.

# Admin workspace

The admin pages load their data from JSON endpoints; both the HTML pages and each endpoint independently call `AuthController::requireRole('admin')`.

## Endpoints

All responses use the existing `{ "success": true, "data": ... }` convention. Errors use `{ "success": false, "error": { "code": ..., "message": ... } }`. Successful GET requests return the current session CSRF token in the `X-CSRF-Token` response header.

| Endpoint | Method | Parameters | Behavior |
|---|---|---|---|
| `dashboard-api.php` | GET | None | Returns `total_customers`, `active_customers`, `total_accounts`, and `total_transactions`. |
| `customer-api.php` | GET | Optional `search`, `page`; optional `user_id` to view one customer | Lists customer accounts only, 25 per page, or returns customer details with associated accounts. |
| `customer-api.php?user_id={id}` | PATCH | `X-CSRF-Token` header and JSON `{ "status": "active" }` or `{ "status": "deactivated" }` | Reactivates or deactivates customer login access. Only customer-role records with active/deactivated status are eligible; roles and bank-account statuses are not changed. |
| `transaction-api.php` | GET | Optional `type`, `status`, `page`; optional `transaction_id` for details | Lists all transactions, 25 per page, or returns one transaction with its ledger entries. |

Supported transaction types are `deposit`, `withdrawal`, `payment`, and `transfer`; supported statuses are `pending`, `cancelled`, and `completed`. Transaction monitoring is read-only.

The frontend uses same-origin `fetch`, updates the CSRF token from GET response headers, renders API values using text nodes, and provides search/filter, pagination, customer/account details, and transaction/ledger details. Database counts and filtered list counts use aggregate queries; list endpoints do not load unbounded result sets.

## Schema assumptions and limitations

The implementation uses the existing `users`, `roles`, `customers`, `accounts`, `transactions`, and `transaction_entries` tables and their current foreign-key relationships. A customer is a user whose role is `customer` and who has a matching `customers` row. User login status is kept separate from account status. `suspended` customer login records are displayed but cannot be changed through this MVP interface; only active/deactivated customers can be toggled. No customer creation, role editing, transaction editing, or balance editing is provided.

## Manual verification

Sign in as an admin and verify dashboard totals, customer search/pagination, customer details and accounts, deactivate/reactivate behavior, transaction filters/pagination, and transaction ledger details. Verify that suspended customer access cannot be toggled. Send unauthenticated and non-admin requests directly to each API and verify access is denied. Send a PATCH without a valid `X-CSRF-Token`, with invalid IDs/statuses, and targeting a non-customer; verify the endpoint rejects each request and does not change data. Confirm customer pages and existing customer-scoped APIs continue to show only records authorized to the signed-in customer.
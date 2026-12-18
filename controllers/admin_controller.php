<?php

declare(strict_types=1);

require_once __DIR__ . '/../models/user.php';
require_once __DIR__ . '/../models/account.php';
require_once __DIR__ . '/../models/transaction.php';
require_once __DIR__ . '/auth_controller.php';

class AdminController
{
    private const PAGE_SIZE = 25;

    public function __construct(
        private UserModel $users,
        private AccountModel $accounts,
        private TransactionModel $transactions
    ) {
    }

    public function handleDashboard(): never
    {
        $this->requireMethod('GET');
        header('X-CSRF-Token: ' . AuthController::csrfToken());

        $customerCounts = $this->users->getAdminCustomerCounts();
        $this->success([
            'total_customers' => $customerCounts['total_customers'],
            'active_customers' => $customerCounts['active_customers'],
            'total_accounts' => $this->accounts->countAdminAccounts(),
            'total_transactions' => $this->transactions->countAdminTransactionsTotal(),
        ]);
    }

    public function handleCustomers(array $admin): never
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method === 'GET') {
            header('X-CSRF-Token: ' . AuthController::csrfToken());
            $userId = $_GET['user_id'] ?? null;
            if ($userId !== null) {
                $parsedId = $this->parsePositiveId($userId);
                if ($parsedId === null) {
                    $this->invalidInput('user_id must be a positive integer.');
                }

                $customer = $this->users->getAdminCustomer($parsedId);
                if ($customer === null) {
                    $this->notFound('Customer not found.');
                }
                $customer['accounts'] = $this->accounts->getAccountsForAdminCustomer($parsedId);
                $this->success($customer);
            }

            $search = $_GET['search'] ?? '';
            if (!is_string($search) || strlen($search) > 100) {
                $this->invalidInput('search must be a string of at most 100 characters.');
            }

            $page = $this->parsePage($_GET['page'] ?? '1');
            if ($page === null) {
                $this->invalidInput('page must be a positive integer no greater than 1000000.');
            }
            $offset = ($page - 1) * self::PAGE_SIZE;
            $total = $this->users->countAdminCustomers(trim($search));
            $this->success([
                'records' => $this->users->getAdminCustomerList(
                    trim($search),
                    self::PAGE_SIZE,
                    $offset
                ),
                'pagination' => [
                    'page' => $page,
                    'limit' => self::PAGE_SIZE,
                    'total' => $total,
                    'pages' => (int) ceil($total / self::PAGE_SIZE),
                ],
            ]);
        }

        if ($method !== 'PATCH') {
            header('Allow: GET, PATCH');
            $this->respond(405, [
                'success' => false,
                'error' => ['code' => 'method_not_allowed', 'message' => 'Use GET or PATCH.'],
            ]);
        }

        $this->requireCsrfToken();
        $userId = $this->parsePositiveId($_GET['user_id'] ?? null);
        if ($userId === null) {
            $this->invalidInput('A positive user_id query parameter is required.');
        }
        if ($userId === (int) $admin['user_id']) {
            $this->respond(403, [
                'success' => false,
                'error' => ['code' => 'forbidden', 'message' => 'You cannot change your own account status here.'],
            ]);
        }

        $input = $this->readInput();
        $status = $input['status'] ?? null;
        if (!is_string($status) || !in_array($status, ['active', 'deactivated'], true)) {
            $this->invalidInput('status must be active or deactivated.');
        }
        if (!$this->users->updateAdminCustomerStatus($userId, $status)) {
            if ($this->users->getAdminCustomer($userId) === null) {
                $this->notFound('Customer not found.');
            }
            $this->respond(409, [
                'success' => false,
                'error' => [
                    'code' => 'status_change_not_allowed',
                    'message' => 'Only active or deactivated customer accounts can be changed here.',
                ],
            ]);
        }

        $this->success(['user_id' => $userId, 'status' => $status]);
    }

    public function handleTransactions(): never
    {
        $this->requireMethod('GET');
        header('X-CSRF-Token: ' . AuthController::csrfToken());

        $transactionId = $_GET['transaction_id'] ?? null;
        if ($transactionId !== null) {
            $parsedId = $this->parsePositiveId($transactionId);
            if ($parsedId === null) {
                $this->invalidInput('transaction_id must be a positive integer.');
            }

            $transaction = $this->transactions->getTransactionByIdForAdmin($parsedId);
            if ($transaction === null) {
                $this->notFound('Transaction not found.');
            }
            $transaction['entries'] = $this->transactions->getTransactionEntriesForAdmin($parsedId);
            $this->success($transaction);
        }

        $type = $this->optionalFilter(
            $_GET['type'] ?? null,
            ['deposit', 'withdrawal', 'payment', 'transfer'],
            'type'
        );
        $status = $this->optionalFilter(
            $_GET['status'] ?? null,
            ['pending', 'cancelled', 'completed'],
            'status'
        );
        $page = $this->parsePage($_GET['page'] ?? '1');
        if ($page === null) {
            $this->invalidInput('page must be a positive integer no greater than 1000000.');
        }

        $total = $this->transactions->countAdminTransactions($type, $status);
        $this->success([
            'records' => $this->transactions->getTransactionsForAdmin(
                $type,
                $status,
                self::PAGE_SIZE,
                ($page - 1) * self::PAGE_SIZE
            ),
            'pagination' => [
                'page' => $page,
                'limit' => self::PAGE_SIZE,
                'total' => $total,
                'pages' => (int) ceil($total / self::PAGE_SIZE),
            ],
        ]);
    }

    private function optionalFilter(mixed $value, array $allowed, string $name): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            $this->invalidInput($name . ' is not supported.');
        }

        return $value;
    }

    private function requireMethod(string $method): void
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $method) {
            header('Allow: ' . $method);
            $this->respond(405, [
                'success' => false,
                'error' => ['code' => 'method_not_allowed', 'message' => 'Use ' . $method . '.'],
            ]);
        }
    }

    private function requireCsrfToken(): void
    {
        if (!AuthController::isValidCsrfToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $this->respond(403, [
                'success' => false,
                'error' => ['code' => 'csrf_failed', 'message' => 'A valid CSRF token is required.'],
            ]);
        }
    }

    private function readInput(): array
    {
        $rawInput = file_get_contents('php://input');
        if ($rawInput === false || trim($rawInput) === '') {
            $this->invalidInput('A JSON request body is required.');
        }
        try {
            $input = json_decode($rawInput, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->invalidInput('Request body must contain valid JSON.');
        }
        if (!$input instanceof stdClass) {
            $this->invalidInput('Request body must be a JSON object.');
        }

        return get_object_vars($input);
    }

    private function parsePositiveId(mixed $value): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $parsed === false ? null : $parsed;
    }

    private function parsePage(mixed $value): ?int
    {
        $page = $this->parsePositiveId($value);
        return $page !== null && $page <= 1000000 ? $page : null;
    }

    private function invalidInput(string $message): never
    {
        $this->respond(422, [
            'success' => false,
            'error' => ['code' => 'invalid_input', 'message' => $message],
        ]);
    }

    private function notFound(string $message): never
    {
        $this->respond(404, [
            'success' => false,
            'error' => ['code' => 'not_found', 'message' => $message],
        ]);
    }

    private function success(mixed $data): never
    {
        $this->respond(200, ['success' => true, 'data' => $data]);
    }

    private function respond(int $status, array $body): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($body, JSON_THROW_ON_ERROR);
        exit;
    }
}

<?php

declare(strict_types=1);

require_once __DIR__ . '/../models/transaction.php';
require_once __DIR__ . '/auth_controller.php';

class TransactionController
{
    public function __construct(private TransactionModel $transaction)
    {
    }

    public function handleRequest(): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['GET', 'POST'], true)) {
            header('Allow: GET, POST');
            $this->respond(405, [
                'success' => false,
                'error' => ['code' => 'method_not_allowed', 'message' => 'Use GET or POST.'],
            ]);
        }

        $user = $this->authenticatedUser();
        if ($user === null) {
            $this->respond(401, [
                'success' => false,
                'error' => ['code' => 'unauthorized', 'message' => 'Authentication is required.'],
            ]);
        }

        if ($method === 'GET') {
            header('X-CSRF-Token: ' . AuthController::csrfToken());
            $view = $_GET['view'] ?? null;
            if ($view === 'entries') {
                $this->handleEntries($user);
            }
            if ($view !== null) {
                $this->invalidInput('view must be entries when provided.');
            }
            $this->handleRead($user);
        }

        $this->requireCsrfToken();
        $this->handleCreate($user);
    }

    private function handleCreate(array $user): never
    {
        $input = $this->readInput();
        $type = $input['transaction_type'] ?? null;
        if (!is_string($type)) {
            $this->invalidInput('transaction_type is required and must be a string.');
        }
        $type = strtolower(trim($type));
        if (!in_array($type, ['deposit', 'withdrawal', 'transfer', 'payment'], true)) {
            $this->invalidInput('transaction_type must be deposit, withdrawal, transfer, or payment.');
        }

        $amount = $input['amount'] ?? null;
        if (
            (!is_string($amount) && !is_int($amount))
            || preg_match('/\A(?:0|[1-9]\d{0,15})(?:\.\d{1,2})?\z/', (string) $amount) !== 1
            || preg_match('/\A0(?:\.0{1,2})?\z/', (string) $amount) === 1
        ) {
            $this->invalidInput(
                'amount must be positive, with up to 16 whole-number digits and 2 decimal places.'
            );
        }
        $amount = (string) $amount;

        $description = $input['description'] ?? null;
        if ($description !== null && !is_string($description)) {
            $this->invalidInput('description must be a string when provided.');
        }

        try {
            if ($type === 'transfer') {
                $senderId = $this->requiredId($input, 'sender_account_id');
                $recipientId = $this->requiredId($input, 'recipient_account_id');
                $transactionId = $this->transaction->transfer(
                    (int) $user['user_id'],
                    $senderId,
                    $recipientId,
                    $amount,
                    $description
                );
            } else {
                $accountId = $this->requiredId($input, 'account_id');
                $transactionId = match ($type) {
                    'deposit' => $this->transaction->deposit(
                        (int) $user['user_id'],
                        $accountId,
                        $amount,
                        $description
                    ),
                    'withdrawal' => $this->transaction->withdrawal(
                        (int) $user['user_id'],
                        $accountId,
                        $amount,
                        $description
                    ),
                    'payment' => $this->transaction->payment(
                        (int) $user['user_id'],
                        $accountId,
                        $amount,
                        $description
                    ),
                };
            }
        } catch (InvalidArgumentException $exception) {
            $this->invalidInput($exception->getMessage());
        } catch (TransactionPermissionException $exception) {
            $this->respond(403, [
                'success' => false,
                'error' => ['code' => 'forbidden', 'message' => $exception->getMessage()],
            ]);
        } catch (DomainException $exception) {
            $this->respond(409, [
                'success' => false,
                'error' => ['code' => 'transaction_rejected', 'message' => $exception->getMessage()],
            ]);
        }

        $this->respond(201, [
            'success' => true,
            'data' => ['transaction_id' => $transactionId],
        ]);
    }

    private function handleRead(array $user): never
    {
        $transactionId = $_GET['transaction_id'] ?? null;
        if ($transactionId !== null) {
            $parsedId = $this->parsePositiveId($transactionId);
            if ($parsedId === null) {
                $this->invalidInput('transaction_id must be a positive integer.');
            }

            $transaction = $this->transaction->getTransactionById(
                $parsedId,
                (int) $user['user_id']
            );
            if ($transaction === null) {
                $this->notFound();
            }
            $this->success($transaction);
        }

        $pagination = [
            'limit' => $_GET['limit'] ?? 50,
            'offset' => $_GET['offset'] ?? 0,
        ];
        if (
            $this->parsePositiveId($pagination['limit']) === null
            || $this->parseNonNegativeId($pagination['offset']) === null
        ) {
            $this->invalidInput('limit must be positive and offset must be a non-negative integer.');
        }

        $transactions = $this->transaction->getTransactionsForUser((int) $user['user_id'], $pagination);

        $this->success($transactions);
    }

    private function handleEntries(array $user): never
    {
        $transactionId = $this->parsePositiveId($_GET['transaction_id'] ?? null);
        if ($transactionId === null) {
            $this->invalidInput('A positive transaction_id query parameter is required.');
        }

        $entries = $this->transaction->getTransactionEntries(
            $transactionId,
            (int) $user['user_id']
        );
        if ($entries === null) {
            $this->notFound();
        }

        $this->success($entries);
    }

    private function authenticatedUser(): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
            throw new RuntimeException('Unable to start the authentication session.');
        }

        $user = $_SESSION['user'] ?? null;
        if (
            !is_array($user)
            || !isset($user['user_id'], $user['username'], $user['role_name'])
            || ($user['status'] ?? null) !== 'active'
            || $this->parsePositiveId($user['user_id']) === null
        ) {
            AuthController::logout();
            return null;
        }

        return $user;
    }

    private function readInput(): array
    {
        if (isset($_POST) && $_POST !== []) {
            return $_POST;
        }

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

    private function requiredId(array $input, string $field): int
    {
        $id = $this->parsePositiveId($input[$field] ?? null);
        if ($id === null) {
            $this->invalidInput($field . ' is required and must be a positive integer.');
        }

        return $id;
    }

    private function parsePositiveId(mixed $value): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $parsed === false ? null : $parsed;
    }

    private function parseNonNegativeId(mixed $value): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        return $parsed === false ? null : $parsed;
    }

    private function requireCsrfToken(): void
    {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!AuthController::isValidCsrfToken($token)) {
            $this->respond(403, [
                'success' => false,
                'error' => ['code' => 'csrf_failed', 'message' => 'A valid CSRF token is required.'],
            ]);
        }
    }

    private function invalidInput(string $message): never
    {
        $this->respond(422, [
            'success' => false,
            'error' => ['code' => 'invalid_input', 'message' => $message],
        ]);
    }

    private function notFound(): never
    {
        $this->respond(404, [
            'success' => false,
            'error' => ['code' => 'not_found', 'message' => 'Transaction not found.'],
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

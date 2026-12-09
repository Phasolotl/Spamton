<?php

declare(strict_types=1);

require_once __DIR__ . '/../models/account.php';
require_once __DIR__ . '/auth_controller.php';

class AccountController
{
    public function __construct(private AccountModel $accounts)
    {
    }

    public function handleRequest(): void
    {
        $user = $this->authenticatedUser();
        if ($user === null) {
            $this->respond(401, [
                'success' => false,
                'error' => ['code' => 'unauthorized', 'message' => 'Authentication is required.'],
            ]);
        }

        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        if ($method === 'GET') {
            header('X-CSRF-Token: ' . AuthController::csrfToken());
            $this->handleRead($user);
        } elseif ($method === 'POST') {
            $this->requireCsrfToken();
            $this->handleCreate($user);
        } elseif ($method === 'PATCH') {
            $this->requireCsrfToken();
            $this->handleStatusChange($user);
        } else {
            header('Allow: GET, POST, PATCH');
            $this->respond(405, [
                'success' => false,
                'error' => ['code' => 'method_not_allowed', 'message' => 'Use GET, POST, or PATCH.'],
            ]);
        }
    }

    private function handleRead(array $user): never
    {
        $accountId = $_GET['account_id'] ?? null;
        $accountNumber = $_GET['account_number'] ?? null;

        if ($accountId !== null) {
            $parsedId = $this->parsePositiveId($accountId);
            if ($parsedId === null) {
                $this->invalidInput('account_id must be a positive integer.');
            }

            $account = $this->accounts->getAccountInformation($parsedId, (int) $user['user_id']);
            if ($account === null) {
                $this->notFound();
            }
            $this->success($account);
        }

        if ($accountNumber !== null) {
            if (!is_string($accountNumber) || trim($accountNumber) === '') {
                $this->invalidInput('account_number must be a non-empty string.');
            }

            $account = $this->accounts->getAccountByNumber(
                trim($accountNumber),
                (int) $user['user_id']
            );
            if ($account === null) {
                $this->notFound();
            }
            $this->success($account);
        }

        $this->success($this->accounts->getAccountsForUser((int) $user['user_id']));
    }

    private function handleCreate(array $user): never
    {
        $input = $this->readInput();
        $accountType = $input['account_type'] ?? null;
        $currency = $input['currency'] ?? null;

        if (!is_string($accountType) || !is_string($currency)) {
            $this->invalidInput('account_type and currency are required strings.');
        }

        try {
            $accountId = $this->accounts->createAccount(
                (int) $user['user_id'],
                trim($accountType),
                strtoupper(trim($currency))
            );
        } catch (InvalidArgumentException $exception) {
            $this->invalidInput($exception->getMessage());
        } catch (DomainException $exception) {
            $this->respond(403, [
                'success' => false,
                'error' => ['code' => 'customer_required', 'message' => $exception->getMessage()],
            ]);
        } catch (PDOException $exception) {
            error_log('Account creation failed: ' . $exception->getMessage());
            $this->respond(500, [
                'success' => false,
                'error' => ['code' => 'account_creation_failed', 'message' => 'The account could not be created.'],
            ]);
        }

        $account = $this->accounts->getAccountInformation($accountId, (int) $user['user_id']);
        $this->respond(201, ['success' => true, 'data' => $account]);
    }

    private function handleStatusChange(array $user): never
    {
        $accountId = $this->parsePositiveId($_GET['account_id'] ?? null);
        if ($accountId === null) {
            $this->invalidInput('A positive account_id query parameter is required.');
        }

        $input = $this->readInput();
        $status = $input['status'] ?? null;
        if (!is_string($status)) {
            $this->invalidInput('status is required and must be a string.');
        }

        $isAdmin = ($user['role_name'] ?? null) === 'admin';
        if (!$isAdmin && $status !== 'deactivated') {
            $this->respond(403, [
                'success' => false,
                'error' => [
                    'code' => 'forbidden',
                    'message' => 'Account owners may only deactivate their own accounts.',
                ],
            ]);
        }

        try {
            $updated = $isAdmin
                ? $this->accounts->updateAccountStatus($accountId, $status)
                : $this->accounts->updateAccountStatusForUser(
                    $accountId,
                    (int) $user['user_id'],
                    $status
                );
        } catch (InvalidArgumentException $exception) {
            $this->invalidInput($exception->getMessage());
        } catch (PDOException $exception) {
            error_log('Account status update failed: ' . $exception->getMessage());
            $this->respond(500, [
                'success' => false,
                'error' => ['code' => 'status_update_failed', 'message' => 'The account status could not be updated.'],
            ]);
        }

        if (!$updated) {
            $this->notFound();
        }

        $this->success([
            'account_id' => $accountId,
            'status' => $status,
        ]);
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
        ) {
            AuthController::logout();
            return null;
        }

        return $user;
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

    private function readInput(): array
    {
        if (isset($_POST) && $_POST !== []) {
            return $_POST;
        }

        $rawInput = file_get_contents('php://input');
        if ($rawInput === false || trim($rawInput) === '') {
            return [];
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
            'error' => ['code' => 'not_found', 'message' => 'Account not found.'],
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

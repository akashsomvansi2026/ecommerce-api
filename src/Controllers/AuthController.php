<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AuthService;
use App\Helpers\Response;
use InvalidArgumentException;
use DomainException;
use PDOException;
use Throwable;
use App\Middleware\AuthMiddleware;
class AuthController
{
    public function __construct(
        private AuthService $authService
    ) {}

    public function register(): void
    {
        try {
            $data = json_decode(
                file_get_contents('php://input'),
                true
            );

            if (!is_array($data)) {
                throw new InvalidArgumentException(
                    'Invalid JSON request'
                );
            }

            foreach (['name', 'email', 'phone', 'password'] as $field) {
                if (isset($data[$field]) &&
                    !is_string($data[$field])) {
                    throw new InvalidArgumentException(
                        "Invalid field: $field"
                    );
                }
            }

            $user = $this->authService->register($data);

            Response::json([
                'success' => true,
                'message' => 'Registration successful',
                'data' => $user
            ], 201);

        } catch (InvalidArgumentException $e) {

            Response::json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);

        } catch (DomainException $e) {

            Response::json([
                'success' => false,
                'message' => $e->getMessage()
            ], 409);

        } catch (PDOException $e) {

            if (($e->errorInfo[1] ?? null) === 1062) {
                Response::json([
                    'success' => false,
                    'message' => 'Email already registered'
                ], 409);
                return;
            }

            error_log($e->getMessage());

            Response::json([
                'success' => false,
                'message' => 'Internal server error'
            ], 500);

        } catch (Throwable $e) {

            error_log($e->getMessage());

            Response::json([
                'success' => false,
                'message' => 'Internal server error'
            ], 500);
        }
    }

    public function login(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        if (!is_array($data) ||
            !is_string($data['email'] ?? null) ||
            !is_string($data['password'] ?? null)) {
            throw new InvalidArgumentException('Email and password are required');
        }

        $this->sendTokens('Login successful', $this->authService->login($data));
    }

    public function refresh(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        if (!is_array($data) || !is_string($data['refresh_token'] ?? null)) {
            throw new InvalidArgumentException('Refresh token is required');
        }

        $this->sendTokens('Token refreshed', $this->authService->refresh($data['refresh_token']));
    }

    public function profile(AuthMiddleware $middleware): void
    {
        Response::json([
            'success' => true,
            'data' => $middleware->authenticate(),
        ]);
    }

    public function logout(AuthMiddleware $middleware): void
    {
        $this->authService->logout($middleware->getToken());

        Response::json([
            'success' => true,
            'message' => 'Logout successful',
        ]);
    }

    private function sendTokens(string $message, array $tokens): void
    {
        header('Cache-Control: no-store');
        Response::json([
            'success' => true,
            'message' => $message,
            'data' => $tokens,
        ]);
    }
}

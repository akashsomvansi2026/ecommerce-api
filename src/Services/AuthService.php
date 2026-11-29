<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\UserRepository;
use InvalidArgumentException;
use DomainException;
use App\Repositories\TokenRepository;
use App\Repositories\SessionRepository;
use App\Repositories\RefreshTokenRepository;
use PDO;
use RuntimeException;
use Throwable;
use App\Exceptions\AuthenticationException;
class AuthService
{
    public function __construct(
        private PDO $db,
        private UserRepository $userRepository,
        private TokenRepository $tokenRepository,
        private SessionRepository $sessionRepository,
        private RefreshTokenRepository $refreshTokenRepository
    ) {}

    public function register(array $data): array
    {
        $name = trim($data['name'] ?? '');
        $email = strtolower(trim($data['email'] ?? ''));
        $phone = trim($data['phone'] ?? '');
        $password = $data['password'] ?? '';

        if ($name === '' || mb_strlen($name) > 100) {
            throw new InvalidArgumentException(
                'Invalid name'
            );
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 150) {
            throw new InvalidArgumentException(
                'Invalid email address'
            );
        }

        if ($phone !== '' &&
            !preg_match('/^[0-9]{10,15}$/', $phone)) {
            throw new InvalidArgumentException(
                'Invalid phone number'
            );
        }

        if (strlen($password) < 8 ||
            strlen($password) > 72 ||
            str_contains($password, "\0")) {
            throw new InvalidArgumentException(
                'Password must contain 8 to 72 bytes'
            );
        }

        if ($this->userRepository->findByEmail($email)) {
            throw new DomainException(
                'Email already registered'
            );
        }

        $hashedPassword = password_hash(
            $password,
            PASSWORD_BCRYPT
        );

        $userId = $this->userRepository->create([
            'name' => $name,
            'email' => $email,
            'phone' => $phone ?: null,
            'password' => $hashedPassword
        ]);

        return [
            'id' => $userId,
            'name' => $name,
            'email' => $email
        ];
    }

    public function login(array $data): array
    {
        $email = strtolower(trim($data['email']));
        $password = $data['password'];
        $deviceId = $data['device_id'] ?? bin2hex(random_bytes(16));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            throw new InvalidArgumentException('Invalid email address');
        }

        if ($password === '' || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new InvalidArgumentException('Invalid password');
        }

        if (!is_string($deviceId) || trim($deviceId) === '' || mb_strlen($deviceId) > 150) {
            throw new InvalidArgumentException('Invalid device ID');
        }

        $user = $this->userRepository->findByEmail($email);
        if (!$user || !password_verify($password, $user['password']) || !(bool) $user['is_active']) {
            throw new AuthenticationException('Invalid email or password');
        }

        return $this->inTransaction(function () use ($user, $deviceId): array {
            $userId = (int) $user['id'];
            $sessionId = $this->sessionRepository->create([
                'user_id' => $userId,
                'device_id' => $deviceId,
            ]);
            $session = $this->sessionRepository->findByIdForUpdate($sessionId);
            if ($session === null || !(bool) $session['user_is_active']) {
                throw new AuthenticationException('Invalid email or password');
            }

            $refreshToken = bin2hex(random_bytes(32));
            $this->refreshTokenRepository->create(
                $sessionId,
                hash('sha256', $refreshToken),
                $session['expires_at']
            );

            return $this->issueTokenPair($userId, $sessionId, $refreshToken) + [
                'user' => [
                    'id' => $userId,
                    'name' => $user['name'],
                    'email' => $user['email'],
                    'role' => $user['role'],
                ],
            ];
        });
    }

    public function refresh(string $refreshToken): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $refreshToken)) {
            throw new InvalidArgumentException('Invalid refresh token format');
        }

        $tokenHash = hash('sha256', $refreshToken);
        $reference = $this->refreshTokenRepository->findByHash($tokenHash);
        if ($reference === null) {
            throw new AuthenticationException('Invalid or expired refresh token');
        }

        $sessionId = (int) $reference['session_id'];
        $tokens = $this->inTransaction(function () use ($sessionId, $tokenHash): ?array {
            // Lock the session before touching its tokens, as logout does.
            $session = $this->sessionRepository->findByIdForUpdate($sessionId);
            if ($session === null || $session['revoked_at'] !== null ||
                !(bool) $session['is_unexpired'] || !(bool) $session['user_is_active']) {
                return null;
            }

            $token = $this->refreshTokenRepository->findByHashForUpdate($tokenHash);
            if ($token === null || $token['revoked_at'] !== null || !(bool) $token['is_unexpired']) {
                return null;
            }

            $userId = (int) $session['user_id'];
            if ($token['used_at'] !== null) {
                $this->revokeSession($sessionId, $userId);
                return null;
            }

            $replacement = bin2hex(random_bytes(32));
            $replacementId = $this->refreshTokenRepository->create(
                $sessionId,
                hash('sha256', $replacement),
                $session['expires_at']
            );
            if (!$this->refreshTokenRepository->markUsed((int) $token['id'], $replacementId)) {
                throw new AuthenticationException('Invalid or expired refresh token');
            }

            $tokens = $this->issueTokenPair($userId, $sessionId, $replacement);
            $this->sessionRepository->touch($sessionId);
            return $tokens;
        });

        // Reject replay only after the session revocation has been committed.
        if ($tokens === null) {
            throw new AuthenticationException('Invalid or expired refresh token');
        }

        return $tokens;
    }

    public function logout(string $token): void
    {
        $tokenHash = hash('sha256', $token);
        $user = $this->tokenRepository->findActiveUserByToken($tokenHash);
        if ($user === null) {
            throw new AuthenticationException('Invalid or expired access token');
        }

        if ($user['session_id'] === null) {
            $this->tokenRepository->revoke($tokenHash);
            return;
        }

        $this->inTransaction(function () use ($user): void {
            $this->revokeSession((int) $user['session_id'], (int) $user['id']);
        });
    }

    private function issueTokenPair(int $userId, int $sessionId, string $refreshToken): array
    {
        $accessToken = bin2hex(random_bytes(32));
        $expiresIn = $this->tokenRepository->createForSession(
            $userId,
            $sessionId,
            hash('sha256', $accessToken)
        );
        if ($expiresIn < 1) {
            throw new AuthenticationException('Session expired');
        }

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'token_type' => 'Bearer',
            'expires_in' => $expiresIn,
        ];
    }

    private function revokeSession(int $sessionId, int $userId): void
    {
        $this->sessionRepository->revoke($sessionId, $userId);
        $this->tokenRepository->revokeBySession($sessionId);
        $this->refreshTokenRepository->revokeBySession($sessionId);
    }

    private function inTransaction(callable $operation): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $operation();
            $this->db->commit();
            return $result;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }
}

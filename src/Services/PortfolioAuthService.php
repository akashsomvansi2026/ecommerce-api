<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PortfolioException;
use App\Helpers\PortfolioInput;
use App\Repositories\PortfolioRepository;
use PDOException;

final class PortfolioAuthService
{
    private const CLAIMS = 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/';
    private const ROLE = 'http://schemas.microsoft.com/ws/2008/06/identity/claims/role';

    public function __construct(private PortfolioRepository $repository) {}

    public function authenticate(bool $admin, ?string $authorization = null): array
    {
        $authorization ??= $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (strlen($authorization) > 8192
            || !preg_match('/^Bearer ([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)$/iD', $authorization, $parts)) {
            throw new PortfolioException(401, 'Invalid or expired token.');
        }
        [, $encodedHeader, $encodedClaims, $signature] = $parts;
        $header = self::decode($encodedHeader);
        $claims = self::decode($encodedClaims);
        $expected = self::encode(hash_hmac('sha256', "$encodedHeader.$encodedClaims", $this->key(), true));
        $id = $claims[self::CLAIMS . 'nameidentifier'] ?? $claims['nameid'] ?? $claims['sub'] ?? null;
        $now = time();
        if (($header['alg'] ?? null) !== 'HS256' || !hash_equals($expected, $signature)
            || ($claims['iss'] ?? null) !== $this->issuer()
            || !in_array($this->audience(), (array) ($claims['aud'] ?? []), true)
            || !is_int($claims['exp'] ?? null) || $claims['exp'] <= $now
            || (isset($claims['nbf']) && (!is_int($claims['nbf']) || $claims['nbf'] > $now))
            || (!is_int($id) && !is_string($id))
            || !filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]])) {
            throw new PortfolioException(401, 'Invalid or expired token.');
        }
        $user = $this->repository->one('SELECT * FROM portfolio_Users WHERE Id = ?', [(int) $id]);
        if (!$user) {
            throw new PortfolioException(401, 'Invalid or expired token.');
        }
        if ($admin && $user['Role'] !== 'Admin') {
            throw new PortfolioException(403, 'Admin access required.');
        }
        $user['AccessTokenExpiresAt'] = $claims['exp'];
        return $user;
    }

    public function register(array $body): array
    {
        $fields = PortfolioInput::validate($body, [
            'FullName' => ['required', 100, null],
            'Email' => ['email', 255, null],
        ]);
        $password = $this->password($body['password'] ?? null);
        if ($password !== ($body['confirmpassword'] ?? null)) {
            throw new PortfolioException(400, 'Passwords do not match.');
        }
        $this->key();
        try {
            return $this->repository->transaction(function () use ($fields, $password) {
                $user = $fields + ['Role' => 'User'];
                $user['Id'] = $this->repository->insert('Users', $user + [
                    'PasswordHash' => password_hash($password, PASSWORD_BCRYPT),
                    'CreatedAt' => gmdate('Y-m-d H:i:s'),
                ]);
                return $this->issue($user);
            });
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
                throw new PortfolioException(400, 'Email already registered.');
            }
            throw $error;
        }
    }

    public function login(array $body): array
    {
        $fields = PortfolioInput::validate($body, ['Email' => ['email', 255, null]]);
        $password = $this->password($body['password'] ?? null, true);
        $user = $this->repository->one('SELECT * FROM portfolio_Users WHERE Email = ?', [$fields['Email']]);
        if (!$user || !password_verify($password, $user['PasswordHash'])) {
            throw new PortfolioException(401, 'Invalid email or password.');
        }
        return $this->issue($user);
    }

    public function refresh(string $token): array
    {
        return $this->repository->transaction(function () use ($token) {
            $stored = $this->repository->one(
                'SELECT Id, UserId FROM portfolio_RefreshTokens
                 WHERE Token = ? AND IsRevoked = 0 AND ExpiresAt >= UTC_TIMESTAMP(6) FOR UPDATE',
                [hash('sha256', $token)]
            );
            if (!$stored) {
                throw new PortfolioException(401, 'Invalid or expired refresh token.');
            }
            $this->repository->update('RefreshTokens', $stored['Id'], ['IsRevoked' => true]);
            $user = $this->repository->one('SELECT * FROM portfolio_Users WHERE Id = ?', [$stored['UserId']]);
            return $this->issue($user);
        });
    }

    public function logout(string $token): void
    {
        $this->repository->run('UPDATE portfolio_RefreshTokens SET IsRevoked = 1 WHERE Token = ?', [hash('sha256', $token)]);
    }

    public function changePassword(array $user, array $body): void
    {
        $current = $this->password($body['currentpassword'] ?? null, true);
        $next = $this->password($body['newpassword'] ?? null);
        if (!password_verify($current, $user['PasswordHash'])) {
            throw new PortfolioException(400, 'Current password is incorrect.');
        }
        $this->repository->run(
            'UPDATE portfolio_Users SET PasswordHash = ? WHERE Id = ? AND PasswordHash = ?',
            [password_hash($next, PASSWORD_BCRYPT), $user['Id'], $user['PasswordHash']]
        );
    }

    public function userInfo(array $user): array
    {
        return ['id' => $user['Id'], 'fullName' => $user['FullName'], 'email' => $user['Email'], 'role' => $user['Role']];
    }

    private function issue(array $user): array
    {
        $now = time();
        $head = self::encode('{"alg":"HS256","typ":"JWT"}');
        $claims = self::encode(json_encode([
            self::CLAIMS . 'nameidentifier' => (string) $user['Id'],
            self::CLAIMS . 'name' => $user['FullName'],
            self::CLAIMS . 'emailaddress' => $user['Email'],
            self::ROLE => $user['Role'],
            'iss' => $this->issuer(),
            'aud' => $this->audience(),
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));
        $signature = self::encode(hash_hmac('sha256', "$head.$claims", $this->key(), true));
        $refresh = base64_encode(random_bytes(64));
        $this->repository->insert('RefreshTokens', [
            'UserId' => $user['Id'],
            'Token' => hash('sha256', $refresh),
            'ExpiresAt' => gmdate('Y-m-d H:i:s', $now + 604800),
            'IsRevoked' => false,
            'CreatedAt' => gmdate('Y-m-d H:i:s', $now),
        ]);

        return ['accessToken' => "$head.$claims.$signature", 'refreshToken' => $refresh, 'user' => $this->userInfo($user)];
    }

    private function password(mixed $password, bool $allowLegacyLength = false): string
    {
        if (!is_string($password) || mb_strlen($password) < 6 || mb_strlen($password) > 100
            || (!$allowLegacyLength && strlen($password) > 72) || str_contains($password, "\0")) {
            throw new PortfolioException(400, 'Invalid password length.');
        }
        return $password;
    }

    private function key(): string
    {
        $key = $_ENV['PORTFOLIO_JWT_KEY'] ?? '';
        if (strlen($key) < 32) {
            throw new \RuntimeException('Configure PORTFOLIO_JWT_KEY with at least 32 bytes.');
        }
        return $key;
    }

    private function issuer(): string
    {
        return $_ENV['PORTFOLIO_JWT_ISSUER'] ?? 'AkashPortfolio';
    }

    private function audience(): string
    {
        return $_ENV['PORTFOLIO_JWT_AUDIENCE'] ?? 'AkashPortfolio';
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function decode(string $value): array
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        return $decoded === false ? [] : (array) json_decode($decoded, true);
    }
}

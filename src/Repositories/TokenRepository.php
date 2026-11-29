<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use RuntimeException;

class TokenRepository
{
    public function __construct(private PDO $db) {}

    public function create(int $userId, string $tokenHash): void
    {
        $sql = "INSERT INTO access_tokens (user_id, token_hash, expires_at)
                VALUES (:user_id, :token_hash, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 7 DAY))";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['user_id' => $userId, 'token_hash' => $tokenHash]);
    }

    public function findUserByToken(string $tokenHash): ?array
    {
        $user = $this->findActiveUserByToken($tokenHash);
        if ($user !== null) {
            unset($user['session_id'], $user['device_id']);
        }

        return $user;
    }

    public function revoke(string $tokenHash): void
    {
        $stmt = $this->db->prepare('DELETE FROM access_tokens WHERE token_hash = :token_hash');
        $stmt->execute(['token_hash' => $tokenHash]);
    }

    public function createForSession(int $userId, int $sessionId, string $tokenHash): int
    {
        $sql = "INSERT INTO access_tokens (user_id, session_id, token_hash, expires_at)
                SELECT user_id, id, :token_hash,
                       LEAST(DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), expires_at)
                FROM auth_sessions
                WHERE id = :session_id
                  AND user_id = :user_id
                  AND revoked_at IS NULL
                  AND expires_at > UTC_TIMESTAMP()";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'user_id' => $userId,
            'session_id' => $sessionId,
            'token_hash' => $tokenHash
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Unable to create access token');
        }

        $stmt = $this->db->prepare(
            'SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), expires_at))
             FROM access_tokens WHERE token_hash = :token_hash'
        );
        $stmt->execute(['token_hash' => $tokenHash]);

        return (int) $stmt->fetchColumn();
    }

    public function findActiveUserByToken(string $tokenHash): ?array
    {
        $sql = "SELECT u.id, u.name, u.email, u.phone, u.role,
                       s.id AS session_id, s.device_id
                FROM access_tokens t
                INNER JOIN users u ON u.id = t.user_id
                LEFT JOIN auth_sessions s ON s.id = t.session_id AND s.user_id = t.user_id
                WHERE t.token_hash = :token_hash
                  AND t.revoked_at IS NULL
                  AND t.expires_at > UTC_TIMESTAMP()
                  AND u.is_active = 1
                  AND (
                      t.session_id IS NULL
                      OR (s.id IS NOT NULL AND s.revoked_at IS NULL AND s.expires_at > UTC_TIMESTAMP())
                  )
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['token_hash' => $tokenHash]);

        return $stmt->fetch() ?: null;
    }

    public function revokeBySession(int $sessionId): void
    {
        $sql = "UPDATE access_tokens
                SET revoked_at = UTC_TIMESTAMP()
                WHERE session_id = :session_id
                  AND revoked_at IS NULL";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['session_id' => $sessionId]);
    }
}

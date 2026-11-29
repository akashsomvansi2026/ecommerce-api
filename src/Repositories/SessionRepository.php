<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class SessionRepository
{
    public function __construct(
        private PDO $db
    ) {}

    public function create(array $data): int
    {
        $sql = "INSERT INTO auth_sessions (
                    user_id,
                    device_id,
                    device_name,
                    platform,
                    ip_address,
                    user_agent,
                    expires_at,
                    last_used_at,
                    created_at
                ) VALUES (
                    :user_id,
                    :device_id,
                    :device_name,
                    :platform,
                    :ip_address,
                    :user_agent,
                    DATE_ADD(
                        UTC_TIMESTAMP(),
                        INTERVAL 30 DAY
                    ),
                    UTC_TIMESTAMP(),
                    UTC_TIMESTAMP()
                )";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'user_id' => $data['user_id'],
            'device_id' => $data['device_id'],
            'device_name' => $data['device_name'] ?? null,
            'platform' => $data['platform'] ?? null,
            'ip_address' => $data['ip_address'] ?? null,
            'user_agent' => $data['user_agent'] ?? null
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function findByIdForUpdate(
        int $sessionId
    ): ?array {
        $sql = "SELECT s.*,
                       s.expires_at > UTC_TIMESTAMP() AS is_unexpired,
                       EXISTS (
                           SELECT 1 FROM users u
                           WHERE u.id = s.user_id AND u.is_active = 1
                       ) AS user_is_active
                FROM auth_sessions s
                WHERE s.id = :id
                FOR UPDATE";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'id' => $sessionId
        ]);

        return $stmt->fetch() ?: null;
    }

    public function touch(int $sessionId): void
    {
        $sql = "UPDATE auth_sessions
                SET last_used_at = UTC_TIMESTAMP()
                WHERE id = :id
                  AND revoked_at IS NULL";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'id' => $sessionId
        ]);
    }

    public function getActiveSessions(
        int $userId
    ): array {
        $sql = "SELECT
                    id,
                    device_id,
                    device_name,
                    platform,
                    ip_address,
                    created_at,
                    last_used_at,
                    expires_at
                FROM auth_sessions
                WHERE user_id = :user_id
                  AND revoked_at IS NULL
                  AND expires_at > UTC_TIMESTAMP()
                ORDER BY last_used_at DESC";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'user_id' => $userId
        ]);

        return $stmt->fetchAll();
    }

    public function revoke(
        int $sessionId,
        int $userId
    ): void {
        $sql = "UPDATE auth_sessions
                SET revoked_at = UTC_TIMESTAMP()
                WHERE id = :id
                  AND user_id = :user_id
                  AND revoked_at IS NULL";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'id' => $sessionId,
            'user_id' => $userId
        ]);
    }

    public function revokeAll(int $userId): void
    {
        $sql = "UPDATE auth_sessions
                SET revoked_at = UTC_TIMESTAMP()
                WHERE user_id = :user_id
                  AND revoked_at IS NULL";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'user_id' => $userId
        ]);
    }
}

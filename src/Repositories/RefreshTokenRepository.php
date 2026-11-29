<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class RefreshTokenRepository
{
    public function __construct(
        private PDO $db
    ) {}

    public function create(
        int $sessionId,
        string $tokenHash,
        string $expiresAt
    ): int {
        $sql = "INSERT INTO refresh_tokens (
                    session_id,
                    token_hash,
                    expires_at,
                    created_at
                ) VALUES (
                    :session_id,
                    :token_hash,
                    :expires_at,
                    UTC_TIMESTAMP()
                )";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'session_id' => $sessionId,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function findByHash(
        string $tokenHash
    ): ?array {
        $sql = "SELECT *
                FROM refresh_tokens
                WHERE token_hash = :token_hash
                LIMIT 1";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'token_hash' => $tokenHash
        ]);

        return $stmt->fetch() ?: null;
    }

    public function findByHashForUpdate(
        string $tokenHash
    ): ?array {
        $sql = "SELECT *,
                    expires_at > UTC_TIMESTAMP()
                    AS is_unexpired
                FROM refresh_tokens
                WHERE token_hash = :token_hash
                FOR UPDATE";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'token_hash' => $tokenHash
        ]);

        return $stmt->fetch() ?: null;
    }

    public function markUsed(
        int $tokenId,
        int $replacementId
    ): bool {
        $sql = "UPDATE refresh_tokens
                SET used_at = UTC_TIMESTAMP(),
                    replaced_by = :replacement_id
                WHERE id = :id
                  AND used_at IS NULL
                  AND revoked_at IS NULL
                  AND expires_at > UTC_TIMESTAMP()";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'id' => $tokenId,
            'replacement_id' => $replacementId
        ]);

        return $stmt->rowCount() === 1;
    }

    public function revokeBySession(
        int $sessionId
    ): void {
        $sql = "UPDATE refresh_tokens
                SET revoked_at = UTC_TIMESTAMP()
                WHERE session_id = :session_id
                  AND revoked_at IS NULL";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'session_id' => $sessionId
        ]);
    }
}
<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class UserRepository
{
    public function __construct(
        private PDO $db
    ) {}

 public function findByEmail(string $email): ?array
{
    $sql = "SELECT id, name, email, phone,
                   password, role, is_active
            FROM users
            WHERE email = :email
            LIMIT 1";

    $stmt = $this->db->prepare($sql);

    $stmt->execute([
        'email' => $email
    ]);

    $user = $stmt->fetch();

    return $user ?: null;
}
    public function create(array $data): int
    {
        $sql = "INSERT INTO users
                (name, email, phone, password)
                VALUES
                (:name, :email, :phone, :password)";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => $data['password']
        ]);

        return (int) $this->db->lastInsertId();
    }
}
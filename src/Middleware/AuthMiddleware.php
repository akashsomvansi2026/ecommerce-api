<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Repositories\TokenRepository;
use App\Exceptions\AuthenticationException;

class AuthMiddleware
{
    public function __construct(
        private TokenRepository $tokenRepository
    ) {}

    public function getToken(): string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

        if (!preg_match(
            '/^Bearer ([a-f0-9]{64})$/iD',
            $header,
            $matches
        )) {
            throw new AuthenticationException(
                'Missing or invalid access token'
            );
        }

        return $matches[1];
    }

    public function authenticate(): array
    {
        $token = $this->getToken();

        $tokenHash = hash('sha256', $token);

        $user = $this->tokenRepository
            ->findUserByToken($tokenHash);

        if (!$user) {
            throw new AuthenticationException(
                'Invalid or expired access token'
            );
        }

        return $user;
    }
}
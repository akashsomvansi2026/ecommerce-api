<?php

declare(strict_types=1);

namespace App\Helpers;

final class PortfolioResponse
{
    public static function send(mixed $data, string $message = 'Success', int $status = 200): void
    {
        Response::json([
            'success' => $status < 400,
            'message' => $message,
            'data' => $data,
            'errors' => [],
            'statusCode' => $status,
            'timestamp' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z'),
        ], $status);
    }
}

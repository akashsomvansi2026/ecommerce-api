<?php

declare(strict_types=1);

use App\Helpers\PortfolioResponse;
use App\Helpers\Response;

require dirname(__DIR__) . '/vendor/autoload.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

try {
    if (!is_string($uri)) {
        PortfolioResponse::send(null, 'Invalid request path.', 400);
        return;
    }
    if ($method === 'GET' || $method === 'HEAD') {
        if (in_array($uri, ['/swagger', '/swagger/', '/swagger/index.html', '/openapi.json'], true)) {
            $json = $uri === '/openapi.json';
            header('Content-Type: ' . ($json ? 'application/json' : 'text/html') . '; charset=utf-8');
            if ($method === 'GET') {
                readfile(__DIR__ . ($json ? '/openapi.json' : '/swagger/index.html'));
            }
            return;
        }
        if ($uri === '/') {
            Response::json(['status' => 'healthy', 'timestamp' => gmdate('Y-m-d\TH:i:s\Z')]);
            return;
        }
    }

    require dirname(__DIR__) . '/config/bootstrap.php';
    if (require dirname(__DIR__) . '/routes/portfolio.php') {
        return;
    }
    PortfolioResponse::send(null, 'Route not found.', 404);
} catch (Throwable $error) {
    error_log('Portfolio bootstrap failure: ' . $error::class . ' at ' . basename($error->getFile()) . ':' . $error->getLine());
    PortfolioResponse::send(null, 'An unexpected error occurred.', 500);
}

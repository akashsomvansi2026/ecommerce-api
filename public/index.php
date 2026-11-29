<?php

declare(strict_types=1);

use Config\Database;
use App\Controllers\AuthController;
use App\Services\AuthService;
use App\Repositories\UserRepository;
use App\Repositories\TokenRepository;
use App\Repositories\SessionRepository;
use App\Repositories\RefreshTokenRepository;
use App\Middleware\AuthMiddleware;
use App\Exceptions\AuthenticationException;
use App\Helpers\Response;

try {
    $method = $_SERVER['REQUEST_METHOD'];

    $uri = parse_url(
        $_SERVER['REQUEST_URI'],
        PHP_URL_PATH
    );

    if ($method === 'GET' || $method === 'HEAD') {
        if (in_array($uri, ['/swagger', '/swagger/', '/swagger/index.html'], true)) {
            header('Content-Type: text/html; charset=utf-8');
            if ($method === 'GET') {
                readfile(__DIR__ . '/swagger/index.html');
            }
            return;
        }

        if ($uri === '/openapi.json') {
            header('Content-Type: application/json; charset=utf-8');
            if ($method === 'GET') {
                readfile(__DIR__ . '/openapi.json');
            }
            return;
        }

        if ($uri === '/health.php') {
            require __DIR__ . '/health.php';
            return;
        }
    }

    require_once dirname(__DIR__) . '/config/bootstrap.php';

    if ($method === 'GET' && $uri === '/') {
        Response::json([
            'success' => true,
            'message' => 'E-Commerce API is running'
        ]);

        return;
    }

    $routes = [
        '/api/register' => 'POST',
        '/api/login' => 'POST',
        '/api/refresh' => 'POST',
        '/api/profile' => 'GET',
        '/api/logout' => 'POST'
    ];

    if (!isset($routes[$uri])) {
        Response::json([
            'success' => false,
            'message' => 'Route not found'
        ], 404);

        return;
    }

    if ($routes[$uri] !== $method) {
        header('Allow: ' . $routes[$uri]);

        Response::json([
            'success' => false,
            'message' => 'Method not allowed'
        ], 405);

        return;
    }

    $db = Database::connect();

    $userRepository = new UserRepository($db);

    $tokenRepository = new TokenRepository($db);

    $authService = new AuthService(
        $db,
        $userRepository,
        $tokenRepository,
        new SessionRepository($db),
        new RefreshTokenRepository($db)
    );

    $authController = new AuthController(
        $authService
    );

    $middleware = new AuthMiddleware(
        $tokenRepository
    );

    switch ($uri) {
        case '/api/register':
            $authController->register();
            break;

        case '/api/login':
            $authController->login();
            break;
        case '/api/refresh':
            $authController->refresh();
            break;

        case '/api/profile':
            $authController->profile($middleware);
            break;

        case '/api/logout':
            $authController->logout($middleware);
            break;
    }

} catch (AuthenticationException $e) {

    header('WWW-Authenticate: Bearer');

    Response::json([
        'success' => false,
        'message' => $e->getMessage()
    ], 401);

} catch (InvalidArgumentException $e) {

    Response::json([
        'success' => false,
        'message' => $e->getMessage()
    ], 400);

} catch (Throwable $e) {

    error_log($e->getMessage());

    Response::json([
        'success' => false,
        'message' => 'Internal server error'
    ], 500);
}

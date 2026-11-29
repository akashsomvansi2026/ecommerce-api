<?php

declare(strict_types=1);

use Config\Database;

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

try {

    require_once dirname(__DIR__) . '/config/bootstrap.php';

    $db = Database::connect();

    $db->query('SELECT 1');

    http_response_code(200);

    echo json_encode([
        'success' => true,
        'message' => 'Database connected successfully',
        'database' => 'connected'
    ]);

} catch (Throwable $e) {

    error_log($e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed'
    ]);
}

<?php

declare(strict_types=1);

define('ROOT', dirname(__DIR__));

ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo '{"error":"method"}';
    exit;
}

try {

    require ROOT . '/config/config.php';
    require ROOT . '/config/db.php';
    require ROOT . '/config/redis.php';
    require ROOT . '/functions/function_index.php';

    handleSearch();

} catch (Throwable $e) {

    error_log('Search error: ' . $e->getMessage());

    http_response_code(500);

    echo '{"error":"server"}';
}
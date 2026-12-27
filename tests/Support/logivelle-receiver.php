<?php

// Minimal stand-in for Logivelle's POST /api/v1/events, used by tests/Feature/LogivelleTest.php.
// Appends each request (Authorization header + decoded JSON body) to the file in LOGIVELLE_RECEIVER_LOG.
$log = getenv('LOGIVELLE_RECEIVER_LOG');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/api/v1/events') {
    file_put_contents($log, json_encode([
        'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
        'body' => json_decode((string) file_get_contents('php://input'), true),
    ])."\n", FILE_APPEND | LOCK_EX);

    http_response_code(201);
    header('Content-Type: application/json');
    echo '{"accepted":1}';

    return;
}

http_response_code(404);

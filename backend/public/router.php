<?php

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$requestPath = is_string($requestPath) ? $requestPath : '/';

if (str_starts_with($requestPath, '/uploads/')) {
    $relativePath = ltrim(rawurldecode($requestPath), '/');
    $candidate = realpath(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
    $uploadRoot = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'uploads');

    if (
        $candidate !== false
        && $uploadRoot !== false
        && str_starts_with($candidate, $uploadRoot . DIRECTORY_SEPARATOR)
        && is_file($candidate)
    ) {
        return false;
    }
}

require __DIR__ . DIRECTORY_SEPARATOR . 'index.php';

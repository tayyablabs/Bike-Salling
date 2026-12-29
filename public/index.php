<?php

declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    $requestPath = rawurldecode((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'));
    $publicRoot = realpath(__DIR__);
    $requestedFile = realpath(__DIR__ . '/' . ltrim($requestPath, '/'));

    if (
        $requestPath !== '/'
        && $publicRoot !== false
        && $requestedFile !== false
        && str_starts_with($requestedFile, $publicRoot . DIRECTORY_SEPARATOR)
        && is_file($requestedFile)
        && !str_starts_with(basename($requestedFile), '.')
        && strtolower((string) pathinfo($requestedFile, PATHINFO_EXTENSION)) !== 'php'
    ) {
        return false;
    }
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

(new BikeBazaar\Controller\FrontController())->run();

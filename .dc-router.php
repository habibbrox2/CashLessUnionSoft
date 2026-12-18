<?php
declare(strict_types=1);
$publicRoot = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'public');
$uriPath = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$target = realpath($publicRoot . DIRECTORY_SEPARATOR . ltrim($uriPath, '/\\'));
if ($target !== false && str_starts_with($target, $publicRoot . DIRECTORY_SEPARATOR) && is_file($target)) {
    return false;
}
require $publicRoot . DIRECTORY_SEPARATOR . 'index.php';

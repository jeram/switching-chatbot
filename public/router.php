<?php

require_once __DIR__ . '/../includes/polyfills.php';

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = $path ?: '/';

if (str_starts_with($path, '/api.php')) {
    require __DIR__ . '/api.php';
    return true;
}

if ($path === '/' || $path === '/index.html') {
    return false;
}

$file = __DIR__ . $path;

if (is_file($file)) {
    return false;
}

http_response_code(404);
echo 'Not found';
return true;

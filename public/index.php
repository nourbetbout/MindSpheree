<?php

use App\Kernel;

if (PHP_SAPI === 'cli-server') {
    $requestedPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $publicPath = __DIR__.($requestedPath ?: '');

    if ($requestedPath && is_file($publicPath)) {
        return false;
    }
}

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return static function (array $context) {
    $sessionPath = dirname(__DIR__).'/var/sessions/'.($context['APP_ENV'] ?? 'dev');
    if (!is_dir($sessionPath)) {
        mkdir($sessionPath, 0777, true);
    }

    ini_set('session.save_path', $sessionPath);

    return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
};

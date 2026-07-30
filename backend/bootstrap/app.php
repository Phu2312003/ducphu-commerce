<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/src/Support/helpers.php';

load_env(BASE_PATH . '/.env');

require BASE_PATH . '/src/Core/Autoloader.php';

\App\Core\Autoloader::register(BASE_PATH . '/src');
\App\Core\Config::set([
    'app' => require BASE_PATH . '/config/app.php',
    'database' => require BASE_PATH . '/config/database.php',
]);

\App\Support\ProductionConfigGuard::assertSafe(
    (array) \App\Core\Config::get('app', [])
);

$router = new \App\Core\Router();

(require BASE_PATH . '/routes/api.php')($router);

return $router;

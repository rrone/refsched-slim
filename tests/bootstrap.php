<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

// The test database credentials are not available; the functional tests run read-only against the
// development database configured in the git-ignored local env file (not loaded by Symfony in "test").
$local = dirname(__DIR__).'/.env.local';
if (is_file($local)) {
    (new Dotenv())->usePutenv(false)->overload($local);
    $_SERVER['DATABASE_URL'] = $_ENV['DATABASE_URL'];
    $_SERVER['APP_BANNER'] = $_ENV['APP_BANNER'] ?? '';
}
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

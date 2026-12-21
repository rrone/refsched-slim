<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

// Functional tests run against the isolated "ayso1ref_services_phpunit" database rather than
// the development database in .env.local. Derive the URL from .env.local (when TEST_DATABASE_URL
// is not explicitly set) so no credentials need to be committed.
$local = dirname(__DIR__).'/.env.local';
if (is_file($local)) {
    (new Dotenv())->usePutenv(false)->overload($local);
    $_SERVER['APP_BANNER'] = $_ENV['APP_BANNER'] ?? '';
}

$testDbUrl = $_SERVER['TEST_DATABASE_URL'] ?? $_ENV['TEST_DATABASE_URL'] ?? null;
if (null !== $testDbUrl && '' !== $testDbUrl) {
    $_SERVER['DATABASE_URL'] = $_ENV['DATABASE_URL'] = $testDbUrl;
} elseif (!empty($_ENV['DATABASE_URL'])) {
    $targetDb = $_SERVER['TEST_DATABASE_NAME'] ?? $_ENV['TEST_DATABASE_NAME'] ?? 'ayso1ref_services_phpunit';
    $parts = parse_url($_ENV['DATABASE_URL']);
    if (is_array($parts)) {
        $auth = isset($parts['user']) ? $parts['user'].(isset($parts['pass']) ? ':'.$parts['pass'] : '').'@' : '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';
        $derived = sprintf('%s://%s%s%s/%s%s', $parts['scheme'] ?? 'mysql', $auth, $parts['host'] ?? '127.0.0.1', $port, $targetDb, $query);
        $_SERVER['DATABASE_URL'] = $_ENV['DATABASE_URL'] = $derived;
    }
}

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

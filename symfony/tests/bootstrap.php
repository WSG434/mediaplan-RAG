<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

$console = dirname(__DIR__).'/bin/console';
$commands = [
    "php $console cache:clear --env=test",
    "php $console doctrine:schema:drop --force --full-database --env=test",
    "php $console doctrine:schema:create --env=test",
];

foreach ($commands as $command) {
    passthru($command, $code);
    if (0 !== $code) {
        exit($code);
    }
}

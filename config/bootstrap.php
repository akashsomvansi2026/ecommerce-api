<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/vendor/autoload.php';
require_once $projectRoot . '/database/Database.php';

$dotenv = Dotenv::createImmutable($projectRoot);

$dotenv->load();

$dotenv->required([
    'DB_HOST',
    'DB_PORT',
    'DB_DATABASE',
    'DB_USERNAME',
    'DB_PASSWORD'
])->notEmpty();

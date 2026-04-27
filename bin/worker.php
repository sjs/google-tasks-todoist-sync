<?php

use App\Config;
use App\Logger;

$root = dirname(__DIR__);
$service = require $root . '/src/bootstrap.php';
$config = Config::load($root);
$logger = new Logger();

$logger->info('Starting Google Tasks to Todoist sync worker. Live mode: ' . ($config['live_mode'] ? 'yes' : 'no'));

while (true) {
    $service->runOnce();
    sleep($config['poll_seconds']);
}

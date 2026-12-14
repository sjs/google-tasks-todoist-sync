<?php

use App\Config;
use App\GoogleTasksClientFactory;
use App\Logger;
use App\StateStore;
use App\SyncService;
use App\TickTickClient;
use App\TodoistClient;

require __DIR__ . '/../vendor/autoload.php';

$root = dirname(__DIR__);
$config = Config::load($root);
$logger = new Logger();
$state = new StateStore($config['state_path']);
$googleFactory = new GoogleTasksClientFactory($config['google_client_secret']);
$destinations = [];

if ($config['todoist_api_token']) {
    $destinations[] = new TodoistClient($config['todoist_api_token']);
}

if ($config['ticktick_api_token']) {
    $destinations[] = new TickTickClient($config['ticktick_api_token']);
}

return new SyncService($config, $logger, $state, $googleFactory, $destinations);

<?php

use App\Config;
use App\GoogleTasksClientFactory;
use App\Logger;
use App\StateStore;
use App\SyncService;
use App\TodoistClient;

require __DIR__ . '/../vendor/autoload.php';

$root = dirname(__DIR__);
$config = Config::load($root);
$logger = new Logger();
$state = new StateStore($config['state_path']);
$googleFactory = new GoogleTasksClientFactory($config['google_client_secret']);
$todoist = new TodoistClient($config['todoist_api_token']);

return new SyncService($config, $logger, $state, $googleFactory, $todoist);

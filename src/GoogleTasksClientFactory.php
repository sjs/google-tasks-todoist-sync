<?php

namespace App;

use Google\Client;
use Google\Service\Tasks;
use RuntimeException;

class GoogleTasksClientFactory
{
    public function __construct(private string $clientSecretPath)
    {
    }

    public function make(string $tokenPath): Tasks
    {
        $client = new Client();
        $client->setApplicationName('Google Tasks to Todoist Sync');
        $client->setAuthConfig($this->clientSecretPath);
        $client->setAccessType('offline');
        $client->setPrompt('select_account consent');
        $client->setScopes([Tasks::TASKS]);

        if (!is_file($tokenPath)) {
            throw new RuntimeException('Missing Google token file: ' . $tokenPath);
        }

        $accessToken = json_decode((string)file_get_contents($tokenPath), true);
        $client->setAccessToken($accessToken);

        if ($client->isAccessTokenExpired()) {
            $refreshToken = $client->getRefreshToken();

            if (!$refreshToken) {
                throw new RuntimeException('Google token has expired and no refresh token is available for: ' . $tokenPath);
            }

            $client->fetchAccessTokenWithRefreshToken($refreshToken);
            $newToken = $client->getAccessToken();
            $newToken['refresh_token'] = $refreshToken;
            file_put_contents($tokenPath, json_encode($newToken, JSON_PRETTY_PRINT));
        }

        return new Tasks($client);
    }
}

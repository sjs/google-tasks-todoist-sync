<?php

namespace App;

use RuntimeException;

class TodoistClient implements DestinationClientInterface
{
    private const BASE_URL = 'https://api.todoist.com/api/v1';

    public function __construct(private string $token)
    {
    }

    public function getName(): string
    {
        return 'todoist';
    }

    public function createTask(array $payload): array
    {
        return $this->request('POST', '/tasks', $payload);
    }

    private function request(string $method, string $path, array $payload = []): array
    {
        $ch = curl_init(self::BASE_URL . $path);

        $headers = [
            'Authorization: Bearer ' . $this->token,
            'Content-Type: application/json',
        ];

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
        ]);

        if (!empty($payload)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_SLASHES));
        }

        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new RuntimeException('Todoist request failed: ' . $error);
        }

        $decoded = json_decode((string)$body, true);

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Todoist request failed with HTTP ' . $status . ': ' . $body);
        }

        return is_array($decoded) ? $decoded : [];
    }
}

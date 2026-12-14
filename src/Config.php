<?php

namespace App;

use Dotenv\Dotenv;
use RuntimeException;

class Config
{
    public static function load(string $root): array
    {
        if (is_file($root . '/.env')) {
            Dotenv::createImmutable($root)->safeLoad();
        }

        $accountsJson = $_ENV['GOOGLE_ACCOUNTS_JSON'] ?? '';
        $accounts = json_decode($accountsJson, true);

        if (!is_array($accounts) || empty($accounts)) {
            throw new RuntimeException('GOOGLE_ACCOUNTS_JSON must be a non-empty JSON array.');
        }

        foreach ($accounts as $account) {
            if (empty($account['name']) || empty($account['token'])) {
                throw new RuntimeException('Each Google account needs name and token values.');
            }
        }

        $todoistToken = self::optional('TODOIST_API_TOKEN');
        $ticktickToken = self::optional('TICKTICK_API_TOKEN');

        if (!$todoistToken && !$ticktickToken) {
            throw new RuntimeException('At least one destination must be enabled. Set TODOIST_API_TOKEN and/or TICKTICK_API_TOKEN.');
        }

        return [
            'root' => $root,
            'live_mode' => self::bool('LIVE_MODE', false),
            'baseline_on_first_run' => self::bool('BASELINE_ON_FIRST_RUN', false),
            'todoist_api_token' => $todoistToken,
            'todoist_project_id' => self::optional('TODOIST_PROJECT_ID'),
            'todoist_section_id' => self::optional('TODOIST_SECTION_ID'),
            'ticktick_api_token' => $ticktickToken,
            'ticktick_project_id' => self::optional('TICKTICK_PROJECT_ID'),
            'poll_seconds' => max(10, (int)($_ENV['POLL_SECONDS'] ?? 60)),
            'page_size' => min(100, max(1, (int)($_ENV['PAGE_SIZE'] ?? 100))),
            'timezone' => $_ENV['TIMEZONE'] ?? 'America/Chicago',
            'google_client_secret' => self::required('GOOGLE_CLIENT_SECRET'),
            'google_accounts' => $accounts,
            'state_path' => $root . '/data/state.sqlite',
        ];
    }

    private static function required(string $key): string
    {
        $value = trim((string)($_ENV[$key] ?? ''));

        if ($value === '' || $value === 'replace_me') {
            throw new RuntimeException($key . ' is required.');
        }

        return $value;
    }

    private static function optional(string $key): ?string
    {
        $value = trim((string)($_ENV[$key] ?? ''));

        if ($value === '' || $value === 'replace_me') {
            return null;
        }

        return $value;
    }

    private static function bool(string $key, bool $default): bool
    {
        $value = $_ENV[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        return in_array(strtolower((string)$value), ['1', 'true', 'yes', 'on'], true);
    }
}

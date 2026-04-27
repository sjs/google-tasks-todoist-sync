<?php

use Google\Client;
use Google\Service\Tasks;

require __DIR__ . '/../vendor/autoload.php';

$root = dirname(__DIR__);

if (is_file($root . '/.env')) {
    Dotenv\Dotenv::createImmutable($root)->safeLoad();
}

$accountName = $argv[1] ?? null;
$tokenPath = $argv[2] ?? null;
$clientSecret = $_ENV['GOOGLE_CLIENT_SECRET'] ?? '/app/config/google-client-secret.json';
$redirectUri = $_ENV['GOOGLE_AUTH_REDIRECT_URI'] ?? 'http://localhost:8085/oauth2callback';

if (!$accountName || !$tokenPath) {
    fwrite(STDERR, "Usage: php bin/google-auth.php \"Account Name\" /app/data/token-file.json\n");
    exit(1);
}

if (!is_file($clientSecret)) {
    fwrite(STDERR, "Missing Google OAuth client secret file: {$clientSecret}\n");
    exit(1);
}

$client = new Client();
$client->setApplicationName('Google Tasks to Todoist Sync');
$client->setAuthConfig($clientSecret);
$client->setAccessType('offline');
$client->setPrompt('select_account consent');
$client->setScopes([Tasks::TASKS]);
$client->setRedirectUri($redirectUri);

$authUrl = $client->createAuthUrl();
$server = stream_socket_server('tcp://0.0.0.0:8085', $errno, $errstr);

if (!$server) {
    fwrite(STDERR, "Could not start callback server on port 8085: {$errstr}\n");
    exit(1);
}

echo "Authorize {$accountName}:\n\n";
echo $authUrl . "\n\n";
echo "After approval, this command will capture the localhost callback automatically.\n";

$conn = @stream_socket_accept($server, 300);

if (!$conn) {
    fwrite(STDERR, "Timed out waiting for OAuth callback.\n");
    exit(1);
}

$requestLine = fgets($conn);
preg_match('#GET\s+([^\s]+)#', (string)$requestLine, $matches);
$target = $matches[1] ?? '';
$query = parse_url($target, PHP_URL_QUERY) ?: '';
parse_str($query, $params);

while (($line = fgets($conn)) !== false) {
    if (trim($line) === '') {
        break;
    }
}

if (!empty($params['error'])) {
    $body = 'Authorization failed: ' . htmlspecialchars((string)$params['error'], ENT_QUOTES);
    fwrite($conn, "HTTP/1.1 400 Bad Request\r\nContent-Type: text/html\r\nContent-Length: " . strlen($body) . "\r\n\r\n" . $body);
    fclose($conn);
    fwrite(STDERR, "Authorization failed: {$params['error']}\n");
    exit(1);
}

$code = $params['code'] ?? null;

if (!$code) {
    $body = 'Missing authorization code.';
    fwrite($conn, "HTTP/1.1 400 Bad Request\r\nContent-Type: text/plain\r\nContent-Length: " . strlen($body) . "\r\n\r\n" . $body);
    fclose($conn);
    fwrite(STDERR, "Missing authorization code in callback.\n");
    exit(1);
}

$body = '<html><body><h1>Authorization complete</h1><p>You can close this tab and return to Terminal.</p></body></html>';
fwrite($conn, "HTTP/1.1 200 OK\r\nContent-Type: text/html\r\nContent-Length: " . strlen($body) . "\r\n\r\n" . $body);
fclose($conn);
fclose($server);

$token = $client->fetchAccessTokenWithAuthCode((string)$code);

if (isset($token['error'])) {
    fwrite(STDERR, "Token exchange failed: " . json_encode($token, JSON_PRETTY_PRINT) . "\n");
    exit(1);
}

$dir = dirname($tokenPath);

if (!is_dir($dir)) {
    mkdir($dir, 0775, true);
}

file_put_contents($tokenPath, json_encode($token, JSON_PRETTY_PRINT));
chmod($tokenPath, 0600);

echo "Saved token to {$tokenPath}\n";

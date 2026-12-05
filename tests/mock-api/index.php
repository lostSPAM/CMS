<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$body = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($body)) {
    $body = [];
}

$log = [
    'time' => gmdate('c'),
    'method' => (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    'path' => $path,
    'authorization' => (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ''),
    'body' => $body,
];
file_put_contents(__DIR__ . '/requests.jsonl', json_encode($log, JSON_UNESCAPED_SLASHES) . PHP_EOL, FILE_APPEND | LOCK_EX);

$json = static function (array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
};

if ($path === '/api/v1/auth/activate') {
    if (($body['activation_key'] ?? '') !== 'LOSTSPAM-LOCAL-TEST') {
        $json(['message' => 'Invalid local test activation key.'], 401);
    }
    $json(['tokens' => ['accessToken' => 'local-access-token', 'refreshToken' => 'local-refresh-token']]);
}

if ($path === '/api/v1/auth/refresh') {
    if (($body['refresh_token'] ?? '') !== 'local-refresh-token') {
        $json(['message' => 'Invalid refresh token.'], 401);
    }
    $json(['tokens' => ['accessToken' => 'local-access-token', 'refreshToken' => 'local-refresh-token']]);
}

if ($path === '/api/v1/license/status') {
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer local-access-token') {
        $json(['message' => 'Unauthorized.'], 401);
    }
    $json(['status' => 'active', 'plan' => 'local-test']);
}

if ($path === '/api/v1/form/check') {
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer local-access-token') {
        $json(['message' => 'Unauthorized.'], 401);
    }
    $haystack = strtoupper(json_encode($body, JSON_UNESCAPED_SLASHES));
    if (strpos($haystack, 'LS_API_ERROR') !== false) {
        $json(['message' => 'Simulated API outage.'], 503);
    }
    if (strpos($haystack, 'LS_BLOCK') !== false) {
        $json(['status' => 'block', 'score' => 100, 'reason' => 'local_test_block']);
    }
    if (strpos($haystack, 'LS_REVIEW') !== false) {
        $json(['status' => 'review', 'score' => 60, 'reason' => 'local_test_review']);
    }
    $json(['status' => 'allow', 'score' => 0, 'reason' => 'local_test_allow']);
}

$json(['message' => 'Not found.'], 404);

<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

function bc_reply(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    exit;
}

function bc_request(): array
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $allowed = [
        'https://brandcodex100.com',
        'https://www.brandcodex100.com',
        'https://www.luxemix.com',
        'https://luxemix.com',
    ];
    header('Vary: Origin');
    if (!in_array($origin, $allowed, true)) {
        bc_reply(['error' => 'This request could not be accepted.'], 403);
    }
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        header('Cache-Control: no-store');
        exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST, OPTIONS');
        bc_reply(['error' => 'Use an email or preferences form.'], 405);
    }
    $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($type !== 'application/json') {
        bc_reply(['error' => 'This request could not be read.'], 415);
    }
    $input = file_get_contents('php://input', false, null, 0, 16385);
    if ($input === false || strlen($input) > 16384) {
        bc_reply(['error' => 'This request is too large.'], 413);
    }
    try {
        $body = json_decode($input, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        bc_reply(['error' => 'This request could not be read.'], 400);
    }
    if (!is_array($body) || array_is_list($body)) {
        bc_reply(['error' => 'This request could not be read.'], 400);
    }
    return $body;
}

function bc_rate_limit(string $scope, string $identity, int $maximum, int $seconds): void
{
    if ($maximum < 1 || $seconds < 1) {
        throw new InvalidArgumentException('Invalid request limit.');
    }
    $now = time();
    $window = intdiv($now, $seconds);
    $expires = ($window + 1) * $seconds;
    $key = hash_hmac('sha256', $scope . "\0" . $identity . "\0" . $window,
        bc_config()['signing_key']);
    $db = bc_database();
    $table = bc_table('limits');
    $sql = $db->prepare(
        "INSERT INTO $table (bucket_key, hits, expires_at) VALUES (%s, 1, %s)
         ON DUPLICATE KEY UPDATE hits = LEAST(hits + 1, %d)",
        $key, gmdate('Y-m-d H:i:s', $expires), $maximum + 1
    );
    if ($db->query($sql) === false) {
        throw new RuntimeException('Request limits are unavailable.');
    }
    $hits = $db->get_var($db->prepare(
        "SELECT hits FROM $table WHERE bucket_key = %s", $key
    ));
    if ($hits === null) throw new RuntimeException('Request limits are unavailable.');
    if ((int) $hits > $maximum) {
        header('Retry-After: ' . max(1, $expires - $now));
        bc_reply(['error' => 'Please wait before trying again.'], 429);
    }
}

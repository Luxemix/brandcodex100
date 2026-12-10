<?php
declare(strict_types=1);
ini_set('display_errors', '0');
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/signup.php';
try {
    $body = bc_request(); $action = $body['action'] ?? '';
    bc_rate_limit('requests', $_SERVER['REMOTE_ADDR'] ?? 'unknown', 120, 60);
    if ($action === 'catalog') bc_reply(bc_content());
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    $device = str_starts_with($header, 'Bearer ') ? substr($header, 7) : '';
    if ($action === 'subscribe') {
        bc_rate_limit('signup-ip', $_SERVER['REMOTE_ADDR'] ?? 'unknown', 10, 3600);
        bc_reply(bc_signup($body, $device));
    }
    if ($action === 'exchange') {
        bc_rate_limit('exchange', $_SERVER['REMOTE_ADDR'] ?? 'unknown', 20, 3600);
        if (!bc_exchange(is_string($body['token'] ?? null) ? $body['token'] : '', $device)) bc_reply(['error' => 'This link has expired or was already used. Open a newer email link.'], 401);
    }
    $auth = bc_auth($device);
    if (!$auth) bc_reply(['error' => 'Open the preferences link in your Brand Codex email.'], 401);
    if (in_array($action, ['status', 'exchange'], true)) {
        bc_reply(['status' => $auth['status'], 'preferences' => bc_preferences(json_decode($auth['preferences'], true, 64, JSON_THROW_ON_ERROR), bc_content())]);
    }
    if (in_array($action, ['sync', 'stop'], true)) bc_reply(bc_update_preferences($auth, $body));
    bc_reply(['error' => 'Unknown request.'], 400);
} catch (InvalidArgumentException $error) { bc_reply(['error' => $error->getMessage()], 400); }
catch (Throwable $error) { bc_reply(['error' => 'We could not complete this request. Please try again.'], 503); }

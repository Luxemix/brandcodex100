<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

function bc_json(array $value): string { return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES); }
function bc_now(): string { return gmdate('Y-m-d H:i:s'); }
function bc_hash(string $value): string { return hash_hmac('sha256', $value, bc_config()['signing_key']); }
function bc_write(string $table, array $values, ?array $where = null): void
{
    $db = bc_database();
    $ok = $where === null ? $db->insert(bc_table($table), $values) : $db->update(bc_table($table), $values, $where);
    if ($ok === false) throw new RuntimeException('Discovery could not be saved.');
}
function bc_subscription(int $id, bool $lock = false): ?array
{
    $db = bc_database(); $table = bc_table('subscriptions');
    return $db->get_row($db->prepare("SELECT * FROM $table WHERE id = %d" . ($lock ? ' FOR UPDATE' : ''), $id), ARRAY_A);
}
function bc_auth(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $db = bc_database(); $devices = bc_table('devices');
    $device = $db->get_row($db->prepare("SELECT * FROM $devices WHERE token_hash = %s AND expires_at > %s", bc_hash($token), bc_now()), ARRAY_A);
    if (!$device) return null;
    $subscription = bc_subscription((int) $device['subscription_id']);
    if (!$subscription) return null;
    $subscription['device'] = $device; return $subscription;
}
function bc_device(int $id, string $token): void
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) throw new InvalidArgumentException('Invalid browser token.');
    bc_write('devices', ['token_hash' => bc_hash($token), 'subscription_id' => $id,
        'created_at' => bc_now(), 'last_seen_at' => bc_now(), 'expires_at' => gmdate('Y-m-d H:i:s', time() + 31536000)]);
}
function bc_manage_token(int $id): string
{
    $token = bin2hex(random_bytes(32));
    bc_write('tokens', ['token_hash' => bc_hash($token), 'subscription_id' => $id, 'purpose' => 'preferences',
        'created_at' => bc_now(), 'expires_at' => gmdate('Y-m-d H:i:s', time() + 31536000)]);
    return $token;
}
function bc_exchange(string $token, string $device): bool
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return false;
    $db = bc_database(); $table = bc_table('tokens'); $db->query('START TRANSACTION');
    try {
        $row = $db->get_row($db->prepare("SELECT * FROM $table WHERE token_hash = %s AND purpose = 'preferences' AND used_at IS NULL AND expires_at > %s FOR UPDATE", bc_hash($token), bc_now()), ARRAY_A);
        if (!$row) { $db->query('ROLLBACK'); return false; }
        bc_device((int) $row['subscription_id'], $device);
        bc_write('tokens', ['used_at' => bc_now()], ['token_hash' => $row['token_hash']]);
        $db->query('COMMIT'); return true;
    } catch (Throwable $error) { $db->query('ROLLBACK'); throw $error; }
}
function bc_queue(int $id, array $lookIds, string $key): void
{
    $db = bc_database(); $table = bc_table('deliveries');
    $sql = $db->prepare("INSERT INTO $table (dedupe_key, subscription_id, look_ids, state, next_attempt_at, created_at, updated_at) VALUES (%s, %d, %s, 'pending', %s, %s, %s) ON DUPLICATE KEY UPDATE dedupe_key = VALUES(dedupe_key)",
        bc_hash($id . ':' . $key), $id, bc_json($lookIds), bc_now(), bc_now(), bc_now());
    if ($db->query($sql) === false) throw new RuntimeException('Email could not be queued.');
}

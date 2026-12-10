<?php
declare(strict_types=1);
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/content.php';

function bc_signup(array $body, string $device): array
{
    $email = strtolower(trim(is_string($body['email'] ?? null) ? $body['email'] : ''));
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL) || ($body['consent'] ?? false) !== true) {
        throw new InvalidArgumentException('Enter an email address and choose Email me looks.');
    }
    if (!preg_match('/^[a-f0-9]{64}$/', $device)) throw new InvalidArgumentException('Browser storage is unavailable.');
    if (!bc_config()['delivery_enabled'] && $email !== bc_config()['test_email']) throw new RuntimeException('Signup is temporarily unavailable.');
    bc_rate_limit('signup-email', $email, 3, 3600);
    $content = bc_content(); $preferences = bc_preferences($body['preferences'] ?? [], $content);
    if (array_sum(array_map('count', $preferences)) === 0) throw new InvalidArgumentException('Save a look, brand, or category first.');
    $db = bc_database(); $table = bc_table('subscriptions'); $emailHash = bc_hash($email);
    $lock = 'bc_signup_' . substr($emailHash, 0, 40);
    if ((int) $db->get_var($db->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) throw new RuntimeException('Please try again shortly.');
    try {
        $existing = $db->get_row($db->prepare("SELECT * FROM $table WHERE email_hash = %s", $emailHash), ARRAY_A);
        if ($existing) {
            $auth = bc_auth($device);
            if ($auth && $auth['id'] === $existing['id'] && $existing['status'] === 'active') return ['status' => 'subscribed', 'recognized' => true];
            if ($existing['status'] === 'active') bc_queue((int) $existing['id'], [], 'preferences:' . gmdate('Y-m-d'));
            return ['status' => 'existing', 'recognized' => false];
        }
        $subscriber = bc_kit()->request('POST', '/subscribers', ['email_address' => $email, 'state' => 'active'])['subscriber'] ?? [];
        if (($subscriber['state'] ?? '') !== 'active' || strtolower($subscriber['email_address'] ?? '') !== $email || empty($subscriber['id'])) {
            throw new RuntimeException('This address cannot receive discovery emails.');
        }
        $preferences['seen'] = array_keys($content['looks']);
        $matches = bc_matches($preferences, $content);
        $first = array_slice(array_values(array_unique(array_merge($preferences['looks'], $matches))), 0, 3);
        $db->query('START TRANSACTION');
        bc_write('subscriptions', ['email' => $email, 'email_hash' => $emailHash,
            'kit_subscriber_id' => (int) $subscriber['id'], 'status' => 'active', 'preferences' => bc_json($preferences),
            'consent_version' => 'discovery-2026-12-10', 'consented_at' => bc_now(), 'created_at' => bc_now(), 'updated_at' => bc_now()]);
        $id = (int) $db->insert_id; bc_device($id, $device);
        bc_queue($id, $first, 'welcome');
        $db->query('COMMIT');
        return ['status' => $first ? 'queued' : 'waiting', 'recognized' => true];
    } catch (Throwable $error) { $db->query('ROLLBACK'); throw $error; }
    finally { $db->get_var($db->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
}

function bc_update_preferences(array $auth, array $body): array
{
    $db = bc_database(); $content = bc_content(); $db->query('START TRANSACTION');
    try {
        $subscription = bc_subscription((int) $auth['id'], true);
        $preferences = json_decode($subscription['preferences'], true, 64, JSON_THROW_ON_ERROR);
        if (($body['action'] ?? '') === 'stop') {
            bc_write('subscriptions', ['status' => 'unsubscribed', 'updated_at' => bc_now()], ['id' => $subscription['id']]);
            $status = 'unsubscribed';
        } else {
            if ($subscription['status'] !== 'active') throw new InvalidArgumentException('Discovery emails are stopped.');
            $revision = $body['revision'] ?? null;
            if (!is_int($revision) || $revision < 1) throw new InvalidArgumentException('Invalid update.');
            $devices = bc_table('devices');
            $current = (int) $db->get_var($db->prepare("SELECT client_revision FROM $devices WHERE token_hash = %s FOR UPDATE", $auth['device']['token_hash']));
            if ($revision > $current) {
                if (isset($body['change'])) {
                    $change = $body['change']; $kind = $change['kind'] ?? ''; $id = $change['id'] ?? '';
                    if (!in_array($kind, ['looks', 'brands', 'categories'], true) || !is_string($id) ||
                        (!isset($content[$kind][$id]) && ($change['selected'] ?? true)) || !is_bool($change['selected'] ?? null)) throw new InvalidArgumentException('Invalid selection.');
                    $preferences[$kind] = array_values(array_diff($preferences[$kind], [$id]));
                    if ($change['selected']) $preferences[$kind][] = $id;
                } else $preferences = array_merge($preferences, bc_preferences($body['preferences'] ?? [], $content));
                bc_write('subscriptions', ['preferences' => bc_json($preferences), 'updated_at' => bc_now()], ['id' => $subscription['id']]);
                bc_write('devices', ['client_revision' => $revision, 'last_seen_at' => bc_now()], ['token_hash' => $auth['device']['token_hash']]);
            }
            $status = 'active';
        }
        $db->query('COMMIT'); return ['status' => $status];
    } catch (Throwable $error) { $db->query('ROLLBACK'); throw $error; }
}

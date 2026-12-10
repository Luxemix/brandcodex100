<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/delivery.php';
$db = bc_database();
if ((int) $db->get_var("SELECT GET_LOCK('bc_discovery_worker', 0)") !== 1) exit;
try {
    $content = bc_content(); $subscriptions = bc_table('subscriptions'); $deliveries = bc_table('deliveries');
    $rows = $db->get_results("SELECT id FROM $subscriptions WHERE status = 'active'", ARRAY_A);
    foreach ($rows as $row) {
        $db->query('START TRANSACTION');
        try {
            $subscription = bc_subscription((int) $row['id'], true);
            if ($subscription['status'] !== 'active') { $db->query('ROLLBACK'); continue; }
            $preferences = json_decode($subscription['preferences'], true, 64, JSON_THROW_ON_ERROR);
            $new = array_values(array_diff(bc_matches($preferences, $content), $preferences['seen'] ?? []));
            if ($new) bc_queue((int) $row['id'], $new, 'published:' . hash('sha256', bc_json($new)));
            $seen = array_values(array_unique(array_merge($preferences['seen'] ?? [], array_keys($content['looks']))));
            if ($seen !== ($preferences['seen'] ?? [])) {
                $preferences['seen'] = $seen;
                bc_write('subscriptions', ['preferences' => bc_json($preferences), 'updated_at' => bc_now()], ['id' => $row['id']]);
            }
            $db->query('COMMIT');
        } catch (Throwable $error) { $db->query('ROLLBACK'); throw $error; }
    }
    $pending = $db->get_results($db->prepare("SELECT * FROM $deliveries WHERE state IN ('pending','ready','scheduled') AND next_attempt_at <= %s ORDER BY next_attempt_at, id LIMIT 20", bc_now()), ARRAY_A);
    foreach ($pending as $delivery) {
        try { bc_deliver($delivery, $content); }
        catch (Throwable $error) {
            $attempts = (int) $delivery['attempts'] + 1;
            bc_write('deliveries', ['attempts' => $attempts, 'last_error' => 'Delivery needs retry or recipient reconciliation.',
                'next_attempt_at' => gmdate('Y-m-d H:i:s', time() + min(21600, 60 * (2 ** min($attempts, 8)))),
                'updated_at' => bc_now()], ['id' => $delivery['id']]);
        }
    }
    foreach (['limits', 'tokens', 'devices'] as $name) {
        $table = bc_table($name); $db->query($db->prepare("DELETE FROM $table WHERE expires_at < %s", bc_now()));
    }
    file_put_contents(__DIR__ . '/worker-health.json', bc_json(['checked_at' => gmdate('c'), 'content_count' => count($content['looks']), 'processed' => count($pending)]), LOCK_EX);
    chmod(__DIR__ . '/worker-health.json', 0600);
    echo 'Discovery worker completed. Processed ' . count($pending) . " queued records.\n";
} catch (Throwable $error) { fwrite(STDERR, "Discovery worker failed; delivery remains queued.\n"); exit(1); }
finally { $db->get_var("SELECT RELEASE_LOCK('bc_discovery_worker')"); }

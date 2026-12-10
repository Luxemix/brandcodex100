<?php
declare(strict_types=1);
require_once __DIR__ . '/email.php';

function bc_deliver(array $delivery, array $content): void
{
    $id = (int) $delivery['id']; $subscription = bc_subscription((int) $delivery['subscription_id']);
    if (!$subscription || $subscription['status'] !== 'active') {
        bc_cancel_delivery($delivery);
        bc_write('deliveries', ['state' => 'suppressed', 'updated_at' => bc_now()], ['id' => $id]); return;
    }
    if (!bc_config()['delivery_enabled'] && $subscription['email'] !== bc_config()['test_email']) return;
    $kit = bc_kit(); $tag = (int) $delivery['kit_tag_id'];
    if (!$tag) {
        $response = $kit->request('POST', '/tags', ['name' => 'BC discovery ' . substr($delivery['dedupe_key'], 0, 24)]);
        $tag = (int) ($response['tag']['id'] ?? 0);
        if (!$tag) throw new RuntimeException('Recipient tag unavailable.');
        bc_write('deliveries', ['kit_tag_id' => $tag, 'updated_at' => bc_now()], ['id' => $id]);
    }
    $kit->request('POST', '/tags/' . $tag . '/subscribers/' . $subscription['kit_subscriber_id']);
    bc_ensure_recipient($subscription, $tag);
    $broadcastId = (int) $delivery['kit_broadcast_id'];
    if (!$broadcastId) {
        $email = bc_email($subscription, $delivery, $content);
        $payload = $email + ['email_template_id' => 5134072, 'email_address' => bc_config()['from_email'],
            'description' => 'BC discovery delivery ' . $id, 'public' => false, 'send_at' => null,
            'subscriber_filter' => bc_filter($tag)];
        $broadcast = $kit->request('POST', '/broadcasts', $payload)['broadcast'] ?? [];
        $broadcastId = (int) ($broadcast['id'] ?? 0);
        if (!$broadcastId) throw new RuntimeException('Email draft unavailable.');
        bc_write('deliveries', ['kit_broadcast_id' => $broadcastId, 'content_hash' => hash('sha256', $email['content']),
            'state' => 'ready', 'updated_at' => bc_now()], ['id' => $id]);
    }
    $broadcast = $kit->request('GET', '/broadcasts/' . $broadcastId)['broadcast'] ?? [];
    $filter = $broadcast['subscriber_filter'] ?? [];
    $condition = $filter[0]['all'] ?? [];
    if (count($filter) !== 1 || count($condition) !== 1 || ($condition[0]['type'] ?? '') !== 'tag' ||
        array_map('intval', $condition[0]['ids'] ?? []) !== [$tag] || !empty($filter[0]['any']) || !empty($filter[0]['none']) ||
        ($broadcast['public'] ?? true) !== false) throw new RuntimeException('Email targeting did not match.');
    if (empty($broadcast['send_at']) && ($broadcast['status'] ?? '') === 'draft') {
        $fresh = bc_subscription((int) $subscription['id']);
        if ($fresh['status'] !== 'active') throw new RuntimeException('Recipient stopped discovery emails.');
        bc_ensure_recipient($fresh, $tag);
        $email = bc_email($fresh, $delivery, $content);
        $kit->request('PUT', '/broadcasts/' . $broadcastId, $email + ['public' => false,
            'send_at' => gmdate('c', time() + 60), 'subscriber_filter' => bc_filter($tag)]);
    }
    $stats = $kit->request('GET', '/broadcasts/' . $broadcastId . '/stats')['broadcast'] ?? [];
    $complete = ($stats['stats']['status'] ?? $stats['status'] ?? '') === 'completed';
    bc_write('deliveries', ['state' => $complete ? 'completed' : 'scheduled', 'last_error' => null,
        'next_attempt_at' => gmdate('Y-m-d H:i:s', time() + 900), 'updated_at' => bc_now()], ['id' => $id]);
}

function bc_cancel_delivery(array $delivery): void
{
    if (empty($delivery['kit_broadcast_id'])) return;
    $broadcast = bc_kit()->request('GET', '/broadcasts/' . $delivery['kit_broadcast_id'])['broadcast'] ?? [];
    if (!empty($broadcast['send_at']) && strtotime($broadcast['send_at']) > time()) {
        bc_kit()->request('PUT', '/broadcasts/' . $delivery['kit_broadcast_id'], [
            'public' => false, 'send_at' => null, 'subscriber_filter' => bc_filter((int) $delivery['kit_tag_id'])]);
    }
}

function bc_cancel_pending(int $id): void
{
    $db = bc_database(); $table = bc_table('deliveries');
    $rows = $db->get_results($db->prepare("SELECT * FROM $table WHERE subscription_id = %d AND state IN ('pending','ready','scheduled')", $id), ARRAY_A);
    foreach ($rows as $row) {
        try { bc_cancel_delivery($row); }
        catch (Throwable $error) { continue; }
        bc_write('deliveries', ['state' => 'suppressed', 'updated_at' => bc_now()], ['id' => $row['id']]);
    }
}

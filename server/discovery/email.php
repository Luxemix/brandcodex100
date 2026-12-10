<?php
declare(strict_types=1);
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/content.php';

function bc_email(array $subscription, array $delivery, array $content): array
{
    $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $ids = json_decode($delivery['look_ids'], true, 64, JSON_THROW_ON_ERROR);
    $preferences = json_decode($subscription['preferences'], true, 64, JSON_THROW_ON_ERROR);
    $allowed = bc_matches($preferences, $content);
    $looks = [];
    foreach ($ids as $id) if (isset($content['looks'][$id]) && in_array($id, $allowed, true)) $looks[] = $content['looks'][$id];
    $manage = 'https://brandcodex100.com/email-preferences/#token=' . bc_manage_token((int) $subscription['id']);
    $html = '<div style="background:#faf9f6;color:#1a1a2e;padding:24px;font:16px/1.6 Arial,sans-serif;max-width:600px;margin:auto">';
    $html .= '<h1 style="font:32px Georgia,serif">Brand Codex</h1>';
    $html .= $looks ? '<p>Looks connected to your saved choices.</p>' : '<p>Your Brand Codex email preferences are ready to review.</p>';
    if (!$looks && !$allowed) $html .= array_sum(array_map('count', bc_preferences($preferences, $content)))
        ? '<p>There are no matching looks published yet. We’ll email when new looks match your choices.</p>'
        : '<p>No email interests are selected. You can review your choices using the link below.</p>';
    foreach ($looks as $look) {
        $html .= '<section style="margin:28px 0"><h2 style="font:26px Georgia,serif">' . $escape($look['label']) . '</h2>';
        if ($look['image']) $html .= '<a href="' . $escape($look['url']) . '"><img src="' . $escape($look['image']) . '" alt="' . $escape($look['label']) . '" width="420" style="display:block;width:100%;max-width:420px;height:auto"></a>';
        $html .= '<p>' . $escape($look['occasion']) . '</p><p><a style="color:#6e502b" href="' . $escape($look['url']) . '">See this look and its pieces →</a></p></section>';
    }
    $html .= '<p>Future emails feature newly published looks that match your selections. There is no daily schedule.</p>';
    $html .= '<p><a href="' . $escape($manage) . '">Manage your choices or stop Brand Codex discovery emails</a></p>';
    $html .= '<p style="font-size:13px">Your My Looks collection stays in the browser where you saved it. Email preferences do not transfer that collection to another device.</p></div>';
    return ['subject' => $looks ? 'Brand Codex — looks for your saved choices' : 'Your Brand Codex email preferences',
        'content' => $html, 'preview_text' => $looks ? 'Explore looks connected to your choices.' : 'Review your choices and email preferences.'];
}

function bc_filter(int $tag): array { return [['all' => [['type' => 'tag', 'ids' => [$tag]]]]]; }

function bc_ensure_recipient(array $subscription, int $tag): void
{
    $kit = bc_kit(); $id = (int) $subscription['kit_subscriber_id'];
    $subscriber = $kit->request('GET', '/subscribers/' . $id)['subscriber'] ?? [];
    if (($subscriber['state'] ?? '') !== 'active' || strtolower($subscriber['email_address'] ?? '') !== $subscription['email']) {
        bc_write('subscriptions', ['status' => 'suppressed', 'updated_at' => bc_now()], ['id' => $subscription['id']]);
        throw new RuntimeException('Recipient is not active.');
    }
    $members = $kit->request('GET', '/tags/' . $tag . '/subscribers');
    $rows = $members['subscribers'] ?? [];
    if (count($rows) !== 1 || !empty($members['pagination']['has_next_page']) ||
        (int) ($rows[0]['id'] ?? 0) !== $id || strtolower($rows[0]['email_address'] ?? '') !== $subscription['email']) {
        throw new RuntimeException('Waiting for the isolated recipient to be confirmed.');
    }
}

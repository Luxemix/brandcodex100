<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/checks.php';
require_once __DIR__ . '/email.php';
$preferences = $empty + ['seen' => array_keys($content['looks'])];
$preferences['categories'] = ['client-meetings'];
$fixture = $content;
$fixture['looks']['qa-new-match'] = array_merge($room, ['id' => 'qa-new-match']);
$fixture['looks']['qa-unrelated'] = array_merge($room, ['id' => 'qa-unrelated', 'categories' => ['travel'], 'brands' => []]);
$new = array_values(array_diff(bc_matches($preferences, $fixture), $preferences['seen']));
check($new === ['qa-new-match'], 'only newly published matching looks enter a later email');
$preferences['seen'] = array_keys($fixture['looks']);
check(array_diff(bc_matches($preferences, $fixture), $preferences['seen']) === [], 'same publication is not delivered twice');
check(bc_auth(str_repeat('0', 64)) === null, 'unknown browser token cannot read preferences');
check(bc_filter(123) === [['all' => [['type' => 'tag', 'ids' => [123]]]]], 'delivery filter targets exactly one isolated tag');
$db = bc_database(); $table = bc_table('subscriptions');
$id = (int) $db->get_var($db->prepare("SELECT id FROM $table WHERE email_hash = %s", bc_hash(bc_config()['test_email'])));
if (!$id) throw new RuntimeException('Complete the approved isolated signup before these checks.');
$deliveries = bc_table('deliveries'); $key = 'qa-rollback:' . bin2hex(random_bytes(12));
$before = (int) $db->get_var("SELECT COUNT(*) FROM $deliveries");
$db->query('START TRANSACTION');
try {
    bc_queue($id, ['tibi-room-to-move'], $key);
    bc_queue($id, ['tibi-room-to-move'], $key);
    $count = (int) $db->get_var($db->prepare("SELECT COUNT(*) FROM $deliveries WHERE dedupe_key = %s", bc_hash($id . ':' . $key)));
    check($count === 1, 'duplicate queue request produces one delivery');
} finally { $db->query('ROLLBACK'); }
check((int) $db->get_var("SELECT COUNT(*) FROM $deliveries") === $before, 'test delivery rolled back without sending');
echo 'Delivery checks completed; no test publication or email was created.' . PHP_EOL;

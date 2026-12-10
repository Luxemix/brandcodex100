<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/content.php';
$passed = 0;
function check(bool $condition, string $name): void
{
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL: ' . $name);
    $passed++; echo 'PASS: ' . $name . "\n";
}
$content = bc_content();
check(count($content['brands']) >= 163, 'published brand catalog');
check(count($content['looks']) >= 27, 'published exact looks');
check(count($content['categories']) === 12, 'approved occasion categories');
$empty = ['looks' => [], 'brands' => [], 'categories' => []];
check(bc_matches($empty, $content) === [], 'empty choices never match the audience');
$tibi = bc_matches(array_merge($empty, ['brands' => ['tibi']]), $content);
check(count($tibi) === 3 && in_array('tibi-room-to-move', $tibi, true), 'Tibi direct looks only');
$room = $content['looks']['tibi-room-to-move'];
check(in_array('client-meetings', $room['categories'], true), 'exact look occasion mapping');
check(count($room['products']) >= 5 && str_contains($room['image'], 'room-to-move'), 'exact image and product links retained');
check(bc_matches(array_merge($empty, ['categories' => ['travel']]), $content) === [], 'empty category waits honestly');
$pairs = json_decode((string) file_get_contents(__DIR__ . '/approved-similar-brands.json'), true);
check($pairs === ['toteme' => ['the-row','vince','max-mara'], 'dissh' => ['cos','aritzia','everlane'], 'zimmermann' => ['cult-gaia']], 'only seven approved directional pairs');
check(bc_https('javascript:alert(1)') === '' && bc_https('https://evil.example/img.jpg', true) === '', 'unsafe links and external images rejected');
check(bc_assignment('window.Test = ' . json_encode(['a' => 'brace } and " quote', 'b' => []]) . '; more', 'Test')['b'] === [], 'JSON scanner preserves quoted braces');
$counts = [];
foreach ($content['looks'] as $look) foreach ($look['brands'] as $brand) $counts[$brand] = ($counts[$brand] ?? 0) + 1;
echo json_encode(['checks' => $passed, 'looks' => count($content['looks']), 'brands_with_looks' => count($counts), 'brand_look_connections' => array_sum($counts), 'tibi' => $tibi]) . "\n";

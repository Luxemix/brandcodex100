<?php
declare(strict_types=1);
require_once __DIR__ . '/products.php';

function bc_content(): array
{
    static $content = null;
    if ($content !== null) return $content;
    $data = bc_assignment(bc_local_source('lookbook-data.js'), 'LookbookData');
    $nav = bc_assignment(bc_local_source('lookbook-navigation.js'), 'LookbookNavigationData');
    $catalog = bc_assignment(bc_public_file('catalog.js'), 'CODEX_CATALOG');
    $rules = json_decode(bc_public_file('related-look-rules.json'), true, 64, JSON_THROW_ON_ERROR);
    $content = ['looks' => [], 'brands' => [], 'categories' => []]; $brandNames = [];
    foreach ($catalog['brands'] as $brand) {
        $content['brands'][$brand['id']] = ['id' => $brand['id'], 'label' => $brand['name'],
            'url' => 'https://brandcodex100.com/brands/' . rawurlencode($brand['id']) . '/'];
        $brandNames[bc_normalize($brand['name'])] = $brand['id'];
    }
    foreach ($nav['categories'] as $id => $label) {
        $content['categories'][$id] = ['id' => $id, 'label' => $label,
            'url' => 'https://www.luxemix.com/lookbook/#/looks?occasion=' . rawurlencode($id)];
    }
    foreach ($data['looks'] as $look) {
        $state = strtolower($look['publicationStatus'] ?? $look['status'] ?? 'published');
        if ($state !== 'published' || (!empty($look['publishedOn']) && $look['publishedOn'] > gmdate('Y-m-d'))) continue;
        $categories = $look['occasionCategories'] ?? [];
        if ($categories === []) foreach ($look['occasion'] ?? [] as $label) {
            $categories = array_merge($categories, $nav['aliases'][$label] ?? (isset($nav['categories'][$label]) ? [$label] : []));
        }
        $categories = array_values(array_intersect(array_unique($categories), array_keys($nav['categories'])));
        $products = bc_products($look, $nav, $rules); $brands = [];
        foreach ($products as $product) {
            $brand = $brandNames[bc_normalize($product['brand'])] ?? null;
            if ($brand !== null) $brands[] = $brand;
        }
        $image = $look['image'] ?? '';
        if (!str_starts_with($image, 'https://')) $image = 'https://www.luxemix.com/lookbook/' . ltrim($image, '/');
        $content['looks'][$look['id']] = ['id' => $look['id'], 'label' => $look['title'],
            'url' => 'https://www.luxemix.com/lookbook/#/look/' . rawurlencode($look['id']),
            'image' => bc_https($image, true), 'categories' => $categories,
            'occasion' => $nav['categories'][$categories[0] ?? ''] ?? 'this occasion',
            'brands' => array_values(array_unique($brands)), 'products' => $products];
    }
    if (count($content['looks']) < 1 || count($content['brands']) < 1) throw new RuntimeException('No published content available.');
    return $content;
}

function bc_preferences(array $input, array $content): array
{
    $result = [];
    foreach (['looks', 'brands', 'categories'] as $kind) {
        $ids = $input[$kind] ?? [];
        if (!is_array($ids) || !array_is_list($ids) || count($ids) > 250) throw new InvalidArgumentException('Too many selections.');
        foreach ($ids as $id) if (!is_string($id) || strlen($id) > 128) throw new InvalidArgumentException('Invalid selection.');
        $result[$kind] = array_values(array_intersect(array_unique($ids), array_keys($content[$kind])));
    }
    return $result;
}

function bc_matches(array $preferences, array $content): array
{
    $pairs = json_decode((string) file_get_contents(__DIR__ . '/approved-similar-brands.json'), true, 32, JSON_THROW_ON_ERROR);
    $categories = $preferences['categories']; $brands = $preferences['brands'];
    foreach ($preferences['looks'] as $id) $categories = array_merge($categories, $content['looks'][$id]['categories'] ?? []);
    foreach ($preferences['brands'] as $id) $brands = array_merge($brands, $pairs[$id] ?? []);
    $matches = [];
    foreach ($content['looks'] as $id => $look) {
        if (in_array($id, $preferences['looks'], true) || array_intersect($categories, $look['categories']) || array_intersect($brands, $look['brands'])) $matches[] = $id;
    }
    return $matches;
}

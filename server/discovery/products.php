<?php
declare(strict_types=1);
require_once __DIR__ . '/content-source.php';

function bc_products(array $look, array $navigation, array $rules): array
{
    $rows = [];
    if (!empty($look['reviewedMarkup'])) {
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $look['reviewedMarkup'], LIBXML_NONET);
        $xpath = new DOMXPath($document);
        foreach ($xpath->query('//li[contains(concat(" ", normalize-space(@class), " "), " piece-row ")]') as $node) {
            $name = $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " piece-name ")]', $node)->item(0);
            $urls = [];
            foreach ($xpath->query('.//a[@href]', $node) as $anchor) $urls[] = $anchor->getAttribute('href');
            $rows[] = ['name' => trim($name?->textContent ?? ''), 'brand' => $node->getAttribute('data-piece-brand'),
                'kind' => $node->getAttribute('data-shop-kind') ?: 'original', 'urls' => $urls];
        }
        libxml_clear_errors(); libxml_use_internal_errors($previous);
    } else {
        foreach ($look['pieces'] ?? [] as $piece) {
            if (in_array($piece['availability'] ?? '', ['unavailable', 'color-mismatch', 'reference'], true)) continue;
            $rows[] = ['name' => $piece['name'] ?? '', 'brand' => $piece['brand'] ?? '',
                'kind' => $piece['relationship'] ?? 'original', 'urls' => [$piece['url'] ?? '']];
        }
    }
    $products = [];
    foreach ($rows as $row) {
        $name = bc_normalize($row['name']);
        $row['brand'] = $navigation['itemBrands'][$look['id']][$name] ?? $row['brand'];
        foreach ($rules['itemBrandCorrections'] ?? [] as $correction) {
            if (($correction['lookId'] ?? '') === $look['id'] && bc_normalize($correction['itemName'] ?? '') === $name) {
                $row['brand'] = $correction['brand'];
            }
        }
        $row['brand'] = $rules['brandAliases'][$row['brand']] ?? $row['brand'];
        $row['urls'] = array_values(array_unique(array_filter(array_map('bc_https', $row['urls']))));
        if ($name === '' || $row['urls'] === [] || !isset($rules['itemLabels'][$row['kind']])) continue;
        $products[$name . ':' . $row['kind']] = $row;
    }
    return array_values($products);
}

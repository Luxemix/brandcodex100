<?php
declare(strict_types=1);

function bc_assignment(string $source, string $name): array
{
    if (strlen($source) > 2097152 || !preg_match('/window\.' . preg_quote($name, '/') . '\s*=\s*\{/', $source, $m, PREG_OFFSET_CAPTURE)) {
        throw new RuntimeException('Published content is unavailable.');
    }
    $start = strpos($source, '{', $m[0][1]);
    $depth = 0; $quoted = false; $escaped = false;
    for ($i = $start, $length = strlen($source); $i < $length; $i++) {
        $char = $source[$i];
        if ($quoted) {
            if ($escaped) $escaped = false;
            elseif ($char === '\\') $escaped = true;
            elseif ($char === '"') $quoted = false;
        } elseif ($char === '"') $quoted = true;
        elseif ($char === '{') $depth++;
        elseif ($char === '}' && --$depth === 0) {
            return json_decode(substr($source, $start, $i - $start + 1), true, 64, JSON_THROW_ON_ERROR);
        }
    }
    throw new RuntimeException('Published content is incomplete.');
}

function bc_public_file(string $file): string
{
    if (!in_array($file, ['catalog.js', 'related-look-rules.json'], true)) throw new InvalidArgumentException('Unknown source.');
    $cache = __DIR__ . '/cache-' . $file;
    if (is_file($cache) && filemtime($cache) > time() - 3600) return (string) file_get_contents($cache);
    $curl = curl_init('https://brandcodex100.com/' . $file);
    $body = '';
    curl_setopt_array($curl, [CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > 2097152) return 0;
            $body .= $chunk; return strlen($chunk);
        }]);
    $ok = curl_exec($curl); $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE); curl_close($curl);
    if ($ok === false || $status !== 200) throw new RuntimeException('Published brand content is unavailable.');
    if ($file === 'catalog.js') bc_assignment($body, 'CODEX_CATALOG');
    else json_decode($body, true, 64, JSON_THROW_ON_ERROR);
    $temporary = tempnam(__DIR__, 'content-');
    if ($temporary === false || file_put_contents($temporary, $body) === false || !rename($temporary, $cache)) {
        throw new RuntimeException('Content cache is unavailable.');
    }
    chmod($cache, 0600); return $body;
}

function bc_normalize(string $value): string
{
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
    return strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', $ascii === false ? $value : $ascii));
}

function bc_https(string $value, bool $image = false): string
{
    $url = parse_url($value);
    if (($url['scheme'] ?? '') !== 'https' || empty($url['host']) || isset($url['user']) || isset($url['pass'])) return '';
    if ($image && !in_array($url['host'], ['brandcodex100.com', 'luxemix.com', 'www.luxemix.com'], true)) return '';
    return filter_var($value, FILTER_VALIDATE_URL) ? $value : '';
}

function bc_local_source(string $name): string
{
    if (!in_array($name, ['lookbook-data.js', 'lookbook-navigation.js'], true)) throw new InvalidArgumentException('Unknown source.');
    $path = dirname(__DIR__) . '/public_html/lookbook/' . $name;
    if (!is_file($path) || filesize($path) > 2097152) throw new RuntimeException('Published looks are unavailable.');
    return (string) file_get_contents($path);
}

<?php
declare(strict_types=1);

final class BCKitClient
{
    public function __construct(private readonly string $apiKey)
    {
        if ($apiKey === '' || preg_match('/[\r\n]/', $apiKey)) {
            throw new InvalidArgumentException('Kit credentials are not configured.');
        }
    }

    public function request(
        string $method,
        string $path,
        array $payload = [],
        array $query = []
    ): array {
        if (!in_array($method, ['GET', 'POST', 'PUT'], true) ||
            !preg_match('#^/(subscribers|tags|forms|broadcasts)(/[a-z0-9_-]+)*$#', $path)) {
            throw new InvalidArgumentException('Unsupported Kit request.');
        }
        if ($method === 'GET' && $payload !== []) {
            throw new InvalidArgumentException('GET requests cannot contain a body.');
        }
        if ($method !== 'GET' && str_starts_with($path, '/broadcasts')) {
            $tag = $payload['subscriber_filter'][0]['all'][0]['ids'][0] ?? null;
            $filter = [['all' => [['type' => 'tag', 'ids' => [$tag]]]]];
            if (!is_int($tag) || $tag < 1 ||
                ($payload['subscriber_filter'] ?? null) !== $filter ||
                ($payload['public'] ?? null) !== false ||
                !array_key_exists('send_at', $payload)) {
                throw new InvalidArgumentException('A private, explicitly targeted email is required.');
            }
        }
        $body = $method === 'GET' ? null : json_encode($payload, JSON_THROW_ON_ERROR);
        $url = 'https://api.kit.com/v4' . $path;
        if ($query !== []) $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $handle = curl_init($url);
        if ($handle === false) throw new RuntimeException('Kit connection could not start.');
        $response = '';
        try {
            curl_setopt_array($handle, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => [
                    'X-Kit-Api-Key: ' . $this->apiKey,
                    'Accept: application/json',
                    'Content-Type: application/json',
                ],
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 25,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$response): int {
                    if (strlen($response) + strlen($chunk) > 2097152) return 0;
                    $response .= $chunk;
                    return strlen($chunk);
                },
            ]);
            if ($body !== null) curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
            if (curl_exec($handle) === false) {
                throw new RuntimeException('Kit connection did not complete; reconcile before retrying.');
            }
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            if ($status < 200 || $status >= 300) {
                throw new RuntimeException('Kit rejected the request.', $status);
            }
            if ($status === 204) return [];
            try {
                $decoded = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new RuntimeException('Kit returned an unreadable response.');
            }
            if (!is_array($decoded)) throw new RuntimeException('Kit returned an unexpected response.');
            return $decoded;
        } finally {
            curl_close($handle);
        }
    }
}

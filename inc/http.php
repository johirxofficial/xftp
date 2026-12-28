<?php
declare(strict_types=1);

/**
 * HTTP helpers built on cURL. The file server and metadata services are
 * public, so no credentials are sent anywhere.
 */
function ctg_http_headers(): array
{
    return [
        'User-Agent: FTPFileHunter/2.0 (public movie library browser)',
        'Accept: application/json, text/html, text/plain, */*',
        'Accept-Language: en-US,en;q=0.8',
    ];
}

function ctg_curl_handle(string $url, int $timeout, int $connectTimeout = 5)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 4,
        CURLOPT_CONNECTTIMEOUT => $connectTimeout,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_USERAGENT => 'FTPFileHunter/2.0 (public movie library browser)',
        CURLOPT_HTTPHEADER => ctg_http_headers(),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_ENCODING => '',
        CURLOPT_FAILONERROR => false,
    ]);
    return $ch;
}

/**
 * Fetch a single URL. Returns [ok, status, body, error].
 */
function ctg_http_get(string $url, int $timeout = 12): array
{
    if (!function_exists('curl_init')) {
        $context = stream_context_create([
            'http' => [
                'timeout' => $timeout,
                'header' => implode("\r\n", ctg_http_headers()),
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $context);
        $status = 0;
        if (isset($http_response_header[0]) && preg_match('~HTTP/\S+\s+(\d{3})~', $http_response_header[0], $m)) {
            $status = (int)$m[1];
        }
        return [
            'ok' => $body !== false && $status >= 200 && $status < 400,
            'status' => $status,
            'body' => $body !== false ? (string)$body : '',
            'error' => $body === false ? 'Request failed' : '',
        ];
    }

    $ch = ctg_curl_handle($url, $timeout);
    $body = curl_exec($ch);
    $error = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return [
        'ok' => $body !== false && $status >= 200 && $status < 400,
        'status' => $status,
        'body' => $body !== false ? (string)$body : '',
        'error' => $body === false ? ($error ?: 'Request failed') : ($status >= 400 ? 'HTTP ' . $status : ''),
    ];
}

/**
 * Fetch several URLs concurrently. Returns a map of url => response array.
 */
function ctg_http_get_many(array $urls, int $timeout = 10, int $concurrency = 10): array
{
    $urls = array_values(array_unique(array_filter($urls, 'is_string')));
    $results = [];
    if (!$urls) {
        return $results;
    }

    if (!function_exists('curl_multi_init')) {
        foreach ($urls as $url) {
            $results[$url] = ctg_http_get($url, $timeout);
        }
        return $results;
    }

    $queue = $urls;
    $active = [];
    $mh = curl_multi_init();

    while ($queue || $active) {
        while ($queue && count($active) < $concurrency) {
            $url = array_shift($queue);
            $ch = ctg_curl_handle($url, $timeout);
            curl_multi_add_handle($mh, $ch);
            $active[spl_object_id($ch)] = ['ch' => $ch, 'url' => $url];
        }

        do {
            $multiStatus = curl_multi_exec($mh, $running);
        } while ($multiStatus === CURLM_CALL_MULTI_PERFORM);

        // Collect anything that has finished.
        while ($info = curl_multi_info_read($mh)) {
            $ch = $info['handle'];
            $id = spl_object_id($ch);
            $url = $active[$id]['url'] ?? '';
            $body = curl_multi_getcontent($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $errno = (int)($info['result'] ?? 0);
            $error = $errno !== 0 ? curl_strerror($errno) : '';
            if ($url !== '') {
                $results[$url] = [
                    'ok' => $errno === 0 && $body !== false && $status >= 200 && $status < 400,
                    'status' => $status,
                    'body' => $body !== false ? (string)$body : '',
                    'error' => $error ?: ($status >= 400 ? 'HTTP ' . $status : ''),
                ];
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            unset($active[$id]);
        }

        if ($active && $running) {
            curl_multi_select($mh, 0.4);
        }
    }

    curl_multi_close($mh);

    // Keep the original order and make sure every requested URL has a result.
    $ordered = [];
    foreach ($urls as $url) {
        $ordered[$url] = $results[$url] ?? ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'No response'];
    }
    return $ordered;
}

/**
 * Fetch and decode a JSON document. Returns null on any failure.
 */
function ctg_http_json(string $url, int $timeout = 10): ?array
{
    $response = ctg_http_get($url, $timeout);
    if (!$response['ok'] || $response['body'] === '') {
        return null;
    }
    $data = json_decode($response['body'], true);
    return is_array($data) ? $data : null;
}

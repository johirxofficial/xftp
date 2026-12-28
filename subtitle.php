<?php
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';

/**
 * Same-origin subtitle proxy. The file server does not send CORS headers and
 * serves SRT files as octet-stream, so we fetch them here and hand the browser
 * clean WebVTT instead. Only subtitle files from the configured file server
 * can be requested.
 */
function ctg_srt_to_vtt(string $input): string
{
    $input = preg_replace('/^\xEF\xBB\xBF/', '', $input) ?? $input;
    if (!mb_check_encoding($input, 'UTF-8')) {
        $input = mb_convert_encoding($input, 'UTF-8', 'Windows-1252');
    }
    $input = str_replace(["\r\n", "\r"], "\n", $input);
    $lines = explode("\n", $input);
    $out = [];
    $count = count($lines);

    for ($i = 0; $i < $count; $i++) {
        $line = $lines[$i];
        // A bare number directly before a timecode line is an SRT index.
        if (preg_match('/^\s*\d+\s*$/', $line)) {
            $next = '';
            for ($j = $i + 1; $j < $count; $j++) {
                if (trim($lines[$j]) !== '') {
                    $next = $lines[$j];
                    break;
                }
            }
            if (strpos($next, '-->') !== false) {
                continue;
            }
        }
        if (strpos($line, '-->') !== false) {
            $line = preg_replace('/(\d{2}:\d{2}:\d{2}),(\d{3})/', '$1.$2', $line) ?? $line;
            $line = preg_replace('/\s*-->\s*/', ' --> ', $line) ?? $line;
            $line = trim($line);
        }
        $out[] = $line;
    }

    $body = trim(implode("\n", $out));
    return "WEBVTT\n\n" . $body . "\n";
}

$path = ctg_safe_path((string)($_GET['path'] ?? ''));
if ($path === null || $path === '') {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Missing subtitle path';
    exit;
}
$ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
if (!in_array($ext, ctg_subtitle_extensions(), true)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Unsupported subtitle type';
    exit;
}

$source = ctg_resolve_source(trim((string)($_GET['src'] ?? '')));
if ($source === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Subtitle source not available';
    exit;
}
$base = (string)$source['base_url'];

// Subtitle files are small; cache the converted WebVTT to avoid repeat downloads.
$cacheId = 'subtitle:' . sha1($base . '|' . $path);
$entry = ctg_cache_read_entry('subtitles', $cacheId);
if ($entry !== null && ($entry['expires'] ?? 0) >= time() && isset($entry['data']['vtt'])) {
    $vtt = (string)$entry['data']['vtt'];
} else {
    $response = ctg_http_get(ctg_remote_file_url($path, $base), 15);
    if (!$response['ok'] || $response['body'] === '') {
        $stale = ctg_cache_read_stale('subtitles', $cacheId);
        if (is_array($stale) && isset($stale['vtt'])) {
            $vtt = (string)$stale['vtt'];
        } else {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Subtitle not found';
            exit;
        }
    } else {
        $body = $response['body'];
        if (strlen($body) > 4 * 1024 * 1024) {
            http_response_code(413);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Subtitle file is too large';
            exit;
        }
        if ($ext === 'srt') {
            $vtt = ctg_srt_to_vtt($body);
        } else {
            $vtt = preg_replace('/^\xEF\xBB\xBF/', '', $body) ?? $body;
            $vtt = str_replace(["\r\n", "\r"], "\n", $vtt);
            if (stripos(ltrim($vtt), 'WEBVTT') !== 0) {
                $vtt = "WEBVTT\n\n" . $vtt;
            }
        }
        ctg_cache_write('subtitles', $cacheId, ['vtt' => $vtt], 7 * 86400);
    }
}

header('Content-Type: text/vtt; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');
echo $vtt;

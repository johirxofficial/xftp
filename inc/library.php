<?php
declare(strict_types=1);

/* -------------------------------------------------------------------------
 * Small helpers
 * ---------------------------------------------------------------------- */

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ctg_clean_path(string $path): string
{
    $path = str_replace('\\', '/', trim($path));
    return trim($path, '/');
}

/**
 * Validate a path taken from a query string. Returns null when it is unsafe.
 * Only plain relative segments are allowed; the host is never taken from input.
 */
function ctg_safe_path(string $path): ?string
{
    $clean = ctg_clean_path($path);
    if ($clean === '') {
        return '';
    }
    if (strpos($clean, "\0") !== false || strlen($clean) > 600) {
        return null;
    }
    foreach (explode('/', $clean) as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            return null;
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $segment)) {
            return null;
        }
    }
    return $clean;
}

function ctg_encode_path(string $path): string
{
    $path = ctg_clean_path($path);
    if ($path === '') {
        return '';
    }
    return implode('/', array_map('rawurlencode', explode('/', $path)));
}

/**
 * Resolve the base URL of a source. Falls back to the default enabled source.
 */
function ctg_resolve_base(?string $base = null): string
{
    $base = rtrim(trim((string)$base), '/');
    return $base !== '' ? $base : ctg_default_source_base();
}

function ctg_remote_url(string $path = '', ?string $base = null): string
{
    $path = ctg_clean_path($path);
    return ctg_resolve_base($base) . '/' . ($path !== '' ? ctg_encode_path($path) . '/' : '');
}

function ctg_remote_file_url(string $path, ?string $base = null): string
{
    return ctg_resolve_base($base) . '/' . ctg_encode_path($path);
}

/**
 * URLs carry their source id so links keep working when the default source
 * changes or several sources are configured.
 */
function ctg_title_url(string $path, ?string $sourceId = null): string
{
    $url = 'title.php?path=' . ctg_encode_path($path);
    if ($sourceId !== null && $sourceId !== '') {
        $url .= '&src=' . rawurlencode($sourceId);
    }
    return $url;
}

function ctg_watch_url(string $filePath, string $forPath, ?string $sourceId = null): string
{
    $params = ['file' => $filePath, 'for' => $forPath];
    if ($sourceId !== null && $sourceId !== '') {
        $params['src'] = $sourceId;
    }
    return 'watch.php?' . http_build_query($params);
}

function ctg_subtitle_url(string $path, ?string $sourceId = null): string
{
    $params = ['path' => $path];
    if ($sourceId !== null && $sourceId !== '') {
        $params['src'] = $sourceId;
    }
    return 'subtitle.php?' . http_build_query($params);
}

/**
 * Key used for Continue watching entries. The original source (ctgfun) keeps
 * the plain title path so existing local history keeps working; every other
 * source is namespaced with its id.
 */
function ctg_continue_key(string $forPath, ?string $sourceId = null): string
{
    $sourceId = ($sourceId !== null && $sourceId !== '') ? $sourceId : ctg_default_source_id();
    return $sourceId === 'ctgfun' ? $forPath : $sourceId . ':' . $forPath;
}

function ctg_progress_key(string $filePath, ?string $sourceId = null): string
{
    $sourceId = ($sourceId !== null && $sourceId !== '') ? $sourceId : ctg_default_source_id();
    $seed = $sourceId === 'ctgfun' ? $filePath : $sourceId . '|' . $filePath;
    return 'ctg.progress.' . sha1($seed);
}

function ctg_browse_url(string $slug, array $params = []): string
{
    return 'browse.php?' . http_build_query(array_merge(['c' => $slug], $params));
}

function ctg_asset(string $relative): string
{
    $relative = ltrim($relative, '/');
    $file = dirname(__DIR__) . '/' . $relative;
    $version = is_file($file) ? (string)filemtime($file) : '1';
    return $relative . '?v=' . $version;
}

function ctg_format_bytes(?int $bytes): string
{
    if ($bytes === null || $bytes <= 0) {
        return '';
    }
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $value = (float)$bytes;
    $i = 0;
    while ($value >= 1024 && $i < count($units) - 1) {
        $value /= 1024;
        $i++;
    }
    if ($i >= 3) {
        return number_format($value, 1, '.', '') . ' ' . $units[$i];
    }
    return number_format($value, 0, '.', '') . ' ' . $units[$i];
}

function ctg_parse_size_label(string $label): ?int
{
    if ($label === '' || $label === '-') {
        return null;
    }
    if (!preg_match('/^([\d.]+)\s*([KMGT]?)B?$/i', trim($label), $m)) {
        return null;
    }
    $value = (float)$m[1];
    $power = ['B' => 0, 'K' => 1, 'M' => 2, 'G' => 3, 'T' => 4][strtoupper($m[2])] ?? 0;
    return (int)round($value * (1024 ** $power));
}

function ctg_format_runtime(?string $runtime): string
{
    if (!$runtime) {
        return '';
    }
    if (preg_match('/(\d+)/', $runtime, $m)) {
        $minutes = (int)$m[1];
        if ($minutes <= 0) {
            return '';
        }
        if ($minutes >= 60) {
            $h = intdiv($minutes, 60);
            $mins = $minutes % 60;
            return $h . 'h' . ($mins > 0 ? ' ' . $mins . 'm' : '');
        }
        return $minutes . 'm';
    }
    return $runtime;
}

function ctg_rating(?array $meta): ?string
{
    if (!$meta || empty($meta['rating'])) {
        return null;
    }
    $rating = (float)$meta['rating'];
    if ($rating <= 0) {
        return null;
    }
    return number_format($rating, 1, '.', '');
}

function ctg_year_of(?array $meta, string $fallback = ''): string
{
    if ($meta && !empty($meta['year'])) {
        $year = (string)$meta['year'];
        if (preg_match('/(19|20)\d{2}/', $year, $m)) {
            return $m[0];
        }
    }
    return $fallback;
}

/**
 * Lowercase, punctuation-free string used for matching titles and searches.
 */
function ctg_norm_title(string $value): string
{
    $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = mb_strtolower($value, 'UTF-8');
    $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value) ?? $value;
    return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
}

function ctg_decode_text(?string $value): string
{
    if ($value === null) {
        return '';
    }
    return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/* -------------------------------------------------------------------------
 * Directory listings (nginx autoindex pages on the file server)
 * ---------------------------------------------------------------------- */

function ctg_parse_listing_html(string $html, string $path): array
{
    $items = [];
    $seen = [];
    $lines = preg_split('/\r\n|\n|\r/', $html) ?: [];

    foreach ($lines as $line) {
        if (stripos($line, '<a ') === false) {
            continue;
        }
        if (!preg_match('/<a\s+href="([^"]+)"/i', $line, $m)) {
            continue;
        }
        $href = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $href = trim($href);
        if ($href === '' || $href[0] === '?' || $href[0] === '#' || $href === '../' || $href === '/') {
            continue;
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $href)) {
            continue;
        }
        $href = preg_replace('/[?#].*$/', '', $href) ?? $href;
        $decoded = rawurldecode($href);
        $isDir = substr($decoded, -1) === '/';
        $name = rtrim($decoded, '/');
        if ($name === '' || $name === '.' || $name === '..') {
            continue;
        }
        if (strpos($name, '/') !== false || strpos($name, '\\') !== false) {
            continue;
        }
        if (preg_match('/^index\.(php|html?)$/i', $name)) {
            continue;
        }

        $relPath = $path === '' ? $name : $path . '/' . $name;
        if (isset($seen[$relPath])) {
            continue;
        }
        $seen[$relPath] = true;

        $mtime = null;
        $sizeBytes = null;
        $sizeLabel = '';
        if (preg_match('~</a>\s+(\d{1,2}-[A-Za-z]{3}-\d{4})\s+(\d{2}:\d{2})\s+(\S+)~', $line, $tm)) {
            $dt = DateTime::createFromFormat('d-M-Y H:i', $tm[1] . ' ' . $tm[2], new DateTimeZone('UTC'));
            if ($dt instanceof DateTime) {
                $mtime = $dt->getTimestamp();
            }
            $sizeLabel = $tm[3];
            if (!$isDir) {
                $sizeBytes = ctg_parse_size_label($sizeLabel);
            }
        }

        $items[] = [
            'name' => $name,
            'path' => $relPath,
            'is_dir' => $isDir,
            'ext' => $isDir ? '' : strtolower((string)pathinfo($name, PATHINFO_EXTENSION)),
            'size' => $sizeBytes,
            'mtime' => $mtime,
        ];
    }

    return $items;
}

/**
 * Cache key for a listing, scoped to its source base URL.
 */
function ctg_listing_cache_id(string $path, string $base): string
{
    return 'dir:' . rtrim($base, '/') . '|' . $path;
}

/**
 * Fetch one directory listing with cache + stale fallback.
 * Returns [ok, path, base, items, error, stale?, from_cache?].
 * When $fresh is true the cache is bypassed and stale data is not used, which
 * is what the admin "check" buttons need.
 */
function ctg_fetch_listing(string $path, ?int $ttl = null, ?string $base = null, bool $fresh = false): array
{
    $clean = ctg_safe_path($path);
    if ($clean === null) {
        return ['ok' => false, 'path' => '', 'base' => '', 'items' => [], 'error' => 'Invalid path'];
    }
    $ttl = $ttl ?? CTG_LISTING_TTL;
    $base = ctg_resolve_base($base);
    $cacheId = ctg_listing_cache_id($clean, $base);

    if (!$fresh) {
        $cached = ctg_cache_read('listing', $cacheId, $ttl);
        if (is_array($cached)) {
            $cached['from_cache'] = true;
            $cached['base'] = $base;
            return $cached;
        }
    }

    $response = ctg_http_get(ctg_remote_url($clean, $base), 15);
    if ($response['ok'] && stripos($response['body'], 'Index of') !== false) {
        $data = [
            'ok' => true,
            'path' => $clean,
            'base' => $base,
            'items' => ctg_parse_listing_html($response['body'], $clean),
            'error' => '',
            'fetched_at' => time(),
        ];
        ctg_cache_write('listing', $cacheId, $data, CTG_LISTING_TTL);
        $data['from_cache'] = false;
        return $data;
    }

    if (!$fresh) {
        $stale = ctg_cache_read_stale('listing', $cacheId);
        if (is_array($stale)) {
            $stale['stale'] = true;
            $stale['from_cache'] = true;
            $stale['base'] = $base;
            return $stale;
        }
    }

    return [
        'ok' => false,
        'path' => $clean,
        'base' => $base,
        'items' => [],
        'error' => $response['error'] ?: 'The file server did not return a directory listing',
        'fetched_at' => time(),
    ];
}

/**
 * Fetch several directory listings at once, across sources.
 *
 * $requests: key => ['path' => string, 'base' => ?string] (a plain path string
 * is also accepted and uses the default source). Returns key => listing result.
 */
function ctg_fetch_listings(array $requests, ?int $ttl = null): array
{
    $ttl = $ttl ?? CTG_LISTING_TTL;
    $results = [];
    $missing = [];

    foreach ($requests as $key => $request) {
        $path = is_array($request) ? (string)($request['path'] ?? '') : (string)$request;
        $base = is_array($request) ? (string)($request['base'] ?? '') : '';
        $clean = ctg_safe_path($path);
        if ($clean === null || $clean === '') {
            continue;
        }
        $base = ctg_resolve_base($base);
        $cacheId = ctg_listing_cache_id($clean, $base);
        $cached = ctg_cache_read('listing', $cacheId, $ttl);
        if (is_array($cached)) {
            $cached['from_cache'] = true;
            $cached['base'] = $base;
            $results[$key] = $cached;
        } else {
            $missing[] = [
                'key' => $key,
                'path' => $clean,
                'base' => $base,
                'url' => ctg_remote_url($clean, $base),
                'cache_id' => $cacheId,
            ];
        }
    }

    if ($missing) {
        $urls = array_values(array_unique(array_map(static fn(array $m): string => $m['url'], $missing)));
        $responses = ctg_http_get_many($urls, 15, 10);
        foreach ($missing as $m) {
            $response = $responses[$m['url']] ?? null;
            if ($response && $response['ok'] && stripos($response['body'], 'Index of') !== false) {
                $data = [
                    'ok' => true,
                    'path' => $m['path'],
                    'base' => $m['base'],
                    'items' => ctg_parse_listing_html($response['body'], $m['path']),
                    'error' => '',
                    'fetched_at' => time(),
                ];
                ctg_cache_write('listing', $m['cache_id'], $data, CTG_LISTING_TTL);
                $data['from_cache'] = false;
                $results[$m['key']] = $data;
                continue;
            }
            $stale = ctg_cache_read_stale('listing', $m['cache_id']);
            if (is_array($stale)) {
                $stale['stale'] = true;
                $stale['from_cache'] = true;
                $stale['base'] = $m['base'];
                $results[$m['key']] = $stale;
            } else {
                $results[$m['key']] = [
                    'ok' => false,
                    'path' => $m['path'],
                    'base' => $m['base'],
                    'items' => [],
                    'error' => $response['error'] ?? 'The file server did not respond',
                    'fetched_at' => time(),
                ];
            }
        }
    }

    return $results;
}

function ctg_sort_items_by_date_desc(array &$items): void
{
    usort($items, static function (array $a, array $b): int {
        $cmp = ($b['mtime'] ?? 0) <=> ($a['mtime'] ?? 0);
        return $cmp !== 0 ? $cmp : strnatcasecmp($a['name'] ?? '', $b['name'] ?? '');
    });
}

function ctg_sort_items_by_name(array &$items, bool $descending = false): void
{
    usort($items, static function (array $a, array $b) use ($descending): int {
        $cmp = strnatcasecmp($a['name'] ?? '', $b['name'] ?? '');
        return $descending ? -$cmp : $cmp;
    });
}

/* -------------------------------------------------------------------------
 * Release-name parsing
 * ---------------------------------------------------------------------- */

function ctg_release_marker_pattern(): string
{
    $markers = [
        '2160p', '1080p', '720p', '480p', '360p', '4k', 'uhd', 'web', 'webrip', 'webdl', 'web-dl',
        'web-rip', 'bluray', 'blu-ray', 'blu', 'ray', 'brrip', 'bdrip', 'hdrip', 'hdts', 'hdtc',
        'hdcam', 'camrip', 'cam', 'predvd', 'dvdrip', 'dvdscr', 'hdtv', 'pdtv', 'hd', 'x264', 'x265',
        'h264', 'h265', 'hevc', 'avc', 'xvid', 'divx', '10bit', '8bit', 'aac', 'ac3', 'ddp', 'ddp5',
        'dd5', 'dts', 'hdr', 'hdr10', 'remux', 'proper', 'repack', 'esub', 'esubs', 'msub', 'msubs',
        'sub', 'subs', 'multi', 'dual', 'dubbed', 'hindi', 'english', 'tamil', 'telugu', 'malayalam',
        'kannada', 'punjabi', 'bengali', 'marathi', 'gujarati', 'urdu', 'korean', 'japanese', 'spanish',
        'french', 'german', 'italian', 'portuguese', 'russian', 'arabic', 'turkish', 'filipino', 'thai',
        'indonesian', 'vietnamese', 'dutch', 'swedish', 'norwegian', 'danish', 'polish', 'greek',
        'hebrew', 'persian', 'nf', 'amzn', 'netflix', 'prime', 'hotstar', 'jio', 'zee', 'sony', 'hs',
        'jhs', 'ddn', 'hdhub', 'mkvcinemas', 'katmoviehd', 'filmyzilla', 'bolly4u', 'telly', 'eniaHD',
    ];
    $quoted = array_map(static fn(string $m): string => preg_quote($m, '/'), $markers);
    return '/^(?:' . implode('|', $quoted) . ')(?:\b|$)/i';
}

/**
 * Turn a release-folder name into a clean title, year, kind and quality hints.
 */
function ctg_parse_release(string $name, string $path = '', string $kindHint = ''): array
{
    $raw = trim(html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $working = preg_replace('/\.(mp4|mkv|webm|m4v|mov|avi|ts|m2ts|ogv|rar|zip|srt|vtt)$/i', '', $raw) ?? $raw;

    // Strip trailing bracket groups: [DDN], [1080p], [Hindi], etc.
    for ($i = 0; $i < 4; $i++) {
        $next = preg_replace('/\s*\[[^\]]*\]\s*$/u', '', $working);
        if ($next === $working || $next === null) {
            break;
        }
        $working = $next;
    }

    $working = str_replace(['.', '_'], ' ', $working);
    $working = preg_replace('/\s+/u', ' ', $working) ?? $working;
    $working = trim($working);

    $isSeries = $kindHint === 'series'
        || strpos($path, 'TV_Series') === 0
        || (bool)preg_match('/\bS\d{1,2}(?:\s*E\d{1,3})?\b/i', $working)
        || (bool)preg_match('/\bSeason\s*\d+/i', $working)
        || (bool)preg_match('/\bS\d{1,2}\s*E\d{1,3}[-–]E?\d{0,3}\b/i', $working);

    $maxYear = (int)date('Y') + 2;
    $year = '';
    $title = '';

    // 1) A year in brackets or parentheses: "Title (2026)" or "Title [2026]".
    if (preg_match('/\s*[\(\[]\s*((?:19|20)\d{2})\s*[\)\]]/u', $working, $m, PREG_OFFSET_CAPTURE)) {
        $candidate = (int)$m[1][0];
        if ($candidate >= 1900 && $candidate <= $maxYear && $m[0][1] > 0) {
            $year = (string)$candidate;
            $title = trim(substr($working, 0, $m[0][1]));
            $rest = trim(substr($working, $m[0][1] + strlen($m[0][0])));
        }
    }

    // 2) Common messy variant: "Title 2026) 1080p..." (missing opening bracket).
    if ($year === '' && preg_match('/\s+((?:19|20)\d{2})\)/u', $working, $m, PREG_OFFSET_CAPTURE)) {
        $candidate = (int)$m[1][0];
        if ($candidate >= 1900 && $candidate <= $maxYear && $m[0][1] > 0) {
            $year = (string)$candidate;
            $title = trim(substr($working, 0, $m[0][1]));
            $rest = trim(substr($working, $m[0][1] + strlen($m[0][0])));
        }
    }

    // 3) Bare year token: "Title 2026 1080p WEBRip".
    if ($year === '') {
        $tokens = explode(' ', $working);
        $marker = ctg_release_marker_pattern();
        $count = count($tokens);
        for ($i = 1; $i < $count; $i++) {
            $token = trim($tokens[$i], "()[]{}:;,-");
            if (!preg_match('/^(?:19|20)\d{2}$/', $token)) {
                continue;
            }
            $candidate = (int)$token;
            if ($candidate < 1900 || $candidate > $maxYear) {
                continue;
            }
            $next = $tokens[$i + 1] ?? '';
            $hasSpaceAfter = $i < $count - 1;
            if (!$hasSpaceAfter || preg_match($marker, $next)) {
                $year = (string)$candidate;
                $title = trim(implode(' ', array_slice($tokens, 0, $i)));
                $rest = trim(implode(' ', array_slice($tokens, $i + 1)));
                break;
            }
        }
    }

    // 4) No year. Cut a series title at its season marker, or a film title at
    //    its first release tag (only when there is a title in front of it).
    if ($year === '') {
        $rest = '';
        if (preg_match('/\s+(?=S\d{1,2}(?:\s*E\d{1,3})?\b|Season\s*\d+)/i', $working, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][1];
            if ($pos > 0) {
                $title = trim(substr($working, 0, $pos));
                $rest = trim(substr($working, $pos));
            }
        }
        if ($title === '') {
            $tokens = explode(' ', $working);
            $marker = ctg_release_marker_pattern();
            $cut = null;
            foreach ($tokens as $i => $token) {
                if ($i > 0 && preg_match($marker, $token)) {
                    $cut = $i;
                    break;
                }
            }
            if ($cut !== null) {
                $title = trim(implode(' ', array_slice($tokens, 0, $cut)));
                $rest = trim(implode(' ', array_slice($tokens, $cut)));
            } else {
                $title = $working;
                $rest = '';
            }
        }
    }

    if ($title === '') {
        $title = $working;
    }
    $title = preg_replace('/\s+/u', ' ', $title) ?? $title;
    $title = trim($title, " \t\n\r\0\x0B-–—:;,([{");
    $title = preg_replace('/\s+[\(\[]\s*$/', '', $title) ?? $title;
    $title = trim($title);
    if ($title === '') {
        $title = $raw;
    }

    // Quality hints from the original name.
    $quality = '';
    if (preg_match('/\b(2160p|4K|UHD)\b/i', $raw, $qm)) {
        $quality = strtoupper($qm[1]) === '4K' || strtoupper($qm[1]) === 'UHD' ? '4K' : '2160p';
    } elseif (preg_match('/\b(1080p|720p|480p|360p)\b/i', $raw, $qm)) {
        $quality = strtolower($qm[1]);
    }

    $source = '';
    $sourceMap = [
        'BluRay' => '/\bBlu[\s.-]?Ray\b|\bBRRip\b|\bBDRip\b/i',
        'WEB-DL' => '/\bWEB[\s.-]?DL\b/i',
        'WEBRip' => '/\bWEB[\s.-]?Rip\b/i',
        'HDTS' => '/\bHDTS\b/i',
        'HDTC' => '/\bHDTC\b/i',
        'HDRip' => '/\bHDRip\b/i',
        'HDCAM' => '/\bHDCAM\b/i',
        'CAM' => '/\bCAM(Rip)?\b/i',
        'DVDRip' => '/\bDVD(Rip|Scr)\b/i',
        'HDTV' => '/\bHDTV\b/i',
    ];
    foreach ($sourceMap as $label => $pattern) {
        if (preg_match($pattern, $raw)) {
            $source = $label;
            break;
        }
    }

    $languageNames = [
        'Hindi', 'English', 'Tamil', 'Telugu', 'Malayalam', 'Kannada', 'Punjabi', 'Bengali', 'Marathi',
        'Gujarati', 'Urdu', 'Korean', 'Japanese', 'Spanish', 'French', 'German', 'Italian', 'Portuguese',
        'Russian', 'Arabic', 'Turkish', 'Chinese', 'Indonesian', 'Thai', 'Vietnamese', 'Filipino',
    ];
    $languages = [];
    foreach ($languageNames as $language) {
        if (preg_match('/\b' . preg_quote($language, '/') . '\b/i', $raw)) {
            $languages[] = $language;
        }
    }

    return [
        'title' => $title,
        'year' => $year,
        'kind' => $isSeries ? 'series' : 'movie',
        'quality' => $quality,
        'source' => $source,
        'languages' => $languages,
        'rest' => $rest ?? '',
        'original' => $raw,
    ];
}

/* -------------------------------------------------------------------------
 * Episodes and playable files
 * ---------------------------------------------------------------------- */

function ctg_episode_code(string $name): ?array
{
    if (preg_match('/(?<![A-Za-z0-9])S(\d{1,2})[\s._-]*E(\d{1,3})(?![0-9])/i', $name, $m)) {
        return ['season' => (int)$m[1], 'episode' => (int)$m[2]];
    }
    if (preg_match('/(?<![0-9])(\d{1,2})x(\d{1,3})(?![0-9])/i', $name, $m)) {
        $season = (int)$m[1];
        $episode = (int)$m[2];
        if ($season >= 1 && $season <= 40 && $episode <= 200) {
            return ['season' => $season, 'episode' => $episode];
        }
    }
    return null;
}

/**
 * Walk a title folder and collect every playable file and sibling subtitle.
 * Returns [ok, media, error, scanned_dirs].
 */
function ctg_collect_media(string $titlePath, int $maxDirs = 24, int $maxFiles = 250, ?string $base = null): array
{
    $clean = ctg_safe_path($titlePath);
    if ($clean === null || $clean === '') {
        return ['ok' => false, 'media' => [], 'error' => 'Invalid title path', 'scanned_dirs' => 0];
    }

    $videoExt = ctg_video_extensions();
    $subExt = ctg_subtitle_extensions();
    $queue = [['path' => $clean, 'depth' => 0]];
    $scanned = 0;
    $media = [];
    $subs = [];
    $firstError = '';

    while ($queue && $scanned < $maxDirs) {
        $current = array_shift($queue);
        $scanned++;
        $listing = ctg_fetch_listing($current['path'], null, $base);
        if (!$listing['ok']) {
            if ($current['depth'] === 0) {
                $firstError = $listing['error'] ?: 'Folder not found';
            }
            continue;
        }
        foreach ($listing['items'] as $item) {
            if ($item['is_dir']) {
                if ($current['depth'] < 3) {
                    $queue[] = ['path' => $item['path'], 'depth' => $current['depth'] + 1];
                }
                continue;
            }
            $ext = strtolower($item['ext']);
            $dir = dirname($item['path']);
            $stem = pathinfo($item['name'], PATHINFO_FILENAME);
            if (in_array($ext, $videoExt, true) && count($media) < $maxFiles) {
                $code = ctg_episode_code($item['name']);
                $media[] = [
                    'name' => $item['name'],
                    'path' => $item['path'],
                    'dir' => $dir,
                    'ext' => $ext,
                    'size' => $item['size'],
                    'mtime' => $item['mtime'],
                    'season' => $code['season'] ?? null,
                    'episode' => $code['episode'] ?? null,
                    'subtitles' => [],
                ];
            } elseif (in_array($ext, $subExt, true)) {
                $subs[$dir . '|' . $stem][] = [
                    'name' => $item['name'],
                    'path' => $item['path'],
                    'ext' => $ext,
                ];
            }
        }
    }

    // Attach subtitles with the same folder + stem, then by episode code.
    $byCode = [];
    foreach ($subs as $key => $list) {
        [$subDir, $stem] = explode('|', $key, 2);
        $code = ctg_episode_code($stem . ' ' . $stem);
        if ($code) {
            $byCode[$subDir . '|' . $code['season'] . '|' . $code['episode']] = $list;
        }
    }
    foreach ($media as &$file) {
        $stem = pathinfo($file['name'], PATHINFO_FILENAME);
        $key = $file['dir'] . '|' . $stem;
        if (isset($subs[$key])) {
            $file['subtitles'] = $subs[$key];
        } elseif ($file['season'] !== null && $file['episode'] !== null) {
            $codeKey = $file['dir'] . '|' . $file['season'] . '|' . $file['episode'];
            if (isset($byCode[$codeKey])) {
                $file['subtitles'] = $byCode[$codeKey];
            }
        }
    }
    unset($file);

    usort($media, static function (array $a, array $b): int {
        $aHas = $a['season'] !== null && $a['episode'] !== null;
        $bHas = $b['season'] !== null && $b['episode'] !== null;
        if ($aHas && $bHas) {
            $cmp = [$a['season'], $a['episode']] <=> [$b['season'], $b['episode']];
            if ($cmp !== 0) {
                return $cmp;
            }
        }
        return strnatcasecmp($a['name'], $b['name']);
    });

    return [
        'ok' => $firstError === '',
        'media' => $media,
        'error' => $firstError,
        'scanned_dirs' => $scanned,
    ];
}

/* -------------------------------------------------------------------------
 * Source catalogue index (for search + suggestions)
 * ---------------------------------------------------------------------- */

/**
 * The catalogue cache key changes whenever the enabled shelves, their sources
 * or their paths change, so stale indexes are simply ignored.
 */
function ctg_search_index_cache_id(array $collections): string
{
    $signature = [];
    foreach ($collections as $collection) {
        $signature[] = [
            $collection['slug'], $collection['source'], $collection['base'],
            $collection['path'], $collection['kind'], $collection['label'],
        ];
    }
    return 'catalogue:' . sha1((string)json_encode($signature));
}

function ctg_search_index(bool $fresh = false): array
{
    $collections = ctg_collections();
    if (!$collections) {
        return [];
    }
    $cacheId = ctg_search_index_cache_id($collections);
    if (!$fresh) {
        $cached = ctg_cache_read('index', $cacheId, CTG_INDEX_TTL);
        if (is_array($cached)) {
            return $cached;
        }
    }

    $requests = [];
    foreach ($collections as $slug => $collection) {
        $requests[$slug] = ['path' => $collection['path'], 'base' => $collection['base']];
    }
    $listings = ctg_fetch_listings($requests, CTG_INDEX_TTL);
    $rows = [];
    $seen = [];

    foreach ($collections as $slug => $collection) {
        $listing = $listings[$slug] ?? null;
        if (!$listing || !$listing['ok']) {
            continue;
        }
        foreach ($listing['items'] as $item) {
            $seenKey = $collection['source'] . '|' . $item['path'];
            if (!$item['is_dir'] || isset($seen[$seenKey])) {
                continue;
            }
            // Skip obvious non-title helper folders.
            if (preg_match('/^(AA|App|GAMES|PB|PR|M|Others|MOVIE SERIES)$/i', $item['name'])) {
                continue;
            }
            $seen[$seenKey] = true;
            $parsed = ctg_parse_release($item['name'], $item['path'], $collection['kind']);
            $rows[] = [
                'path' => $item['path'],
                'name' => $item['name'],
                'title' => $parsed['title'],
                'norm' => ctg_norm_title($parsed['title'] . ' ' . $item['name']),
                'title_norm' => ctg_norm_title($parsed['title']),
                'year' => $parsed['year'],
                'kind' => $collection['kind'],
                'collection' => $slug,
                'label' => $collection['label'],
                'source' => $collection['source'],
                'base' => $collection['base'],
                'mtime' => $item['mtime'] ?? 0,
            ];
        }
    }

    // Only replace the cached index when at least one shelf came back.
    if ($rows) {
        ctg_cache_write('index', $cacheId, $rows, CTG_INDEX_TTL);
    }
    return $rows;
}

/**
 * Search the catalogue index. Returns rows with a `_score` key, best first.
 */
function ctg_search_index_query(array $rows, string $query, string $sort = 'relevance'): array
{
    $needle = ctg_norm_title($query);
    if ($needle === '') {
        return [];
    }
    $tokens = array_values(array_filter(explode(' ', $needle), static fn(string $t): bool => $t !== ''));
    $results = [];

    foreach ($rows as $row) {
        $haystack = $row['norm'];
        $titleNorm = $row['title_norm'];
        $allFound = true;
        foreach ($tokens as $token) {
            if (mb_strpos($haystack, $token, 0, 'UTF-8') === false) {
                $allFound = false;
                break;
            }
        }
        if (!$allFound) {
            continue;
        }

        $score = 20;
        if ($titleNorm === $needle) {
            $score += 120;
        } elseif (strpos($titleNorm, $needle) === 0) {
            $score += 80;
        } elseif (preg_match('/\b' . preg_quote($needle, '/') . '\b/u', $titleNorm)) {
            $score += 65;
        } elseif (strpos($titleNorm, $needle) !== false) {
            $score += 45;
        }
        if ($row['year'] && $row['year'] === trim($query)) {
            $score += 25;
        }
        if (($row['year'] ?? '') !== '' && strpos($needle, (string)$row['year']) !== false) {
            $score += 10;
        }
        $row['_score'] = $score;
        $results[] = $row;
    }

    if ($sort === 'az') {
        usort($results, static fn(array $a, array $b): int => strnatcasecmp($a['title'], $b['title']));
    } elseif ($sort === 'za') {
        usort($results, static fn(array $a, array $b): int => strnatcasecmp($b['title'], $a['title']));
    } elseif ($sort === 'recent') {
        usort($results, static function (array $a, array $b): int {
            $cmp = ($b['mtime'] ?? 0) <=> ($a['mtime'] ?? 0);
            return $cmp !== 0 ? $cmp : strnatcasecmp($a['title'], $b['title']);
        });
    } else {
        usort($results, static function (array $a, array $b): int {
            $cmp = $b['_score'] <=> $a['_score'];
            if ($cmp !== 0) {
                return $cmp;
            }
            $lenCmp = mb_strlen($a['title'], 'UTF-8') <=> mb_strlen($b['title'], 'UTF-8');
            return $lenCmp !== 0 ? $lenCmp : strnatcasecmp($a['title'], $b['title']);
        });
    }

    return $results;
}

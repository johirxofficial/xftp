<?php
declare(strict_types=1);

/**
 * Tiny file cache. Every entry stores an expiry timestamp so callers can read
 * stale data as a fallback when the upstream source is down.
 */
function ctg_cache_file(string $group, string $id): string
{
    $group = preg_replace('/[^a-z0-9_-]/i', '', $group) ?: 'general';
    return CTG_CACHE_DIR . '/' . $group . '/' . sha1($id) . '.json';
}

function ctg_cache_read(string $group, string $id, int $ttl): ?array
{
    $entry = ctg_cache_read_entry($group, $id);
    if ($entry === null) {
        return null;
    }
    if (($entry['expires'] ?? 0) >= time()) {
        return $entry['data'] ?? null;
    }
    return null;
}

/**
 * Read a cached entry regardless of age. Returns null when nothing exists.
 */
function ctg_cache_read_entry(string $group, string $id): ?array
{
    $file = ctg_cache_file($group, $id);
    if (!is_file($file)) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') {
        return null;
    }
    $entry = json_decode($raw, true);
    if (!is_array($entry) || !array_key_exists('data', $entry)) {
        return null;
    }
    return $entry;
}

function ctg_cache_read_stale(string $group, string $id): ?array
{
    $entry = ctg_cache_read_entry($group, $id);
    return $entry !== null ? ($entry['data'] ?? null) : null;
}

function ctg_cache_write(string $group, string $id, $data, int $ttl): void
{
    $file = ctg_cache_file($group, $id);
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return;
    }
    $payload = json_encode([
        'expires' => time() + $ttl,
        'cached' => time(),
        'data' => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($payload === false) {
        return;
    }

    // Write to a temporary file first so readers never see half a cache entry.
    $tmp = $file . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, $payload, LOCK_EX) !== false) {
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
        }
    }
}

function ctg_cache_forget(string $group, string $id): void
{
    @unlink(ctg_cache_file($group, $id));
}

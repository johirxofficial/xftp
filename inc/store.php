<?php
declare(strict_types=1);

/* -------------------------------------------------------------------------
 * JSON store for admin-managed data (data/*.json)
 *
 * Files are optional: when one is missing the defaults from inc/config.php
 * are used. Writes are atomic (temp file + rename) and pretty-printed.
 * ---------------------------------------------------------------------- */

function ctg_data_file(string $name): string
{
    $name = preg_replace('/[^a-z0-9_-]/i', '', $name) ?: 'data';
    return CTG_DATA_DIR . '/' . $name . '.json';
}

function ctg_store_exists(string $name): bool
{
    return is_file(ctg_data_file($name));
}

function ctg_store_read(string $name): ?array
{
    $file = ctg_data_file($name);
    if (!is_file($file)) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function ctg_store_write(string $name, array $data): bool
{
    $file = ctg_data_file($name);
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return false;
    }
    // The data folder is inside the web root: make sure it is never servable.
    $guard = $dir . '/.htaccess';
    if (!is_file($guard)) {
        @file_put_contents($guard, "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    }
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }
    $tmp = $file . '.' . getmypid() . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    ctg_store_flush();
    return true;
}

function ctg_store_delete(string $name): bool
{
    $file = ctg_data_file($name);
    ctg_store_flush();
    return !is_file($file) || @unlink($file);
}

/**
 * Forget per-request memoised copies (useful after writes in the same request).
 */
function ctg_store_flush(): void
{
    ctg_store_memo(null);
}

function ctg_store_memo(?string $key = null, $value = null, bool $set = false)
{
    static $memo = [];
    if ($key === null) {
        $memo = [];
        return null;
    }
    if ($set) {
        $memo[$key] = $value;
        return $value;
    }
    return $memo[$key] ?? null;
}

/* -------------------------------------------------------------------------
 * Small validators / formatters shared by admin and store
 * ---------------------------------------------------------------------- */

function ctg_slugify(string $value, string $fallback = 'item', int $max = 50): string
{
    $value = trim($value);
    if ($value !== '' && function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($converted !== false && $converted !== '') {
            $value = $converted;
        }
    }
    $value = strtolower($value);
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    $value = trim($value, '-');
    if (strlen($value) > $max) {
        $value = rtrim(substr($value, 0, $max), '-');
    }
    return $value !== '' ? $value : $fallback;
}

function ctg_is_valid_slug(string $slug, int $min = 2, int $max = 60): bool
{
    return strlen($slug) >= $min && strlen($slug) <= $max && (bool)preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug);
}

/**
 * Accept only plain http/https base URLs with a host and no credentials,
 * query string or fragment. Returns the normalised URL (no trailing slash).
 */
function ctg_normalize_base_url(string $url): ?string
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 300 || preg_match('/\s/', $url)) {
        return null;
    }
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return null;
    }
    $scheme = strtolower((string)$parts['scheme']);
    if ($scheme !== 'http' && $scheme !== 'https') {
        return null;
    }
    if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
        return null;
    }
    $host = (string)$parts['host'];
    if (!preg_match('/^[a-z0-9.\-:\[\]]+$/i', $host)) {
        return null;
    }
    $port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';
    $path = rtrim((string)($parts['path'] ?? ''), '/');
    // Normalise duplicate slashes inside the path.
    $path = preg_replace('~/{2,}~', '/', $path) ?? $path;
    if ($path !== '' && strpos($path, '/') !== 0) {
        $path = '/' . $path;
    }
    if (strpos($path, '..') !== false) {
        return null;
    }
    return $scheme . '://' . $host . $port . $path;
}

/**
 * Accept an http/https URL or a safe same-site relative link for buttons.
 */
function ctg_normalize_link(string $url): ?string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (strlen($url) > 500 || preg_match('/[\x00-\x1F\x7F]/', $url)) {
        return null;
    }
    if (preg_match('~^https?://~i', $url)) {
        return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }
    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)) {
        return null; // no javascript:, data:, mailto: etc. in banners
    }
    if (strpos($url, '//') === 0) {
        return null;
    }
    if (preg_match('/\s/', $url)) {
        return null;
    }
    return $url;
}

function ctg_hex_color(string $value): ?string
{
    $value = trim($value);
    if ($value !== '' && $value[0] !== '#') {
        $value = '#' . $value;
    }
    if (preg_match('/^#([0-9a-fA-F]{3})$/', $value, $m)) {
        $value = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
    }
    return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : null;
}

/* -------------------------------------------------------------------------
 * Settings
 * ---------------------------------------------------------------------- */

function ctg_merge_settings(array $defaults, array $saved): array
{
    $out = $defaults;
    foreach ($defaults as $key => $default) {
        if (!array_key_exists($key, $saved)) {
            continue;
        }
        $value = $saved[$key];
        if (is_array($default)) {
            if (is_array($value)) {
                $out[$key] = ctg_merge_settings($default, $value);
            }
        } elseif (is_bool($default)) {
            $out[$key] = (bool)$value;
        } elseif (is_scalar($value)) {
            $out[$key] = (string)$value;
        }
    }
    return $out;
}

function ctg_settings(bool $fresh = false): array
{
    $memoKey = 'settings';
    if (!$fresh) {
        $cached = ctg_store_memo($memoKey);
        if (is_array($cached)) {
            return $cached;
        }
    }
    $saved = ctg_store_read('settings');
    $settings = ctg_merge_settings(ctg_default_settings(), is_array($saved) ? $saved : []);
    ctg_store_memo($memoKey, $settings, true);
    return $settings;
}

function ctg_settings_save(array $settings): bool
{
    $merged = ctg_merge_settings(ctg_default_settings(), $settings);
    $ok = ctg_store_write('settings', $merged);
    if ($ok) {
        ctg_store_memo('settings', $merged, true);
    }
    return $ok;
}

/**
 * Read a nested setting with dot notation, e.g. ctg_setting('site.name').
 */
function ctg_setting(string $path, $default = null)
{
    $value = ctg_settings();
    foreach (explode('.', $path) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }
    return $value;
}

function ctg_site_name(): string
{
    $name = trim((string)ctg_setting('site.name', ''));
    return $name !== '' ? $name : 'FTP File Hunter';
}

function ctg_site_tagline(): string
{
    return trim((string)ctg_setting('site.tagline', ''));
}

function ctg_site_description(): string
{
    $description = trim((string)ctg_setting('site.description', ''));
    return $description !== '' ? $description : (string)(ctg_default_settings()['site']['description']);
}

/* -------------------------------------------------------------------------
 * Sources
 * ---------------------------------------------------------------------- */

function ctg_sources(bool $enabledOnly = false, bool $fresh = false): array
{
    $memoKey = 'sources';
    $sources = ctg_store_memo($memoKey);
    if ($fresh || !is_array($sources)) {
        $saved = ctg_store_read('sources');
        $raw = is_array($saved) ? $saved : ctg_default_sources();
        $sources = [];
        $seen = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = ctg_slugify((string)($row['id'] ?? ''), '', 40);
            $base = ctg_normalize_base_url((string)($row['base_url'] ?? ''));
            if ($id === '' || $base === null || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $label = trim((string)($row['label'] ?? ''));
            $sources[] = [
                'id' => $id,
                'label' => $label !== '' ? $label : $id,
                'base_url' => $base,
                'enabled' => !array_key_exists('enabled', $row) || (bool)$row['enabled'],
                'note' => trim((string)($row['note'] ?? '')),
            ];
        }
        if (!$sources) {
            // Never leave the site without a usable source definition.
            foreach (ctg_default_sources() as $row) {
                $row['base_url'] = ctg_normalize_base_url((string)$row['base_url']) ?? CTG_BASE_URL;
                $sources[] = $row;
            }
        }
        ctg_store_memo($memoKey, $sources, true);
    }
    if ($enabledOnly) {
        return array_values(array_filter($sources, static fn(array $s): bool => !empty($s['enabled'])));
    }
    return $sources;
}

function ctg_source(string $id, bool $includeDisabled = true): ?array
{
    foreach (ctg_sources(false, true) as $source) {
        if ($source['id'] === $id) {
            if (!$includeDisabled && empty($source['enabled'])) {
                return null;
            }
            return $source;
        }
    }
    return null;
}

function ctg_fallback_source(): array
{
    return ['id' => 'default', 'label' => 'File server', 'base_url' => CTG_BASE_URL, 'enabled' => true, 'note' => ''];
}

/**
 * First enabled source; falls back to a synthetic source so direct links keep
 * working even if every source is switched off.
 */
function ctg_default_source(): array
{
    $enabled = ctg_sources(true);
    return $enabled ? $enabled[0] : ctg_fallback_source();
}

function ctg_default_source_id(): string
{
    return (string)ctg_default_source()['id'];
}

function ctg_default_source_base(): string
{
    return (string)ctg_default_source()['base_url'];
}

/* -------------------------------------------------------------------------
 * Shelves / collections
 * ---------------------------------------------------------------------- */

function ctg_shelves(bool $enabledOnly = false, bool $fresh = false): array
{
    $memoKey = 'shelves';
    $shelves = ctg_store_memo($memoKey);
    if ($fresh || !is_array($shelves)) {
        $saved = ctg_store_read('shelves');
        $raw = is_array($saved) ? $saved : ctg_default_shelves();
        $shelves = [];
        $seen = [];
        $order = 0;
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = ctg_slugify((string)($row['id'] ?? ''), '', 40);
            if ($id === '' || isset($seen[$id])) {
                continue;
            }
            $path = ctg_clean_path((string)($row['path'] ?? ''));
            if ($path === '' || ctg_safe_path($path) === null) {
                continue;
            }
            $seen[$id] = true;
            $label = trim((string)($row['label'] ?? ''));
            $title = trim((string)($row['title'] ?? ''));
            $shelves[] = [
                'id' => $id,
                'label' => $label !== '' ? $label : ucfirst($id),
                'title' => $title !== '' ? $title : ($label !== '' ? $label : ucfirst($id)),
                'path' => $path,
                'kind' => ($row['kind'] ?? 'movie') === 'series' ? 'series' : 'movie',
                'source' => (string)($row['source'] ?? ''),
                'blurb' => trim((string)($row['blurb'] ?? '')),
                'sort' => (int)($row['sort'] ?? ($order + 1)),
                'enabled' => !array_key_exists('enabled', $row) || (bool)$row['enabled'],
                '_order' => $order++,
            ];
        }
        usort($shelves, static function (array $a, array $b): int {
            $cmp = $a['sort'] <=> $b['sort'];
            return $cmp !== 0 ? $cmp : $a['_order'] <=> $b['_order'];
        });
        foreach ($shelves as &$shelf) {
            unset($shelf['_order']);
        }
        unset($shelf);
        ctg_store_memo($memoKey, $shelves, true);
    }
    if ($enabledOnly) {
        return array_values(array_filter($shelves, static fn(array $s): bool => !empty($s['enabled'])));
    }
    return $shelves;
}

function ctg_shelves_save(array $shelves): bool
{
    $clean = [];
    $order = 0;
    foreach ($shelves as $shelf) {
        if (!is_array($shelf) || empty($shelf['id'])) {
            continue;
        }
        $clean[] = [
            'id' => (string)$shelf['id'],
            'label' => (string)($shelf['label'] ?? ''),
            'title' => (string)($shelf['title'] ?? ''),
            'path' => (string)($shelf['path'] ?? ''),
            'kind' => ($shelf['kind'] ?? 'movie') === 'series' ? 'series' : 'movie',
            'source' => (string)($shelf['source'] ?? ''),
            'blurb' => (string)($shelf['blurb'] ?? ''),
            'sort' => (int)($shelf['sort'] ?? (++$order)),
            'enabled' => !empty($shelf['enabled']),
        ];
    }
    $ok = ctg_store_write('shelves', $clean);
    if ($ok) {
        ctg_store_memo('shelves', null, true);
    }
    return $ok;
}

function ctg_sources_save(array $sources): bool
{
    $clean = [];
    foreach ($sources as $source) {
        if (!is_array($source) || empty($source['id'])) {
            continue;
        }
        $clean[] = [
            'id' => (string)$source['id'],
            'label' => (string)($source['label'] ?? ''),
            'base_url' => (string)($source['base_url'] ?? ''),
            'enabled' => !empty($source['enabled']),
            'note' => (string)($source['note'] ?? ''),
        ];
    }
    $ok = ctg_store_write('sources', $clean);
    if ($ok) {
        ctg_store_memo('sources', null, true);
    }
    return $ok;
}

/**
 * Turn a shelf row into a public collection with its resolved source base.
 */
function ctg_build_collection(array $shelf, array $source): array
{
    static $autoIndex = [];
    $sort = (int)$shelf['sort'];
    $index = str_pad((string)max(1, $sort), 2, '0', STR_PAD_LEFT);
    return [
        'slug' => (string)$shelf['id'],
        'id' => (string)$shelf['id'],
        'label' => (string)$shelf['label'],
        'title' => (string)$shelf['title'],
        'path' => (string)$shelf['path'],
        'kind' => ($shelf['kind'] ?? 'movie') === 'series' ? 'series' : 'movie',
        'blurb' => (string)$shelf['blurb'],
        'sort' => $sort,
        'index' => $index,
        'source' => (string)$source['id'],
        'source_label' => (string)$source['label'],
        'base' => (string)$source['base_url'],
        'enabled' => !empty($shelf['enabled']),
    ];
}

/**
 * Enabled shelves whose source is also enabled, keyed by slug in display order.
 */
function ctg_collections(): array
{
    $memoKey = 'collections';
    $cached = ctg_store_memo($memoKey);
    if (is_array($cached)) {
        return $cached;
    }
    $sources = [];
    foreach (ctg_sources(false) as $source) {
        $sources[$source['id']] = $source;
    }
    $out = [];
    foreach (ctg_shelves(true) as $shelf) {
        $source = $sources[$shelf['source']] ?? null;
        if ($source === null || empty($source['enabled'])) {
            continue;
        }
        $collection = ctg_build_collection($shelf, $source);
        $out[$collection['slug']] = $collection;
    }
    ctg_store_memo($memoKey, $out, true);
    return $out;
}

/**
 * Every shelf with a usable source, enabled or not. Used by admin screens.
 */
function ctg_all_collections(): array
{
    $sources = [];
    foreach (ctg_sources(false) as $source) {
        $sources[$source['id']] = $source;
    }
    $out = [];
    foreach (ctg_shelves(false) as $shelf) {
        $source = $sources[$shelf['source']] ?? null;
        if ($source === null) {
            $source = ctg_fallback_source();
        }
        $collection = ctg_build_collection($shelf, $source);
        $out[$collection['slug']] = $collection;
    }
    return $out;
}

function ctg_collection(string $slug): ?array
{
    $collections = ctg_collections();
    return $collections[$slug] ?? null;
}

/**
 * Find the shelf a source path belongs to. When $sourceId is given only
 * shelves on that source are considered. The most specific path wins.
 */
function ctg_collection_for_path(string $path, ?string $sourceId = null): ?array
{
    $path = ctg_clean_path($path);
    if ($path === '') {
        return null;
    }
    $matches = [];
    foreach (ctg_collections() as $collection) {
        if ($sourceId !== null && $sourceId !== '' && $collection['source'] !== $sourceId) {
            continue;
        }
        $base = $collection['path'];
        if ($path === $base || strpos($path, $base . '/') === 0) {
            $matches[] = $collection;
        }
    }
    if (!$matches) {
        return null;
    }
    usort($matches, static fn(array $a, array $b): int => strlen($b['path']) <=> strlen($a['path']));
    return $matches[0];
}

/**
 * Resolve the source for a public request.
 *
 * - When $sourceId is supplied it must be an enabled source, else null.
 * - Otherwise the shelf that owns $pathHint decides.
 * - Otherwise the first enabled source is used.
 */
function ctg_resolve_source(string $sourceId = '', string $pathHint = ''): ?array
{
    $enabled = ctg_sources(true);
    if (!$enabled) {
        return null;
    }
    $sourceId = trim($sourceId);
    if ($sourceId !== '') {
        foreach ($enabled as $source) {
            if ($source['id'] === $sourceId) {
                return $source;
            }
        }
        return null;
    }
    if ($pathHint !== '') {
        $collection = ctg_collection_for_path($pathHint);
        if ($collection !== null) {
            foreach ($enabled as $source) {
                if ($source['id'] === $collection['source']) {
                    return $source;
                }
            }
        }
    }
    return $enabled[0];
}

/* -------------------------------------------------------------------------
 * Public pages
 * ---------------------------------------------------------------------- */

function ctg_pages_normalize(array $raw): array
{
    $pages = [];
    $seen = [];
    $order = 0;
    foreach ($raw as $row) {
        if (!is_array($row)) {
            continue;
        }
        $slug = ctg_slugify((string)($row['slug'] ?? ''), '', 60);
        if ($slug === '' || isset($seen[$slug])) {
            continue;
        }
        $title = trim((string)($row['title'] ?? ''));
        if ($title === '') {
            continue;
        }
        $seen[$slug] = true;
        $pages[] = [
            'slug' => $slug,
            'title' => $title,
            'type' => ($row['type'] ?? 'content') === 'request' ? 'request' : 'content',
            'lede' => trim((string)($row['lede'] ?? '')),
            'body' => (string)($row['body'] ?? ''),
            'published' => !array_key_exists('published', $row) || (bool)$row['published'],
            'show_footer' => !array_key_exists('show_footer', $row) || (bool)$row['show_footer'],
            'sort' => (int)($row['sort'] ?? ($order + 1)),
            'updated_at' => (int)($row['updated_at'] ?? 0),
            '_order' => $order++,
        ];
    }
    usort($pages, static function (array $a, array $b): int {
        $cmp = $a['sort'] <=> $b['sort'];
        if ($cmp !== 0) {
            return $cmp;
        }
        $cmp = $a['_order'] <=> $b['_order'];
        return $cmp !== 0 ? $cmp : strcasecmp($a['title'], $b['title']);
    });
    $now = time();
    foreach ($pages as &$page) {
        unset($page['_order']);
        if ($page['updated_at'] <= 0) {
            $page['updated_at'] = $now;
        }
    }
    unset($page);
    return $pages;
}

/**
 * All pages sorted by order. When $publishedOnly is true unpublished pages
 * are left out (the public site) – admin screens pass false.
 */
function ctg_pages(bool $publishedOnly = true, bool $fresh = false): array
{
    $memoKey = 'pages';
    $pages = ctg_store_memo($memoKey);
    if ($fresh || !is_array($pages)) {
        $saved = ctg_store_read('pages');
        $raw = is_array($saved) ? $saved : ctg_default_pages();
        $pages = ctg_pages_normalize($raw);
        ctg_store_memo($memoKey, $pages, true);
    }
    if ($publishedOnly) {
        return array_values(array_filter($pages, static fn(array $p): bool => !empty($p['published'])));
    }
    return $pages;
}

function ctg_pages_save(array $pages): bool
{
    $clean = [];
    foreach ($pages as $page) {
        if (!is_array($page) || empty($page['slug'])) {
            continue;
        }
        $clean[] = [
            'slug' => (string)$page['slug'],
            'title' => (string)($page['title'] ?? ''),
            'type' => ($page['type'] ?? 'content') === 'request' ? 'request' : 'content',
            'lede' => (string)($page['lede'] ?? ''),
            'body' => (string)($page['body'] ?? ''),
            'published' => !empty($page['published']),
            'show_footer' => !empty($page['show_footer']),
            'sort' => (int)($page['sort'] ?? 0),
            'updated_at' => (int)($page['updated_at'] ?? time()),
        ];
    }
    $ok = ctg_store_write('pages', $clean);
    if ($ok) {
        ctg_store_memo('pages', null, true);
    }
    return $ok;
}

function ctg_page(string $slug, bool $publishedOnly = true, bool $fresh = false): ?array
{
    $slug = strtolower(trim($slug));
    if ($slug === '') {
        return null;
    }
    foreach (ctg_pages($publishedOnly, $fresh) as $page) {
        if ($page['slug'] === $slug) {
            return $page;
        }
    }
    return null;
}

function ctg_footer_pages(): array
{
    return array_values(array_filter(
        ctg_pages(true),
        static fn(array $p): bool => !empty($p['show_footer'])
    ));
}

/* -------------------------------------------------------------------------
 * Title requests (public "Request a title" form → admin inbox)
 * ---------------------------------------------------------------------- */

function ctg_requests(bool $fresh = false): array
{
    $memoKey = 'requests';
    $requests = ctg_store_memo($memoKey);
    if ($fresh || !is_array($requests)) {
        $saved = ctg_store_read('requests');
        $requests = [];
        if (is_array($saved)) {
            foreach ($saved as $row) {
                if (!is_array($row) || empty($row['title'])) {
                    continue;
                }
                $requests[] = [
                    'id' => (string)($row['id'] ?? ''),
                    'title' => (string)$row['title'],
                    'note' => (string)($row['note'] ?? ''),
                    'contact' => (string)($row['contact'] ?? ''),
                    'status' => ($row['status'] ?? 'new') === 'done' ? 'done' : 'new',
                    'created_at' => (int)($row['created_at'] ?? 0),
                    'ip_hash' => (string)($row['ip_hash'] ?? ''),
                ];
            }
        }
        ctg_store_memo($memoKey, $requests, true);
    }
    return $requests;
}

function ctg_requests_save(array $requests): bool
{
    $clean = [];
    foreach ($requests as $row) {
        if (!is_array($row) || empty($row['title'])) {
            continue;
        }
        $clean[] = [
            'id' => (string)($row['id'] ?? ''),
            'title' => (string)$row['title'],
            'note' => (string)($row['note'] ?? ''),
            'contact' => (string)($row['contact'] ?? ''),
            'status' => ($row['status'] ?? 'new') === 'done' ? 'done' : 'new',
            'created_at' => (int)($row['created_at'] ?? 0),
            'ip_hash' => (string)($row['ip_hash'] ?? ''),
        ];
    }
    $ok = ctg_store_write('requests', $clean);
    if ($ok) {
        ctg_store_memo('requests', null, true);
    }
    return $ok;
}

function ctg_requests_add(string $title, string $note, string $contact, string $ipHash): bool
{
    $requests = ctg_requests(true);
    $requests[] = [
        'id' => bin2hex(random_bytes(6)),
        'title' => $title,
        'note' => $note,
        'contact' => $contact,
        'status' => 'new',
        'created_at' => time(),
        'ip_hash' => $ipHash,
    ];
    // Keep the inbox bounded: drop the oldest entries beyond 500.
    if (count($requests) > 500) {
        $requests = array_slice($requests, -500);
    }
    return ctg_requests_save($requests);
}

function ctg_new_requests_count(): int
{
    $count = 0;
    foreach (ctg_requests() as $request) {
        if ($request['status'] === 'new') {
            $count++;
        }
    }
    return $count;
}

/* -------------------------------------------------------------------------
 * Appearance helpers
 * ---------------------------------------------------------------------- */

function ctg_active_palette(): array
{
    $palettes = ctg_palettes();
    $key = (string)ctg_setting('appearance.palette', 'warm');
    return $palettes[$key] ?? $palettes['warm'];
}

function ctg_active_palette_key(): string
{
    $palettes = ctg_palettes();
    $key = (string)ctg_setting('appearance.palette', 'warm');
    return isset($palettes[$key]) ? $key : 'warm';
}

/**
 * Effective accent colour (custom setting or the palette default).
 */
function ctg_accent_hex(): string
{
    $custom = ctg_hex_color((string)ctg_setting('appearance.accent', ''));
    if ($custom !== null) {
        return $custom;
    }
    $palette = ctg_active_palette();
    return ctg_hex_color((string)($palette['accent'] ?? '#e3a64a')) ?? '#e3a64a';
}

/**
 * @return array{0:int,1:int,2:int}|null
 */
function ctg_hex_to_rgb(string $hex): ?array
{
    $hex = ctg_hex_color($hex);
    if ($hex === null) {
        return null;
    }
    return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
}

function ctg_luminance(string $hex): float
{
    $rgb = ctg_hex_to_rgb($hex);
    if ($rgb === null) {
        return 0.0;
    }
    return (0.299 * $rgb[0] + 0.587 * $rgb[1] + 0.114 * $rgb[2]) / 255;
}

function ctg_active_accent_ink(): string
{
    return ctg_luminance(ctg_accent_hex()) > 0.5 ? '#14120f' : '#f8f4ec';
}

/**
 * Inline style block carrying the chosen palette, accent and display font.
 * Returned as a complete <style> element (safe: all values validated).
 */
function ctg_theme_style(): string
{
    $palette = ctg_active_palette();
    $vars = $palette['vars'] ?? [];
    $accent = ctg_accent_hex();
    $rgb = ctg_hex_to_rgb($accent) ?? [227, 166, 74];
    $vars['--accent'] = $accent;
    $vars['--accent-soft'] = 'rgba(' . $rgb[0] . ', ' . $rgb[1] . ', ' . $rgb[2] . ', 0.12)';
    $vars['--accent-line'] = 'rgba(' . $rgb[0] . ', ' . $rgb[1] . ', ' . $rgb[2] . ', 0.42)';
    $vars['--accent-ink'] = ctg_active_accent_ink();
    $vars['--accent-rgb'] = $rgb[0] . ' ' . $rgb[1] . ' ' . $rgb[2];

    if ((string)ctg_setting('appearance.display_font', 'serif') === 'sans') {
        $vars['--font-serif'] = "'Instrument Sans', 'Segoe UI', system-ui, -apple-system, sans-serif";
    }

    $css = ':root{';
    foreach ($vars as $name => $value) {
        if (!preg_match('/^--[a-z0-9-]+$/', (string)$name)) {
            continue;
        }
        $css .= $name . ':' . str_replace(['<', '>', '{', '}', ';'], '', (string)$value) . ';';
    }
    $css .= '}';
    return '<style id="ctg-theme">' . $css . '</style>';
}

function ctg_theme_color(): string
{
    $palette = ctg_active_palette();
    return (string)($palette['vars']['--bg'] ?? '#161513');
}

/* -------------------------------------------------------------------------
 * Site chrome helpers (brand, navigation, featured shelf)
 * ---------------------------------------------------------------------- */

/**
 * Brand mark: the cue symbol, or a custom logo image when one is configured.
 */
function ctg_logo_html(int $size = 22, string $class = 'brand__mark'): string
{
    $image = ctg_normalize_link((string)ctg_setting('site.logo_image', ''));
    if ((string)ctg_setting('site.logo', 'cue') === 'image' && $image !== null && $image !== '' && preg_match('~^https?://~i', $image)) {
        return '<img class="brand__logo" src="' . e($image) . '" alt="" width="' . $size . '" height="' . $size . '" decoding="async">';
    }
    return ctg_cue($size, $class);
}

/**
 * First enabled collection of a given kind, in display order.
 */
function ctg_primary_collection(string $kind): ?array
{
    foreach (ctg_collections() as $collection) {
        if (($collection['kind'] ?? 'movie') === $kind) {
            return $collection;
        }
    }
    return null;
}

/**
 * The shelf the home page leads with: the one picked in Appearance, else the
 * original English shelf, else the first film shelf, else anything enabled.
 */
function ctg_featured_collection(): ?array
{
    $collections = ctg_collections();
    if (!$collections) {
        return null;
    }
    $preferred = (string)ctg_setting('home.featured_shelf', '');
    if ($preferred !== '' && isset($collections[$preferred])) {
        return $collections[$preferred];
    }
    if (isset($collections['english'])) {
        return $collections['english'];
    }
    foreach ($collections as $collection) {
        if (($collection['kind'] ?? 'movie') === 'movie') {
            return $collection;
        }
    }
    return reset($collections) ?: null;
}

/**
 * Primary navigation, built from whichever shelves are enabled.
 */
function ctg_nav_items(): array
{
    $collections = ctg_collections();
    $film = null;
    $series = null;
    foreach ($collections as $collection) {
        if ($collection['kind'] === 'movie' && $film === null) {
            $film = $collection;
        }
        if ($collection['kind'] === 'series' && $series === null) {
            $series = $collection;
        }
    }
    $featured = ctg_featured_collection();
    if ($featured !== null && $featured['kind'] === 'movie') {
        $film = $featured;
    }

    $items = [];
    if ($film !== null) {
        $items['films'] = ['label' => 'Films', 'href' => ctg_browse_url($film['slug'])];
    }
    if ($series !== null) {
        $items['series'] = ['label' => 'Series', 'href' => ctg_browse_url($series['slug'])];
    }
    if ($collections) {
        $items['collections'] = ['label' => 'Collections', 'href' => 'index.php#collections'];
    }
    $items['mylist'] = ['label' => 'My list', 'href' => 'my-list.php', 'count' => true];
    return $items;
}

/**
 * Which primary navigation entry a collection belongs to.
 */
function ctg_nav_key_for_collection(?array $collection): string
{
    if ($collection === null) {
        return '';
    }
    $items = ctg_nav_items();
    $href = ctg_browse_url((string)$collection['slug']);
    foreach (['films', 'series'] as $key) {
        if (isset($items[$key]) && $items[$key]['href'] === $href) {
            return $key;
        }
    }
    return 'collections';
}

/* -------------------------------------------------------------------------
 * Cache maintenance
 * ---------------------------------------------------------------------- */

function ctg_cache_group_labels(): array
{
    return [
        'listing' => 'Directory listings',
        'index' => 'Search index',
        'meta' => 'Film metadata',
        'subtitles' => 'Subtitles',
    ];
}

function ctg_cache_stats(): array
{
    $stats = [];
    foreach (ctg_cache_group_labels() as $group => $label) {
        $dir = CTG_CACHE_DIR . '/' . $group;
        $files = 0;
        $bytes = 0;
        if (is_dir($dir)) {
            $entries = @scandir($dir) ?: [];
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..' || $entry[0] === '.') {
                    continue;
                }
                $file = $dir . '/' . $entry;
                if (is_file($file)) {
                    $files++;
                    $bytes += (int)@filesize($file);
                }
            }
        }
        $stats[$group] = ['label' => $label, 'files' => $files, 'bytes' => $bytes];
    }
    return $stats;
}

/**
 * Delete cached files. $target: all | listings | meta | subtitles.
 * The deny-all .htaccess file inside cache/ is left alone.
 */
function ctg_cache_clear(string $target = 'all'): int
{
    $map = [
        'all' => ['listing', 'index', 'meta', 'subtitles'],
        'listings' => ['listing'],
        'index' => ['index'],
        'meta' => ['meta'],
        'subtitles' => ['subtitles'],
    ];
    $groups = $map[$target] ?? $map['all'];
    $deleted = 0;
    foreach ($groups as $group) {
        $dir = CTG_CACHE_DIR . '/' . $group;
        if (!is_dir($dir)) {
            continue;
        }
        $entries = @scandir($dir) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.') {
                continue;
            }
            $file = $dir . '/' . $entry;
            if (is_file($file) && @unlink($file)) {
                $deleted++;
            }
        }
    }
    return $deleted;
}

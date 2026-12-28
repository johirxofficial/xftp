<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

ctg_admin_require();

$fresh = isset($_GET['check']);
$allSources = ctg_sources(false, true);
$enabledSources = array_values(array_filter($allSources, static fn(array $s): bool => !empty($s['enabled'])));
$allShelves = ctg_shelves(false, true);
$enabledShelves = array_values(array_filter($allShelves, static fn(array $s): bool => !empty($s['enabled'])));
$allPages = ctg_pages(false, true);
$publishedPages = array_values(array_filter($allPages, static fn(array $p): bool => !empty($p['published'])));
$requests = ctg_requests(true);
$newRequests = 0;
foreach ($requests as $request) {
    if ($request['status'] === 'new') {
        $newRequests++;
    }
}
$cacheStats = ctg_cache_stats();
$cacheFiles = 0;
$cacheBytes = 0;
foreach ($cacheStats as $stat) {
    $cacheFiles += (int)$stat['files'];
    $cacheBytes += (int)$stat['bytes'];
}

$collections = ctg_collections();
$featured = ctg_featured_collection();
$palette = ctg_active_palette();
$accentHex = ctg_accent_hex();
$homeToggles = [
    'show_hero' => 'Hero',
    'show_continue' => 'Continue watching',
    'show_recent' => 'Recently added',
    'show_series' => 'New series',
    'show_shelves' => 'Shelves index',
    'show_top' => 'Top shelf',
];
$enabledToggleLabels = [];
foreach ($homeToggles as $key => $label) {
    if ((bool)ctg_setting('home.' . $key, true)) {
        $enabledToggleLabels[] = $label;
    }
}

// Fresh or cached root listing for every enabled source.
$health = [];
foreach ($enabledSources as $source) {
    $startedAt = microtime(true);
    $listing = ctg_fetch_listing('', null, $source['base_url'], $fresh);
    $health[$source['id']] = [
        'ok' => !empty($listing['ok']),
        'error' => (string)($listing['error'] ?? ''),
        'dirs' => 0,
        'files' => 0,
        'from_cache' => !empty($listing['from_cache']),
        'stale' => !empty($listing['stale']),
        'elapsed' => microtime(true) - $startedAt,
    ];
    foreach (($listing['items'] ?? []) as $item) {
        if (!empty($item['is_dir'])) {
            $health[$source['id']]['dirs']++;
        } else {
            $health[$source['id']]['files']++;
        }
    }
}

$recentRequests = $requests;
usort($recentRequests, static function (array $a, array $b): int {
    $cmp = ($b['status'] === 'new' ? 1 : 0) <=> ($a['status'] === 'new' ? 1 : 0);
    return $cmp !== 0 ? $cmp : ($b['created_at'] <=> $a['created_at']);
});
$recentRequests = array_slice($recentRequests, 0, 5);

$actions = '<a class="btn btn--secondary btn--sm" href="index.php?check=1">' . ctg_icon('refresh', 15) . '<span>' . ($fresh ? 'Check sources again' : 'Check sources now') . '</span></a>'
    . '<a class="btn btn--primary btn--sm" href="shelves.php?new=1">' . ctg_icon('plus', 15) . '<span>Add shelf</span></a>';

ctg_admin_head('Dashboard', 'index', 'A quick look at what is live, what needs attention, and what visitors are asking for.', $actions);
?>
<div class="stat-grid">
    <a class="stat-card" href="sources.php">
        <span class="stat-card__label">Sources</span>
        <span class="stat-card__value"><?= count($enabledSources) ?> / <?= count($allSources) ?></span>
        <span class="stat-card__meta">Enabled file servers</span>
    </a>
    <a class="stat-card" href="shelves.php">
        <span class="stat-card__label">Shelves</span>
        <span class="stat-card__value"><?= count($collections) ?> / <?= count($allShelves) ?></span>
        <span class="stat-card__meta"><?= count($enabledShelves) ?> switched on, <?= count($allShelves) - count($enabledShelves) ?> off</span>
    </a>
    <a class="stat-card" href="requests.php">
        <span class="stat-card__label">Requests</span>
        <span class="stat-card__value"><?= $newRequests ?></span>
        <span class="stat-card__meta">New of <?= count($requests) ?> total</span>
    </a>
    <a class="stat-card" href="cache.php">
        <span class="stat-card__label">Cache</span>
        <span class="stat-card__value"><?= number_format($cacheFiles) ?></span>
        <span class="stat-card__meta"><?= e(ctg_format_bytes($cacheBytes)) ?> on disk · <?= count($publishedPages) ?> published pages</span>
    </a>
</div>

<section class="panel" aria-labelledby="health-title">
    <div class="panel__head">
        <div>
            <h2 class="panel__title" id="health-title">Sources at a glance</h2>
            <p class="panel__hint">Each enabled source is asked for its root folder listing.<?= $fresh ? ' These figures are fresh from the servers.' : ' Results may come from the listing cache; use “Check sources now” to bypass it.' ?></p>
        </div>
    </div>

    <?php if (!$enabledSources): ?>
        <div class="admin-empty">No source is enabled, so visitors cannot browse or play anything. Switch one on under <a href="sources.php">Sources</a>.</div>
    <?php else: ?>
        <div class="source-cards">
            <?php foreach ($enabledSources as $source): ?>
                <?php $h = $health[$source['id']]; ?>
                <article class="source-card">
                    <div class="source-card__top">
                        <span class="source-card__name"><?= e($source['label']) ?></span>
                        <?php if ($h['ok'] && !$h['stale']): ?>
                            <span class="badge badge--ok"><?= $h['from_cache'] ? 'Online · cached' : 'Online' ?></span>
                        <?php elseif ($h['ok'] && $h['stale']): ?>
                            <span class="badge badge--info">Stale copy</span>
                        <?php else: ?>
                            <span class="badge badge--err">Unreachable</span>
                        <?php endif; ?>
                    </div>
                    <span class="source-card__url"><?= e($source['base_url']) ?></span>
                    <span class="source-card__meta">
                        <?php if ($h['ok']): ?>
                            Root listing: <?= (int)$h['dirs'] ?> folders, <?= (int)$h['files'] ?> files<?= $h['from_cache'] ? '' : ' · answered in ' . e(number_format($h['elapsed'], 2)) . ' s' ?>.
                            <?= e((string)count($collections)) ?> live shelves point at sources overall.
                        <?php else: ?>
                            <?= e($h['error'] !== '' ? $h['error'] : 'The server did not return a directory listing.') ?>
                        <?php endif; ?>
                    </span>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<div class="admin-grid">
    <section class="panel" aria-labelledby="live-title">
        <div class="panel__head">
            <div>
                <h2 class="panel__title" id="live-title">What visitors see right now</h2>
                <p class="panel__hint">Pulled from the saved settings, sources and shelves.</p>
            </div>
            <a class="text-link" href="appearance.php">Edit appearance <?= ctg_icon('arrow-right', 15) ?></a>
        </div>
        <dl class="meta-list">
            <dt>Site name</dt>
            <dd><?= e(ctg_site_name()) ?></dd>
            <dt>Tagline</dt>
            <dd><?= ctg_site_tagline() !== '' ? e(ctg_site_tagline()) : '<span class="admin-lede">Not set</span>' ?></dd>
            <dt>Featured shelf</dt>
            <dd><?= $featured ? e($featured['title']) . ' <span class="badge">' . e($featured['kind'] === 'series' ? 'Series' : 'Film') . '</span> <span class="badge badge--info">' . e($featured['source_label']) . '</span>' : 'None enabled' ?></dd>
            <dt>Palette</dt>
            <dd><span class="color-row"><span class="color-swatch" style="background: <?= e($accentHex) ?>"></span><?= e($palette['label'] ?? 'Warm charcoal') ?> · accent <?= e($accentHex) ?> · <?= e(ctg_setting('appearance.display_font', 'serif')) ?> display</span></dd>
            <dt>Announcement</dt>
            <dd><?= ctg_setting('appearance.announcement_enabled', false) && trim((string)ctg_setting('appearance.announcement_text', '')) !== '' ? e(ctg_setting('appearance.announcement_text', '')) : 'Off' ?></dd>
            <dt>Home sections</dt>
            <dd><?= $enabledToggleLabels ? e(implode(', ', $enabledToggleLabels)) : 'All sections hidden' ?></dd>
            <dt>Public pages</dt>
            <dd><?= count($publishedPages) ?> published, <?= count($allPages) - count($publishedPages) ?> draft</dd>
        </dl>
        <div class="btn-row" style="margin-top: 18px">
            <a class="btn btn--secondary btn--sm" href="sources.php"><?= ctg_icon('globe', 15) ?><span>Sources</span></a>
            <a class="btn btn--secondary btn--sm" href="shelves.php"><?= ctg_icon('layers', 15) ?><span>Shelves</span></a>
            <a class="btn btn--secondary btn--sm" href="pages.php"><?= ctg_icon('file-text', 15) ?><span>Pages</span></a>
            <a class="btn btn--secondary btn--sm" href="cache.php"><?= ctg_icon('refresh', 15) ?><span>Cache</span></a>
        </div>
    </section>

    <section class="panel" aria-labelledby="recent-requests-title">
        <div class="panel__head">
            <div>
                <h2 class="panel__title" id="recent-requests-title">Latest requests</h2>
                <p class="panel__hint">Notes left through the public request form.</p>
            </div>
            <a class="text-link" href="requests.php">Inbox <?= ctg_icon('arrow-right', 15) ?></a>
        </div>
        <?php if (!$recentRequests): ?>
            <div class="admin-empty">No requests yet. When visitors use the request page, they will show up here.</div>
        <?php else: ?>
            <div class="request-list">
                <?php foreach ($recentRequests as $request): ?>
                    <div class="request-item<?= $request['status'] === 'new' ? ' is-new' : '' ?>" style="padding: 12px 14px">
                        <div>
                            <div class="request-item__head">
                                <span class="request-item__title"><?= e($request['title']) ?></span>
                                <span class="badge <?= $request['status'] === 'new' ? 'badge--ok' : 'badge--off' ?>"><?= $request['status'] === 'new' ? 'New' : 'Done' ?></span>
                            </div>
                            <div class="request-item__meta"><?= e(date('j M Y, H:i', (int)$request['created_at'])) ?> UTC</div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php
ctg_admin_foot();

<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

ctg_admin_require();

$targetLabels = [
    'all' => 'everything',
    'listings' => 'directory listings',
    'index' => 'search index',
    'meta' => 'film metadata',
    'subtitles' => 'subtitles',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ctg_csrf_require();
    if ((string)($_POST['action'] ?? '') === 'clear') {
        $target = (string)($_POST['target'] ?? 'all');
        if (!isset($targetLabels[$target])) {
            $target = 'all';
        }
        $deleted = ctg_cache_clear($target);
        if ($deleted > 0) {
            ctg_flash('ok', 'Cleared ' . $deleted . ' cached file' . ($deleted === 1 ? '' : 's') . ' (' . $targetLabels[$target] . '). It rebuilds on the next visit.');
        } else {
            ctg_flash('info', 'There was nothing cached for ' . $targetLabels[$target] . '.');
        }
    }
    header('Location: cache.php', true, 303);
    exit;
}

$stats = ctg_cache_stats();
$totalFiles = 0;
$totalBytes = 0;
foreach ($stats as $stat) {
    $totalFiles += (int)$stat['files'];
    $totalBytes += (int)$stat['bytes'];
}

$ttlNotes = [
    'listing' => 'Folder listings. Kept for 10 minutes, with stale copies used if a source is briefly down.',
    'index' => 'The search and suggestion catalogue built from every visible shelf.',
    'meta' => 'Ratings, plots, posters and backdrops from Cinemeta, MetaHub and TVmaze. Hits last 30 days, misses 6 hours.',
    'subtitles' => 'Subtitle files converted to WebVTT. Kept for 7 days.',
];

ctg_admin_head('Cache', 'cache', 'Listings, metadata and subtitles are cached on disk to keep pages fast and spare the sources. Clearing is always safe — everything rebuilds on demand.');
?>
<div class="stat-grid">
    <?php foreach ($stats as $group => $stat): ?>
        <div class="stat-card">
            <span class="stat-card__label"><?= e($stat['label']) ?></span>
            <span class="stat-card__value"><?= number_format((int)$stat['files']) ?></span>
            <span class="stat-card__meta"><?= e(ctg_format_bytes((int)$stat['bytes'])) ?> on disk</span>
        </div>
    <?php endforeach; ?>
</div>

<div class="admin-grid admin-grid--even">
    <section class="panel" aria-labelledby="cache-groups-title">
        <div class="panel__head">
            <div>
                <h2 class="panel__title" id="cache-groups-title">What is cached</h2>
                <p class="panel__hint"><?= number_format($totalFiles) ?> files, <?= e(ctg_format_bytes($totalBytes)) ?> in total, under <code>cache/</code>.</p>
            </div>
        </div>
        <div class="table-wrap" style="border-radius: var(--radius-lg)">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Group</th>
                        <th class="admin-table__right">Files</th>
                        <th class="admin-table__right">Size</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($stats as $group => $stat): ?>
                        <tr>
                            <td>
                                <div class="admin-table__title"><?= e($stat['label']) ?></div>
                                <div class="admin-table__sub"><?= e($ttlNotes[$group] ?? '') ?></div>
                            </td>
                            <td class="admin-table__right admin-table__num"><?= number_format((int)$stat['files']) ?></td>
                            <td class="admin-table__right admin-table__num"><span class="admin-table__sub" style="margin: 0"><?= e(ctg_format_bytes((int)$stat['bytes'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel" aria-labelledby="cache-clear-title">
        <div class="panel__head">
            <div>
                <h2 class="panel__title" id="cache-clear-title">Clear the cache</h2>
                <p class="panel__hint">Clear a group after changing shelves or sources if you do not want to wait for entries to expire.</p>
            </div>
        </div>
        <div class="admin-form">
            <form class="admin-form" method="post" action="cache.php" onsubmit="return confirm('Clear everything from the cache? Pages will rebuild it as visitors browse.')">
                <?= ctg_csrf_field() ?>
                <input type="hidden" name="action" value="clear">
                <input type="hidden" name="target" value="all">
                <button class="btn btn--primary btn--md" type="submit"><?= ctg_icon('refresh', 16) ?><span>Clear everything</span></button>
            </form>
            <div class="form-section-title" style="margin-top: 6px">Or clear one group</div>
            <div class="btn-row">
                <form class="inline-form" method="post" action="cache.php" onsubmit="return confirm('Clear cached directory listings?')">
                    <?= ctg_csrf_field() ?>
                    <input type="hidden" name="action" value="clear">
                    <input type="hidden" name="target" value="listings">
                    <button class="btn btn--secondary btn--sm" type="submit"><?= ctg_icon('folder', 15) ?><span>Directory listings</span></button>
                </form>
                <form class="inline-form" method="post" action="cache.php" onsubmit="return confirm('Clear the search index? It rebuilds on the next search.')">
                    <?= ctg_csrf_field() ?>
                    <input type="hidden" name="action" value="clear">
                    <input type="hidden" name="target" value="index">
                    <button class="btn btn--secondary btn--sm" type="submit"><?= ctg_icon('search', 15) ?><span>Search index</span></button>
                </form>
                <form class="inline-form" method="post" action="cache.php" onsubmit="return confirm('Clear cached film metadata? Ratings and posters will be fetched again.')">
                    <?= ctg_csrf_field() ?>
                    <input type="hidden" name="action" value="clear">
                    <input type="hidden" name="target" value="meta">
                    <button class="btn btn--secondary btn--sm" type="submit"><?= ctg_icon('film', 15) ?><span>Film metadata</span></button>
                </form>
                <form class="inline-form" method="post" action="cache.php" onsubmit="return confirm('Clear cached subtitles?')">
                    <?= ctg_csrf_field() ?>
                    <input type="hidden" name="action" value="clear">
                    <input type="hidden" name="target" value="subtitles">
                    <button class="btn btn--secondary btn--sm" type="submit"><?= ctg_icon('subtitles', 15) ?><span>Subtitles</span></button>
                </form>
            </div>
            <p class="form-hint">The cache folder is blocked from the web by <code>cache/.htaccess</code>, and the <code>.htaccess</code> file itself is never removed.</p>
        </div>
    </section>
</div>
<?php
ctg_admin_foot();

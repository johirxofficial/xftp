<?php
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';

$slug = isset($_GET['c']) ? (string)$_GET['c'] : '';
if ($slug === '') {
    $enabledCollections = ctg_collections();
    $firstCollection = $enabledCollections ? reset($enabledCollections) : null;
    $slug = $firstCollection ? (string)$firstCollection['slug'] : 'english';
}
$siteName = ctg_site_name();
$collection = ctg_collection($slug);
if ($collection === null) {
    http_response_code(404);
    $pageTitle = 'Shelf not found · ' . $siteName;
    $nav = 'collections';
    require __DIR__ . '/inc/header.php';
    echo '<main id="main" class="container page-pad">' . ctg_notice('That shelf does not exist', 'Pick one of the shelves from the home page or use search to find a title.', 'index.php', 'Back to home') . '</main>';
    require __DIR__ . '/inc/footer.php';
    exit;
}
$collection['slug'] = $slug;

$query = trim((string)($_GET['q'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'recent');
if (!in_array($sort, ['recent', 'az', 'za'], true)) {
    $sort = 'recent';
}
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 18;

$listing = ctg_fetch_listing($collection['path'], null, $collection['base']);
$allItems = [];
$sourceOk = !empty($listing['ok']);
if ($sourceOk) {
    foreach ($listing['items'] as $dirItem) {
        if (empty($dirItem['is_dir'])) {
            continue;
        }
        $allItems[] = ctg_item_from_dir($dirItem, $collection);
    }
}

// Filter inside this shelf.
$items = $allItems;
if ($query !== '') {
    $needle = ctg_norm_title($query);
    $tokens = array_values(array_filter(explode(' ', $needle), static fn(string $t): bool => $t !== ''));
    $items = array_values(array_filter($allItems, static function (array $item) use ($tokens): bool {
        if (!$tokens) {
            return true;
        }
        $haystack = $item['parsed']['title'] . ' ' . $item['name'];
        $haystack = ctg_norm_title($haystack);
        foreach ($tokens as $token) {
            if (strpos($haystack, $token) === false) {
                return false;
            }
        }
        return true;
    }));
}

// Sort.
if ($sort === 'az') {
    usort($items, static fn(array $a, array $b): int => strnatcasecmp($a['parsed']['title'], $b['parsed']['title']));
} elseif ($sort === 'za') {
    usort($items, static fn(array $a, array $b): int => strnatcasecmp($b['parsed']['title'], $a['parsed']['title']));
} else {
    usort($items, static function (array $a, array $b): int {
        $cmp = ($b['mtime'] ?? 0) <=> ($a['mtime'] ?? 0);
        return $cmp !== 0 ? $cmp : strnatcasecmp($a['parsed']['title'], $b['parsed']['title']);
    });
}

$total = count($items);
$totalPages = max(1, (int)ceil($total / $perPage));
$page = min($page, $totalPages);
$pageItems = array_slice($items, ($page - 1) * $perPage, $perPage);
$pageItems = ctg_hydrate_items($pageItems);

$kindWord = $collection['kind'] === 'series' ? 'series' : 'films';
$pageTitleText = $collection['title'];
if ($query !== '') {
    $pageTitleText = 'Search in ' . $collection['title'] . ': ' . $query;
} elseif ($page > 1) {
    $pageTitleText .= ' — page ' . $page;
}
$pageTitle = $pageTitleText . ' · ' . $siteName;
$pageDescription = $collection['blurb'] . ' Browse ' . ($total > 0 ? $total . ' ' . $kindWord : $kindWord) . ' with ratings, posters and details.';
$nav = ctg_nav_key_for_collection($collection);
$fallbackCollection = ctg_featured_collection();
$headerSearchValue = '';
$bodyClass = 'page-browse';

$queryParams = ['c' => $slug];
if ($query !== '') {
    $queryParams['q'] = $query;
}
if ($sort !== 'recent') {
    $queryParams['sort'] = $sort;
}

require __DIR__ . '/inc/header.php';
?>
<main id="main" class="page-pad">
    <div class="container">
        <?= ctg_breadcrumb([
            ['label' => 'Home', 'href' => 'index.php'],
            ['label' => $collection['title'], 'href' => ''],
        ]) ?>

        <header class="page-head">
            <div class="page-head__copy">
                <p class="eyebrow">Collection <?= e($collection['index']) ?></p>
                <h1 class="page-title"><?= e($collection['title']) ?></h1>
                <p class="page-lede"><?= e($collection['blurb']) ?></p>
            </div>
            <p class="page-stat">
                <strong><?= $sourceOk ? number_format($total) : '—' ?></strong>
                <span><?= $query !== '' ? 'matching titles' : 'titles in source' ?></span>
            </p>
        </header>

        <?php if (!$sourceOk): ?>
            <?= ctg_notice('This shelf is not answering', 'The file server did not return a listing for ' . $collection['title'] . '. Try again in a moment.', ctg_browse_url($slug), 'Reload shelf') ?>
        <?php else: ?>
            <form class="browse-bar" method="get" action="browse.php" role="search">
                <input type="hidden" name="c" value="<?= e($slug) ?>">
                <div class="field field--search">
                    <label class="sr-only" for="shelfSearch">Search <?= e($collection['title']) ?></label>
                    <span class="field__icon"><?= ctg_icon('search', 18) ?></span>
                    <input id="shelfSearch" name="q" type="search" value="<?= e($query) ?>" placeholder="Search <?= e($collection['title']) ?>">
                    <?php if ($query !== ''): ?>
                        <a class="field__clear" href="<?= e(ctg_browse_url($slug, $sort !== 'recent' ? ['sort' => $sort] : [])) ?>" aria-label="Clear search"><?= ctg_icon('x', 16) ?></a>
                    <?php endif; ?>
                </div>
                <label class="field field--sort">
                    <span class="field__label">Sort</span>
                    <select name="sort" data-auto-submit aria-label="Sort titles">
                        <option value="recent"<?= $sort === 'recent' ? ' selected' : '' ?>>Recently added</option>
                        <option value="az"<?= $sort === 'az' ? ' selected' : '' ?>>Title A–Z</option>
                        <option value="za"<?= $sort === 'za' ? ' selected' : '' ?>>Title Z–A</option>
                    </select>
                    <span class="field__chevron"><?= ctg_icon('chevron-right', 16) ?></span>
                </label>
                <button class="btn btn--secondary btn--md" type="submit"><?= ctg_icon('search', 16) ?><span>Search</span></button>
            </form>

            <?php if ($query !== ''): ?>
                <p class="result-line">
                    <span><strong><?= number_format($total) ?></strong> <?= $total === 1 ? 'result' : 'results' ?> for “<?= e($query) ?>”</span>
                    <a class="text-link" href="<?= e(ctg_browse_url($slug, $sort !== 'recent' ? ['sort' => $sort] : [])) ?>">Clear search</a>
                </p>
            <?php endif; ?>

            <?php if ($total === 0): ?>
                <?php if ($query !== ''): ?>
                    <?= ctg_notice('No titles match that search', 'Nothing on this shelf matches “' . $query . '”. Try a shorter title or search every shelf.', 'search.php?q=' . rawurlencode($query), 'Search every shelf') ?>
                <?php else: ?>
                    <?= ctg_notice('This shelf is empty', 'The folder exists on the file server, but it has no titles right now.', $fallbackCollection ? ctg_browse_url($fallbackCollection['slug']) : 'index.php', $fallbackCollection ? 'Browse ' . $fallbackCollection['title'] : 'Back to home') ?>
                <?php endif; ?>
            <?php else: ?>
                <?= ctg_render_card_grid($pageItems) ?>
                <?= ctg_pagination($page, $totalPages, $queryParams) ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>

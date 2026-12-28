<?php
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';

$siteName = ctg_site_name();
$query = trim((string)($_GET['q'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'relevance');
if (!in_array($sort, ['relevance', 'recent', 'az', 'za'], true)) {
    $sort = 'relevance';
}
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 18;

$rows = [];
$results = [];
$total = 0;
$totalPages = 1;
$pageItems = [];
$indexUnavailable = false;

if ($query !== '') {
    $rows = ctg_search_index();
    if (!$rows) {
        $indexUnavailable = true;
    } else {
        $results = ctg_search_index_query($rows, $query, $sort);
        $total = count($results);
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = min($page, $totalPages);
        $slice = array_slice($results, ($page - 1) * $perPage, $perPage);

        $items = [];
        foreach ($slice as $row) {
            $kind = ($row['kind'] ?? 'movie') === 'series' ? 'series' : 'movie';
            $items[] = [
                'name' => $row['name'],
                'path' => $row['path'],
                'mtime' => $row['mtime'] ?? 0,
                'collection' => $row['collection'] ?? '',
                'collection_label' => $row['label'] ?? '',
                'source' => $row['source'] ?? '',
                'parsed' => ctg_parse_release((string)$row['name'], (string)$row['path'], $kind),
            ];
        }
        $pageItems = $items ? ctg_hydrate_items($items) : [];
    }
}

$pageTitle = $query !== '' ? 'Search: ' . $query . ' · ' . $siteName : 'Search the shelves · ' . $siteName;
$pageDescription = $query !== ''
    ? 'Search results for ' . $query . ' across every shelf on ' . $siteName . '.'
    : 'Search every film and TV shelf in one place.';
$nav = '';
$headerSearchValue = $query;
$bodyClass = 'page-search';

$shelfLabels = array_map(static fn(array $c): string => (string)$c['label'], array_values(ctg_collections()));
if ($shelfLabels) {
    $shown = array_slice($shelfLabels, 0, 8);
    $lastShelf = array_pop($shown);
    $shelfList = $shown ? implode(', ', $shown) . ' and ' . $lastShelf : (string)$lastShelf;
    $searchLede = 'Look up a film, a series, a year or a quality tag across the ' . $shelfList . ' shelves.';
} else {
    $searchLede = 'Look up a film, a series, a year or a quality tag. Shelves will appear here once they are switched on.';
}

$queryParams = ['q' => $query];
if ($sort !== 'relevance') {
    $queryParams['sort'] = $sort;
}

$quickSearches = ['Wicked', 'Adolescence', '12 Angry Men', '2026', 'IMDb', 'Hindi'];
// Keep suggestions real: only show quick links that actually return results.
$quickLinks = [];
if ($query === '') {
    $indexRows = ctg_search_index();
    foreach ($quickSearches as $term) {
        if (ctg_search_index_query($indexRows, $term, 'relevance')) {
            $quickLinks[] = $term;
        }
    }
}

require __DIR__ . '/inc/header.php';
?>
<main id="main" class="page-pad">
    <div class="container">
        <?= ctg_breadcrumb([
            ['label' => 'Home', 'href' => 'index.php'],
            ['label' => 'Search', 'href' => ''],
        ]) ?>

        <header class="search-head">
            <p class="eyebrow">Every shelf, one search</p>
            <h1 class="page-title"><?= $query !== '' ? 'Search results' : 'Search the shelves' ?></h1>
            <p class="page-lede"><?= e($searchLede) ?></p>

            <form class="search-bar" method="get" action="search.php" role="search" autocomplete="off">
                <div class="field field--search field--lg">
                    <label class="sr-only" for="pageSearch">Search films and series</label>
                    <span class="field__icon"><?= ctg_icon('search', 20) ?></span>
                    <input id="pageSearch" name="q" type="search" value="<?= e($query) ?>" placeholder="Title, year or quality" <?= $query === '' ? 'autofocus' : '' ?>>
                </div>
                <button class="btn btn--primary btn--lg" type="submit"><?= ctg_icon('search', 18) ?><span>Search</span></button>
            </form>
        </header>

        <?php if ($query === ''): ?>
            <?php if ($quickLinks): ?>
            <section class="search-quick" aria-labelledby="quick-title">
                <h2 class="search-quick__title" id="quick-title">Try a title</h2>
                <ul class="quick-list">
                    <?php foreach ($quickLinks as $term): ?>
                        <li><a class="quick-link" href="search.php?q=<?= e(rawurlencode($term)) ?>"><?= e($term) ?><?= ctg_icon('arrow-up-right', 16) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>

            <section class="section section--tight" aria-labelledby="search-shelves-title">
                <?= ctg_section_head('Or open a shelf directly', '', '', 'search-shelves-title') ?>
                <ol class="shelf-list shelf-list--page">
                    <?php foreach (ctg_collections() as $slug => $collection): ?>
                        <li>
                            <a class="shelf-row" href="<?= e(ctg_browse_url($slug)) ?>">
                                <span class="shelf-row__index"><?= e($collection['index']) ?></span>
                                <span class="shelf-row__body">
                                    <span class="shelf-row__name"><?= e($collection['title']) ?></span>
                                    <span class="shelf-row__blurb"><?= e($collection['blurb']) ?></span>
                                </span>
                                <span class="shelf-row__arrow"><?= ctg_icon('arrow-right', 18) ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </section>
        <?php elseif ($indexUnavailable): ?>
            <?= ctg_notice('Search is taking a break', 'The file server did not answer, so the catalogue index could not be built. Try again in a moment.', 'search.php?q=' . rawurlencode($query), 'Try again') ?>
        <?php else: ?>
            <div class="search-tools">
                <p class="result-line result-line--plain">
                    <span><strong><?= number_format($total) ?></strong> <?= $total === 1 ? 'title' : 'titles' ?> on the shelves for “<?= e($query) ?>”</span>
                </p>
                <form class="sort-form" method="get" action="search.php">
                    <input type="hidden" name="q" value="<?= e($query) ?>">
                    <label class="field field--sort" for="searchSort">
                        <span class="field__label">Sort</span>
                        <select id="searchSort" name="sort" data-auto-submit>
                            <option value="relevance"<?= $sort === 'relevance' ? ' selected' : '' ?>>Best match</option>
                            <option value="recent"<?= $sort === 'recent' ? ' selected' : '' ?>>Recently added</option>
                            <option value="az"<?= $sort === 'az' ? ' selected' : '' ?>>Title A–Z</option>
                            <option value="za"<?= $sort === 'za' ? ' selected' : '' ?>>Title Z–A</option>
                        </select>
                        <span class="field__chevron"><?= ctg_icon('chevron-right', 16) ?></span>
                    </label>
                    <noscript><button class="btn btn--secondary btn--sm" type="submit">Apply</button></noscript>
                </form>
            </div>

            <?php if ($total === 0): ?>
                <?= ctg_notice('Nothing matches “' . $query . '”', 'Check the spelling, try a shorter title, or browse a shelf from the home page. You can also search for a year such as 2026 or a tag such as 1080p.', 'index.php#collections', 'Browse shelves') ?>
            <?php else: ?>
                <?= ctg_render_card_grid($pageItems, ['show_kind' => true]) ?>
                <?= ctg_pagination($page, $totalPages, $queryParams) ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>

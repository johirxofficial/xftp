<?php
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';

$siteName = ctg_site_name();
$collections = ctg_collections();
$featured = ctg_featured_collection();

$requests = [];
foreach ($collections as $slug => $collection) {
    $requests[$slug] = ['path' => $collection['path'], 'base' => $collection['base']];
}
$listings = $requests ? ctg_fetch_listings($requests) : [];

$anySourceUp = false;
$counts = [];
foreach ($collections as $slug => $collection) {
    $listing = $listings[$slug] ?? null;
    $ok = $listing && !empty($listing['ok']);
    if ($ok) {
        $anySourceUp = true;
    }
    $counts[$slug] = $ok ? count(array_filter($listing['items'], static fn(array $i): bool => !empty($i['is_dir']))) : null;
}

$showHero = (bool)ctg_setting('home.show_hero', true);
$showContinue = (bool)ctg_setting('home.show_continue', true);
$showRecent = (bool)ctg_setting('home.show_recent', true);
$showSeries = (bool)ctg_setting('home.show_series', true);
$showShelves = (bool)ctg_setting('home.show_shelves', true);
$showTop = (bool)ctg_setting('home.show_top', true);

/* ---- Featured shelf: the latest 16 titles (feeds the hero and the shelf) */
$recentAll = [];
if ($featured !== null) {
    $recentAll = ctg_items_from_listing($listings[$featured['slug']] ?? [], $featured);
    ctg_sort_items_by_date_desc($recentAll);
}
$recentHydrated = ctg_dedupe_items(ctg_hydrate_items(array_slice($recentAll, 0, 16)));

/* ---- Hero: optional hand-picked title, otherwise the best recent match -- */
$hero = null;
$heroCollection = $featured;

$overridePath = ctg_safe_path((string)ctg_setting('home.hero_path', ''));
if ($overridePath !== null && $overridePath !== '') {
    $overrideSource = ctg_resolve_source((string)ctg_setting('home.hero_source', ''), $overridePath);
    if ($overrideSource !== null) {
        $parent = dirname($overridePath);
        $parent = ($parent === '.' || $parent === '/') ? '' : $parent;
        $parentListing = ctg_fetch_listing($parent, null, $overrideSource['base_url']);
        if (!empty($parentListing['ok'])) {
            foreach ($parentListing['items'] as $dirItem) {
                if (empty($dirItem['is_dir']) || $dirItem['path'] !== $overridePath) {
                    continue;
                }
                // The shelf that owns the path gives us its kind and label.
                $overrideCollection = ctg_collection_for_path($overridePath, $overrideSource['id']);
                if ($overrideCollection === null) {
                    $overrideCollection = [
                        'slug' => '', 'label' => $overrideSource['label'], 'kind' => 'movie',
                        'source' => $overrideSource['id'], 'source_label' => $overrideSource['label'],
                        'base' => $overrideSource['base_url'],
                    ];
                }
                $overrideItems = ctg_hydrate_items([ctg_item_from_dir($dirItem, $overrideCollection)]);
                $candidate = $overrideItems[0] ?? null;
                if ($candidate !== null) {
                    $hero = $candidate;
                    if ($overrideCollection['slug'] !== '') {
                        $heroCollection = $overrideCollection;
                    }
                }
                break;
            }
        }
    }
}

if ($hero === null && $showHero) {
    foreach ($recentHydrated as $item) {
        if (!empty($item['matched']) && !empty($item['background']) && !empty($item['meta']['description']) && !empty($item['rating'])) {
            $hero = $item;
            break;
        }
    }
    if ($hero === null) {
        foreach ($recentHydrated as $item) {
            if (!empty($item['matched']) && !empty($item['poster'])) {
                $hero = $item;
                break;
            }
        }
    }
    if ($hero === null && $recentHydrated) {
        $hero = $recentHydrated[0];
    }
}

$heroRest = [];
if ($hero !== null) {
    $heroKey = ($hero['source'] ?? '') . '|' . $hero['path'];
    foreach ($recentHydrated as $item) {
        if ((($item['source'] ?? '') . '|' . $item['path']) !== $heroKey) {
            $heroRest[] = $item;
        }
    }
}
$recentShelf = array_slice($hero !== null ? $heroRest : $recentHydrated, 0, 6);
$upNext = array_slice($heroRest, 0, 3);

$heroPlayUrl = '';
$heroQuality = '';
$heroPlayLabel = 'Play film';
if ($hero !== null) {
    $heroId = (string)($hero['source'] ?? '');
    $heroSource = $heroId !== '' ? ctg_source($heroId) : null;
    $heroBase = $heroSource['base_url'] ?? ($heroCollection['base'] ?? ctg_default_source_base());
    $heroPlayLabel = ($hero['kind'] ?? 'movie') === 'series' ? 'Play series' : 'Play film';
    $heroMedia = ctg_collect_media($hero['path'], 6, 20, $heroBase);
    if (!empty($heroMedia['media'][0])) {
        $firstFile = $heroMedia['media'][0];
        $heroPlayUrl = ctg_watch_url($firstFile['path'], $hero['path'], $heroId);
        $heroQuality = trim(implode(' ', array_filter([$hero['parsed']['quality'] ?? '', $hero['parsed']['source'] ?? ''])));
        if ($heroQuality === '') {
            $heroQuality = ctg_format_bytes($firstFile['size'] ?? null);
        }
    }
    if ($heroPlayUrl === '') {
        $heroPlayUrl = ctg_title_url($hero['path'], $heroId);
    }
}

/* ---- New series --------------------------------------------------------- */
$seriesCollection = ctg_primary_collection('series');
$seriesShelf = [];
if ($showSeries && $seriesCollection !== null) {
    $seriesItems = ctg_items_from_listing($listings[$seriesCollection['slug']] ?? [], $seriesCollection);
    ctg_sort_items_by_date_desc($seriesItems);
    $seriesShelf = array_slice(ctg_dedupe_items(ctg_hydrate_items(array_slice($seriesItems, 0, 9))), 0, 6);
}

/* ---- IMDb Top shelf: spread picks across the alphabet, then sort by rating */
$topCollection = $collections['imdb'] ?? null;
$imdbShelf = [];
if ($showTop && $topCollection !== null) {
    $imdbItems = ctg_items_from_listing($listings['imdb'] ?? [], $topCollection);
    ctg_sort_items_by_name($imdbItems);
    $spread = [];
    $totalImdb = count($imdbItems);
    if ($totalImdb > 0) {
        $pickCount = min(12, $totalImdb);
        for ($i = 0; $i < $pickCount; $i++) {
            $idx = (int)floor($i * ($totalImdb - 1) / max(1, $pickCount - 1));
            $spread[$idx] = $imdbItems[$idx];
        }
    }
    $imdbShelf = ctg_dedupe_items(ctg_hydrate_items(array_values($spread)));
    usort($imdbShelf, static function (array $a, array $b): int {
        return ((float)($b['rating'] ?? 0)) <=> ((float)($a['rating'] ?? 0));
    });
    $imdbShelf = array_slice($imdbShelf, 0, 6);
}

if (!function_exists('ctg_shelf_count')) {
    function ctg_shelf_count(?int $count, string $kind): string
    {
        if ($count === null) {
            return 'Unavailable';
        }
        if ($kind === 'series') {
            return number_format($count) . ' series';
        }
        return number_format($count) . ' ' . ($count === 1 ? 'film' : 'films');
    }
}

if (!function_exists('ctg_mini_poster')) {
    function ctg_mini_poster(array $item): string
    {
        $title = (string)$item['display_title'];
        $html = '<span class="mini-poster">' . ctg_poster_fallback($title, (string)$item['display_year']);
        if (!empty($item['poster'])) {
            $html .= '<img src="' . e($item['poster']) . '" alt="" loading="lazy" decoding="async" data-poster-img>';
        }
        $html .= '</span>';
        return $html;
    }
}

$featurePosters = array_slice($recentShelf ?: $recentHydrated, 0, 3);

$tagline = ctg_site_tagline();
$pageTitle = $tagline !== '' ? $siteName . ' — ' . $tagline : $siteName . ' — films and TV series';
$pageDescription = ctg_site_description();
$nav = 'home';
$bodyClass = 'page-home';
$ogImage = $hero['background'] ?? '';
require __DIR__ . '/inc/header.php';
?>
<main id="main">
    <?php if (!$collections): ?>
        <div class="container page-pad">
            <?= ctg_notice('No shelves are switched on', 'There are no shelves to browse yet. Once a shelf is enabled in the admin panel it will appear here.', 'index.php', 'Reload') ?>
        </div>
    <?php elseif (!$anySourceUp && !$hero): ?>
        <div class="container page-pad">
            <?= ctg_notice('The file server is not answering', 'The file server did not return a folder listing. Wait a moment and try again.', 'index.php', 'Try again') ?>
        </div>
    <?php else: ?>
        <?php if ($hero !== null && $showHero): ?>
        <section class="hero" aria-labelledby="hero-title">
            <div class="container hero__grid">
                <div class="hero__copy">
                    <p class="hero__kicker">
                        <span class="hero__now"><?= ctg_cue(16, 'cue--accent') ?> Now showing</span>
                        <span class="hero__kicker-meta">Frame 01<?= $heroCollection ? ' · ' . e($heroCollection['label']) : '' ?></span>
                    </p>
                    <h1 class="hero__title" id="hero-title"><?= e($hero['display_title']) ?></h1>

                    <div class="hero__meta">
                        <?php if ($hero['rating']): ?>
                            <span class="hero__rating"><strong><?= e($hero['rating']) ?></strong><span>IMDb</span></span>
                        <?php endif; ?>
                        <?php if ($hero['display_year']): ?><span><?= e($hero['display_year']) ?></span><?php endif; ?>
                        <?php $heroRuntime = ctg_format_runtime($hero['meta']['runtime'] ?? ''); ?>
                        <?php if ($heroRuntime !== ''): ?><span><?= e($heroRuntime) ?></span><?php endif; ?>
                        <?php if (!empty($hero['meta']['genres'])): ?><span><?= e(implode(', ', array_slice($hero['meta']['genres'], 0, 3))) ?></span><?php endif; ?>
                    </div>

                    <?php if (!empty($hero['meta']['description'])): ?>
                        <p class="hero__desc"><?= e($hero['meta']['description']) ?></p>
                    <?php endif; ?>

                    <div class="hero__actions">
                        <a class="btn btn--primary btn--lg" href="<?= e($heroPlayUrl) ?>"><?= ctg_icon('play', 18) ?><span><?= e($heroPlayLabel) ?></span></a>
                        <a class="btn btn--secondary btn--lg" href="<?= e(ctg_title_url($hero['path'], $hero['source'] ?? null)) ?>"><?= ctg_icon('info', 18) ?><span>Details</span></a>
                    </div>
                </div>

                <div class="hero__visual">
                    <figure class="hero-frame">
                        <?php if (!empty($hero['background'])): ?>
                            <img class="hero-frame__img" src="<?= e($hero['background']) ?>" data-fallback="<?= e($hero['poster'] ?? '') ?>" alt="Backdrop for <?= e($hero['display_title']) ?>" fetchpriority="high" decoding="async" data-bg-img>
                        <?php elseif (!empty($hero['poster'])): ?>
                            <img class="hero-frame__img" src="<?= e($hero['poster']) ?>" alt="Poster for <?= e($hero['display_title']) ?>" fetchpriority="high" decoding="async" data-bg-img>
                        <?php else: ?>
                            <div class="hero-frame__empty"><?= ctg_cue(40) ?></div>
                        <?php endif; ?>
                        <div class="hero-frame__shade" aria-hidden="true"></div>
                        <figcaption class="hero-frame__slate">
                            <span class="hero-frame__tag"><?= ctg_cue(14) ?><span>Frame 01</span></span>
                            <span class="hero-frame__source"><?= e($heroCollection['title'] ?? $siteName) ?><?= $heroQuality !== '' ? ' · ' . e($heroQuality) : '' ?></span>
                        </figcaption>
                    </figure>

                    <?php if ($upNext): ?>
                    <div class="hero-next">
                        <p class="hero-next__label">Next on this shelf</p>
                        <ol class="hero-next__list">
                            <?php foreach ($upNext as $i => $next): ?>
                                <li>
                                    <a class="hero-next__row" href="<?= e(ctg_title_url($next['path'], $next['source'] ?? null)) ?>">
                                        <span class="hero-next__num"><?= str_pad((string)($i + 2), 2, '0', STR_PAD_LEFT) ?></span>
                                        <span class="hero-next__title"><?= e($next['display_title']) ?></span>
                                        <span class="hero-next__meta"><?= e(implode(' · ', array_filter([$next['display_year'], $next['rating'] ? $next['rating'] . ' IMDb' : '']))) ?></span>
                                        <?= ctg_icon('arrow-up-right', 16, 'hero-next__arrow') ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <div class="container">
            <?php if ($showContinue): ?>
            <section class="section" id="continueSection" hidden aria-labelledby="continue-title">
                <div class="section-head">
                    <h2 class="section-head__title" id="continue-title"><?= ctg_cue(20, 'cue--accent') ?><span>Continue watching</span></h2>
                    <button class="text-link text-link--button" type="button" data-clear-continue>Clear history</button>
                </div>
                <div class="film-grid" data-continue-grid></div>
            </section>
            <?php endif; ?>

            <?php if ($showRecent && $recentShelf && $featured !== null): ?>
            <section class="section" aria-labelledby="recent-title">
                <?= ctg_section_head('Recently added', ctg_browse_url($featured['slug'], ['sort' => 'recent']), 'View all', 'recent-title') ?>
                <?= ctg_render_card_grid($recentShelf) ?>
            </section>
            <?php endif; ?>

            <?php if ($seriesShelf && $seriesCollection !== null): ?>
            <section class="section" aria-labelledby="series-title">
                <?= ctg_section_head('New series', ctg_browse_url($seriesCollection['slug']), 'View all', 'series-title') ?>
                <?= ctg_render_card_grid($seriesShelf) ?>
            </section>
            <?php endif; ?>

            <?php if ($showShelves && $featured !== null): ?>
            <section class="section collections" id="collections" aria-labelledby="collections-title">
                <?= ctg_section_head('Browse the shelves', '', '', 'collections-title') ?>
                <div class="shelves">
                    <article class="shelf-feature">
                        <a class="shelf-feature__link" href="<?= e(ctg_browse_url($featured['slug'])) ?>">
                            <div class="shelf-feature__copy">
                                <p class="shelf-feature__index">Collection <?= e($featured['index']) ?></p>
                                <h3 class="shelf-feature__title"><?= e($featured['title']) ?></h3>
                                <p class="shelf-feature__blurb"><?= e($featured['blurb']) ?></p>
                                <p class="shelf-feature__count"><?= e(ctg_shelf_count($counts[$featured['slug']] ?? null, $featured['kind'])) ?> in source</p>
                                <span class="text-link">Open shelf <?= ctg_icon('arrow-right', 16) ?></span>
                            </div>
                            <div class="shelf-feature__posters" aria-hidden="true">
                                <?php foreach ($featurePosters as $mini): ?>
                                    <?= ctg_mini_poster($mini) ?>
                                <?php endforeach; ?>
                            </div>
                        </a>
                    </article>

                    <ol class="shelf-list">
                        <?php foreach ($collections as $slug => $collection): ?>
                            <?php if ($slug === $featured['slug']) { continue; } ?>
                            <li>
                                <a class="shelf-row" href="<?= e(ctg_browse_url($slug)) ?>">
                                    <span class="shelf-row__index"><?= e($collection['index']) ?></span>
                                    <span class="shelf-row__body">
                                        <span class="shelf-row__name"><?= e($collection['title']) ?></span>
                                        <span class="shelf-row__blurb"><?= e($collection['blurb']) ?></span>
                                    </span>
                                    <span class="shelf-row__count"><?= e(ctg_shelf_count($counts[$slug] ?? null, $collection['kind'])) ?></span>
                                    <span class="shelf-row__arrow"><?= ctg_icon('arrow-right', 18) ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </div>
            </section>
            <?php endif; ?>

            <?php if ($showTop && $imdbShelf && $topCollection !== null): ?>
            <section class="section" aria-labelledby="imdb-title">
                <?= ctg_section_head($topCollection['title'], ctg_browse_url($topCollection['slug']), 'View all', 'imdb-title') ?>
                <?= ctg_render_card_grid($imdbShelf) ?>
            </section>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
